<?php

namespace App\Domain\Social;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Fetches a public page the way a desktop Chrome would, through the proxy where configured. */
class PageClient
{
    private const BROWSER = [
        'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language' => 'en-US,en;q=0.9',
        'Sec-Fetch-Dest' => 'document',
        'Sec-Fetch-Mode' => 'navigate',
        'Sec-Fetch-Site' => 'none',
        'Sec-Fetch-User' => '?1',
        'Upgrade-Insecure-Requests' => '1',
        'sec-ch-ua' => '"Chromium";v="131", "Not_A Brand";v="24"',
        'sec-ch-ua-mobile' => '?0',
        'sec-ch-ua-platform' => '"macOS"',
    ];

    public function get(string $platform, string $url, array $headers = [], bool $loginWallBlocks = true): Response
    {
        $request = Http::timeout((int) config('socials.timeout'))->withHeaders($headers + self::BROWSER);
        if (self::usesProxy($platform)) {
            $request = $request->withOptions(['proxy' => self::proxyUrl()]);
        }

        try {
            $response = $request->get($url);
        } catch (ConnectionException) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, ucfirst($platform).' unreachable');
        }

        if ($response->status() === 429 || ($loginWallBlocks && self::onLoginWall($response))) {
            throw new FetchFailed(FetchFailed::BLOCKED, ucfirst($platform).' blocked the crawler ('.$response->status().')');
        }

        return $response;
    }

    public static function usesProxy(string $platform): bool
    {
        return self::proxyUrl() !== null && in_array($platform, (array) config('socials.proxy.platforms'), true)
            && ! BrightDataFetcher::handles($platform); // Bright Data wins
    }

    /**
     * The proxy to use: SOCIALS_PROXY_URL as written, else Webshare. With a
     * $session every call with that session leaves from the same IP (a page
     * render makes many requests); without one, each request gets a new IP.
     */
    public static function proxyUrl(?string $session = null): ?string
    {
        if ($url = config('socials.proxy.url')) {
            return (string) $url;
        }
        $ws = (array) config('socials.proxy.webshare');
        $user = preg_replace('/-rotate$/', '', trim((string) ($ws['username'] ?? '')));
        if ($user === '' || (string) ($ws['password'] ?? '') === '') {
            return null;
        }
        $country = strtolower(trim((string) ($ws['country'] ?? '')));
        $parts = array_filter([$user, $country, $session !== null ? preg_replace('/[^a-z0-9]/i', '', $session) : 'rotate'], fn ($p) => $p !== '');

        return sprintf('http://%s:%s@%s:%d', rawurlencode(implode('-', $parts)), rawurlencode((string) $ws['password']), $ws['host'] ?? 'p.webshare.io', (int) ($ws['port'] ?? 80));
    }

    /**
     * Whether the proxy answers at all (our own relay is a home device that
     * can be offline). Checked once per process; a plain TCP connect.
     */
    public static function proxyReachable(): bool
    {
        static $up = [];
        $url = (string) self::proxyUrl();
        if ($url === '') {
            return false;
        }
        if (! array_key_exists($url, $up)) {
            $host = parse_url($url, PHP_URL_HOST);
            $port = (int) parse_url($url, PHP_URL_PORT);
            $socket = $host && $port ? @fsockopen($host, $port, $errno, $errstr, 3) : false;
            $up[$url] = (bool) $socket;
            $socket && fclose($socket);
        }

        return $up[$url];
    }

    public static function onLoginWall(Response $response): bool
    {
        $final = (string) ($response->effectiveUri() ?? '');

        return (bool) preg_match('#/(accounts/)?login|/checkpoint/|/challenge/#', parse_url($final, PHP_URL_PATH) ?: '');
    }
}
