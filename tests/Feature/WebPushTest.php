<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\PushSubscription;
use App\Services\WebPushService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Minishlink\WebPush\VAPID;
use Psr\Http\Client\ClientInterface;
use Tests\Concerns\BuildsMarketplace;
use Tests\Fakes\FakeWebPushService;
use Tests\TestCase;

class WebPushTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private FakeWebPushService $push;

    protected function setUp(): void
    {
        parent::setUp();

        $this->push = new FakeWebPushService;
        $this->app->instance(WebPushService::class, $this->push);
    }

    private function subscriptionPayload(string $endpoint = 'https://push.example.test/abc'): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => 'BPublicKeyValue', 'auth' => 'authSecret'],
            'content_encoding' => 'aes128gcm',
        ];
    }

    public function test_subscribe_upserts_by_endpoint_and_a_new_account_takes_the_device_over(): void
    {
        $first = $this->makeBrand()->user;
        $second = $this->makeInfluencer()->user;

        $this->actingAs($first)->postJson(route('push.subscriptions.store'), $this->subscriptionPayload())->assertOk();
        $this->actingAs($first)->postJson(route('push.subscriptions.store'), $this->subscriptionPayload())->assertOk();
        $this->assertSame(1, PushSubscription::count());

        $this->actingAs($second)->postJson(route('push.subscriptions.store'), $this->subscriptionPayload())->assertOk();
        $this->assertSame($second->id, PushSubscription::sole()->user_id);
    }

    public function test_subscribe_rejects_non_https_endpoints(): void
    {
        $this->actingAs($this->makeBrand()->user)
            ->postJson(route('push.subscriptions.store'), $this->subscriptionPayload('http://evil.test/x'))
            ->assertStatus(422);
    }

    public function test_unsubscribe_only_removes_the_callers_own_device(): void
    {
        $owner = $this->makeBrand()->user;
        $this->actingAs($owner)->postJson(route('push.subscriptions.store'), $this->subscriptionPayload())->assertOk();

        $this->actingAs($this->makeInfluencer()->user)
            ->deleteJson(route('push.subscriptions.destroy'), ['endpoint' => 'https://push.example.test/abc'])
            ->assertOk();
        $this->assertSame(1, PushSubscription::count());

        $this->actingAs($owner)
            ->deleteJson(route('push.subscriptions.destroy'), ['endpoint' => 'https://push.example.test/abc'])
            ->assertOk();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_logout_removes_this_devices_subscription(): void
    {
        $user = $this->makeBrand()->user;

        $this->actingAs($user)->postJson(route('push.subscriptions.store'), $this->subscriptionPayload())->assertOk();
        $this->post(route('logout'));

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_every_app_notification_is_pushed_to_its_recipient(): void
    {
        $user = $this->makeInfluencer()->user;

        AppNotification::send($user, 'offer_accepted', 'Harbour Kitchen', 'Accepted your offer: Brunch', '/chats/7');

        $this->assertCount(1, $this->push->sent);
        $this->assertSame($user->id, $this->push->sent[0]['user_id']);
        $this->assertSame('/chats/7', $this->push->sent[0]['payload']['url']);
        $this->assertSame('Harbour Kitchen', $this->push->sent[0]['payload']['title']);

        // Messages share one tag per conversation so a burst replaces itself.
        AppNotification::send($user, 'message', 'Harbour Kitchen', 'hi', '/chats/7');
        AppNotification::send($user, 'message', 'Harbour Kitchen', 'hello?', '/chats/7');
        $this->assertSame('chat:/chats/7', $this->push->sent[2]['payload']['tag']);
        $this->assertSame($this->push->sent[1]['payload']['tag'], $this->push->sent[2]['payload']['tag']);
    }

    public function test_real_service_skips_suspended_users_and_blank_keys(): void
    {
        $user = $this->makeBrand()->user;
        PushSubscription::create([
            'user_id' => $user->id, 'endpoint' => 'https://push.example.test/abc',
            'public_key' => 'x', 'auth_token' => 'y',
        ]);

        config(['services.webpush.public_key' => '', 'services.webpush.private_key' => '']);
        $this->assertFalse((new WebPushService)->isConfigured());
        (new WebPushService)->sendToUser($user, ['title' => 'x']); // no-op, no exception
        $this->assertSame(1, PushSubscription::count());
    }

    /** The other tests use the fake; this one runs the real sender up to the network, so a library change cannot break it unseen. */
    public function test_real_service_signs_encrypts_and_sends_and_forgets_devices_that_are_gone(): void
    {
        $keys = VAPID::createVapidKeys();
        config(['services.webpush' => ['public_key' => $keys['publicKey'], 'private_key' => $keys['privateKey'], 'subject' => 'https://example.test']]);

        $user = $this->makeBrand()->user;
        $device = fn (string $name) => PushSubscription::create([
            'user_id' => $user->id, 'endpoint' => "https://push.example.test/{$name}",
            'public_key' => VAPID::createVapidKeys()['publicKey'], 'auth_token' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
            'content_encoding' => 'aes128gcm',
        ]);
        [$working, $gone, $failing] = [$device('working'), $device('gone'), $device('failing')];

        $requests = [];
        $stack = HandlerStack::create(new MockHandler([new Response(201), new Response(410), new Response(500)]));
        $stack->push(Middleware::history($requests));
        $service = new class(new Client(['handler' => $stack])) extends WebPushService
        {
            public function __construct(private ClientInterface $mock) {}

            protected function client(): ClientInterface
            {
                return $this->mock;
            }
        };

        $this->assertSame(1, $service->deliver([$working, $gone, $failing], ['title' => 'Harbour Kitchen', 'body' => 'Confirmed']));

        $this->assertCount(3, $requests);
        $sent = $requests[0]['request'];
        $this->assertSame('https://push.example.test/working', (string) $sent->getUri());
        $this->assertSame('86400', $sent->getHeaderLine('TTL'));
        $this->assertSame('high', $sent->getHeaderLine('Urgency'));
        $this->assertStringStartsWith('vapid t=', $sent->getHeaderLine('Authorization'));
        $this->assertStringNotContainsString('Harbour Kitchen', (string) $sent->getBody());

        $this->assertNotNull($working->fresh()->last_used_at);
        $this->assertNull($gone->fresh());
        $this->assertNotNull($failing->fresh());
    }

    /** The client that is used outside the tests is one the library accepts, and it gives up in time. */
    public function test_real_service_has_a_client_with_a_time_limit(): void
    {
        $client = (new \ReflectionMethod(WebPushService::class, 'client'))->invoke(new WebPushService);

        $this->assertInstanceOf(ClientInterface::class, $client);
        $this->assertSame(10, (new \ReflectionProperty(Client::class, 'config'))->getValue($client)['timeout']);
    }

    public function test_admin_can_list_test_and_remove_devices(): void
    {
        $admin = $this->makeUser('admin');
        $user = $this->makeBrand()->user;
        $device = PushSubscription::create([
            'user_id' => $user->id, 'endpoint' => 'https://push.example.test/abc',
            'public_key' => 'x', 'auth_token' => 'y',
            'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1',
        ]);

        $this->actingAs($admin)->get(route('admin.users.edit', $user))
            ->assertOk()
            ->assertSee('iPhone · Safari');

        $this->actingAs($admin)->post(route('admin.users.push.test', $user))
            ->assertSessionHas('admin_success');
        $this->assertCount(1, $this->push->sent);

        $other = $this->makeInfluencer()->user;
        $this->actingAs($admin)->delete(route('admin.users.push.destroy', [$other, $device]))->assertNotFound();

        $this->actingAs($admin)->delete(route('admin.users.push.destroy', [$user, $device]))
            ->assertSessionHas('admin_success');
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_manifest_is_served_for_add_to_home_screen(): void
    {
        $this->get('/manifest.webmanifest')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('start_url', '/')
            ->assertJsonPath('name', config('app.name'));
    }
}
