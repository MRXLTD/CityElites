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
 * Joining, for creators and brands alike: the form, then a 6-digit code
 * emailed to that address opens the account (nothing is stored before that).
 * A creator's account waits "under review" until our team has answered (user
 * decision 2026-12-30); a brand sets itself up first. An address that already
 * has an account gets an ordinary login code instead, and the same code box
 * signs it in, so nobody learns who is a member.
 */
class Signup
{
    public const MINUTES = 30;

    public const MAX_ATTEMPTS = 5;

    public function __construct(private LoginCodes $logins, private MembershipService $membership) {}

    /**
     * @param  'creator'|'brand'  $type
     * @param  array<string, mixed>  $data  the validated form; a brand's `from` is the code of the brand whose link they came with
     */
    public function start(string $type, array $data, ?string $ip = null): void
    {
        $email = Str::lower(trim((string) $data['email']));
        if (User::findByEmail($email)) {
            $this->logins->send($email);

            return;
        }
        // One code per address every 30 seconds.
        if (! Cache::add('join-sent:'.sha1($email), true, LoginCodes::RESEND_SECONDS)) {
            return;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->key($email), ['type' => $type, 'data' => $data, 'ip' => $ip, 'code' => $this->hash($code), 'attempts' => 0], now()->addMinutes(self::MINUTES));

        Mail::to($email)->send(new JoinCodeMail($email, $code, $type));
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
        $data = $pending['data'];
        try {
            return $pending['type'] === 'brand'
                ? $this->membership->registerBrand($email, trim($data['name']), trim($data['business_name']), Referrals::brandOf($data['from'] ?? null), (int) $data['city_id'])
                : $this->membership->submit(['email' => $email] + $data, $pending['ip']);
        } catch (MembershipException) {
            return null;
        }
    }

    private function key(string $email): string
    {
        return 'join:'.sha1($email);
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
