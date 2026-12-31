<?php

namespace App\Domain\Social;

use App\Models\BrandProfile;
use App\Models\InfluencerSocial;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * A social media profile belongs to one member (user decision 2026-12-31): one that an approved
 * member has can't be added by anybody else. Whoever had it before this rule keeps it.
 */
final class TakenHandles
{
    /**
     * @param  array<int, array{platform: string, username: string}>  $handles
     * @return array<string, string> platform => what is wrong with it
     */
    public static function problems(User $user, array $handles): array
    {
        $kept = $user->setup_completed_at !== null ? self::of($user) : [];
        $wrong = [];
        foreach ($handles as $h) {
            $handle = self::clean((string) $h['username']);
            if ($handle !== '' && ($kept[$h['platform']] ?? null) !== $handle && self::by($h['platform'], $handle, $user)) {
                $wrong[$h['platform']] = w('Another member already uses @{username} on {platform}. If it’s yours, please write to us.', ['username' => $handle, 'platform' => InfluencerSocial::PLATFORM_LABELS[$h['platform']] ?? $h['platform']]);
            }
        }

        return $wrong;
    }

    /** @param  array<int, array{platform: string, username: string}>  $handles */
    public static function refuse(User $user, array $handles): void
    {
        if ($wrong = self::problems($user, $handles)) {
            throw ValidationException::withMessages(['socials' => array_values($wrong)]);
        }
    }

    /** The approved member who has it. */
    public static function by(string $platform, string $username, ?User $except = null): ?User
    {
        return self::accounts($platform, $username, $except)->first(fn (User $u) => $u->isApproved());
    }

    /**
     * Every account that has it, the ones that wait for approval too: our team reads about them
     * while it reviews a request (user decision 2026-12-31).
     *
     * @return Collection<int, User>
     */
    public static function accounts(string $platform, string $username, ?User $except = null): Collection
    {
        $handle = self::clean($username);
        if ($handle === '') {
            return new Collection;
        }

        return User::query()->when($except, fn ($q) => $q->whereKeyNot($except->id))->where(fn ($w) => $w
            ->whereHas('influencerProfile.socials', fn ($q) => $q->where('platform', $platform)->whereRaw("lower(ltrim(username, '@')) = ?", [$handle]))
            ->orWhereIn('id', BrandProfile::query()->select('user_id')->whereRaw(
                "EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(socials::jsonb, '[]'::jsonb)) s WHERE s->>'platform' = ? AND lower(ltrim(s->>'username', '@')) = ?)", [$platform, $handle])))
            ->orderBy('id')->get();
    }

    /** @return array<string, string> platform => handle */
    private static function of(User $user): array
    {
        $has = $user->influencerProfile ? $user->influencerProfile->socials()->get(['platform', 'username'])->toArray() : ($user->brandProfile->socials ?? []);

        return array_map(self::clean(...), array_column($has, 'username', 'platform'));
    }

    private static function clean(string $username): string
    {
        return mb_strtolower(ltrim(trim($username), '@'));
    }
}
