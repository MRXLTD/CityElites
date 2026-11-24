<?php

namespace App\Domain\Membership;

use App\Mail\MembershipDecision;
use App\Mail\MembershipInvite;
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
 * Joining the club is by request. A person (or brand) asks, a human reviews,
 * approval sends a one-time link, and choosing a password at that link
 * proves the email address and creates the account.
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

        $creator = $data['type'] === 'creator';
        $details = $creator
            ? [
                'city' => $data['city'],
                'why' => $data['why'],
                'socials' => collect($data['socials'])->map(fn ($s) => [
                    'platform' => $s['platform'],
                    'username' => ltrim(Str::lower(trim($s['username'])), '@'),
                ])->values()->all(),
                'niche_ids' => array_map('intval', $data['niche_ids']),
            ]
            : [
                'city' => $data['city'],
                'why' => $data['why'],
                'phone' => $data['phone'] ?? null,
                'website' => $data['website'] ?? null,
                'registration_number' => $data['registration_number'] ?? null,
                'address' => $data['address'] ?? null,
            ];

        $request = MembershipRequest::query()->create([
            'type' => $data['type'],
            'email' => $email,
            'name' => trim($data['name']),
            'handle' => $creator ? Str::lower($data['handle']) : null,
            'business_name' => $creator ? null : trim($data['business_name']),
            'details' => $details,
            'proof_path' => $proof ? $proof->store('membership-proofs', 'local') : null,
            'ip' => $ip,
        ]);

        // Reviewers see real follower counts, not only handles.
        if ($creator) {
            \Illuminate\Support\defer(fn () => app(\App\Domain\Social\FollowerSync::class)->lookupHandles($details['socials']));
        }

        return $request;
    }

    public function approve(MembershipRequest $request, User $admin, ?string $note = null): void
    {
        $this->review($request, $admin, 'approved', null, $note);
        $this->sendInvite($request);
    }

    /** A fresh link for an approved request that has not been used (the old one stops working). */
    public function resend(MembershipRequest $request): void
    {
        if ($request->status !== 'approved' || $request->accepted_at) {
            throw MembershipException::notReviewable();
        }
        $this->sendInvite($request);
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
    }

    /** Removes a request and its private screenshot (spam, or the applicant asked). An account it created stays. */
    public function delete(MembershipRequest $request): void
    {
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

    private function sendInvite(MembershipRequest $request): void
    {
        $token = Str::random(40);
        $request->forceFill([
            'invite_token_hash' => hash('sha256', $token),
            'invite_expires_at' => now()->addDays((int) config('membership.invite_days')),
            'invited_at' => now(),
        ])->save();

        Mail::to($request->email)->send(new MembershipInvite($request, url('/welcome/'.$token)));
    }

    private function newUser(MembershipRequest $request, string $username, string $name, string $password): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'username' => $username,
            'username_selected_at' => now(),
            'email' => $request->email,
            'email_verified_at' => now(),
            'password' => $password,
            'account_type' => $request->isCreator() ? 'influencer' : 'brand',
            // 2 = reviewed by an admin (see CLAUDE.md). The link proved the address.
            'account_status' => 2,
        ])->save();

        return $user;
    }

    private function createCreator(MembershipRequest $request, string $password): User
    {
        $username = $request->handle;
        while (User::query()->where('username', $username)->exists() || in_array($username, User::reservedUsernames(), true)) {
            $username = Str::limit($request->handle, 26, '').'-'.random_int(100, 999);
        }

        $user = $this->newUser($request, $username, $request->name, $password);
        $details = $request->details;

        $profile = InfluencerProfile::forceCreate(['user_id' => $user->id, 'profile_completed_at' => now()]);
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

    private function createBrand(MembershipRequest $request, string $password): User
    {
        $user = $this->newUser($request, User::generateUsernameFrom($request->business_name ?: $request->name), $request->name, $password);

        // Locations and a profile picture finish the setup (not collected in the request).
        BrandProfile::forceCreate([
            'user_id' => $user->id,
            'business_name' => $request->business_name,
            'contact_name' => $request->name,
            'contact_phone' => $request->details['phone'] ?? null,
        ]);

        return $user;
    }
}
