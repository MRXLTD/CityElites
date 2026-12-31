<?php

namespace Tests\Feature;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanGrant;
use App\Domain\Billing\Plans;
use App\Domain\Billing\StripeException;
use App\Domain\Billing\Subscription;
use App\Models\AdminAction;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\Concerns\PaysWithStripe;
use Tests\TestCase;

/** Admin → Plans, and a brand's plan on its own page. */
class AdminPlansTest extends TestCase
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
        $this->admin = $this->makeUser('admin');
        $this->brand = $this->makeBrand();
        $this->brand->forceFill(['business_name' => 'Harbour Kitchen'])->save();
    }

    /** The form as the page sends it: everything on, no limits. @param array<string, array<string, mixed>> $changes by the plan's short name */
    private function form(array $changes = []): array
    {
        return ['plans' => Plan::query()->get()->mapWithKeys(fn (Plan $p) => [$p->id => array_replace_recursive([
            'name' => $p->name, 'tagline' => $p->tagline, ...($p->isFree() ? [] : ['price' => (string) ($p->price_cents / 100), 'offered' => '1']),
            'features' => collect(Feature::cases())->mapWithKeys(fn (Feature $f) => [$f->value => ['on' => '1', 'limit' => '']])->all(),
        ], $changes[$p->slug] ?? [])])->all()];
    }

    /** How much VAT is in the prices, for the one without it in small print (user decision 2026-12-31). */
    public function test_the_vat_that_is_in_the_prices_is_set_here(): void
    {
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.1.prices.0.vat_percent', 21);
        $this->actingAs($this->admin)->get(route('admin.plans.index'))->assertOk()->assertSee('name="vat[eur]" value="21"', false)->assertSee('name="vat[gbp]" value="20"', false);
        $this->post(route('admin.plans.update'), $this->form() + ['vat' => ['eur' => '25.5', 'gbp' => '0']])->assertSessionHas('admin_success');
        $this->getJson('/api/v1/plans')->assertJsonPath('plans.1.prices.0.vat_percent', 25.5);
        $this->post(route('admin.plans.update'), $this->form() + ['vat' => ['eur' => '90']])->assertSessionHasErrors('vat.eur');
    }

    public function test_the_page_shows_what_plans_cost_and_include(): void
    {
        $this->actingAs($this->admin)->get(route('admin.plans.index'))->assertOk()
            ->assertSee('Live invitations')->assertSee('Bookings a month')->assertSee('No limit')->assertSee('value="69"', false)->assertSee('value="99"', false);
        $this->get(route('admin.plans.stripe'))->assertOk()->assertSee('Not connected');
        // Saved without a change it stays as it was: everything in every plan.
        $this->post(route('admin.plans.update'), $this->form())->assertSessionHas('admin_success');
        $this->assertTrue(Plan::query()->get()->every(fn (Plan $p) => $p->isComplete() && $p->features === null));
        $this->assertSame([0, 6900, 9900], Plan::query()->inOrder()->pluck('price_cents')->all());
    }

    public function test_names_prices_features_and_limits_change_for_everybody_at_once(): void
    {
        $this->withoutFreeTime($this->brand);
        $form = $this->form(['free' => ['name' => 'Start', 'features' => ['live_invitations' => ['limit' => '2']]], 'plus' => ['price' => '74.50', 'tagline' => 'For one place']]);
        $free = $this->plan('free')->id;
        unset($form['plans'][$free]['features']['club']['on'], $form['plans'][$this->plan('pro')->id]['offered']);
        $this->actingAs($this->admin)->post(route('admin.plans.update'), $form)->assertSessionHas('admin_success');

        $this->assertSame(['Start', 7450, 'For one place', false], [$this->plan('free')->name, $this->plan('plus')->price_cents, $this->plan('plus')->tagline, $this->plan('pro')->offered]);
        $this->assertSame([2, false, true], [$this->plan('free')->limit(Feature::LiveInvitations), $this->plan('free')->includes(Feature::Club), $this->plan('free')->includes(Feature::Team)]);
        $this->assertFalse(Plans::allows($this->brand, Feature::Club));
        $this->assertSame('plans.update', AdminAction::query()->latest('id')->value('action'));

        // The free plan is always there; what happens when it gets a price is in DiscountsTest.
        unset($form['plans'][$free]['offered']);
        $this->post(route('admin.plans.update'), $form);
        $this->assertSame([0, true], [$this->plan('free')->price_cents, $this->plan('free')->offered]);
        $this->post(route('admin.plans.update'), $this->form(['plus' => ['name' => '']]))->assertSessionHasErrors();
        $this->post(route('admin.plans.update'), $this->form(['plus' => ['price' => '0.50']]))->assertSessionHasErrors();
        $this->post(route('admin.plans.update'), $this->form(['plus' => ['features' => ['team' => ['limit' => '0']]]]))->assertSessionHasErrors();
    }

    public function test_a_plan_can_be_added_and_only_an_unused_one_removed(): void
    {
        $this->actingAs($this->admin)->post(route('admin.plans.store'), ['name' => 'Group', 'price' => '249', 'tagline' => 'For several places'])->assertSessionHas('admin_success');
        $group = $this->plan('group');
        $this->assertSame([24900, true, 'Group'], [$group->price_cents, $group->isComplete(), Plan::query()->inOrder()->get()->last()->name]);
        $this->delete(route('admin.plans.destroy', $group))->assertSessionHas('admin_success');
        $this->assertNull(Plan::query()->where('slug', 'group')->first());

        // The brand has free months on Pro.
        $this->delete(route('admin.plans.destroy', $this->plan('pro')))->assertSessionHas('admin_error');
        $this->delete(route('admin.plans.destroy', $this->plan('free')))->assertSessionHas('admin_error');
        $this->assertSame(3, Plan::query()->count());
    }

    public function test_free_months_are_set_here(): void
    {
        $this->actingAs($this->admin)->post(route('admin.plans.options'), ['welcome_months' => '6', 'welcome_plan' => $this->plan('plus')->id, 'referral_months' => '0', 'referral_plan' => $this->plan('pro')->id])->assertSessionHas('admin_success');
        $new = $this->makeBrand();
        $this->assertSame(['plus', now()->addMonthsNoOverflow(6)->toDateString()], [Plans::of($new)->plan->slug, Plans::of($new)->until->toDateString()]);
        $this->assertNull(Plans::referral());
        // Those who are here already keep what they have.
        $this->assertSame('pro', Plans::of($this->brand)->plan->slug);
    }

    public function test_connecting_stripe_and_a_changed_price(): void
    {
        $this->connectStripe();
        $this->actingAs($this->admin)->get(route('admin.plans.stripe'))->assertSee('Connected to a test account')->assertSee('4242 4242 4242 4242');
        $this->post(route('admin.plans.connect'), ['secret' => 'pk_test_abc'])->assertSessionHasErrors('secret');
        $this->post(route('admin.plans.connect'))->assertSessionHas('admin_success');
        $this->assertStringNotContainsString('sk_test', (string) json_encode(AdminAction::query()->get()));

        $old = $this->plan('plus')->stripe_price_id;
        $this->post(route('admin.plans.update'), $this->form(['plus' => ['price' => '79']]))->assertSessionHas('admin_success');
        $this->assertNotSame($old, $this->plan('plus')->stripe_price_id);
        $this->assertTrue($this->plan('plus')->canBeBought());

        // Stripe doesn't answer: the price is saved, and nobody can pay the wrong one meanwhile.
        $this->stripe->refuse = new StripeException('Down.', 503);
        $this->post(route('admin.plans.update'), $this->form(['plus' => ['price' => '89']]))->assertSessionHas('admin_error');
        $this->assertSame([8900, false], [$this->plan('plus')->price_cents, $this->plan('plus')->canBeBought()]);
        $this->post(route('admin.plans.connect'))->assertSessionHas('admin_success');
        $this->assertTrue($this->plan('plus')->canBeBought());

        $this->stripe->refuse = new StripeException('Invalid API Key provided: sk_test_***wrong', 401);
        $this->post(route('admin.plans.connect'), ['secret' => 'sk_test_wrong'])->assertSessionHas('admin_error');
    }

    public function test_a_brand_gets_free_months_and_hears_about_it(): void
    {
        $until = Plans::of($this->brand)->until;
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->brand->user))->assertOk()->assertSee('First months')->assertSee('Give');
        $this->post(route('admin.users.plan.give', $this->brand->user), ['plan_id' => $this->plan('pro')->id, 'months' => '2', 'note' => 'Opened late'])->assertSessionHas('admin_success');

        // After what they have, not on top of it.
        $gift = PlanGrant::query()->where('reason', 'gift')->sole();
        $this->assertSame([$until->toIso8601String(), $until->copy()->addMonthsNoOverflow(2)->toDateString(), $this->admin->id, 'Opened late'], [$gift->starts_at->toIso8601String(), $gift->ends_at->toDateString(), $gift->granted_by, $gift->note]);
        $told = AppNotification::query()->where('type', 'plan_gift')->sole();
        $this->assertSame(['2 free months of Pro for you', '/settings/plan'], [$told->title, $told->url]);
        $this->assertStringNotContainsString('Opened late', $told->body);

        $this->delete(route('admin.users.plan.end', [$this->brand->user, $gift]))->assertSessionHas('admin_success');
        $this->assertSame(0, PlanGrant::query()->where('reason', 'gift')->count());
        $welcome = PlanGrant::query()->sole();
        $this->delete(route('admin.users.plan.end', [$this->brand->user, $welcome]));
        $this->assertSame('free', Plans::of($this->brand)->plan->slug);
        $this->post(route('admin.users.plan.give', $this->brand->user), ['plan_id' => $this->plan('free')->id, 'months' => '2'])->assertSessionHas('admin_error');
        // Another brand's time isn't reached through this one.
        $other = $this->makeBrand();
        $this->delete(route('admin.users.plan.end', [$this->brand->user, PlanGrant::query()->where('brand_profile_id', $other->id)->sole()]))->assertNotFound();
        $this->post(route('admin.users.plan.give', $this->makeInfluencer()->user), ['plan_id' => $this->plan('pro')->id, 'months' => '1'])->assertNotFound();
    }

    public function test_a_brand_that_pays_keeps_its_plan_and_pays_later(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'plus');
        $renews = Plans::subscription($this->brand)->renews_at;
        Subscription::query()->update(['live' => true]);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee('1 brand pays')->assertSee('€69');
        $this->post(route('admin.users.plan.give', $this->brand->user), ['plan_id' => $this->plan('pro')->id, 'months' => '1'])->assertSessionHas('admin_success');
        $this->assertSame(['plus', $renews->copy()->addMonthNoOverflow()->toDateString()], [Plans::of($this->brand)->plan->slug, Plans::subscription($this->brand)->renews_at->toDateString()]);
        $this->get(route('admin.users.edit', $this->brand->user))->assertSee('Subscription and payments');
        $this->get(route('admin.subscriptions.show', $this->brand->user))->assertOk()->assertSee('See it at Stripe')->assertSee('End the subscription now');

        $this->delete(route('admin.users.subscription.end', $this->brand->user))->assertSessionHas('admin_success');
        $this->assertFalse(Plans::subscription($this->brand)->isRunning());
        // Gone at Stripe is gone for good: their page can be deleted.
        $this->stripe->refuse = new StripeException('Down.', 503);
        $this->delete(route('admin.users.destroy', $this->brand->user))->assertSessionHas('admin_success');
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_an_account_whose_subscription_cannot_be_ended_stays(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'plus');
        $this->stripe->refuse = new StripeException('Down.', 503);
        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->brand->user))->assertSessionHas('admin_error');
        $this->assertNotNull($this->brand->fresh());
    }

    public function test_prices_are_for_owners_and_free_months_for_managers_too(): void
    {
        $manager = $this->makeUser('admin', ['admin_role' => 'manager']);
        $support = $this->makeUser('admin', ['admin_role' => 'support']);
        $this->actingAs($manager)->get(route('admin.plans.index'))->assertForbidden();
        $this->post(route('admin.plans.connect'), ['secret' => 'sk_test_abc'])->assertForbidden();
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('brands pay');
        $this->post(route('admin.users.plan.give', $this->brand->user), ['plan_id' => $this->plan('pro')->id, 'months' => '1'])->assertSessionHas('admin_success');
        $this->app['auth']->forgetGuards();
        $this->actingAs($support)->post(route('admin.users.plan.give', $this->brand->user), ['plan_id' => $this->plan('pro')->id, 'months' => '1'])->assertForbidden();
        $this->get(route('admin.users.edit', $this->brand->user))->assertOk()->assertDontSee('Note for the team');
    }
}
