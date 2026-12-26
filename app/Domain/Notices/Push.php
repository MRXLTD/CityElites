<?php

namespace App\Domain\Notices;

use App\Models\User;
use App\Services\ApnsService;
use App\Services\WebPushService;

/** Push to every device of a member that takes it: browsers and iPhones. */
final class Push
{
    public function __construct(private readonly WebPushService $web, private readonly ApnsService $apple) {}

    /** @param array{title: string, body?: ?string, url?: ?string, icon?: ?string, tag?: ?string, type?: string, brand?: ?string} $payload */
    public function send(User $user, array $payload): void
    {
        $this->web->sendToUser($user, $payload);
        $this->apple->sendToUser($user, $payload);
    }
}
