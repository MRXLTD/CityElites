<?php

namespace App\Domain\Social;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Follower counts bought from Bright Data's Web Scraper API (datasets v3),
 * for the platforms our own scrapers cannot reach from this server
 * (Instagram, X). One profile URL per synchronous /scrape call; when Bright
 * Data needs more than its one-minute window it answers 202 with a snapshot,
 * which is polled for a short while and then given up (retried later).
 * Bright Data bills per successful record only, so failures cost nothing.
 * Never logs or returns the API key.
 */
class BrightDataFetcher implements FollowerFetcher
{
    /** Where each dataset puts the profile's handle (checked against the one asked for). */
    private const HANDLE_FIELD = ['instagram' => 'account', 'x' => 'id'];

    public function __construct(private string $platform) {}

    /** Whether Bright Data is set up for this platform (key, dataset, and listed in its platforms). */
    public static function handles(string $platform): bool
    {
        return (string) config('socials.brightdata.api_key') !== ''
            && (string) config('socials.brightdata.datasets.'.$platform) !== ''
            && in_array($platform, (array) config('socials.brightdata.platforms'), true);
    }

    public function read(string $handle): Reading
    {
        $url = Handle::profileUrl($this->platform, $handle)
            ?? throw new FetchFailed(FetchFailed::NOT_FOUND, 'Not a valid handle');

        $response = $this->send(fn (PendingRequest $r) => $r->post($this->base().'/scrape?'.http_build_query([
            'dataset_id' => config('socials.brightdata.datasets.'.$this->platform),
            'format' => 'json',
            'include_errors' => 'true',
        ]), ['input' => [['url' => $url]]]));

        if ($response->status() === 202) {
            $response = $this->awaitSnapshot((string) ($response->json('snapshot_id') ?? ''), (int) ($response->header('Retry-After') ?: 10));
        }

        return $this->readingFrom($this->records($response), $handle);
    }

    /** The snapshot a slow /scrape turned into: poll its progress for a while, then download it. */
    private function awaitSnapshot(string $snapshot, int $every): Response
    {
        if ($snapshot === '') {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Bright Data answered 202 without a snapshot');
        }
        $every = max(1, min($every, 30));
        $deadline = now()->addSeconds((int) config('socials.brightdata.wait_seconds'));

        while (now()->lt($deadline)) {
            Sleep::for($every)->seconds();
            $status = (string) $this->send(fn (PendingRequest $r) => $r->get($this->base().'/progress/'.rawurlencode($snapshot)))->json('status');
            if ($status === 'ready') {
                return $this->send(fn (PendingRequest $r) => $r->get($this->base().'/snapshot/'.rawurlencode($snapshot), ['format' => 'json']));
            }
            if (in_array($status, ['failed', 'canceled', 'cancelled'], true)) {
                throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Bright Data job '.$status);
            }
        }

        throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Bright Data still collecting; retried later');
    }

    /** One API call, with the outcomes every call shares. */
    private function send(callable $call): Response
    {
        $request = Http::withToken((string) config('socials.brightdata.api_key'))
            ->acceptJson()
            ->timeout((int) config('socials.brightdata.timeout'));

        try {
            $response = $call($request);
        } catch (ConnectionException) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Bright Data unreachable');
        }

        $status = $response->status();

        return match (true) {
            $status === 401, $status === 403 => throw new FetchFailed(FetchFailed::BLOCKED, 'Bright Data refused the API key ('.$status.')'),
            $status === 429 => throw new FetchFailed(FetchFailed::BLOCKED, 'Bright Data rate limit (429)'),
            $status === 400, $status === 404 => throw new FetchFailed(FetchFailed::BLOCKED, 'Bright Data rejected the request ('.$status.'): '.mb_substr(trim(strip_tags($response->body())), 0, 200)),
            $status >= 500 => throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Bright Data error ('.$status.')'),
            default => $response,
        };
    }

    /** @return list<array<string, mixed>> */
    private function records(Response $response): array
    {
        $json = $response->json();
        if (! is_array($json)) {
            // ndjson, should the format parameter ever be ignored
            $json = array_map(fn ($l) => json_decode($l, true), array_filter(explode("\n", $response->body()), 'trim'));
        }
        if (array_is_list($json) === false) {
            $json = [$json]; // a single object
        }

        return array_values(array_filter($json, 'is_array'));
    }

    /** @param  list<array<string, mixed>>  $records */
    private function readingFrom(array $records, string $handle): Reading
    {
        $record = $records[0] ?? throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Bright Data returned no record');

        $field = self::HANDLE_FIELD[$this->platform] ?? null;
        $seen = $field ? strtolower(ltrim((string) ($record[$field] ?? ''), '@')) : '';
        if ($seen !== '' && ! str_contains($seen, '*') && $seen !== $handle) {
            throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Bright Data answered for another account');
        }

        $count = $record['followers'] ?? null;
        $count = is_numeric($count) ? (int) $count : (is_string($count) ? Count::parse($count) : null);
        if ($count !== null) {
            return new Reading($count, is_string($record['biography'] ?? null) ? $record['biography'] : null);
        }

        // Error records (include_errors): a missing or private account is "not found" (0);
        // anything else is retried later.
        $why = strtolower(trim(implode(' ', array_filter([
            is_scalar($record['error_code'] ?? null) ? (string) $record['error_code'] : '',
            is_scalar($record['error'] ?? null) ? (string) $record['error'] : '',
            is_scalar($record['warning_code'] ?? null) ? (string) $record['warning_code'] : '',
            is_scalar($record['warning'] ?? null) ? (string) $record['warning'] : '',
        ]))));
        if (preg_match('/dead.?page|not.?found|does ?n.?t exist|does not exist|no such|private|suspended|unavailable profile|page isn.?t available/', $why)) {
            throw new FetchFailed(FetchFailed::NOT_FOUND, 'No such account, or its count is hidden');
        }

        throw new FetchFailed(FetchFailed::UNAVAILABLE, 'Bright Data gave no count'.($why !== '' ? ': '.mb_substr($why, 0, 120) : ''));
    }

    private function base(): string
    {
        return rtrim((string) config('socials.brightdata.base_url'), '/');
    }
}
