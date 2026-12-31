<?php

namespace Tests\Feature;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Currency;
use App\Domain\Billing\Discount;
use App\Domain\Billing\Period;
use App\Domain\Billing\Plan;
use App\Domain\Billing\Plans;
use App\Domain\Billing\PlanSweep;
use App\Http\Controllers\Admin\PlanController;
use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsMarketplace;
use Tests\Concerns\PaysWithStripe;
use Tests\TestCase;

/** A plan paid by the year, for less (user decision 2026-12-30). */
class YearlyTest extends TestCase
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

    /** As the admin's form sends it. @param array<string, mixed> $year */
    private function years(array $year, bool $pounds = true): TestResponse
    {
        $plans = Plan::query()->get()->mapWithKeys(fn (Plan $p) => [$p->id => ['name' => $p->name, 'price' => (string) ($p->price_cents / 100), 'price_gbp' => $pounds ? (['plus' => '59', 'pro' => '85'][$p->slug] ?? '') : '', 'offered' => '1', 'features' => []] + ($p->isFree() ? [] : $year)]);

        return $this->actingAs($this->admin)->post(route('admin.plans.update'), ['plans' => $plans->all()]);
    }

    private function percent(): void
    {
        $this->years(['year_kind' => 'percent', 'year_percent' => '20'])->assertSessionHas('admin_success');
    }

    /** @return array<string, mixed> what was last asked of Stripe there */
    private function lastAsked(string $path): array
    {
        return collect($this->stripe->asked)->last(fn (array $a) => $a[0] === 'post' && str_starts_with($a[1], $path))[2];
    }

    public function test_a_year_saves_percent_an_amount_or_months(): void
    {
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.1.prices.0.year', null);
        $this->percent();
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.0.prices.0.year', null)
            ->assertJsonPath('plans.1.prices.0.year', ['price_cents' => 66240, 'full_cents' => 82800, 'off' => '20%', 'free_months' => null])
            ->assertJsonPath('plans.1.prices.1.year', ['price_cents' => 56640, 'full_cents' => 70800, 'off' => '20%', 'free_months' => null]);
        $this->years(['year_kind' => 'amount', 'year_amount' => '100', 'year_amount_gbp' => '80'])->assertSessionHas('admin_success');
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.1.prices.0.year', ['price_cents' => 72800, 'full_cents' => 82800, 'off' => '€100', 'free_months' => null])
            ->assertJsonPath('plans.1.prices.1.year.off', '£80');
        $this->years(['year_kind' => 'months', 'year_months' => '2'])->assertSessionHas('admin_success');
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.1.prices.0.year', ['price_cents' => 69000, 'full_cents' => 82800, 'off' => null, 'free_months' => 2]);
        $this->actingAs($this->admin)->get(route('admin.plans.index'))->assertOk()->assertSee('€690 or £590 a year.');

        // An amount has to be there in every currency, and to leave something to pay.
        $this->years(['year_kind' => 'amount', 'year_amount' => '100'])->assertSessionHas('admin_error');
        $this->years(['year_kind' => 'amount', 'year_amount' => '800', 'year_amount_gbp' => '10'])->assertSessionHas('admin_error');
        $this->years(['year_kind' => 'percent', 'year_percent' => '90'])->assertSessionHasErrors();
        $this->assertSame('months', $this->plan('plus')->year_off_kind);
    }

    public function test_stripe_has_a_product_of_its_own_for_years(): void
    {
        $this->percent();
        $plus = $this->plan('plus');
        $this->assertNotSame($plus->stripe_product_id, $plus->stripe_year_product_id);
        $price = $this->stripe->get("prices/{$plus->stripe_year_gbp_price_id}");
        $this->assertSame(['gbp', 56640, 'year'], [$price['currency'], $price['unit_amount'], $price['recurring']['interval']]);
        $this->assertCount(4, $this->lastAsked('billing_portal/configurations')['features']['subscription_update']['products']);
        // Without years again nobody can choose one.
        $this->years([])->assertSessionHas('admin_success');
        $this->assertFalse($this->plan('plus')->canBeBought(Currency::Eur, Period::Year));
        $this->assertNull($this->plan('plus')->stripe_year_price_id);
    }

    public function test_a_brand_pays_a_year_at_once(): void
    {
        $this->percent();
        // One on months is there too: it is not for years.
        Discount::query()->create(['name' => 'Launch', 'percent' => 50, 'months' => 3, 'plan_ids' => [$this->plan('plus')->id], 'for_new' => true, 'for_first' => true, 'for_existing' => true, 'starts_at' => now()->subDay()]);
        $this->actingAs($this->brand->user)->postJson('/api/v1/house/plan/checkout', ['plan' => 'plus', 'period' => 'year'])->assertOk();
        $asked = $this->lastAsked('checkout/sessions');
        $this->assertSame($this->plan('plus')->stripe_year_price_id, $asked['line_items'][0]['price']);
        $this->assertArrayNotHasKey('discounts', $asked);
        $this->postJson('/api/v1/house/plan/refresh')->assertOk()
            ->assertJsonPath('subscription.period', 'year')->assertJsonPath('subscription.price_cents', 66240)->assertJsonPath('subscription.next', null)->assertJsonPath('subscription.sale', null)
            ->assertJsonPath('subscription.renews_at', now()->addYear()->toIso8601String())->assertJsonPath('current.slug', 'plus');
        // A test payment is no income (user decision 2026-12-31).
        $this->assertSame(['€0', 0, 1], [PlanController::income()['money'], PlanController::income()['paying'], PlanController::income()['tests']]);
        Plans::subscription($this->brand)->forceFill(['live' => true])->save();
        $this->assertSame('€55.20', PlanController::income()['money']);
        app(PlanSweep::class)->run();
        $this->assertNull(Plans::subscription($this->brand)->discount_id);
    }

    public function test_from_months_to_a_year_is_confirmed_at_stripe(): void
    {
        $this->percent();
        $this->subscribe($this->brand, 'plus');
        $this->actingAs($this->brand->user)->postJson('/api/v1/house/plan/change', ['plan' => 'plus', 'period' => 'year'])->assertOk()->assertJsonPath('url', fn ($url) => str_contains((string) $url, 'changed=plan'));
        $this->getJson('/api/v1/house/plan')->assertOk();
        app(Billing::class)->sync($this->brand);
        $this->assertSame(Period::Year, Plans::subscription($this->brand)->by());
    }

    public function test_out_of_a_paid_year_the_months_begin_when_it_is_over(): void
    {
        $this->percent();
        $this->subscribe($this->brand, 'pro', by: Period::Year);
        $ends = now()->addYear();
        $this->actingAs($this->brand->user)->postJson('/api/v1/house/plan/change', ['plan' => 'plus', 'period' => 'month'])->assertOk()->assertJsonPath('url', null);
        $this->getJson('/api/v1/house/plan')->assertJsonPath('subscription.slug', 'pro')->assertJsonPath('subscription.period', 'year')->assertJsonPath('subscription.next', ['plan' => 'Plus', 'slug' => 'plus']);
        app(PlanSweep::class)->run();
        $this->assertNotNull(Plans::subscription($this->brand)->next_plan_id);

        // Nearly over: Stripe hears of it, and nothing is charged before the end.
        $this->travelTo($ends->copy()->subDays(3));
        app(PlanSweep::class)->run();
        $has = Plans::subscription($this->brand);
        $this->assertSame(['plus', Period::Month, null], [$has->plan->slug, $has->by(), $has->next_plan_id]);
        $this->assertSame($ends->timestamp, $this->lastAsked('subscriptions/')['trial_end']);
        $this->assertSame('pro', Plans::of($this->brand)->plan->slug);
        $this->travelTo($ends->copy()->addMinute());
        $this->assertSame('plus', Plans::of($this->brand)->plan->slug);
    }

    public function test_choosing_the_year_again_takes_it_back(): void
    {
        $this->percent();
        $this->subscribe($this->brand, 'plus', by: Period::Year);
        $change = fn (string $plan, string $by) => $this->actingAs($this->brand->user)->postJson('/api/v1/house/plan/change', ['plan' => $plan, 'period' => $by])->assertOk();
        $change('plus', 'month')->assertJsonPath('url', null);
        $this->stripe->asked = [];
        $change('plus', 'year')->assertJsonPath('url', null);
        $this->assertNull(Plans::subscription($this->brand)->next_plan_id);
        $this->assertSame([], array_filter($this->stripe->asked, fn (array $a) => $a[0] === 'post'));
        // A dearer one begins at once, also by the month.
        $change('pro', 'month')->assertJsonPath('url', fn ($url) => $url !== null);
    }

    public function test_free_months_come_after_the_paid_year(): void
    {
        $this->percent();
        $this->subscribe($this->brand, 'plus', by: Period::Year);
        $ends = now()->addYear();
        $this->stripe->asked = [];
        $grant = app(Billing::class)->giveMonths($this->brand, $this->plan('pro'), 2, 'gift');
        $this->assertSame([], array_filter($this->stripe->asked, fn (array $a) => $a[0] === 'post'), 'nothing is free before the year is over');
        $this->assertTrue($grant->starts_at->equalTo($ends));
        $this->assertSame('plus', $grant->plan->slug);
        $this->travelTo($ends->copy()->subDays(2));
        app(PlanSweep::class)->run();
        $this->assertSame($ends->copy()->addMonthsNoOverflow(2)->timestamp, $this->lastAsked('subscriptions/')['trial_end']);
        $this->assertSame([0, Period::Year], [Plans::subscription($this->brand)->free_months, Plans::subscription($this->brand)->by()]);
    }
}
