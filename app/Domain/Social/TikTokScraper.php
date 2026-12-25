<?php

namespace App\Domain\Social;

/** tiktok.com/@handle: the __UNIVERSAL_DATA_FOR_REHYDRATION__ JSON, user-detail. */
class TikTokScraper implements FollowerFetcher
{
    private const MISSING = [10202, 10221, 10222]; // not found, banned, private/hidden

    public function __construct(private PageClient $client) {}

    public function read(string $handle): Reading
    {
        $r = $this->client->get('tiktok', 'https://www.tiktok.com/@'.rawurlencode($handle));
        if (! $r->successful()) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'TikTok answered '.$r->status());
        }
        if (! preg_match('#<script id="__UNIVERSAL_DATA_FOR_REHYDRATION__"[^>]*>(.*?)</script>#s', $r->body(), $m)) {
            // No app data = captcha / verify page.
            throw new FetchFailed(FetchFailed::BLOCKED, 'TikTok served no profile data');
        }
        $detail = json_decode($m[1], true)['__DEFAULT_SCOPE__']['webapp.user-detail'] ?? null;
        if (! is_array($detail)) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Unrecognised TikTok page');
        }
        if (in_array((int) ($detail['statusCode'] ?? 0), self::MISSING, true)) {
            throw new FetchFailed(FetchFailed::NOT_FOUND, 'No such account');
        }
        $info = $detail['userInfo'] ?? [];
        if (strtolower((string) ($info['user']['uniqueId'] ?? '')) !== $handle) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'TikTok returned another account');
        }
        $count = $info['statsV2']['followerCount'] ?? $info['stats']['followerCount'] ?? null;
        if (! is_numeric($count)) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'No follower count on the page');
        }

        return new Reading((int) $count, isset($info['user']['signature']) ? (string) $info['user']['signature'] : null);
    }
}
