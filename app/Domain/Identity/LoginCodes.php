<?php

namespace App\Domain\Identity;

use App\Domain\Words\Words;
use App\Mail\LoginCodeMail;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Passwordless login. Asking for a code emails a 6-digit code and a one-time
 * sign-in link (both valid MINUTES minutes, either one spends both). A code
 * allows MAX_ATTEMPTS wrong tries. Nothing tells the asker whether the email
 * belongs to a member: an unknown address gets no email and the same answer.
 */
class LoginCodes
{
    /** What a row in login_codes is for: a login code never resets a password, nor the other way round. */
    protected const PURPOSE = 'login';

    public const MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    /** Seconds before another code may be sent to the same member. */
    public const RESEND_SECONDS = 30;

    /** Codes per member per hour. */
    public const PER_HOUR = 10;

    /**
     * Emails a code and a link. On an iPhone the link always asks whether to go on in the
     * app or on the site, wherever it was asked for (user decision 2026-12-31). `$appScheme`
     * is the URL scheme of the app that asked, if it did; it must be listed in
     * services.ios.url_schemes, else it is the first one of those.
     */
    public function send(string $email, ?string $appScheme = null): void
    {
        $user = User::findByEmail($email);
        if (! $user || ! $user->mayLogIn() || $this->throttled($user)) {
            return;
        }

        $token = Str::random(48);
        $code = $this->issue($user, $token);

        $scheme = $appScheme && in_array($appScheme, self::appSchemes(), true) ? $appScheme : (self::appSchemes()[0] ?? null);
        $url = url('/login/link/'.$token).($scheme ? '?app='.rawurlencode($scheme) : '');

        Mail::to($user->email)->locale(Words::ofEmail((string) $user->email))->send(new LoginCodeMail($user, $code, $url));
    }

    /** A new code for the member (with the link's token), ending the last one. */
    protected function issue(User $user, string $token): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($user, $code, $token) {
            // One open code at a time: a new one replaces the last.
            $this->rows()->where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
            LoginCode::query()->create([
                'user_id' => $user->id,
                'purpose' => $this->purpose(),
                'code_hash' => $this->hash($code),
                'link_hash' => $this->hash($token),
                'expires_at' => now()->addMinutes(self::MINUTES),
            ]);
        });

        return $code;
    }

    /** The member, if the code is right and still open; counts a wrong try. */
    public function verifyCode(string $email, string $code): ?User
    {
        $user = User::findByEmail($email);
        if (! $user) {
            return null;
        }

        return DB::transaction(function () use ($user, $code) {
            $login = $this->rows()->where('user_id', $user->id)->whereNull('used_at')
                ->latest('id')->lockForUpdate()->first();
            if (! $login || ! $login->isOpen()) {
                return null;
            }
            if (! hash_equals($login->code_hash, $this->hash(preg_replace('/\D/', '', $code)))) {
                $login->increment('attempts');

                return null;
            }
            $login->forceFill(['used_at' => now()])->save();

            return $user;
        });
    }

    /** The member, if the link is unused and open. */
    public function verifyLink(string $token): ?User
    {
        return DB::transaction(function () use ($token) {
            $login = $this->rows()->where('link_hash', $this->hash($token))->lockForUpdate()->first();
            if (! $login || ! $login->isOpen()) {
                return null;
            }
            $login->forceFill(['used_at' => now()])->save();

            return $login->user;
        });
    }

    /** @return list<string> */
    public static function appSchemes(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) config('services.ios.url_schemes')))));
    }

    protected function purpose(): string
    {
        return static::PURPOSE;
    }

    /** @return Builder<LoginCode> */
    protected function rows(): Builder
    {
        return LoginCode::query()->where('purpose', $this->purpose());
    }

    protected function throttled(User $user): bool
    {
        $recent = $this->rows()->where('user_id', $user->id)->where('created_at', '>', now()->subHour());

        return (clone $recent)->where('created_at', '>', now()->subSeconds(self::RESEND_SECONDS))->exists()
            || $recent->count() >= self::PER_HOUR;
    }

    protected function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
