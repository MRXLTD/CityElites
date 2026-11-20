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
            // Both block this server's IP: only with the residential proxy.
            'instagram' => PageClient::usesProxy('instagram') ? new InstagramScraper($this->client) : null,
            'x' => PageClient::usesProxy('x') ? new XScraper : null,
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

    public function dailyLimit(string $platform): int
    {
        return (int) config('socials.daily_limits.'.$platform, 0);
    }
}
