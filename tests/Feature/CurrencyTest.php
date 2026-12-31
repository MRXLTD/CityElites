<?php

namespace Tests\Feature;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Currency;
use App\Domain\Billing\Discount;
use App\Domain\Billing\Plan;
use App\Domain\Billing\Plans;
use App\Mail\PlanMail;
use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\Concerns\PaysWithStripe;
use Tests\TestCase;

/** Euro or British Pound: chosen with the first paid plan, and kept (user decision 2026-12-30). */
class CurrencyTest extends TestCase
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
        $this->travel(1)->hours();
    }

    /** As the admin's form sends it. @param array<string, string> $pounds */
    private function prices(array $pounds): \Illuminate\Testing\TestResponse
    {
        $plans = Plan::query()->get()->mapWithKeys(fn (Plan $p) => [$p->id => ['name' => $p->name, 'price' => (string) ($p->price_cents / 100), 'price_gbp' => $pounds[$p->slug] ?? '', 'offered' => '1', 'features' => []]]);

        return $this->actingAs($this->admin)->post(route('admin.plans.update'), ['plans' => $plans->all()]);
    }

    private function pounds(): void
    {
        $this->prices(['plus' => '59', 'pro' => '85'])->assertSessionHas('admin_success');
    }

    public function test_pounds_are_offered_once_every_plan_has_a_price_in_them(): void
    {
        $this->getJson('/api/v1/plans')->assertJsonPath('currencies', ['eur'])->assertJsonCount(1, 'plans.1.prices');
        $this->prices(['plus' => '59'])->assertSessionHas('admin_success');
        $this->getJson('/api/v1/plans')->assertJsonPath('currencies', ['eur']);
        $this->pounds();
        $this->getJson('/api/v1/plans')->assertJsonPath('currencies', ['eur', 'gbp'])
            ->assertJsonPath('plans.0.prices.1', ['currency' => 'gbp', 'price_cents' => 0, 'vat_percent' => 20, 'sale' => null, 'year' => null])
            ->assertJsonPath('plans.1.price_cents', 6900)
            ->assertJsonPath('plans.1.prices.1', ['currency' => 'gbp', 'price_cents' => 5900, 'vat_percent' => 20, 'sale' => null, 'year' => null]);
        // Each has a price of its own at Stripe, and saving again makes no other.
        $plus = $this->plan('plus');
        $this->assertSame(['gbp', 5900], array_values(array_intersect_key($this->stripe->get("prices/{$plus->stripe_gbp_price_id}"), ['currency' => 1, 'unit_amount' => 1])));
        $this->stripe->asked = [];
        $this->pounds();
        $this->assertSame([], array_filter($this->stripe->asked, fn (array $a) => $a[0] === 'post' && $a[1] === 'prices'));
        $change = collect($this->stripe->asked)->last(fn (array $a) => isset($a[2]['features']['subscription_update']['products']));
        $this->assertSame([$plus->stripe_price_id, $plus->stripe_gbp_price_id], $change[2]['features']['subscription_update']['products'][0]['prices']);
        $this->actingAs($this->admin)->get(route('admin.plans.index'))->assertOk()->assertSee('stay with it')->assertSee('value="59"', false);
    }

    public function test_the_first_paid_plan_decides_the_currency_for_good(): void
    {
        $this->pounds();
        $as = fn () => $this->actingAs($this->brand->user);
        $as()->getJson('/api/v1/house/plan')->assertJsonPath('currency', 'eur')->assertJsonPath('currencies', ['eur', 'gbp']);
        $as()->postJson('/api/v1/house/plan/checkout', ['plan' => 'plus', 'currency' => 'usd'])->assertJsonValidationErrorFor('currency');
        $as()->postJson('/api/v1/house/plan/checkout', ['plan' => 'plus', 'currency' => 'gbp'])->assertOk();
        $paid = app(Billing::class)->sync($this->brand);
        $this->assertSame([Currency::Gbp, 5900], [$paid->in(), $paid->pays()]);
        $as()->getJson('/api/v1/house/plan')->assertJsonPath('currency', 'gbp')->assertJsonPath('currencies', ['gbp'])
            ->assertJsonPath('subscription.price_cents', 5900)->assertJsonPath('plans.2.price_cents', 8500)->assertJsonCount(1, 'plans.2.prices');

        // Another plan, and one after it was over: still pounds, whatever is asked for.
        $as()->postJson('/api/v1/house/plan/change', ['plan' => 'pro'])->assertOk();
        $this->assertSame([Currency::Gbp, 8500], [app(Billing::class)->sync($this->brand)->in(), Plans::subscription($this->brand)->pays()]);
        app(Billing::class)->end($this->brand);
        $this->travel(1)->days();
        $as()->postJson('/api/v1/house/plan/checkout', ['plan' => 'plus', 'currency' => 'eur'])->assertOk();
        $session = collect($this->stripe->asked)->last(fn (array $a) => $a[1] === 'checkout/sessions');
        $this->assertSame($this->plan('plus')->stripe_gbp_price_id, $session[2]['line_items'][0]['price']);
        $this->assertFalse($session[2]['adaptive_pricing']['enabled']);
    }

    public function test_a_page_that_was_only_opened_decides_nothing(): void
    {
        $this->pounds();
        \App\Domain\Billing\Subscription::query()->create(['brand_profile_id' => $this->brand->id, 'stripe_customer_id' => 'cus_x', 'checkout_id' => 'cs_x', 'live' => false]);
        $this->assertNull(Plans::currencyOf($this->brand));
        $this->actingAs($this->brand->user)->getJson('/api/v1/house/plan')->assertJsonPath('currencies', ['eur', 'gbp']);
    }

    public function test_an_amount_off_has_one_in_pounds_too(): void
    {
        $this->pounds();
        $form = ['name' => 'Ten off', 'off' => '10', 'unit' => 'euro', 'months' => '', 'until' => '', 'who' => ['new', 'first', 'existing'], 'plans' => [$this->plan('plus')->id]];
        $this->actingAs($this->admin)->post(route('admin.plans.discounts.store'), $form)->assertSessionHasErrors('off_gbp');
        $this->actingAs($this->admin)->post(route('admin.plans.discounts.store'), ['off_gbp' => '60'] + $form)->assertSessionHas('admin_error');
        $this->actingAs($this->admin)->post(route('admin.plans.discounts.store'), ['off_gbp' => '9'] + $form)->assertSessionHas('admin_success');
        $this->assertSame(['€10', '£9'], [Discount::query()->sole()->off(), Discount::query()->sole()->off(Currency::Gbp)]);
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.1.sale.price_cents', 5900)->assertJsonPath('plans.1.prices.1.sale.price_cents', 5000)->assertJsonPath('plans.1.prices.1.sale.off', '£9');
        $this->subscribe($this->brand, 'plus', Currency::Gbp);
        $this->assertSame(5000, Plans::subscription($this->brand)->pays());
        $coupon = collect($this->stripe->asked)->last(fn (array $a) => $a[1] === 'coupons');
        // Stripe takes a coupon in euros off nothing that costs pounds (seen in its sandbox).
        $this->assertSame(['gbp', 900, Discount::query()->sole()->code.'-GBP-ALWAYS'], [$coupon[2]['currency'], $coupon[2]['amount_off'], $coupon[2]['id']]);
        $this->assertSame(Discount::query()->sole()->id, Plans::subscription($this->brand)->discount_id);
    }

    public function test_the_admin_adds_up_each_currency_for_itself_and_keeps_prices_brands_pay(): void
    {
        $this->pounds();
        $this->subscribe($this->brand, 'plus', Currency::Gbp);
        $this->subscribe($this->withoutFreeTime($this->makeBrand()), 'pro');
        \App\Domain\Billing\Subscription::query()->update(['live' => true]);
        $this->actingAs($this->admin)->get(route('admin.subscriptions.index'))->assertSee('€99 + £59')->assertDontSee('an earlier price');
        $this->prices(['pro' => '85'])->assertSessionHas('admin_error');
        $this->assertSame(5900, $this->plan('plus')->price_gbp_cents);
    }

    public function test_invoices_and_their_email_name_the_pounds(): void
    {
        $this->pounds();
        $this->subscribe($this->brand, 'plus', Currency::Gbp);
        $this->stripeSays('invoice.paid', ['currency' => 'gbp'] + $this->invoice($this->brand, 5900));
        Mail::assertSent(PlanMail::class, fn (PlanMail $m) => $m->facts['Amount'] === '£59');
        $this->actingAs($this->brand->user)->getJson('/api/v1/house/plan')->assertJsonPath('invoices.0.currency', 'gbp')->assertJsonPath('invoices.0.total_cents', 5900);
    }
}
