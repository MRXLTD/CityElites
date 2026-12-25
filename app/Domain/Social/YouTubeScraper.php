<?php

namespace App\Domain\Social;

/**
 * youtube.com/@handle/about: "subscriberCountText":"46.8M subscribers".
 * YouTube itself only shows 3 significant figures, so that is our precision.
 */
class YouTubeScraper implements FollowerFetcher
{
    public function __construct(private PageClient $client) {}

    public function read(string $handle): Reading
    {
        // SOCS=CAI is the cookie YouTube sets for "Reject all": without it an
        // EU server (this one is in Germany) only gets the consent page.
        $r = $this->client->get('youtube', 'https://www.youtube.com/@'.rawurlencode($handle).'/about', ['Cookie' => 'SOCS=CAI']);
        if (str_contains((string) $r->effectiveUri(), 'consent.youtube.com')) {
            throw new FetchFailed(FetchFailed::BLOCKED, 'YouTube showed its consent page');
        }
        if ($r->status() === 404) {
            throw new FetchFailed(FetchFailed::NOT_FOUND, 'No such channel');
        }
        if (! $r->successful()) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'YouTube answered '.$r->status());
        }
        $html = $r->body();

        // An unknown handle redirects to the home page: only trust this channel's own page.
        if (! preg_match('#"canonicalChannelUrl":"[^"]*/@([^"/]+)"#', $html, $c)) {
            throw new FetchFailed(str_contains($html, 'ytInitialData') ? FetchFailed::NOT_FOUND : FetchFailed::UNAVAILABLE, 'No channel on the page');
        }
        if (strtolower(rawurldecode($c[1])) !== $handle) {
            throw new FetchFailed(FetchFailed::NOT_FOUND, 'No such channel');
        }
        $count = preg_match('#"subscriberCountText":(?:\{"simpleText":)?"([\d.,\s\x{a0}]+[KMB]?)\s+subscribers?"#u', $html, $m) ? Count::parse($m[1]) : null;
        $bio = preg_match('#"aboutChannelViewModel":\{"description":("(?:[^"\\\\]|\\\\.)*")#', $html, $m)
            || preg_match('#"channelMetadataRenderer":\{"title":"(?:[^"\\\\]|\\\\.)*","description":("(?:[^"\\\\]|\\\\.)*")#', $html, $m)
                ? json_decode($m[1]) : null;

        return new Reading($count, is_string($bio) ? $bio : null);
    }
}
