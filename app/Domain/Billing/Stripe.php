<?php

namespace App\Domain\Billing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Stripe's API, as far as the plans need it: plain requests with the version
 * they were written for. Answers are Stripe's own objects as arrays. Every page
 * where somebody types a card number is Stripe's, never ours.
 */
class Stripe
{
    /** Raise it only together with a look at Stripe's list of changes. */
    public const VERSION = '2026-12-16.endive';

    private const URL = 'https://api.stripe.com/v1/';

    public function isConnected(): bool
    {
        return filled($this->secret());
    }

    /** A key of a test account (a sandbox) moves no money. */
    public function isLive(): bool
    {
        return preg_match('/^[a-z]+_live_/', $this->secret()) === 1;
    }

    /** @param array<string, mixed> $query @return array<string, mixed> */
    public function get(string $path, array $query = []): array
    {
        return $this->answer(fn () => $this->client()->get(self::URL.$path, self::plain($query)));
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function post(string $path, array $data = []): array
    {
        // The same key for a second try: Stripe does it once.
        $once = (string) Str::uuid();

        return $this->answer(fn () => $this->client()->withHeaders(['Idempotency-Key' => $once])->asForm()->post(self::URL.$path, self::plain($data)));
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function delete(string $path, array $data = []): array
    {
        return $this->answer(fn () => $this->client()->asForm()->delete(self::URL.$path, self::plain($data)));
    }

    protected function secret(): string
    {
        return (string) config('services.stripe.secret');
    }

    private function client(): PendingRequest
    {
        return Http::withToken($this->secret())->withHeaders(['Stripe-Version' => self::VERSION])->acceptJson()->connectTimeout(5)->timeout(20);
    }

    /** @param callable(): Response $ask @return array<string, mixed> */
    private function answer(callable $ask): array
    {
        if (! $this->isConnected()) {
            throw PlanException::notOpen();
        }
        for ($try = 1; ; $try++) {
            try {
                $response = $ask();
                if ($try === 1 && ($response->serverError() || $response->status() === 429)) {
                    usleep(400_000);

                    continue;
                }
                break;
            } catch (ConnectionException $e) {
                if ($try > 1) {
                    throw new StripeException('Stripe could not be reached.', 0, null, $e);
                }
            }
        }
        if ($response->failed()) {
            throw new StripeException((string) ($response->json('error.message') ?: 'Stripe answered '.$response->status().'.'), $response->status(), $response->json('error.code'));
        }

        return (array) $response->json();
    }

    /** A form knows no true and false. @param array<string, mixed> $data @return array<string, mixed> */
    private static function plain(array $data): array
    {
        return array_map(fn (mixed $v) => match (true) {
            is_array($v) => self::plain($v),
            is_bool($v) => $v ? 'true' : 'false',
            default => $v,
        }, array_filter($data, fn (mixed $v) => $v !== null));
    }
}
