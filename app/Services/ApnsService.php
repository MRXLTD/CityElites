<?php

namespace App\Services;

use App\Domain\Messaging\ThreadService;
use App\Domain\Team\Acting;
use App\Domain\Team\TeamMember;
use App\Models\AppNotification;
use App\Models\Device;
use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Push to iPhones, straight to Apple. Four values from the Apple Developer
 * account switch it on (Admin → Settings, "iPhone push"): the .p8 key, its id,
 * the team's id and the app's bundle id. Without them nothing is sent, and the
 * app says so. As with web push it only delivers AppNotification rows, after
 * the answer is out, and never breaks the action behind them.
 */
class ApnsService
{
    public function isConfigured(): bool
    {
        return filled(config('services.apns.key')) && filled(config('services.apns.key_id'))
            && filled(config('services.apns.team_id')) && filled(config('services.apns.bundle_id'));
    }

    /** @param array{title: string, body?: ?string, url?: ?string, tag?: ?string, brand?: ?string} $payload */
    public function sendToUser(User $user, array $payload): void
    {
        if (! $this->isConfigured() || $user->isSuspended()) {
            return;
        }
        $devices = Device::query()->where('user_id', $user->id)->where('platform', 'ios')->get();
        if ($devices->isEmpty()) {
            return;
        }
        $send = fn () => $this->deliver($devices->all(), $payload + ['badge' => $this->badge($user)]);

        app()->runningInConsole() && ! app()->runningUnitTests() ? $send() : \Illuminate\Support\defer($send);
    }

    /**
     * @param  Device[]  $devices
     * @return int how many Apple took
     */
    public function deliver(array $devices, array $payload): int
    {
        try {
            $body = json_encode([
                'aps' => array_filter([
                    'alert' => ['title' => (string) $payload['title'], 'body' => (string) ($payload['body'] ?? '')],
                    'sound' => 'default',
                    'badge' => $payload['badge'] ?? null,
                    'thread-id' => $payload['tag'] ?? null,
                ], fn ($value) => $value !== null),
                'url' => $payload['url'] ?? '/inbox?tab=updates',
            ] + (isset($payload['brand']) ? ['brand' => $payload['brand']] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $headers = array_filter([
                'authorization' => 'bearer '.$this->providerToken(),
                'apns-topic' => (string) config('services.apns.bundle_id'),
                'apns-push-type' => 'alert',
                'apns-priority' => '10',
                'apns-expiration' => (string) now()->addDay()->timestamp,
                // A newer message of one conversation takes the older one's place (64 bytes at most).
                'apns-collapse-id' => isset($payload['tag']) ? substr((string) $payload['tag'], 0, 64) : null,
            ]);

            $taken = 0;
            foreach ($devices as $device) {
                $host = $device->sandbox ? 'https://api.sandbox.push.apple.com' : 'https://api.push.apple.com';
                $answer = $this->client()->request('POST', "{$host}/3/device/{$device->token}", ['headers' => $headers, 'body' => $body, 'version' => 2.0, 'http_errors' => false]);
                $reason = (string) (json_decode((string) $answer->getBody(), true)['reason'] ?? '');

                if ($answer->getStatusCode() === 200) {
                    $taken++;
                    $device->forceFill(['last_used_at' => now()])->saveQuietly();
                } elseif ($answer->getStatusCode() === 410 || in_array($reason, ['BadDeviceToken', 'DeviceTokenNotForTopic', 'Unregistered'], true)) {
                    $device->delete();
                } else {
                    Log::warning('iPhone push failed', ['status' => $answer->getStatusCode(), 'reason' => $reason]);
                }
            }

            return $taken;
        } catch (Throwable $e) {
            Log::warning('iPhone push error: '.$e->getMessage());

            return 0;
        }
    }

    /** The number on the app's icon: what the Inbox counts. */
    private function badge(User $user): int
    {
        $threads = app(ThreadService::class);
        $seats = Acting::seats($user);

        return (int) ($seats->isEmpty() ? $threads->unreadTotal($user) : $seats->sum(fn (TeamMember $s) => $threads->unreadTotal($s->brand->user)))
            + AppNotification::query()->where('user_id', $user->id)->updates()->whereNull('read_at')->count();
    }

    /** Apple wants a new one at least every hour and no more often than every twenty minutes. */
    private function providerToken(): string
    {
        $keyId = (string) config('services.apns.key_id');

        return Cache::remember("apns-token:{$keyId}", now()->addMinutes(45), function () use ($keyId) {
            $part = fn (array|string $data) => rtrim(strtr(base64_encode(is_array($data) ? (string) json_encode($data) : $data), '+/', '-_'), '=');
            $claims = $part(['alg' => 'ES256', 'kid' => $keyId]).'.'.$part(['iss' => (string) config('services.apns.team_id'), 'iat' => now()->timestamp]);
            // In .env the key stands on one line, with \n for its line breaks.
            $key = openssl_pkey_get_private(str_replace('\n', "\n", (string) config('services.apns.key')));
            if ($key === false || ! openssl_sign($claims, $der, $key, OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('The APNs key cannot be read.');
            }

            return $claims.'.'.$part(self::fromDer($der));
        });
    }

    /** OpenSSL wraps the signature's two numbers in ASN.1; a JWT wants them bare, 32 bytes each. */
    private static function fromDer(string $der): string
    {
        $at = 2;
        $number = function () use ($der, &$at): string {
            $length = ord($der[$at + 1]);
            $value = substr($der, $at + 2, $length);
            $at += 2 + $length;

            return str_pad(ltrim($value, "\0"), 32, "\0", STR_PAD_LEFT);
        };

        return $number().$number();
    }

    /** Apple not answering never holds the sender up for longer than this. */
    protected function client(): ClientInterface
    {
        return new Client(['connect_timeout' => 5, 'timeout' => 10]);
    }
}
