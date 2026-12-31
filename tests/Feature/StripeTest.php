<?php

namespace Tests\Feature;

use App\Domain\Billing\Billing;
use App\Domain\Billing\FakeStripe;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanException;
use App\Domain\Billing\Plans;
use App\Domain\Billing\Stripe;
use App\Domain\Billing\StripeException;
use App\Domain\Billing\StripeSetup;
use App\Domain\Billing\Subscription;
use App\Domain\Ops\ErrorReport;
use App\Mail\PlanMail;
use App\Models\BrandProfile;
use App\Support\Options;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\Concerns\PaysWithStripe;
use Tests\TestCase;

/** The requests as they really go to Stripe, setting the account up, and the events it sends. */
class StripeTest extends TestCase
{
    use BuildsMarketplace;
    use PaysWithStripe;
    use RefreshDatabase;

    private BrandProfile $brand;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        $this->brand = $this->makeBrand();
    }

    private function real(): Stripe
    {
        config(['services.stripe.secret' => 'sk_test_abc']);

        return new Stripe;
    }

    public function test_a_request_carries_the_version_the_key_and_words_for_true_and_false(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.test/1'])]);
        $this->assertSame('cs_1', $this->real()->post('checkout/sessions', ['mode' => 'subscription', 'line_items' => [['price' => 'price_1', 'quantity' => 1]], 'automatic_tax' => ['enabled' => false], 'nothing' => null])['id']);

        Http::assertSent(function (Request $r) {
            parse_str($r->body(), $sent);

            return $r->hasHeader('Authorization', 'Bearer sk_test_abc') && $r->hasHeader('Stripe-Version', Stripe::VERSION) && strlen($r->header('Idempotency-Key')[0]) === 36
                && $r->isForm() && $sent === ['mode' => 'subscription', 'line_items' => [['price' => 'price_1', 'quantity' => '1']], 'automatic_tax' => ['enabled' => 'false']];
        });
    }

    public function test_a_second_try_is_the_same_request_and_a_refusal_keeps_its_reason(): void
    {
        Http::fake(['api.stripe.com/v1/customers' => Http::sequence()->push([], 503)->push(['id' => 'cus_1'])]);
        $this->assertSame('cus_1', $this->real()->post('customers', ['name' => 'Harbour Kitchen'])['id']);
        $keys = Http::recorded()->map(fn (array $pair) => $pair[0]->header('Idempotency-Key')[0]);
        $this->assertCount(2, $keys);
        $this->assertCount(1, $keys->unique());

        Http::fake(['api.stripe.com/v1/prices/price_9' => Http::response(['error' => ['message' => 'No such price: price_9', 'code' => 'resource_missing']], 404)]);
        try {
            $this->real()->get('prices/price_9');
            $this->fail('It answered.');
        } catch (StripeException $e) {
            $this->assertSame(['No such price: price_9', 404, true], [$e->getMessage(), $e->status, $e->isMissing()]);
        }
    }

    public function test_without_a_key_nothing_is_asked(): void
    {
        config(['services.stripe.secret' => null]);
        $this->assertFalse((new Stripe)->isConnected());
        $this->expectException(PlanException::class);
        (new Stripe)->get('products');
    }

    // ---- the account -------------------------------------------------

    public function test_connecting_sets_everything_up_and_doing_it_again_changes_nothing(): void
    {
        $this->connectStripe();
        $plus = $this->plan('plus');
        $price = $this->stripe->get("prices/{$plus->stripe_price_id}");
        $this->assertSame([6900, 'eur', ['interval' => 'month'], 'inclusive', 'plan_plus'], [$price['unit_amount'], $price['currency'], $price['recurring'], $price['tax_behavior'], $price['lookup_key']]);
        $this->assertNull($this->plan('free')->stripe_product_id);
        // Each has an icon, the largest one its own, and the picture is there.
        foreach (['plus' => 'plan.png', 'pro' => 'plan-top.png'] as $slug => $icon) {
            $this->assertSame([url('gfx/images/'.$icon)], $this->stripe->get('products/'.$this->plan($slug)->stripe_product_id)['images']);
            $this->assertFileExists(public_path('gfx/images/'.$icon));
        }
        $env = file_get_contents($this->envFile);
        $this->assertStringContainsString('STRIPE_SECRET=sk_test_abc', $env);
        $this->assertStringContainsString('STRIPE_WEBHOOK_SECRET='.config('services.stripe.webhook_secret'), $env);

        // The page for a dearer plan knows both paid plans; neither page lets anybody leave without us.
        $change = $this->stripe->get('billing_portal/configurations/'.Options::get('stripe.portal_change'));
        $this->assertSame([$plus->stripe_price_id], $change['features']['subscription_update']['products'][0]['prices']);
        $this->assertCount(2, $change['features']['subscription_update']['products']);
        $this->assertFalse($this->stripe->get('billing_portal/configurations/'.Options::get('stripe.portal'))['features']['subscription_cancel']['enabled']);

        app(StripeSetup::class)->connect();
        $this->assertCount(1, $this->stripe->get('webhook_endpoints')['data']);
        $this->assertCount(2, $this->stripe->get('products')['data']);
        $this->assertCount(2, $this->stripe->get('prices')['data']);
        $this->assertSame($plus->stripe_price_id, $this->plan('plus')->stripe_price_id);
    }

    /** Prices are what a brand pays, VAT included (user decision 2026-12-31); those from before are replaced, once. */
    public function test_an_older_price_without_vat_is_replaced_by_one_that_includes_it(): void
    {
        $this->connectStripe();
        $old = $this->stripe->post('prices', ['product' => $this->plan('plus')->stripe_product_id, 'currency' => 'eur', 'unit_amount' => 6900, 'recurring' => ['interval' => 'month'], 'tax_behavior' => 'exclusive'])['id'];
        $this->plan('plus')->forceFill(['stripe_price_id' => $old])->save();
        app(StripeSetup::class)->publish($this->plan('plus'));
        $new = $this->plan('plus')->stripe_price_id;
        $this->assertNotSame($old, $new);
        $this->assertSame([6900, 'inclusive'], [$this->stripe->get("prices/{$new}")['unit_amount'], $this->stripe->get("prices/{$new}")['tax_behavior']]);
        $this->assertFalse($this->stripe->get("prices/{$old}")['active']);
        app(StripeSetup::class)->publish($this->plan('plus'));
        $this->assertSame($new, $this->plan('plus')->stripe_price_id);
    }

    public function test_a_new_price_is_for_new_subscribers(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'plus');
        $plus = $this->plan('plus');
        $old = $plus->stripe_price_id;
        $plus->forceFill(['price_cents' => 7900])->save();
        app(StripeSetup::class)->publish($plus);

        $this->assertNotSame($old, $plus->fresh()->stripe_price_id);
        $this->assertFalse($this->stripe->get("prices/{$old}")['active']);
        app(Billing::class)->sync($this->brand);
        $this->assertSame([6900, 'plus'], [Plans::subscription($this->brand)->price_cents, Plans::of($this->brand)->plan->slug]);
    }

    public function test_what_was_deleted_at_stripe_is_made_again(): void
    {
        $this->connectStripe();
        $this->stripe->delete('products/'.$this->plan('pro')->stripe_product_id);
        $gone = $this->plan('pro')->stripe_product_id;
        app(StripeSetup::class)->connect();
        $this->assertNotSame($gone, $this->plan('pro')->stripe_product_id);
        $this->assertNotNull($this->stripe->get('prices/'.$this->plan('pro')->stripe_price_id));
    }

    public function test_a_wrong_key_changes_nothing(): void
    {
        $this->connectStripe();
        $before = file_get_contents($this->envFile);
        $this->stripe->refuse = new StripeException('Invalid API Key provided: sk_test_****', 401);
        try {
            app(StripeSetup::class)->connect('sk_test_wrong');
            $this->fail('It was accepted.');
        } catch (StripeException) {
            $this->assertSame([$before, 'sk_test_abc'], [file_get_contents($this->envFile), config('services.stripe.secret')]);
        }
    }

    public function test_the_live_account_never_gives_way_to_a_test_key(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'plus');
        Subscription::query()->update(['live' => true]);
        $this->expectExceptionMessage('a test key can’t replace its key');
        app(StripeSetup::class)->connect('sk_test_other');
    }

    public function test_going_live_leaves_what_was_tried_out_behind(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'plus');
        $live = new class extends FakeStripe
        {
            public function isLive(): bool
            {
                return true;
            }
        };
        $this->app->instance(Stripe::class, $live);
        app(StripeSetup::class)->connect('sk_live_abc');
        $this->assertNull(Plans::subscription($this->brand));
        $this->assertSame('free', Plans::of($this->brand)->plan->slug);
        $this->assertTrue(app(Billing::class)->isOpen());
    }

    // ---- events ------------------------------------------------------

    public function test_only_stripe_itself_can_send_events(): void
    {
        $this->connectStripe();
        config(['services.stripe.webhook_secret' => 'whsec_test']);
        $body = json_encode(['id' => 'evt_1', 'type' => 'invoice.paid', 'data' => ['object' => ['customer' => 'cus_1']]]);
        $send = fn (string $header) => $this->call('POST', '/api/v1/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $header], $body);
        $sign = fn (int $at, string $secret) => hash_hmac('sha256', "{$at}.{$body}", $secret);
        $now = time();

        $send('')->assertStatus(400);
        $send("t={$now},v1=".$sign($now, 'whsec_other'))->assertStatus(400);
        $send("t={$now},v0=".$sign($now, 'whsec_test'))->assertStatus(400);
        // A copy of yesterday's.
        $send('t='.($now - 90000).',v1='.$sign($now - 90000, 'whsec_test'))->assertStatus(400);
        // While a secret is changed Stripe signs with both.
        $send("t={$now},v1=".$sign($now, 'whsec_other').',v1='.$sign($now, 'whsec_test'))->assertOk();
        // Before a secret is known nobody can.
        config(['services.stripe.webhook_secret' => null]);
        $send("t={$now},v1=".$sign($now, ''))->assertStatus(400);
    }

    public function test_events_about_strangers_and_of_the_other_mode_are_ignored(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'plus');
        $this->stripeSays('invoice.paid', ['customer' => 'cus_stranger'] + $this->invoice($this->brand));
        config(['services.stripe.webhook_secret' => 'whsec_test']);
        $body = json_encode(['id' => 'evt_live', 'type' => 'invoice.paid', 'livemode' => true, 'data' => ['object' => $this->invoice($this->brand)]]);
        $this->call('POST', '/api/v1/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1='.hash_hmac('sha256', time().'.'.$body, 'whsec_test')], $body)->assertOk();
        Mail::assertNotSent(PlanMail::class);
    }

    public function test_an_event_that_could_not_be_worked_off_comes_again(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'plus');
        $invoice = $this->invoice($this->brand, 6900);
        config(['services.stripe.webhook_secret' => 'whsec_test']);
        $body = json_encode(['id' => 'evt_1', 'type' => 'invoice.paid', 'livemode' => false, 'data' => ['object' => $invoice]]);
        $send = fn () => $this->withoutDefer()->call('POST', '/api/v1/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1='.hash_hmac('sha256', time().'.'.$body, 'whsec_test')], $body);

        $this->stripe->refuse = new StripeException('Down.', 503);
        $this->assertGreaterThanOrEqual(500, $send()->status());
        $send()->assertOk();
        Mail::assertSent(PlanMail::class, 1);
    }

    public function test_two_subscriptions_of_one_brand_are_reported_and_the_dearer_one_counts(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'plus');
        // Two tabs, both paid.
        Plans::subscription($this->brand)->forceFill(['status' => 'canceled'])->save();
        $this->subscribe($this->brand, 'pro');
        $this->assertSame('pro', Plans::of($this->brand)->plan->slug);
        $this->assertSame(1, ErrorReport::query()->count(), ErrorReport::query()->pluck('title')->implode(' | '));
    }
}
