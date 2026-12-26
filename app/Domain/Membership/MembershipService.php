<?php

namespace App\Domain\Membership;

use App\Domain\Notices\AdminAlerts;
use App\Mail\MembershipDecision;
use App\Mail\MembershipWelcome;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Location;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Creators join by request (brands register themselves: BrandSignup). A
 * creator asks with the least we need to check them (name, email, city,
 * handles, niches), a human reviews, and approval creates the account at
 * once and emails a welcome with their card number, which activates the
 * account once (AuthController::activate; user decision 2026-12-18). Older
 * approvals that sent a set-password link still work (accept()).
 */
class MembershipService
{
    /**
     * Stores a request. Returns null (silently, so callers cannot probe which
     * emails are members) when the address already has an account or an open request.
     *
     * @param  array<string, mixed>  $data  validated form data
     */
    public function submit(array $data, ?UploadedFile $proof, ?string $ip): ?MembershipRequest
    {
        $email = Str::lower(trim($data['email']));

        if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()
            || MembershipRequest::query()->whereRaw('lower(email) = ?', [$email])->whereIn('status', MembershipRequest::OPEN)->whereNull('accepted_at')->exists()) {
            return null;
        }

        $socials = collect($data['socials'])->map(fn ($s) => [
            'platform' => $s['platform'],
            'username' => ltrim(Str::lower(trim($s['username'])), '@'),
        ])->values()->all();
        $details = [
            'city' => $data['city'],
            'born_on' => $data['born_on'] ?? null,
            'socials' => $socials,
            'niche_ids' => array_map('intval', $data['niche_ids']),
        ];

        $request = MembershipRequest::query()->create([
            'type' => 'creator',
            'email' => $email,
            'name' => trim($data['name']),
            // The username they will start with: their first handle (changeable in Account).
            'handle' => self::usernameFrom($socials[0]['username'] ?? '', $data['name']),
            'business_name' => null,
            'details' => $details,
            'proof_path' => $proof ? $proof->store('membership-proofs', 'local') : null,
            'ip' => $ip,
        ]);

        // Reviewers see real follower counts, not only handles.
        \Illuminate\Support\defer(fn () => app(\App\Domain\Social\FollowerSync::class)->lookupHandles($details['socials']));
        AdminAlerts::application($request);

