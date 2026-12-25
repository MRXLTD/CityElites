<?php

namespace App\Domain\Social;

use Illuminate\Support\Facades\Cache;

/**
 * facebook.com/handle (Pages): og:description "Facebook. 154,673,279 followers · …".
 * Personal profiles show no follower count logged out, so they come back not found.
 * A missing page redirects to the login screen, the same as a block would,
 * so a control page decides which of the two it was.
 */
class FacebookScraper implements FollowerFetcher
{
    public function __construct(private PageClient $client) {}

    public function read(string $handle): Reading
    {
        $r = $this->client->get('facebook', 'https://www.facebook.com/'.rawurlencode($handle), [], false);
        if (PageClient::onLoginWall($r)) {
            throw $this->controlPageLoads()
                ? new FetchFailed(FetchFailed::NOT_FOUND, 'No such page')
                : new FetchFailed(FetchFailed::BLOCKED, 'Facebook sends the crawler to its login page');
        }
        if ($r->status() === 404) {
            throw new FetchFailed(FetchFailed::NOT_FOUND, 'No such page');
        }
        if (! $r->successful()) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Facebook answered '.$r->status());
        }
        $html = $r->body();

        // "Name. 1,234 followers · 5 talking about this. What the page says about itself"
        $about = preg_match('#<meta property="og:description" content="([^"]*)"#', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5) : null;
        if ($about !== null && preg_match('#([\d.,]+[KMB]?)\s+followers#i', $about, $f) && ($n = Count::parse($f[1])) !== null) {
            return new Reading($n, $about);
        }
        if (preg_match('#"follower_count":(\d+)#', $html, $m)) {
            return new Reading((int) $m[1], $about);
        }
        if (! str_contains($html, 'og:title')) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Unrecognised Facebook page');
        }

        if ($about !== null) {
            return new Reading(null, $about);
        }

        throw new FetchFailed(FetchFailed::NOT_FOUND, 'No public follower count (missing page or personal profile)');
    }

    private function controlPageLoads(): bool
    {
        return Cache::remember('socials:facebook-control', now()->addMinutes(15), function () {
            $r = $this->client->get('facebook', 'https://www.facebook.com/facebook', [], false);

            return $r->successful() && ! PageClient::onLoginWall($r) && str_contains($r->body(), 'followers');
        });
    }
}
