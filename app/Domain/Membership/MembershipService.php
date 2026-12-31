<?php

namespace App\Domain\Membership;

use App\Domain\Words\Words;
use App\Domain\Collaboration\Removal;
use App\Domain\Identity\Languages;
use App\Domain\Notices\AdminAlerts;
use App\Mail\MembershipDecision;
use App\Mail\MembershipWelcome;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Who gets into the club. Creators ask with the least we need to check them
 * (name, city, handles, languages, niches); once they have confirmed their
 * email (Signup) their account is there and waits "under review" (user
 * decision 2026-12-30). A human reviews; approval opens the app and emails a
 * welcome with their card number, which activates the account once
 * (AuthController::activate). Brands set themselves up first (askForBrand).
 */
class MembershipService
{
    /**
     * A creator's request, with the account that waits for our answer.
     *
     * @param  array<string, mixed>  $data  the validated form (JoinRequest)
     */
    public function submit(array $data, ?string $ip = null): User
    {
        $email = Str::lower(trim($data['email']));
        [$user, $request] = DB::transaction(function () use ($data, $email, $ip) {
            if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                throw MembershipException::emailTaken();
            }
            // Somebody who asked before accounts came with the request keeps their place in the queue.
            $request = MembershipRequest::query()->whereRaw('lower(email) = ?', [$email])->where('type', 'creator')->whereNull('user_id')->whereIn('status', ['pending', 'waitlisted'])->oldest('id')->first()
                ?? new MembershipRequest(['type' => 'creator', 'email' => $email]);
            $request->forceFill(['name' => trim($data['name']), 'details' => self::details($data), 'ip' => $ip]);
            // The username they will start with: their first handle; they may choose another in the first setup.
            $request->handle = self::usernameFrom($request->details['socials'][0]['username'] ?? '', $request->name);
            $user = $this->createCreator($request, 1);
            $request->user_id = $user->id;
            $request->save();

            return [$user, $request];
        });
        $this->tellReviewers($request);

