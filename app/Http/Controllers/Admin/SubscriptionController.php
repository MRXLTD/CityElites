<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Billing;
use App\Domain\Billing\BillingDesk;
use App\Domain\Billing\Discount;
use App\Domain\Billing\Invoice;
use App\Domain\Billing\Period;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanException;
use App\Domain\Billing\PlanGrant;
use App\Domain\Billing\Plans;
use App\Domain\Billing\StripeException;
use App\Domain\Billing\Subscription;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Which brand has which plan, and changing it at Stripe from here (user decision 2026-12-30). */
class SubscriptionController extends Controller
{
    public const STATES = ['all' => 'All brands', 'paying' => 'Paying', 'failing' => 'Payment failed', 'later' => 'Paying later', 'ending' => 'Ending', 'free' => 'Free time', 'none' => 'Pay nothing'];

    public const WORDS = ['active' => ['Paid', 'success'], 'trialing' => ['Pays later', 'info'], 'past_due' => ['Payment failed', 'danger'], 'unpaid' => ['Not paid', 'danger'], 'paused' => ['Paused', 'warning'], 'canceled' => ['Over', ''], 'incomplete' => ['Not finished', ''], 'incomplete_expired' => ['Not finished', '']];

    public function __construct(private readonly BillingDesk $desk, private readonly Billing $billing) {}

