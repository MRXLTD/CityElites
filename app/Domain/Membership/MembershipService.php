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
 * Who gets into the club. Creators and brands ask the same way (user decisions
 * 2026-12-30 and 31), with the least we need to check them; once they have
 * confirmed their email (Signup) their account is there and waits "under
 * review". A human reviews; approval opens the app, with a welcome and the
 * first setup, and emails them: a creator with their card number, which
 * activates the account once (AuthController::activate).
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
     * Asking again, from the date the declined page named, with the same form
     * looked over (user decisions 2026-12-30 and 31).
     *
     * @param  array<string, mixed>|null  $data  the form; null: all as the last time (a brand, from an iPhone build before 0.24.0)
     */
    public function askAgain(User $user, ?array $data = null): void
    {
        $request = $user->membershipRequest();
        if (! self::mayAskAgain($request)) {
            throw MembershipException::tooSoon();
        }
        $next = DB::transaction(function () use ($user, $request, $data) {
            $request->forceFill(['ask_again_at' => null, 'welcomed_again_at' => null])->save();
            if ($user->account_type === 'brand') {
                $brand = $user->brandProfile;
                if ($data !== null) {
                    $this->fillBrand($brand, $data);
                }

                return $this->brandRequest($user, $data === null ? (array) $request->details : ['phone' => $brand->contact_phone] + self::details($data), $request->ip);
            }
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
        $city = Location::query()->find((int) ($data['city_id'] ?? 0));

        return [
            'city' => $city ? trim($city->name.', '.$city->country, ', ') : '',
            'city_id' => $city?->id,
            'born_on' => $data['born_on'] ?? null,
            'socials' => collect($data['socials'] ?? [])->map(fn ($s) => [
                'platform' => $s['platform'],
                'username' => ltrim(Str::lower(trim($s['username'])), '@'),
            ])->values()->all(),
            'languages' => array_values($data['languages'] ?? []),
            'niche_ids' => array_map('intval', $data['niche_ids'] ?? []),
        ];
    }

    /** Reviewers see real follower counts, not only handles. */
    private function tellReviewers(MembershipRequest $request): void
    {
        \Illuminate\Support\defer(fn () => app(\App\Domain\Social\FollowerSync::class)->lookupHandles($request->details['socials'] ?? []));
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

    /** A brand that has set itself up and was never looked at (a second one of the same person, or one from before 2026-12-31): under review from here on. */
    public function askForBrand(User $user): void
    {
        $brand = $user->brandProfile;
        if (MembershipRequest::query()->where('user_id', $user->id)->whereIn('status', ['pending', 'waitlisted'])->exists()) {
            return;
        }
        $places = $brand->locations()->get();
        $this->tellReviewers($this->brandRequest($user, ['city' => $places->pluck('city')->filter()->unique()->implode(', '), 'phone' => $brand->contact_phone, 'address' => $places->first()?->formatted_address, 'socials' => $brand->socials ?? []]));
    }

    /** What our team decides about; until then the account is under review. @param array<string, mixed> $details */
    private function brandRequest(User $user, array $details, ?string $ip = null): MembershipRequest
    {
        $brand = $user->brandProfile;
        $brand->forceFill(['declined_at' => null, 'decline_reason' => null])->save();
        $user->forceFill(['account_status' => 1])->save();

        return MembershipRequest::query()->create([
            'type' => 'brand',
            'email' => Str::lower((string) $user->mailbox()?->email),
            'name' => $brand->contact_name ?: $user->name,
            'handle' => $user->username,
            'business_name' => $brand->business_name,
            'details' => $details,
            'ip' => $ip,
            'user_id' => $user->id,
        ]);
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
        $user->forceFill(['account_status' => 2, 'greet_at' => now()])->save();
        $request->forceFill(['accepted_at' => now()])->save();
        // Whoever has yet to set themselves up can't publish: the welcome says what comes next.
        if ($user->setup_completed_at !== null) {
            AppNotification::send($user, 'brand_approved', w('Your brand is approved'), w('You can publish invitations and invite creators now.'), '/invitations/new');
        }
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
     * A brand's request, with the account that waits for our answer (user decision 2026-12-31).
     *
     * @param  array<string, mixed>  $data  the validated form (JoinRequest::brand())
     */
    public function submitBrand(array $data, ?string $ip = null, ?BrandProfile $referredBy = null): User
    {
        $email = Str::lower(trim($data['email']));
        $request = DB::transaction(function () use ($data, $email, $ip, $referredBy) {
            if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                throw MembershipException::emailTaken();
            }
            $user = $this->newUser($email, 'brand', User::generateUsernameFrom(trim($data['business_name'])), trim($data['name']), 1);
            $this->fillBrand(BrandProfile::forceCreate(['user_id' => $user->id, 'business_name' => trim($data['business_name']), 'referred_by_id' => $referredBy?->id]), $data);

            return $this->brandRequest($user->fresh(), self::details($data), $ip);
        });
        $this->tellReviewers($request);

        return $request->user;
    }

    /** What they said in the form is what their profile begins with. @param array<string, mixed> $data */
    private function fillBrand(BrandProfile $brand, array $data): void
    {
        $brand->forceFill(['business_name' => trim($data['business_name']), 'contact_name' => trim($data['name']), 'city_id' => isset($data['city_id']) ? (int) $data['city_id'] : $brand->city_id])->save();
        $brand->syncSocials(self::details($data)['socials'] ?: ($brand->socials ?? []));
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
        while (! User::usernameIsFree($username) || in_array($username, User::reservedUsernames(), true)) {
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
