<?php

namespace App\Domain\Membership;

use App\Domain\Billing\Referrals;
use App\Domain\Identity\LoginCodes;
use App\Mail\JoinCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Brands register on the site and start at once (user decision 2026-12-18):
 * business name, their name and email, then a 6-digit code emailed to that
 * address opens the account (nothing is stored before that). An address that
 * already has an account gets an ordinary login code instead, and the same
 * code box signs it in, so nobody learns who is a member.
 */
class BrandSignup
{
    public const MINUTES = 30;

    public const MAX_ATTEMPTS = 5;

    public function __construct(private LoginCodes $logins, private MembershipService $membership) {}

    /** @param  array{email: string, name: string, business_name: string, from?: string|null}  $data `from` is the code of the brand whose link they came with */
    public function start(array $data): void
    {
        $email = Str::lower(trim($data['email']));
        if (User::findByEmail($email)) {
            $this->logins->send($email);

            return;
        }
        // One code per address every 30 seconds.
        if (! Cache::add('brand-join-sent:'.sha1($email), true, LoginCodes::RESEND_SECONDS)) {
            return;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->key($email), [
            'name' => trim($data['name']),
            'business_name' => trim($data['business_name']),
            'from' => $data['from'] ?? null,
            'code' => $this->hash($code),
            'attempts' => 0,
        ], now()->addMinutes(self::MINUTES));

        Mail::to($email)->send(new JoinCodeMail($email, $code));
    }

    /** The new (or existing) account, if the code is right; null otherwise. */
    public function verify(string $email, string $code): ?User
    {
        $email = Str::lower(trim($email));
        $pending = Cache::get($this->key($email));

        if (! $pending) {
            return $this->logins->verifyCode($email, $code);
        }
        if ($pending['attempts'] >= self::MAX_ATTEMPTS) {
            return null;
        }
        if (! hash_equals($pending['code'], $this->hash(preg_replace('/\D/', '', $code)))) {
            $pending['attempts']++;
            Cache::put($this->key($email), $pending, now()->addMinutes(self::MINUTES));

            return null;
        }

        Cache::forget($this->key($email));
        try {
            return $this->membership->registerBrand($email, $pending['name'], $pending['business_name'], Referrals::brandOf($pending['from'] ?? null));
        } catch (MembershipException) {
            return null;
        }
    }

    private function key(string $email): string
    {
        return 'brand-join:'.sha1($email);
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
