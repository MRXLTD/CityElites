<?php

namespace Tests\Fakes;

use App\Models\User;
use App\Services\WebPushService;

/** Records pushes instead of calling FCM/APNs/Mozilla. */
class FakeWebPushService extends WebPushService
{
    /** @var array<int, array{user_id: int, payload: array}> */
    public array $sent = [];

    public function isConfigured(): bool
    {
        return true;
    }

    public function sendToUser(User $user, array $payload): void
    {
        $this->sent[] = ['user_id' => $user->id, 'payload' => $payload];
    }

    public function deliver(array $subscriptions, array $payload): int
    {
        foreach ($subscriptions as $subscription) {
            $this->sent[] = ['user_id' => $subscription->user_id, 'payload' => $payload];
        }

        return count($subscriptions);
    }
}
