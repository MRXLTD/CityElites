<?php

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * From the iPhone app to a page of the website, already signed in (user decision
 * 2026-12-30: prices, choosing and paying are on the website only). The address
 * works once, for WEB_MINUTES, is never emailed, and signs in as a login link does.
 */
class WebLinks extends LoginCodes
{
    protected const PURPOSE = 'web';

    public const WEB_MINUTES = 2;

    /** `$path` is ours, never the caller's. `$drawer`: it stands in a drawer over the app, without the website's menu; with `$scheme` (builds before 0.24.0, in Safari) it shows a way back. */
    public function to(User $user, string $path, ?string $scheme = null, bool $drawer = false): string
    {
        $token = Str::random(48);
        $this->issue($user, $token);
        $this->rows()->where('user_id', $user->id)->whereNull('used_at')->update(['expires_at' => now()->addMinutes(self::WEB_MINUTES)]);
        $app = $scheme && in_array($scheme, self::appSchemes(), true) ? $scheme : null;

        return url('/login/link/'.$token).'?'.http_build_query(array_filter(['to' => $path, 'app' => $app, 'drawer' => $drawer ? 1 : null]));
    }
}
