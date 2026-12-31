<?php

namespace Tests\Feature;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Invoice;
use App\Domain\Billing\Period;
use App\Domain\Billing\Plans;
use App\Domain\Billing\PlanSweep;
use App\Domain\Billing\StripeException;
use App\Domain\Billing\StripeSetup;
use App\Models\AdminAction;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\Concerns\PaysWithStripe;
use Tests\TestCase;

/** Admin → Subscriptions and Payments: what our team does to a brand's plan and money at Stripe. */
class BillingDeskTest extends TestCase
{
    use BuildsMarketplace;
    use PaysWithStripe;
    use RefreshDatabase;

    private User $admin;

    private BrandProfile $brand;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->connectStripe();
        $this->admin = $this->makeUser('admin');
        $this->brand = $this->makeBrand();
        $this->brand->forceFill(['business_name' => 'Harbour Kitchen'])->save();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'plus');
        $this->actingAs($this->admin);
    }

    private function kept(int $cents = 6900, string $status = 'paid'): Invoice
    {
        $this->stripeSays($status === 'paid' ? 'invoice.paid' : 'invoice.payment_failed', $this->stripe->post('invoices', $this->invoice($this->brand, $cents, $status)));

        return Invoice::query()->latest('id')->firstOrFail();
    }

    private function change(string $plan, string $when = 'next', string $period = 'month'): void
    {
        $this->post(route('admin.subscriptions.change', $this->brand->user), ['plan_id' => $this->plan($plan)->id, 'period' => $period, 'when' => $when]);
    }

    public function test_the_list_shows_who_has_what_and_finds_it(): void
    {
        $free = $this->makeBrand();
        $free->forceFill(['business_name' => 'Quiet Corner'])->save();
        $this->get(route('admin.subscriptions.index'))->assertOk()->assertSee('Harbour Kitchen')->assertSee('Quiet Corner')->assertSee('€69');
        $this->get(route('admin.subscriptions.index', ['state' => 'paying']))->assertSee('Harbour Kitchen')->assertDontSee('Quiet Corner');
        $this->get(route('admin.subscriptions.index', ['state' => 'free']))->assertSee('Quiet Corner')->assertDontSee('Harbour Kitchen');
        $this->get(route('admin.subscriptions.index', ['q' => 'quiet']))->assertSee('Quiet Corner')->assertDontSee('Harbour Kitchen');
        foreach (['failing', 'later', 'ending', 'none', 'nonsense'] as $state) {
            $this->get(route('admin.subscriptions.index', ['state' => $state]))->assertOk();
        }
        $this->get(route('admin.subscriptions.show', $this->brand->user))->assertOk()->assertSee('Change the plan')->assertSee('settle the difference');
        $this->get(route('admin.subscriptions.show', $free->user))->assertOk()->assertSee('Change the plan')->assertDontSee('settle the difference');
        $this->get(route('admin.subscriptions.show', $this->makeInfluencer()->user))->assertNotFound();
    }

    /** What is tried out in Stripe's test account is no income (user decision 2026-12-31). */
    public function test_test_payments_are_marked_and_never_counted(): void
    {
        $this->kept(6900);
        $sums = fn () => $this->get(route('admin.payments.index'))->assertOk()->viewData('sums')['This month'];
        $this->assertSame('€0', $sums());
        $this->get(route('admin.payments.index'))->assertSee('>Test<', false)->assertSee('are not counted');
        $this->get(route('admin.subscriptions.index'))->assertSee('>Test<', false)->assertSee('are not counted');
        $this->get(route('admin.subscriptions.show', $this->brand->user))->assertSee('>Test<', false);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('without 1 in test mode');

        Plans::subscription($this->brand)->forceFill(['live' => true])->save();
        $this->assertSame('€69', $sums());
        $this->get(route('admin.payments.index'))->assertDontSee('>Test<', false)->assertDontSee('are not counted');
        $this->get(route('admin.dashboard'))->assertDontSee('in test mode');
    }

    public function test_a_plan_changes_up_and_down_for_a_brand_that_pays_nothing(): void
    {
        $free = $this->makeBrand();
        $set = fn (string $plan, ?string $until = null) => $this->post(route('admin.subscriptions.change', $free->user), array_filter(['plan_id' => $this->plan($plan)->id, 'when' => 'end', 'until' => $until]));
        $was = Plans::of($free);
        $this->assertSame(['pro', 'welcome'], [$was->plan->slug, $was->source]);
        $this->get(route('admin.users.edit', [$free->user, 'tab' => 'plan']))->assertOk()->assertSee('Change the plan')->assertSee($was->until->format('Y-m-d'));

        // Down, until its free time would have been over; nothing dearer comes back.
        $set('plus')->assertSessionHas('admin_success');
        $now = Plans::of($free);
        $this->assertSame(['plus', 'set', $was->until->format('d.m.Y')], [$now->plan->slug, $now->source, $now->until->format('d.m.Y')]);
        $this->assertSame(1, Plans::grants($free)->count());

        // Up, until a day of our own; then it is over and they choose themselves.
        $set('pro', now()->addDays(40)->format('Y-m-d'))->assertSessionHas('admin_success');
        $this->assertSame('pro', Plans::of($free)->plan->slug);
        $this->travel(30)->days();
        app(PlanSweep::class)->run();
        $this->assertDatabaseHas('app_notifications', ['user_id' => $free->user_id, 'type' => 'plan_ending']);
        $this->travel(11)->days();
        $this->assertSame('free', Plans::of($free)->source);

        // To the free plan at once, and never to a day that is over.
        $set('pro');
        $set('free')->assertSessionHas('admin_success');
        $this->assertSame('free', Plans::of($free)->source);
        $set('pro', now()->subDay()->format('Y-m-d'))->assertSessionHasErrors('until');
    }

    public function test_a_plan_we_choose_for_a_brand_that_pays_lasts_until_the_paid_time_is_over(): void
    {
        $end = Plans::subscription($this->brand)->renews_at;
        $this->change('pro', 'end');
        $has = Plans::subscription($this->brand);
        $this->assertTrue($has->isEnding(), 'Nothing more is charged');
        $now = Plans::of($this->brand);
        $this->assertSame(['pro', 'set', $end->timestamp], [$now->plan->slug, $now->source, $now->until->timestamp]);

        // Down as well, though they have paid for more, and even to the free plan.
        $this->change('free', 'end');
        $this->assertSame(['free', 'set'], [Plans::of($this->brand)->plan->slug, Plans::of($this->brand)->source]);

        // They go on paying after all: what they pay for counts.
        app(Billing::class)->resume($this->brand);
        $this->assertSame(['plus', 'subscription'], [Plans::of($this->brand)->plan->slug, Plans::of($this->brand)->source]);
    }

    public function test_only_owners_change_a_plan(): void
    {
        $manager = $this->makeUser('admin');
        $manager->forceFill(['admin_role' => 'manager'])->save();
        $this->actingAs($manager)->post(route('admin.subscriptions.change', $this->brand->user), ['plan_id' => $this->plan('pro')->id, 'when' => 'end'])->assertForbidden();
        $this->get(route('admin.subscriptions.show', $this->brand->user))->assertOk()->assertDontSee('Change the plan');
    }

    public function test_another_plan_is_set_at_stripe_and_the_brand_hears_about_it(): void
    {
        $this->change('pro', 'now');
        $this->assertSame(['pro', 9900], [Plans::of($this->brand)->plan->slug, Plans::subscription($this->brand)->price_cents]);
        $this->assertStringContainsString('€99 a month', AppNotification::query()->where('type', 'plan_gift')->sole()->body);
        $this->assertSame('subscriptions.change', AdminAction::query()->latest('id')->value('action'));

        // A cheaper one from the next payment on: what is paid for stays until then.
        $this->change('plus');
        $this->assertSame(['pro', 'plus'], [Plans::of($this->brand)->plan->slug, Plans::subscription($this->brand)->plan->slug]);
        $this->change('plus');
        $this->assertStringContainsString('already', (string) session('admin_error'));

        // Stripe's own words reach the admin, and nothing is changed.
        $this->stripe->refuse = new StripeException('Your card was declined.', 402);
        $this->change('pro', 'now');
        $this->assertSame(['Your card was declined.', 'plus'], [session('admin_error'), Plans::subscription($this->brand)->plan->slug]);
    }

    public function test_a_subscription_ends_with_the_paid_time_and_goes_on_again(): void
    {
        $this->post(route('admin.subscriptions.cancel', $this->brand->user))->assertSessionHas('admin_success');
        $this->assertTrue(Plans::subscription($this->brand)->isEnding());
        $this->get(route('admin.subscriptions.index', ['state' => 'ending']))->assertSee('Harbour Kitchen');
        $this->post(route('admin.subscriptions.resume', $this->brand->user))->assertSessionHas('admin_success');
        $this->assertFalse(Plans::subscription($this->brand)->isEnding());
        $this->post(route('admin.subscriptions.read', $this->brand->user))->assertSessionHas('admin_success');
    }

    public function test_money_goes_back_in_parts_and_never_more_than_was_paid(): void
    {
        $invoice = $this->kept();
        $this->get(route('admin.payments.index'))->assertOk()->assertSee('CE-0001')->assertSee('Harbour Kitchen');
        $this->post(route('admin.payments.refund', $invoice), ['amount' => '20'])->assertSessionHas('admin_success');
        $this->assertSame([2000, 4900], [$invoice->refresh()->refunded_cents, $invoice->left()]);
        $this->assertSame('€20 is on its way back to you', AppNotification::query()->where('type', 'plan_gift')->latest('id')->value('title'));
        $this->post(route('admin.payments.refund', $invoice), ['amount' => '49.01'])->assertSessionHas('admin_error');
        $this->post(route('admin.payments.refund', $invoice), ['amount' => '-1'])->assertSessionHasErrors('amount');
        $this->post(route('admin.payments.refund', $invoice), ['amount' => '49'])->assertSessionHas('admin_success');
        $this->assertSame(0, $invoice->refresh()->left());
        $this->get(route('admin.payments.index', ['state' => 'refunded']))->assertSee('CE-0001');
        $this->get(route('admin.payments.index', ['state' => 'open']))->assertDontSee('CE-0001');
        $this->get(route('admin.payments.index', ['q' => 'harbour']))->assertSee('CE-0001');
    }

    public function test_an_unpaid_invoice_is_tried_again_or_cancelled(): void
    {
        $invoice = $this->kept(6900, 'open');
        $this->post(route('admin.payments.retry', $invoice))->assertSessionHas('admin_success');
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->post(route('admin.payments.retry', $invoice))->assertSessionHas('admin_error');
        $this->post(route('admin.payments.void', $invoice))->assertSessionHas('admin_error');

        $other = $this->kept(6900, 'open');
        $this->post(route('admin.payments.void', $other))->assertSessionHas('admin_success');
        $this->assertSame('void', $other->refresh()->status);
        $this->post(route('admin.payments.refund', $other), ['amount' => '1'])->assertSessionHas('admin_error');
    }

    public function test_a_year_goes_over_to_months_when_it_is_over(): void
    {
        $this->plan('pro')->forceFill(['year_off_kind' => 'percent', 'year_off' => 20])->save();
        app(StripeSetup::class)->connect('sk_test_abc');
        if (! $this->plan('pro')->stripePrice(Plans::subscription($this->brand)->in(), Period::Year)) {
            $this->markTestSkipped('No yearly price in the pretend account.');
        }
        $this->change('pro', 'next', 'year');
        $this->assertSame(Period::Year, Plans::subscription($this->brand)->by());
        $this->change('plus');
        $this->assertSame(['pro', 'plus'], [Plans::subscription($this->brand)->plan->slug, Plans::subscription($this->brand)->next->slug]);
        app(Billing::class)->sync($this->brand);
        $this->get(route('admin.subscriptions.show', $this->brand->user))->assertOk()->assertSee('then Plus by the month');
    }

    public function test_managers_and_support_see_subscriptions_and_change_nothing(): void
    {
        $invoice = $this->kept();
        foreach (['manager', 'support'] as $role) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->makeUser('admin', ['admin_role' => $role]));
            $this->get(route('admin.subscriptions.index'))->assertOk();
            $this->get(route('admin.subscriptions.show', $this->brand->user))->assertOk()->assertDontSee('Another plan')->assertDontSee('Give it back');
            $this->post(route('admin.subscriptions.cancel', $this->brand->user))->assertForbidden();
            $this->change('pro');
            $this->assertSame('plus', Plans::subscription($this->brand)->plan->slug);
            $this->get(route('admin.payments.index'))->assertForbidden();
            $this->post(route('admin.payments.refund', $invoice), ['amount' => '1'])->assertForbidden();
        }
        $this->assertSame(0, $invoice->refresh()->refunded_cents);
    }
}