        return $user;
    }

    /** Whether a member we could not take may ask again now. */
    public static function mayAskAgain(?MembershipRequest $request): bool
    {
        return $request?->status === 'declined' && ($request->ask_again_at === null || $request->ask_again_at->isPast());
    }

    /**
     * Asking again, from the date the declined page named. A creator looks over
     * the same form; a brand goes through its first setup again, whose last
     * step asks us (user decision 2026-12-30).
     *
     * @param  array<string, mixed>|null  $data  a creator's form
     */
    public function askAgain(User $user, ?array $data = null): void
    {
        $request = $user->membershipRequest();
        if (! self::mayAskAgain($request)) {
            throw MembershipException::tooSoon();
        }
        if ($user->account_type === 'brand') {
            $request->forceFill(['ask_again_at' => null, 'welcomed_again_at' => null])->save();
            $user->brandProfile->forceFill(['declined_at' => null, 'decline_reason' => null])->save();
            foreach (array_diff(Setup::BRAND, ['password']) as $step) {
                Setup::reopen($user, $step);
            }

            return;
        }
        $next = DB::transaction(function () use ($user, $request, $data) {
            $request->forceFill(['ask_again_at' => null, 'welcomed_again_at' => null])->save();
            $next = MembershipRequest::query()->create([
                'type' => 'creator', 'email' => Str::lower((string) $user->email), 'name' => trim($data['name']), 'handle' => $user->username,
                'details' => self::details($data), 'ip' => $request->ip, 'user_id' => $user->id,
            ]);
            $user->forceFill(['name' => $next->name])->save();
            $this->fillCreator($user->influencerProfile, $next->details);

            return $next;
        });
        $this->tellReviewers($next);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function details(array $data): array
    {
        $city = Location::query()->find((int) $data['city_id']);

        return [
            'city' => $city ? trim($city->name.', '.$city->country, ', ') : '',
            'city_id' => $city?->id,
            'born_on' => $data['born_on'] ?? null,
            'socials' => collect($data['socials'])->map(fn ($s) => [
                'platform' => $s['platform'],
                'username' => ltrim(Str::lower(trim($s['username'])), '@'),
            ])->values()->all(),
            'languages' => array_values($data['languages'] ?? []),
            'niche_ids' => array_map('intval', $data['niche_ids']),
        ];
    }

    /** Reviewers see real follower counts, not only handles. */
    private function tellReviewers(MembershipRequest $request): void
    {
        \Illuminate\Support\defer(fn () => app(\App\Domain\Social\FollowerSync::class)->lookupHandles($request->details['socials']));
        AdminAlerts::application($request);
    }

    /** Approves: the app opens, and the welcome email carries a creator's card number. */
    public function approve(MembershipRequest $request, User $admin, ?string $note = null): User
    {
        $this->review($request, $admin, 'approved', null, $note);

        return match (true) {
            $request->user === null => $this->welcome($request),
            $request->isCreator() => $this->admitCreator($request),
            default => $this->admit($request),
        };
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

    /** The account that waited is a member's now. */
    private function admitCreator(MembershipRequest $request): User
    {
        $user = $request->user;
        $user->forceFill(['account_status' => 2, 'greet_at' => now()])->save();
        $user->cardNumber();
        $request->forceFill(['accepted_at' => now()])->save();

        return $this->welcome($request);
    }

    private function admit(MembershipRequest $request): User
    {
        $user = $request->user;
        $user->brandProfile->forceFill(['approved_at' => now(), 'declined_at' => null, 'decline_reason' => null])->save();
        $user->forceFill(['greet_at' => now()])->save();
        $request->forceFill(['accepted_at' => now()])->save();
        AppNotification::send($user, 'brand_approved', w('Your brand is approved'), w('You can publish invitations and invite creators now.'), '/invitations/new');
        Mail::to($user->mailbox()?->email)->locale(Words::ofEmail((string) $user->mailbox()?->email))->send(new MembershipWelcome($user));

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
        Mail::to($request->email)->locale(Words::ofEmail((string) $request->email))->send(new MembershipDecision($request));
    }

    /** @param string $reason  a key from config('membership.decline_reasons') or free text */
    public function decline(MembershipRequest $request, User $admin, string $reason, ?string $note = null): void
    {
        $this->review($request, $admin, 'declined', config("membership.decline_reasons.$reason", $reason), $note);
        $request->forceFill(['ask_again_at' => now()->addMonthsNoOverflow(config('membership.ask_again_months')), 'welcomed_again_at' => null])->save();
        // A brand that is here already gets the page that says so (`/me` → declined).
        $request->user?->brandProfile?->forceFill(['declined_at' => now(), 'decline_reason' => $request->decision_reason])->save();
        Mail::to($request->email)->locale(Words::ofEmail((string) $request->email))->send(new MembershipDecision($request));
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
            'invited_at' => null,
            'ask_again_at' => null,
            'welcomed_again_at' => null,
        ])->save();
        $request->user?->brandProfile?->forceFill(['declined_at' => null, 'decline_reason' => null])->save();
    }

    /** Removes a request (spam, or the applicant asked), with the account that waited for it. A member's account stays. */
    public function delete(MembershipRequest $request): void
    {
        // Without its request a brand would wait for ever.
        if ($request->user?->brandProfile?->isApproved() === false && in_array($request->status, ['pending', 'waitlisted'], true)) {
            throw MembershipException::undecidedBrand();
        }
        if ($request->proof_path) {
            Storage::disk('local')->delete($request->proof_path);
        }
        $user = $request->user;
        if ($user && ! $user->isApproved()) {
            app(Removal::class)->user($user);

            return;
        }
        $request->delete();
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
            $user = $request->isCreator() ? $this->createCreator($request, 2) : $this->createBrand($request);
            $user->cardNumber();
            $request->forceFill([
                'accepted_at' => now(),
                'user_id' => $user->id,
                'invited_at' => now(),
            ])->save();

            return $user;
        });

        if ($request->isCreator()) {
            \App\Domain\Social\FollowerSync::afterResponse($user->influencerProfile?->id);
        }
        // The card number activates for 30 days from the latest welcome email.
        $request->forceFill(['invited_at' => now()])->save();
        Mail::to($user->email)->locale(Words::ofEmail((string) $user->email))->send(new MembershipWelcome($user));

        return $user;
    }

    /**
     * A brand that registered (Signup proved the email): it
     * sets itself up in the app, then our team looks at it (askForBrand).
     */
    public function registerBrand(string $email, string $name, string $businessName, ?BrandProfile $referredBy = null, ?int $cityId = null): User
    {
        return DB::transaction(function () use ($email, $name, $businessName, $referredBy, $cityId) {
            if (User::query()->whereRaw('lower(email) = ?', [Str::lower($email)])->exists()) {
                throw MembershipException::emailTaken();
            }
            $user = $this->newUser(Str::lower($email), 'brand', User::generateUsernameFrom($businessName), $name);
            BrandProfile::forceCreate(['user_id' => $user->id, 'business_name' => $businessName, 'contact_name' => $name, 'referred_by_id' => $referredBy?->id, 'city_id' => $cityId]);

            return $user;
        });
    }

    /** No password: members log in with an emailed code (they may set one with Forgot password). */
    private function newUser(string $email, string $type, string $username, string $name, int $status = 2): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'username' => $username,
            'username_selected_at' => now(),
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Str::random(48),
            'account_type' => $type,
            // 1 = under review, 2 = a member. The emailed code or card proves the address.
            'account_status' => $status,
        ])->save();

        return $user;
    }

    /** A username from a handle ("Mia.Travels" → "mia-travels"), else from the name; never taken or reserved. */
    public static function usernameFrom(string $handle, string $name): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', Str::lower(Str::ascii($handle))), '-');

        return User::generateUsernameFrom(strlen($slug) >= 3 ? Str::limit($slug, 26, '') : $name);
    }

    private function createCreator(MembershipRequest $request, int $status): User
    {
        $username = $request->handle ?: self::usernameFrom('', $request->name);
        while (User::query()->where('username', $username)->exists() || in_array($username, User::reservedUsernames(), true)) {
            $username = Str::limit($username, 26, '').'-'.random_int(100, 999);
        }

        $user = $this->newUser($request->email, 'influencer', $username, $request->name, $status);
        $user->forceFill(['greet_at' => $status >= 2 ? now() : null])->save();

        // Brands find them once they have finished the first setup (Setup), where all of this is theirs to confirm.
        $this->fillCreator(InfluencerProfile::forceCreate(['user_id' => $user->id]), $request->details);

        return $user;
    }

    /** What they said in the form is what their profile begins with. @param array<string, mixed> $details */
    private function fillCreator(InfluencerProfile $profile, array $details): void
    {
        $known = array_values(array_intersect((array) ($details['languages'] ?? []), array_keys(Languages::NAMES)));
        $profile->forceFill(['born_on' => $details['born_on'] ?? null, 'languages' => $known ?: $profile->languages])->save();
        $city = Location::query()->find((int) ($details['city_id'] ?? 0)) ?? self::findCity((string) ($details['city'] ?? ''));
        if ($city) {
            $profile->locations()->delete();
            $profile->locations()->create(['location_id' => $city->id, 'sort_order' => 1]);
        }
        // Handles only: counts are crawled (older requests' typed followers are ignored).
        $profile->syncSocials(collect($details['socials'])->unique('platform')->values()->all());
        $profile->niches()->delete();
        foreach (array_unique($details['niche_ids']) as $nicheId) {
            $profile->niches()->create(['content_niche_id' => $nicheId]);
        }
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

    private function createBrand(MembershipRequest $request): User
    {
        $user = $this->newUser($request->email, 'brand', User::generateUsernameFrom($request->business_name ?: $request->name), $request->name);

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
