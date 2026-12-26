<?php

namespace App\Domain\Social;

use App\Models\InfluencerSocial;
use App\Models\SocialLookup;
use Illuminate\Support\Carbon;

/** How the follower counts are doing, platform by platform (Admin → Dashboard and Health). */
final class CrawlerState
{
    /** @return list<array{platform: string, crawled: bool, source: ?string, handles: int, counted: int, failing: int, last: Carbon|null}> */
    public static function all(): array
    {
        $sync = app(FollowerSync::class);

        return collect(InfluencerSocial::PLATFORM_LABELS)->map(fn (string $label, string $platform) => [
            'platform' => $label,
            'crawled' => (bool) config('socials.enabled') && $sync->isCrawled($platform),
            'source' => app(FollowerSources::class)->sourceName($platform),
            'handles' => InfluencerSocial::query()->where('platform', $platform)->count(),
            'counted' => InfluencerSocial::query()->where('platform', $platform)->whereNotNull('verified_at')->count(),
            'failing' => SocialLookup::query()->where('platform', $platform)->whereNotIn('status', ['ok', 'not_found'])->count(),
            'last' => ($at = SocialLookup::query()->where('platform', $platform)->where('status', 'ok')->max('checked_at')) ? Carbon::parse($at) : null,
        ])->values()->all();
    }
}