    public function index(Request $request): View
    {
        $state = (string) $request->query('state', 'all');
        $state = array_key_exists($state, self::STATES) ? $state : 'all';
        $q = trim((string) $request->query('q', ''));
        $brands = self::in(BrandProfile::query()->whereNotNull('approved_at')->with('user'), $state)
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('business_name', 'ilike', '%'.addcslashes($q, '%_\\').'%')->orWhereHas('user', fn (Builder $u) => $u->where('code', strtoupper($q))->orWhere('username', 'ilike', ltrim($q, '@').'%'))))
            ->orderBy('business_name')->paginate(30)->withQueryString();

        return view('admin.subscriptions.index', [
            'brands' => $brands,
            'subscriptions' => Subscription::query()->with('plan', 'discount')->whereIn('brand_profile_id', $brands->modelKeys())->get()->keyBy('brand_profile_id'),
            'now' => $brands->getCollection()->mapWithKeys(fn (BrandProfile $b) => [$b->id => Plans::of($b)]),
            'counts' => collect(self::STATES)->map(fn (string $l, string $s) => self::in(BrandProfile::query()->whereNotNull('approved_at'), $s)->count()),
            'income' => PlanController::income(),
            'state' => $state,
            'q' => $q,
        ]);
    }

    /** @param Builder<BrandProfile> $brands @return Builder<BrandProfile> */
    private static function in(Builder $brands, string $state): Builder
    {
        $has = fn (Closure $of) => Subscription::query()->where($of)->select('brand_profile_id');
        $free = PlanGrant::query()->where('reason', '!=', 'paid')->where('starts_at', '<=', now())->where('ends_at', '>', now())->select('brand_profile_id');
        $running = $has(fn ($s) => $s->whereIn('status', ['active', 'trialing', 'past_due', 'unpaid', 'paused']));

        return match ($state) {
            'paying' => $brands->whereIn('id', $has(fn ($s) => $s->where('status', 'active'))),
            'failing' => $brands->whereIn('id', $has(fn ($s) => $s->whereIn('status', ['past_due', 'unpaid']))),
            'later' => $brands->whereIn('id', $has(fn ($s) => $s->where('status', 'trialing'))),
            'ending' => $brands->whereIn('id', $has(fn ($s) => $s->whereIn('status', ['active', 'trialing', 'past_due'])->where('ends_at', '>', now()))),
            'free' => $brands->whereIn('id', $free),
            'none' => $brands->whereNotIn('id', $free)->whereNotIn('id', $running),
            default => $brands,
        };
    }

    public function show(User $user): View
    {
        $brand = $this->brand($user);
        $has = Plans::subscription($brand)?->load('plan', 'discount', 'next');

        return view('admin.subscriptions.show', [
            'editedUser' => $user,
            'brand' => $brand,
            'now' => Plans::of($brand),
            'has' => $has,
            'discounts' => $has?->plan ? Discount::query()->open()->get()->filter(fn (Discount $d) => $d->covers($has->plan, $has->in())) : collect(),
            'invoices' => Invoice::query()->where('brand_profile_id', $brand->id)->latest('issued_at')->limit(40)->get(),
            'tests' => Subscription::query()->where('live', false)->where('brand_profile_id', $brand->id)->pluck('brand_profile_id')->all(),
        ]);
    }

    public function change(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'], 'period' => ['required_unless:when,end', 'in:month,year'], 'when' => ['required', 'in:end,now,next'],
            // A brand that pays has its plan until what is paid is over.
            'until' => ['nullable', 'date_format:Y-m-d', 'after:today', 'before:'.now()->addYears(3)->format('Y-m-d')],
        ], ['until.after' => 'Choose a day after today.', 'until.before' => 'Choose a day within three years.']);
        $brand = $this->brand($user);

        return $this->try(function () use ($brand, $data, $request) {
            if ($data['when'] === 'end') {
                $plan = Plan::query()->findOrFail($data['plan_id']);
                $grant = $this->desk->set($brand, $plan, isset($data['until']) ? Carbon::createFromFormat('Y-m-d', $data['until'])->endOfDay() : null, $request->user()->id);

                return "{$brand->business_name} has {$plan->name} now".($grant === null ? '' : ', until '.$grant->ends_at->format('d.m.Y').'. After that they choose and pay themselves').'. They have been told.';
            }
            $has = $this->desk->change($brand, Plan::query()->findOrFail($data['plan_id']), Period::from($data['period']), $data['when'] === 'now');

            return $has->next ? "{$brand->business_name} goes on with {$has->next->name}, by the month, when the paid year is over." : "{$brand->business_name} has {$has->plan?->name} now, ".$has->in()->money((int) $has->price_cents).' '.$has->by()->words().'. They have been told.';
        });
    }

    /** One of ours put on it, or taken off. */
    public function discount(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['discount_id' => ['nullable', 'integer', 'exists:plan_discounts,id']]);
        $brand = $this->brand($user);

        return $this->try(function () use ($brand, $data) {
            if (empty($data['discount_id'])) {
                $this->desk->withoutDiscount($brand);

                return "{$brand->business_name} pays the whole price from the next payment on.";
            }
            $has = $this->desk->discount($brand, Discount::query()->findOrFail($data['discount_id']));

            return "{$brand->business_name} pays ".$has->in()->money($has->pays()).' from the next payment on, and has been told.';
        });
    }

    public function cancel(User $user): RedirectResponse
    {
        $brand = $this->brand($user);

        return $this->try(function () use ($brand) {
            $this->billing->cancel($brand);

            return 'Nothing more is charged. The plan stays until '.(Plans::subscription($brand)?->ends_at?->format('d.m.Y') ?? 'its time is over').'.';
        });
    }

    public function resume(User $user): RedirectResponse
    {
        $brand = $this->brand($user);

        return $this->try(function () use ($brand) {
            $this->billing->resume($brand);

            return 'The subscription goes on.';
        });
    }

    public function read(User $user): RedirectResponse
    {
        $brand = $this->brand($user);

        return $this->try(fn () => 'Read again at Stripe: '.(($n = $this->desk->read($brand)) === 1 ? '1 invoice.' : "{$n} invoices."));
    }

    /** What Stripe says no to is shown in its own words. @param Closure(): string $do */
    private function try(Closure $do): RedirectResponse
    {
        try {
            return back()->with('admin_success', $do());
        } catch (StripeException|PlanException $e) {
            return back()->with('admin_error', $e->getMessage());
        }
    }

    private function brand(User $user): BrandProfile
    {
        return $user->brandProfile ?? abort(404);
    }
}
