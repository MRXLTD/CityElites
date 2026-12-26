<?php

namespace Tests\Feature\Notices;

use App\Domain\Notices\NoticeKind;
use App\Domain\Team\Team;
use App\Models\AppNotification;
use App\Models\Device;
use App\Models\User;
use App\Services\ApnsService;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Push to iPhones, straight to Apple, with a key of our own making and Apple played by a mock. */
class ApplePushTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private const TOKEN = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    /** @var list<array{request: \Psr\Http\Message\RequestInterface}> what Apple got */
    private array $sent = [];

    private string $publicKey = '';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
    }

    /** @param list<Response> $answers Apple's, one for each push */
    private function apple(array $answers): void
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($key, $pem);
        $this->publicKey = openssl_pkey_get_details($key)['key'];
        // As it stands in .env: one line.
        config(['services.apns' => ['key' => str_replace("\n", '\n', $pem), 'key_id' => 'ABC123DEFG', 'team_id' => 'TEAM123456', 'bundle_id' => 'com.example.club']]);
        Cache::flush();
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::history($this->sent));
        $this->app->instance(ApnsService::class, new class($stack) extends ApnsService
        {
            public function __construct(private readonly HandlerStack $stack) {}

            protected function client(): ClientInterface
            {
                return new Client(['handler' => $this->stack]);
            }
        });
    }

    private function phone(User $user, array $attributes = []): Device
    {
        return Device::query()->create($attributes + ['user_id' => $user->id, 'platform' => 'ios', 'token' => self::TOKEN]);
    }

    public function test_a_brands_notice_says_whose_it_is_to_somebody_with_several(): void
    {
        config(['membership.several_brands' => true]);
        $this->apple([new Response(200), new Response(200)]);
        $brand = $this->makeBrand();
        $this->phone($brand->user);
        $told = fn () => json_decode((string) end($this->sent)['request']->getBody(), true);

        AppNotification::send($brand->user, 'v2_requested', 'Mia requested to join', 'Lunch', '/requests/CABCD');
        $this->assertSame($brand->user->code, $told()['brand'], 'The app opens the page of that brand');
        $this->assertSame('Request · Lunch', $told()['aps']['alert']['body']);

        app(Team::class)->open($brand->user, 'Rooftop');
        AppNotification::send($brand->user, 'v2_requested', 'Mia requested to join', 'Lunch', '/requests/CABCD');
        $this->assertSame($brand->business_name.' · Request · Lunch', $told()['aps']['alert']['body']);
    }

    public function test_an_update_reaches_the_phone_signed_with_the_key(): void
    {
        $this->apple([new Response(200)]);
        $user = $this->makeInfluencer()->user;
        $phone = $this->phone($user);
        AppNotification::send($user, 'v2_confirmed', 'Harbour confirmed your booking', 'Lunch', '/bookings/CABCD');

        $this->assertCount(1, $this->sent);
        $request = $this->sent[0]['request'];
        $this->assertSame('https://api.push.apple.com/3/device/'.self::TOKEN, (string) $request->getUri());
        $this->assertSame('com.example.club', $request->getHeaderLine('apns-topic'));
        $this->assertSame('alert', $request->getHeaderLine('apns-push-type'));
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame(['title' => 'Harbour confirmed your booking', 'body' => 'Confirmed · Lunch'], $body['aps']['alert']);
        $this->assertSame(1, $body['aps']['badge']);
        $this->assertSame('/bookings/CABCD', $body['url']);
        $this->assertNotNull($phone->fresh()->last_used_at);

        // The signature is one Apple can check: two bare numbers, not OpenSSL's own wrapping.
        [$header, $claims, $signature] = explode('.', substr($request->getHeaderLine('authorization'), 7));
        $plain = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));
        $this->assertSame(['alg' => 'ES256', 'kid' => 'ABC123DEFG'], json_decode($plain($header), true));
        $this->assertSame('TEAM123456', json_decode($plain($claims), true)['iss']);
        $this->assertSame(64, strlen($plain($signature)));
        $number = function (string $bytes): string {
            $bytes = ltrim($bytes, "\0");
            $bytes = ord($bytes[0]) > 127 ? "\0".$bytes : $bytes;

            return "\x02".chr(strlen($bytes)).$bytes;
        };
        $der = $number(substr($plain($signature), 0, 32)).$number(substr($plain($signature), 32));
        $this->assertSame(1, openssl_verify("$header.$claims", "\x30".chr(strlen($der)).$der, $this->publicKey, OPENSSL_ALGO_SHA256));
    }

    public function test_a_test_build_uses_apples_test_server_and_a_dead_token_is_forgotten(): void
    {
        $this->apple([new Response(410, [], '{"reason":"Unregistered"}'), new Response(500, [], '{"reason":"InternalServerError"}')]);
        $user = $this->makeInfluencer()->user;
        $this->phone($user, ['sandbox' => true]);
        $other = $this->phone($user, ['token' => str_repeat('ab', 32)]);
        AppNotification::send($user, 'v2_confirmed', 'Booked', 'Lunch', '/bookings/CABCD');

        $this->assertCount(2, $this->sent);
        $this->assertSame('api.sandbox.push.apple.com', $this->sent[0]['request']->getUri()->getHost());
        // Gone for good, unlike the one Apple had trouble with.
        $this->assertSame([$other->id], Device::query()->pluck('id')->all());
    }

    public function test_a_switched_off_kind_a_paused_member_and_a_missing_key_send_nothing(): void
    {
        $this->apple([]);
        $user = $this->makeInfluencer()->user;
        $this->phone($user);
        NoticeKind::save($user, ['requests' => ['push' => false]]);
        AppNotification::send($user->fresh(), 'v2_confirmed', 'Booked', 'Lunch', '/bookings/CABCD');
        $user->forceFill(['paused_at' => now()])->save();
        AppNotification::send($user->fresh(), 'v2_cancelled', 'Cancelled', 'Lunch', '/bookings/CABCD');
        $user->forceFill(['paused_at' => null])->save();
        config(['services.apns.key' => null]);
        AppNotification::send($user->fresh(), 'v2_cancelled', 'Cancelled', 'Lunch', '/bookings/CABCD');
        $this->assertSame([], $this->sent);
    }

    public function test_a_phone_belongs_to_whoever_signed_in_last_and_logging_out_forgets_it(): void
    {
        $first = $this->makeInfluencer()->user;
        $second = $this->makeInfluencer()->user;
        $login = fn (User $user) => $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'iPhone'])->assertOk()->json('token');

        $token = $login($first);
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('iphone_push', false);
        $this->withToken($token)->postJson('/api/v1/me/devices', ['token' => 'nonsense'])->assertStatus(422);
        $this->withToken($token)->postJson('/api/v1/me/devices', ['token' => strtoupper(self::TOKEN), 'sandbox' => true, 'app_version' => '0.14.0'])->assertNoContent();
        $this->withToken($token)->postJson('/api/v1/me/devices', ['token' => self::TOKEN, 'sandbox' => true])->assertNoContent();
        $this->assertSame($first->id, Device::query()->sole()->user_id);

        $this->app['auth']->forgetGuards();
        $other = $login($second);
        $this->withToken($other)->postJson('/api/v1/me/devices', ['token' => self::TOKEN])->assertNoContent();
        $this->assertSame($second->id, Device::query()->sole()->user_id);
        $this->assertFalse(Device::query()->sole()->sandbox);

        // Not somebody else's to remove; gone with the login.
        Sanctum::actingAs($first);
        $this->deleteJson('/api/v1/me/devices/'.self::TOKEN)->assertNoContent();
        $this->assertSame(1, Device::query()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($other)->postJson('/api/v1/auth/logout')->assertSuccessful();
        $this->assertSame(0, Device::query()->count());
    }

    public function test_the_admin_sees_the_phone_tries_it_and_removes_it(): void
    {
        $this->apple([new Response(200)]);
        $user = $this->makeInfluencer()->user;
        $phone = $this->phone($user, ['app_version' => '0.14.0']);
        NoticeKind::save($user, ['reminders' => ['email' => false], 'messages' => ['push' => false]]);
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('admin.users.edit', $user))->assertOk()->assertSee('iPhone app 0.14.0')
            ->assertSeeInOrder(['Emails they turned off:', 'Reminders'])->assertSeeInOrder(['Push they turned off:', 'Messages']);
        $this->actingAs($admin)->post(route('admin.users.push.test', $user))->assertSessionHas('admin_success', 'Test push accepted for 1 of 1 device(s).');
        $this->actingAs($admin)->delete(route('admin.users.devices.destroy', [$this->makeInfluencer()->user, $phone]))->assertNotFound();
        $this->actingAs($admin)->delete(route('admin.users.devices.destroy', [$user, $phone]))->assertSessionHas('admin_success');
        $this->assertSame(0, Device::query()->count());
    }
}
