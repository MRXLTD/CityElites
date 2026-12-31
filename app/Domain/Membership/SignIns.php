<?php

namespace App\Domain\Membership;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/** Where a member is signed in: their browsers (sessions) and phones (app tokens), the latest first. */
final class SignIns
{
    /** @return list<array{id: string, kind: string, name: string, ip: string|null, last_active_at: string|null, current: bool}> */
    public static function of(User $user, ?Request $request = null): array
    {
        $here = $request && $request->hasSession() ? $request->session()->getId() : null;
        $token = $request?->user()?->currentAccessToken();
        $tokenId = $token instanceof PersonalAccessToken ? (int) $token->getKey() : null;

        $web = config('session.driver') === 'database'
            ? DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())->get()
            : collect();

        return $web->map(fn ($s) => [
            // Never the session's own id: that is the key to it.
            'id' => 'web-'.hash('sha256', (string) $s->id),
            'kind' => 'web',
            'name' => self::browser((string) $s->user_agent),
            'ip' => $s->ip_address === null ? null : (string) $s->ip_address,
            'last_active_at' => Carbon::createFromTimestamp((int) $s->last_activity)->toIso8601String(),
            'current' => $tokenId === null && $s->id === $here,
        ])->concat($user->tokens()->get()->map(fn (PersonalAccessToken $t) => [
            'id' => 'app-'.$t->getKey(),
            'kind' => 'app',
            'name' => (string) ($t->name ?: 'iPhone'),
            'ip' => null,
            'last_active_at' => ($t->last_used_at ?? $t->created_at)?->toIso8601String(),
            'current' => (int) $t->getKey() === $tokenId,
        ]))->sortBy([['current', 'desc'], ['last_active_at', 'desc']])->values()->all();
    }

    /** Ends one of them. */
    public static function end(User $user, string $id): bool
    {
        if (str_starts_with($id, 'app-')) {
            return (bool) $user->tokens()->whereKey((int) substr($id, 4))->delete();
        }
        $table = fn () => DB::table(config('session.table', 'sessions'))->where('user_id', $user->id);
        $session = $table()->pluck('id')->first(fn ($s) => 'web-'.hash('sha256', (string) $s) === $id);

        return $session !== null && (bool) $table()->where('id', $session)->delete();
    }

    /** "Safari on iPhone", from what the browser says about itself. */
    public static function browser(string $agent): string
    {
        $device = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };
        $browser = match (true) {
            str_contains($agent, 'Edg') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox') || str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Chrome') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari') => 'Safari',
            default => w('A browser'),
        };

        return $device ? w('{browser} on {device}', ['browser' => $browser, 'device' => $device]) : $browser;
    }
}
