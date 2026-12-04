<?php

namespace App\Domain\Social;

/** Which platforms the crawler covers right now. */
class FollowerSources
{
    public const ALL = ['youtube', 'tiktok', 'facebook', 'instagram', 'x'];

    public function __construct(private PageClient $client) {}

    public function for(string $platform): ?FollowerFetcher
    {
        if (! config('socials.enabled')) {
            return null;
        }
        if (config('socials.fake')) {
            return in_array($platform, self::ALL, true) ? new FakeFetcher : null;
        }

        return match ($platform) {
            'youtube' => new YouTubeScraper($this->client),
            'tiktok' => new TikTokScraper($this->client),
            'facebook' => new FacebookScraper($this->client),
            // Both block this server's IP: Bright Data, else the residential proxy.
            'instagram' => BrightDataFetcher::handles('instagram') ? new BrightDataFetcher('instagram')
                : (PageClient::usesProxy('instagram') ? new InstagramScraper($this->client) : null),
            'x' => BrightDataFetcher::handles('x') ? new BrightDataFetcher('x')
                : (PageClient::usesProxy('x') ? new XScraper : null),
            default => null,
        };
    }

    public function supports(string $platform): bool
    {
        return $this->for($platform) !== null;
    }

    /** @return list<string> */
    public function platforms(): array
    {
        return array_values(array_filter(self::ALL, fn ($p) => $this->supports($p)));
    }

    /** Where a platform's counts come from right now, in words (admin). */
    public function sourceName(string $platform): ?string
    {
        return match (true) {
            ! $this->supports($platform) => null,
            (bool) config('socials.fake') => 'Sandbox',
            BrightDataFetcher::handles($platform) => 'Bright Data',
            PageClient::usesProxy($platform) => 'Proxy',
            default => 'Direct',
        };
    }

    /** Hours a count is reused before the nightly run fetches it again. */
    public static function freshHours(string $platform): int
    {
        return BrightDataFetcher::handles($platform)
            ? (int) config('socials.brightdata.fresh_hours')
            : (int) config('socials.fresh_hours');
    }

    public function dailyLimit(string $platform): int
    {
        return (int) config('socials.daily_limits.'.$platform, 0);
    }
}
