<?php

namespace App\Domain\Social;

/**
 * The JSON instagram.com's own profile page loads: web_profile_info.
 * Only reachable from a residential IP (SOCIALS_PROXY_URL); from this
 * server it is a login wall. UNTESTED against a live response so far.
 */
class InstagramScraper implements FollowerFetcher
{
    public function __construct(private PageClient $client) {}

    public function read(string $handle): Reading
    {
        $r = $this->client->get('instagram', 'https://www.instagram.com/api/v1/users/web_profile_info/?username='.rawurlencode($handle), [
            'Accept' => '*/*',
            'X-IG-App-ID' => '936619743392459', // instagram.com's public web app id
            'X-Requested-With' => 'XMLHttpRequest',
            'Referer' => 'https://www.instagram.com/'.rawurlencode($handle).'/',
            'Sec-Fetch-Dest' => 'empty',
            'Sec-Fetch-Mode' => 'cors',
            'Sec-Fetch-Site' => 'same-origin',
        ]);
        $json = $r->json();
        if (! is_array($json)) {
            // HTML instead of JSON = the IP is blocked, not a missing account.
            throw new FetchFailed(FetchFailed::BLOCKED, 'Instagram served a page instead of data ('.$r->status().')');
        }
        if (array_key_exists('data', $json) && ($json['data']['user'] ?? null) === null) {
            throw new FetchFailed(FetchFailed::NOT_FOUND, 'No such account');
        }
        $user = $json['data']['user'] ?? null;
        if (! is_array($user) || strtolower((string) ($user['username'] ?? '')) !== $handle) {
            throw new FetchFailed(($json['require_login'] ?? false) ? FetchFailed::BLOCKED : FetchFailed::UNAVAILABLE, 'Unrecognised Instagram answer');
        }
        $count = $user['edge_followed_by']['count'] ?? null;
        if (! is_numeric($count)) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'No follower count in the answer');
        }

        return new Reading((int) $count, isset($user['biography']) ? (string) $user['biography'] : null);
    }
}
