<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;

/**
 * Sends web push to every device a user has opted in on. Push is a
 * delivery channel for AppNotification rows (AppNotification::send()
 * is still the only creation path), so this never decides WHAT to
 * notify, only delivers it.
 *
 * Sending happens after the HTTP response (defer()), so the acting user
 * never waits on FCM/APNs/Mozilla. Expired subscriptions (404/410) are
 * deleted as they're discovered. Blank VAPID keys disable push entirely.
 * Tests swap this class out via the container (see Tests\Fakes).
 */
class WebPushService
{
    public function isConfigured(): bool
    {
        return filled(config('services.webpush.public_key'))
            && filled(config('services.webpush.private_key'));
    }

    /**
     * @param  array{title: string, body?: ?string, url?: ?string, icon?: ?string, tag?: ?string}  $payload
     */
    public function sendToUser(User $user, array $payload): void
    {
        if (! $this->isConfigured() || $user->isSuspended()) {
            return;
        }

        $subscriptions = PushSubscription::where('user_id', $user->id)->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        // Console (scheduled reminders/no-show commands): send inline —
        // there's no HTTP response to defer behind.
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            $this->deliver($subscriptions->all(), $payload);

            return;
        }

        \Illuminate\Support\defer(fn () => $this->deliver($subscriptions->all(), $payload));
    }

    /**
     * @param  PushSubscription[]  $subscriptions
     * @return int how many were accepted by the push service
     */
    public function deliver(array $subscriptions, array $payload): int
    {
        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('services.webpush.subject'),
                    'publicKey' => config('services.webpush.public_key'),
                    'privateKey' => config('services.webpush.private_key'),
                ],
            ], ['TTL' => 60 * 60 * 24, 'urgency' => 'high'], $this->client());

            $webPush->setReuseVAPIDHeaders(true);

            $byEndpoint = [];

            foreach ($subscriptions as $subscription) {
                $byEndpoint[$subscription->endpoint] = $subscription;

                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $subscription->endpoint,
                        'publicKey' => $subscription->public_key,
                        'authToken' => $subscription->auth_token,
                        'contentEncoding' => $subscription->content_encoding,
                    ]),
                    json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                );
            }

            $delivered = 0;

            foreach ($webPush->flush() as $report) {
                $subscription = $byEndpoint[$report->getEndpoint()] ?? null;

                if ($report->isSuccess()) {
                    $delivered++;
                    $subscription?->forceFill(['last_used_at' => now()])->saveQuietly();
                } elseif ($report->isSubscriptionExpired()) {
                    $subscription?->delete();
                } else {
                    Log::warning('Web push failed', ['reason' => $report->getReason()]);
                }
            }

            return $delivered;
        } catch (\Throwable $e) {
            // Push is best-effort: never let it break the action that
            // triggered the notification.
            Log::warning('Web push error: '.$e->getMessage());

            return 0;
        }
    }

    /** A push service that does not answer never holds the sender up for longer than this. */
    protected function client(): ClientInterface
    {
        return new Client(['connect_timeout' => 5, 'timeout' => 10]);
    }
}
