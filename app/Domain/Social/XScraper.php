<?php

namespace App\Domain\Social;

use Illuminate\Support\Facades\Process;

/**
 * x.com/handle rendered by headless Chromium through the proxy
 * (tools/browser/scrape-x.mjs prints one JSON line). This server's own IP
 * gets a blank page. UNTESTED against a live page so far.
 */
class XScraper implements FollowerFetcher
{
    public function read(string $handle): Reading
    {
        $env = [
            'PLAYWRIGHT_BROWSERS_PATH' => config('socials.browser.browsers_path'),
            'SCRAPE_PROFILE_DIR' => config('socials.browser.profile_dir'),
        ];
        if (PageClient::usesProxy('x')) {
            // One exit IP for the whole render (X ties its guest token to it).
            $env['SCRAPE_PROXY'] = PageClient::proxyUrl((string) random_int(1, 999999));
        }

        $result = Process::timeout(90)->env($env)
            ->run([config('socials.browser.node'), config('socials.browser.script'), $handle]);
        $out = json_decode(trim($result->output()), true);
        if (! is_array($out)) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'X renderer failed');
        }

        return match ($out['status'] ?? '') {
            'ok' => is_numeric($out['followers'] ?? null) ? new Reading((int) $out['followers'], isset($out['bio']) ? (string) $out['bio'] : null) : throw new FetchFailed(FetchFailed::UNAVAILABLE, 'X renderer gave no number'),
            'not_found' => throw new FetchFailed(FetchFailed::NOT_FOUND, 'No such account'),
            'blocked' => throw new FetchFailed(FetchFailed::BLOCKED, 'X showed a blank or login page'),
            default => throw new FetchFailed(FetchFailed::UNAVAILABLE, 'X page not recognised'),
        };
    }
}
