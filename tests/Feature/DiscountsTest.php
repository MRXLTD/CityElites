<?php

namespace Tests\Feature;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Discount;
use App\Domain\Billing\Feature;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanGrant;
use App\Domain\Billing\Plans;
use App\Domain\Billing\PlanSweep;
use App\Domain\Billing\Stripe;
use App\Domain\Billing\StripeException;
use App\Domain\Billing\StripeSetup;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\User;
use App\Support\Options;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\Concerns\PaysWithStripe;
use Tests\TestCase;

/** Discounts on plans, and a free plan that gets a price (user decision 2026-12-30). */
class DiscountsTest extends TestCase
{
    use BuildsMarketplace;
    use PaysWithStripe;
    use RefreshDatabase;

    private User $admin;

    private BrandProfile $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Mail::fake();
        $this->freezeSecond();
        $this->admin = $this->makeUser('admin');
        $this->brand = $this->withoutFreeTime($this->makeBrand());
        $this->connectStripe();
        // It was here before any discount.
        $this->travel(1)->hours();
    }

    /** As the admin's form sends it. @param array<string, mixed> $with */
    private function start(array $with = []): Discount
    {
        $this->actingAs($this->admin)->post(route('admin.plans.discounts.store'), $with + [
            'name' => 'Opening offer', 'off' => '20', 'unit' => 'percent', 'months' => '3', 'until' => now()->addDays(10)->format('Y-m-d'),
            'who' => ['new', 'first'], 'plans' => [$this->plan('plus')->id, $this->plan('pro')->id],
        ])->assertSessionHas('admin_success');

        return Discount::query()->latest('id')->firstOrFail();
    }

    private function sale(BrandProfile $brand, string $slug): ?array
    {
        return collect($this->actingAs($brand->user)->getJson('/api/v1/house/plan')->assertOk()->json('plans'))->firstWhere('slug', $slug)['sale'];
    }

    public function test_the_price_list_shows_what_new_brands_pay(): void
    {
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.1.sale', null);
        $d = $this->start();
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.0.sale', null)->assertJsonPath('plans.1.price_cents', 6900)
            ->assertJsonPath('plans.1.sale', ['price_cents' => 5520, 'off' => '20%', 'months' => 3, 'until' => $d->ends_at->toIso8601String()])->assertJsonPath('plans.2.sale.price_cents', 7920);
        // The better of two; over at the end of its last day.
        $this->start(['name' => 'Ten euros', 'off' => '10', 'unit' => 'euro', 'months' => '', 'until' => '', 'plans' => [$this->plan('plus')->id]]);
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.1.sale.price_cents', 5520);
        $this->travelTo($d->ends_at->addMinute());
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.1.sale', ['price_cents' => 5900, 'off' => '€10', 'months' => null, 'until' => null])->assertJsonPath('plans.2.sale', null);
    }

    public function test_each_group_gets_what_is_meant_for_it(): void
    {
        $paying = $this->withoutFreeTime($this->makeBrand());
        $this->subscribe($paying, 'plus');
        foreach (['new' => [true, false, false], 'first' => [false, true, false], 'existing' => [false, false, true]] as $who => $gets) {
            $this->travel(1)->minutes();
            $d = $this->start(['who' => [$who]]);
            $new = $this->makeBrand();
            $new->forceFill(['created_at' => now()])->save();
            $this->assertSame($gets, [$this->sale($new, 'pro') !== null, $this->sale($this->brand, 'pro') !== null, $this->sale($paying, 'pro') !== null], $who);
            $this->assertSame($who === 'new', $this->getJson('/api/v1/plans')->json('plans.2.sale') !== null);
            $this->actingAs($this->admin)->delete(route('admin.plans.discounts.end', $d))->assertSessionHas('admin_success');
            $this->assertNull($this->sale($new, 'pro'));
        }
    }

    public function test_it_is_a_coupon_at_the_checkout_and_lasts_for_so_many_payments(): void
    {
        $this->start();
        $this->subscribe($this->brand, 'plus');
        $asked = collect($this->stripe->asked)->firstWhere(1, 'checkout/sessions')[2];
        $coupon = $this->stripe->get('coupons/'.$asked['discounts'][0]['coupon']);
        $this->assertSame([20, 'repeating', 3, 'Opening offer', [$this->plan('plus')->stripe_product_id, $this->plan('pro')->stripe_product_id]], [$coupon['percent_off'], $coupon['duration'], $coupon['duration_in_months'], $coupon['name'], $coupon['applies_to']['products']]);
        $this->assertStringContainsString('€55.20 a month from '.now()->format('d.m.Y').'. From '.now()->addMonthsNoOverflow(3)->format('d.m.Y').' it’s €69 a month.', $asked['custom_text']['submit']['message']);

        // They read what they pay, and until when.
        $this->actingAs($this->brand->user)->getJson('/api/v1/house/plan')->assertJsonPath('subscription.price_cents', 6900)
            ->assertJsonPath('subscription.sale.price_cents', 5520)->assertJsonPath('subscription.sale.until', now()->addMonthsNoOverflow(3)->toIso8601String());
        // It goes with them to a dearer plan, without a second coupon.
        $this->postJson('/api/v1/house/plan/change', ['plan' => 'pro'])->assertOk();
        $flow = collect($this->stripe->asked)->last(fn (array $a) => $a[1] === 'billing_portal/sessions')[2];
        $this->assertArrayNotHasKey('discounts', $flow['flow_data']['subscription_update_confirm']);
        $this->postJson('/api/v1/house/plan/refresh')->assertJsonPath('subscription.sale.price_cents', 7920);

        // Once and never again: ended and back, they pay in full.
        app(Billing::class)->end($this->brand);
        $this->start(['who' => ['existing']]);
        Discount::query()->latest('id')->first()->update(['ends_at' => now()]);
        $this->assertNull($this->sale($this->brand, 'plus'));
    }

    /** Free months first: the coupon runs from today, so it lasts for them as well. */
    public function test_free_months_do_not_use_it_up(): void
    {
        $d = $this->start();
        PlanGrant::query()->create(['brand_profile_id' => $this->brand->id, 'plan_id' => $this->plan('pro')->id, 'reason' => 'welcome', 'starts_at' => now(), 'ends_at' => $free = now()->addDays(70)]);
        $this->subscribe($this->brand, 'pro');
        $has = Plans::subscription($this->brand);
        $this->assertSame([$d->id, 7920, $free->copy()->addMonthsNoOverflow(3)->timestamp], [$has->discount_id, $has->sale_cents, $has->sale_until->timestamp]);
        // A month from us moves everything on by a month.
        app(Billing::class)->giveMonths($this->brand, $this->plan('pro'), 1, 'gift');
        $has = Plans::subscription($this->brand);
        $this->assertSame($free->copy()->addMonthsNoOverflow(1)->timestamp, $has->renews_at->timestamp);
        $this->assertEqualsWithDelta($free->copy()->addMonthsNoOverflow(4)->timestamp, $has->sale_until->timestamp, 86400 * 3);
        $this->assertTrue($has->hasSale());
    }

    /** Whatever the day, the last payment that is promised is in and the one after it isn't. */
    public function test_the_months_of_a_coupon(): void
    {
        $d = new Discount(['months' => 3]);
        // Paid at once, and the clock goes on while we ask Stripe.
        $first = now();
        $this->travel(2)->seconds();
        $this->assertSame(3, $d->lasts($first));
        foreach (['2027-01-31 10:00', '2027-02-28 23:59', '2027-03-01 00:00', '2027-05-14 12:00', '2028-02-29 08:00'] as $day) {
            $this->travelTo(Carbon::parse($day));
            foreach ([0, 1, 2, 15, 27, 28, 30, 31, 45, 59, 89, 90, 92, 200] as $free) {
                $first = now()->addDays($free);
                $ends = now()->addMonthsNoOverflow($d->lasts($first));
                $this->assertTrue($ends->gt($first->copy()->addMonthsNoOverflow(2)), "{$day} and {$free} days free: the third payment is missing");
                // At the ends of months a few days too many, never a month.
                $this->assertTrue($ends->lte($first->copy()->addMonthsNoOverflow(3)->addDays(3)), "{$day} and {$free} days free: a payment too many");
            }
        }
    }

    public function test_brands_that_pay_get_it_on_their_subscription_and_hear_about_it(): void
    {
        $this->subscribe($this->brand, 'plus');
        $this->travel(5)->days();
        $renews = Plans::subscription($this->brand)->renews_at;
        // Stripe is away: the sweep tries again.
        $this->stripe->refuse = new StripeException('Away.', 500);
        $this->start(['who' => ['existing'], 'months' => '2']);
        $this->assertNull(Plans::subscription($this->brand)->sale_cents);
        app(PlanSweep::class)->run();
        $has = Plans::subscription($this->brand);
        $this->assertSame([5520, $renews->copy()->addMonthsNoOverflow(2)->timestamp], [$has->sale_cents, $has->sale_until->timestamp]);
        $this->assertSame('20% off Plus', AppNotification::query()->where('type', 'plan_gift')->sole()->title);
        // Not twice, and not again when it has run out.
        app(PlanSweep::class)->run();
        $this->assertSame(1, AppNotification::query()->where('type', 'plan_gift')->count());
        $this->actingAs($this->admin)->get(route('admin.plans.discounts'))->assertOk()->assertSee('20% for 2 payments')->assertSee('1 brand');
        $this->get(route('admin.subscriptions.index'))->assertSee('€55.20');
        $this->assertSame(['months' => null, 'until' => null], collect($this->sale($this->brand, 'plus'))->only(['months', 'until'])->all());
    }

    public function test_a_discount_that_lasts_longer_is_not_cut_short(): void
    {
        $long = $this->start(['months' => '']);
        $this->subscribe($this->brand, 'plus');
        $this->start(['who' => ['existing'], 'off' => '50', 'months' => '1', 'until' => '']);
        $this->assertSame([$long->id, 5520], [Plans::subscription($this->brand)->discount_id, Plans::subscription($this->brand)->pays()]);
        $better = $this->start(['who' => ['existing'], 'off' => '30', 'months' => '']);
        $this->assertSame($better->id, Plans::subscription($this->brand)->discount_id);
    }

    public function test_a_plan_the_discount_is_not_for_costs_what_it_does(): void
    {
        $this->start(['plans' => [$this->plan('plus')->id]]);
        $this->subscribe($this->brand, 'plus');
        $this->assertNull($this->sale($this->brand, 'pro'));
        app(Billing::class)->change($this->brand, $this->plan('pro'));
        $has = app(Billing::class)->sync($this->brand);
        $this->assertSame([9900, null], [$has->pays(), $has->sale_cents]);
    }

    public function test_the_form_refuses_what_cannot_be(): void
    {
        $this->actingAs($this->admin);
        $all = ['name' => 'X', 'off' => '20', 'unit' => 'percent', 'months' => '3', 'who' => ['new'], 'plans' => [$this->plan('plus')->id]];
        $this->post(route('admin.plans.discounts.store'), ['off' => '120'] + $all)->assertSessionHasErrors('off');
        $this->post(route('admin.plans.discounts.store'), ['who' => []] + $all)->assertSessionHasErrors('who');
        $this->post(route('admin.plans.discounts.store'), ['off' => '70', 'unit' => 'euro'] + $all)->assertSessionHas('admin_error');
        $this->post(route('admin.plans.discounts.store'), ['off' => '68.80', 'unit' => 'euro'] + $all)->assertSessionHas('admin_error');
        $this->post(route('admin.plans.discounts.store'), ['until' => now()->subDay()->format('Y-m-d')] + $all)->assertSessionHasErrors('until');
        $this->assertSame(0, Discount::query()->count());
        $this->actingAs($this->makeUser('admin', ['admin_role' => 'manager']))->post(route('admin.plans.discounts.store'), $all)->assertForbidden();
    }

    // ---- a price for the free plan -----------------------------------

    /** @param array<string, string> $prices */
    private function save(array $prices): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.plans.update'), ['plans' => Plan::query()->get()->mapWithKeys(fn (Plan $p) => [$p->id => [
            'name' => $p->slug === 'free' ? 'Starter' : $p->name, 'price' => $prices[$p->slug] ?? (string) ($p->price_cents / 100), 'offered' => '1',
            'features' => collect(Feature::cases())->mapWithKeys(fn (Feature $f) => [$f->value => ['on' => '1']])->all(),
        ]])->all()]);
    }

    public function test_the_free_plan_can_get_a_price(): void
    {
        $this->brand->forceFill(['approved_at' => now()])->save();
        $this->withoutFreeTime($this->brand);
        $this->save(['free' => '19'])->assertSessionHas('admin_success', fn (string $s) => str_contains($s, '1 brand keeps Starter for another month') ?: throw new \RuntimeException($s));
        $starter = $this->plan('free');
        $this->assertSame(['Starter', 1900, true], [$starter->name, $starter->price_cents, $starter->canBeBought()]);

        // They keep it for a month and are told; then they are without a plan, and what they have stays.
        $now = Plans::of($this->brand);
        $this->assertSame(['free', 'notice', now()->addMonthNoOverflow()->timestamp], [$now->plan->slug, $now->source, $now->until->timestamp]);
        $this->assertStringStartsWith('Starter costs €19 a month from', AppNotification::query()->where('user_id', $this->brand->user_id)->where('type', 'plan_ending')->sole()->title);
        $this->travelTo($now->until->addMinute());
        $this->actingAs($this->brand->user)->getJson('/api/v1/house/plan')->assertOk()->assertJsonPath('current.slug', 'none')->assertJsonPath('current.name', 'No plan')->assertJsonPath('plans.0.buyable', true);
        $this->getJson('/api/v1/house/club')->assertForbidden()->assertJsonPath('error.code', 'plan_limit')->assertJsonPath('error.message', 'This isn’t possible while your brand is without a plan.');
        app(PlanSweep::class)->run();
        $this->assertSame('Your free time is over', AppNotification::query()->where('user_id', $this->brand->user_id)->where('type', 'plan_ended')->sole()->title);
        $this->subscribe($this->brand, 'free');
        $this->assertSame(['free', 'subscription'], [Plans::of($this->brand)->plan->slug, Plans::of($this->brand)->source]);
        $this->actingAs($this->admin)->get(route('admin.plans.discounts'))->assertOk();

        // Somebody pays for it: it can't be free again, and two never are.
        $this->save(['free' => '0'])->assertSessionHas('admin_error', fn (string $s) => str_contains($s, 'Brands pay for Starter'));
        app(Billing::class)->end($this->brand);
        $this->save(['free' => '0', 'plus' => '0'])->assertSessionHas('admin_error');
        $this->save(['free' => '0.40'])->assertSessionHasErrors();
        $this->save(['free' => '0'])->assertSessionHas('admin_success');
        $this->assertSame('free', Plans::of($this->brand)->plan->slug);
        $this->assertFalse($this->plan('free')->canBeBought());
        $this->assertFalse($this->stripe->get('products/'.$this->plan('free')->stripe_product_id)['active']);
    }

    public function test_the_account_from_before_sends_nothing_any_more(): void
    {
        $old = Options::get('stripe.webhook');
        $this->assertNotNull($old);
        app(StripeSetup::class)->connect('sk_test_other');
        $this->assertNotSame($old, Options::get('stripe.webhook'));
        $this->assertCount(1, $this->app->make(Stripe::class)->get('webhook_endpoints')['data']);
        $this->assertTrue(collect($this->stripe->asked)->contains(fn (array $a) => $a[0] === 'delete' && $a[1] === "webhook_endpoints/{$old}"));
    }
}