        return $request;
    }

    /** Approves: the account is created now and the welcome email carries the card number. */
    public function approve(MembershipRequest $request, User $admin, ?string $note = null): User
    {
        $this->review($request, $admin, 'approved', null, $note);

        return $request->user ? $this->admit($request) : $this->welcome($request);
    }

    /** A brand that registered and set itself up waits for our answer (user decision 2026-12-25): until then it can look around, not publish or invite. */
    public function askForBrand(User $user): void
    {
        $brand = $user->brandProfile;
        if (MembershipRequest::query()->where('user_id', $user->id)->whereIn('status', ['pending', 'waitlisted'])->exists()) {
            return;
        }
        $places = $brand->locations()->get();
        AdminAlerts::application(MembershipRequest::query()->create([
            'type' => 'brand',
            'email' => Str::lower((string) $user->mailbox()?->email),
            'name' => $brand->contact_name ?: $user->name,
            'handle' => $user->username,
            'business_name' => $brand->business_name,
            'details' => ['city' => $places->pluck('city')->filter()->unique()->implode(', '), 'phone' => $brand->contact_phone, 'address' => $places->first()?->formatted_address],
            'user_id' => $user->id,
        ]));
    }

    private function admit(MembershipRequest $request): User
    {
        $user = $request->user;
        $user->brandProfile->forceFill(['approved_at' => now(), 'declined_at' => null, 'decline_reason' => null])->save();
        $request->forceFill(['accepted_at' => now()])->save();
        AppNotification::send($user, 'brand_approved', 'Your brand is approved', 'You can publish invitations and invite creators now.', '/invitations/new');
        Mail::to($user->mailbox()?->email)->send(new MembershipWelcome($user));

        return $user;
    }

    /**
     * Sends the welcome email again (creating the account first for an older
     * approval that only had a link). Not once the member has used the app.
     */
    public function resend(MembershipRequest $request): void
    {
        $user = $request->user;
        if ($request->status !== 'approved' || ($request->accepted_at && (! $user || $user->card_activated_at))) {
            throw MembershipException::notReviewable();
        }
        $this->welcome($request);
    }

    /** @param string $reason  a key from config('membership.waitlist_reasons') or free text */
    public function waitlist(MembershipRequest $request, User $admin, string $reason, ?string $note = null): void
    {
        $this->review($request, $admin, 'waitlisted', config("membership.waitlist_reasons.$reason", $reason), $note);
        Mail::to($request->email)->send(new MembershipDecision($request));
    }

    /** @param string $reason  a key from config('membership.decline_reasons') or free text */
    public function decline(MembershipRequest $request, User $admin, string $reason, ?string $note = null): void
    {
        $this->review($request, $admin, 'declined', config("membership.decline_reasons.$reason", $reason), $note);
        // A brand that is here already gets the page that says so (`/me` → declined).
        $request->user?->brandProfile?->forceFill(['declined_at' => now(), 'decline_reason' => $request->decision_reason])->save();
        Mail::to($request->email)->send(new MembershipDecision($request));
    }

    /**
     * Puts a decided request back in the queue: a decline to reconsider, or an
     * approval to withdraw before it was used (its link stops working). Nobody
     * is emailed; the next decision does that.
     */
    public function reopen(MembershipRequest $request, User $admin): void
    {
        if (! in_array($request->status, ['declined', 'approved'], true) || $request->accepted_at) {
            throw MembershipException::notReviewable();
        }
        if (MembershipRequest::query()->whereKeyNot($request->id)->whereRaw('lower(email) = ?', [Str::lower($request->email)])
            ->whereIn('status', MembershipRequest::OPEN)->whereNull('accepted_at')->exists()) {
            throw MembershipException::anotherOpen();
        }
        $request->forceFill([
            'status' => 'pending',
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'decision_reason' => null,
            'invite_token_hash' => null,
            'invite_expires_at' => null,
            'invited_at' => null,
        ])->save();
        $request->user?->brandProfile?->forceFill(['declined_at' => null, 'decline_reason' => null])->save();
    }

    /** Removes a request and its private screenshot (spam, or the applicant asked). An account it created stays. */
    public function delete(MembershipRequest $request): void
    {
        // Without its request a brand would wait for ever.
        if ($request->user?->brandProfile?->isApproved() === false && in_array($request->status, ['pending', 'waitlisted'], true)) {
            throw MembershipException::undecidedBrand();
        }
        if ($request->proof_path) {
            Storage::disk('local')->delete($request->proof_path);
        }
        $request->delete();
    }

    /** The request behind a valid, unused, unexpired invitation token. */
    public function invitation(string $token): MembershipRequest
    {
        $request = MembershipRequest::query()->where('invite_token_hash', hash('sha256', $token))->first();

        if (! $request || $request->status !== 'approved' || $request->accepted_at || ! $request->invite_expires_at || $request->invite_expires_at->isPast()) {
            throw MembershipException::invalidInvite();
        }

        return $request;
    }

    /** Creates the account from an approved request. The link works once. */
    public function accept(string $token, string $password): User
    {
        $user = DB::transaction(function () use ($token, $password) {
            $request = MembershipRequest::query()->where('invite_token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if (! $request) {
                throw MembershipException::invalidInvite();
            }
            $this->invitation($token);

            if (User::query()->whereRaw('lower(email) = ?', [Str::lower($request->email)])->exists()) {
                throw MembershipException::emailTaken();
            }

            $user = $request->isCreator() ? $this->createCreator($request, $password) : $this->createBrand($request, $password);
            $user->forceFill(['card_activated_at' => now()])->save();

            $request->forceFill(['accepted_at' => now(), 'user_id' => $user->id, 'invite_token_hash' => null])->save();

            return $user;
        });

        // Signup complete: crawl the creator's handles once, right away.
        \App\Domain\Social\FollowerSync::afterResponse($user->influencerProfile?->id);

        return $user;
    }

    // ------------------------------------------------------------------

    private function review(MembershipRequest $request, User $admin, string $status, ?string $reason, ?string $note): void
    {
        if (! in_array($request->status, ['pending', 'waitlisted'], true)) {
            throw MembershipException::notReviewable();
        }

        $request->forceFill([
            'status' => $status,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'decision_reason' => $reason,
            'admin_note' => $note ?: $request->admin_note,
        ])->save();
    }

    /** Creates the account if there is none yet, then emails the welcome (with the card number for creators). */
    private function welcome(MembershipRequest $request): User
    {
        $user = DB::transaction(function () use ($request) {
            $request->refresh();
            if ($request->accepted_at && $request->user) {
                return $request->user;
            }
            if (User::query()->whereRaw('lower(email) = ?', [Str::lower($request->email)])->exists()) {
                throw MembershipException::emailTaken();
            }
            $user = $request->isCreator() ? $this->createCreator($request) : $this->createBrand($request);
            $user->cardNumber();
            $request->forceFill([
                'accepted_at' => now(),
                'user_id' => $user->id,
                'invite_token_hash' => null,
                'invited_at' => now(),
            ])->save();

            return $user;
        });

        if ($request->isCreator()) {
            \App\Domain\Social\FollowerSync::afterResponse($user->influencerProfile?->id);
        }
        // The card number activates for 30 days from the latest welcome email.
        $request->forceFill(['invited_at' => now()])->save();
        Mail::to($user->email)->send(new MembershipWelcome($user));

        return $user;
    }

    /**
     * A brand that registered on the site (BrandSignup proved the email): it
     * sets itself up in the app, then our team looks at it (askForBrand).
     */
    public function registerBrand(string $email, string $name, string $businessName, ?BrandProfile $referredBy = null): User
    {
        return DB::transaction(function () use ($email, $name, $businessName, $referredBy) {
            if (User::query()->whereRaw('lower(email) = ?', [Str::lower($email)])->exists()) {
                throw MembershipException::emailTaken();
            }
            $user = $this->newUser(Str::lower($email), 'brand', User::generateUsernameFrom($businessName), $name);
            BrandProfile::forceCreate(['user_id' => $user->id, 'business_name' => $businessName, 'contact_name' => $name, 'referred_by_id' => $referredBy?->id]);

            return $user;
        });
    }

    /** No password: members log in with an emailed code (they may set one with Forgot password). */
    private function newUser(string $email, string $type, string $username, string $name, ?string $password = null): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'username' => $username,
            'username_selected_at' => now(),
            'email' => $email,
            'email_verified_at' => now(),
            'password' => $password ?? Str::random(48),
            'password_set_at' => $password === null ? null : now(),
            'account_type' => $type,
            // 2 = approved (see CLAUDE.md). The emailed code or card proves the address.
            'account_status' => 2,
        ])->save();

        return $user;
    }

    /** A username from a handle ("Mia.Travels" → "mia-travels"), else from the name; never taken or reserved. */
    public static function usernameFrom(string $handle, string $name): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', Str::lower(Str::ascii($handle))), '-');

        return User::generateUsernameFrom(strlen($slug) >= 3 ? Str::limit($slug, 26, '') : $name);
    }

    private function createCreator(MembershipRequest $request, ?string $password = null): User
    {
        $username = $request->handle ?: self::usernameFrom('', $request->name);
        while (User::query()->where('username', $username)->exists() || in_array($username, User::reservedUsernames(), true)) {
            $username = Str::limit($username, 26, '').'-'.random_int(100, 999);
        }

        $user = $this->newUser($request->email, 'influencer', $username, $request->name, $password);
        $details = $request->details;

        // Brands find them once they have finished the first setup (Setup), where all of this is theirs to confirm.
        $profile = InfluencerProfile::forceCreate(['user_id' => $user->id, 'born_on' => $details['born_on'] ?? null]);
        // The city they gave becomes their home city when the city list knows it (they can change it in Account).
        if ($city = self::findCity((string) ($details['city'] ?? ''))) {
            $profile->locations()->create(['location_id' => $city->id, 'sort_order' => 1]);
        }
        foreach (collect($details['socials'])->unique('platform') as $s) {
            // Handles only: counts are crawled (older requests' typed followers are ignored).
            $profile->socials()->create(['platform' => $s['platform'], 'username' => $s['username']]);
        }
        foreach (array_unique($details['niche_ids']) as $nicheId) {
            $profile->niches()->create(['content_niche_id' => $nicheId]);
        }

        return $user;
    }

    /** "Riga", "Riga, Latvia": the largest city of that name (in that country, when one is given). */
    private static function findCity(string $text): ?Location
    {
        [$name, $country] = array_pad(array_map('trim', explode(',', $text, 2)), 2, null);
        if ($name === null || $name === '') {
            return null;
        }
        $named = fn () => Location::query()->whereRaw('lower(name) = ?', [Str::lower($name)])->orderByDesc('population');

        return filled($country) ? $named()->whereRaw('lower(country) = ?', [Str::lower($country)])->first() : $named()->first();
    }

    private function createBrand(MembershipRequest $request, ?string $password = null): User
    {
        $user = $this->newUser($request->email, 'brand', User::generateUsernameFrom($request->business_name ?: $request->name), $request->name, $password);

        // Locations and a profile picture finish the setup (not collected in the request).
        BrandProfile::forceCreate([
            'user_id' => $user->id,
            'business_name' => $request->business_name,
            'contact_name' => $request->name,
            'contact_phone' => $request->details['phone'] ?? null,
            'approved_at' => now(),
        ]);

        return $user;
    }
}
