<?php

namespace App\Domain\Social;

use App\Models\InfluencerProfile;
use App\Models\InfluencerSocial;
use App\Support\PublicCode;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Shows that an account is really the member's (user decision 2026-12-25):
 * they put their own short code in its bio, we read the public page, and the
 * code can go again. A new handle has to be shown anew. One account is needed
 * to finish the setup, the others can follow later.
 */
class AccountProof
{
    public const TRIES_PER_HOUR = 12;

    /** Statuses the app words; `proven` is `proven_at`. */
    public const CHECKING = 'checking';

    public const MISSING = 'missing';

    public const NOT_FOUND = 'not_found';

    public const UNAVAILABLE = 'unavailable';

    public function __construct(private readonly FollowerSync $sync) {}

    /** A member's own code, the same for all their accounts and never stored: seven letters, no I or O. */
    public static function code(int $profileId): string
    {
        $bytes = hash_hmac('sha256', 'proof:'.$profileId, (string) config('app.key'), true);
        $code = '';
        for ($i = 0; $i < 7; $i++) {
            $code .= PublicCode::ALPHABET[ord($bytes[$i]) % strlen(PublicCode::ALPHABET)];
        }

        return $code;
    }

    /** Starts a check; the answer comes after the response, and the app asks for it (GET /account). */
    public function start(InfluencerSocial $account): void
    {
        if ($account->proven_at || $this->isChecking($account)) {
            return;
        }
        $account->forceFill(['proof_status' => self::CHECKING, 'proof_checked_at' => now()])->save();
        \Illuminate\Support\defer(fn () => $this->check($account->id));
    }

    public function check(int $accountId): void
    {
        $account = InfluencerSocial::query()->find($accountId);
        if (! $account) {
            return;
        }
        $handle = Handle::normalize($account->platform, $account->username);
        try {
            $status = $handle === null ? self::NOT_FOUND : $this->look($account, $handle);
        } catch (FetchFailed $e) {
            $status = $e->kind === FetchFailed::NOT_FOUND ? self::NOT_FOUND : self::UNAVAILABLE;
            if ($status === self::UNAVAILABLE) {
                Log::warning('socials: proof check failed', ['platform' => $account->platform, 'kind' => $e->kind, 'why' => $e->getMessage()]);
            }
        } catch (\Throwable $e) {
            report($e);
            $status = self::UNAVAILABLE;
        }

        // Only if it still is the account that was looked at.
        InfluencerSocial::query()->whereKey($account->id)->where('username', $account->username)
            ->update(['proof_status' => $status, 'proof_checked_at' => now(), 'proven_at' => $status === null ? now() : null]);
    }

    /** By hand, where the platform cannot be read (Admin → Members). */
    public static function set(InfluencerSocial $account, bool $proven): void
    {
        $account->forceFill(['proven_at' => $proven ? ($account->proven_at ?? now()) : null, 'proof_status' => null])->save();
    }

    public static function allowed(InfluencerProfile $profile): bool
    {
        return RateLimiter::attempt('socials:proof:'.$profile->id, self::TRIES_PER_HOUR, fn () => true, 3600);
    }

    /** What the app shows beside an account: null = never tried (or proven). */
    public static function status(InfluencerSocial $account): ?string
    {
        // A check that never came back.
        if ($account->proof_status === self::CHECKING && $account->proof_checked_at?->lt(now()->subMinutes(3))) {
            return self::UNAVAILABLE;
        }

        return $account->proof_status;
    }

    private function isChecking(InfluencerSocial $account): bool
    {
        return self::status($account) === self::CHECKING;
    }

    /** @return string|null null: the code is there */
    private function look(InfluencerSocial $account, string $handle): ?string
    {
        $bio = (string) $this->sync->read($account->platform, $handle)->bio;

        return str_contains(strtoupper($bio), self::code((int) $account->influencer_profile_id)) ? null : self::MISSING;
    }
}
