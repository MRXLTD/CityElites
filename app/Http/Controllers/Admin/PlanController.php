<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Currency;
use App\Domain\Billing\Discount;
use App\Domain\Billing\Discounts;
use App\Domain\Billing\Feature;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanGrant;
use App\Domain\Billing\Plans;
use App\Domain\Billing\Stripe;
use App\Domain\Billing\StripeException;
use App\Domain\Billing\StripeSetup;
use App\Domain\Billing\Subscription;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Support\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** What brands pay for: names, prices, what each plan includes, free months, and the Stripe account behind it. */
class PlanController extends Controller
{
    public function __construct(private readonly StripeSetup $setup) {}

    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => Plan::query()->inOrder()->get(),
            'features' => Feature::cases(),
            'on' => BrandProfile::query()->whereNotNull('approved_at')->get()->countBy(fn (BrandProfile $b) => (int) Plans::of($b)->plan->id),
            'pounds' => in_array(Currency::Gbp, Plans::currencies(), true),
            'oldPrices' => Subscription::query()->with('plan')->whereIn('status', ['active', 'trialing', 'past_due'])->get()->filter(fn (Subscription $s) => $s->plan && $s->price_cents !== $s->plan->priceIn($s->in(), $s->by()))->countBy('plan_id'),
        ]);
    }

    public function discounts(): View
    {
        return view('admin.plans.discounts', [
            'plans' => Plan::query()->inOrder()->get(),
            'discounts' => Discount::query()->latest('id')->get(),
            'usedBy' => Discounts::counts(),
            'pounds' => in_array(Currency::Gbp, Plans::currencies(), true),
        ]);
    }

    public function free(): View
    {
        return view('admin.plans.free', [
            'plans' => Plan::query()->inOrder()->get(),
            'rules' => [
                'welcome' => ['months' => (int) Options::get('plans.welcome_months', Plans::WELCOME_MONTHS), 'plan' => Plans::welcome()['plan']->id ?? null],
                'referral' => ['months' => (int) Options::get('plans.referral_months', Plans::REFERRAL_MONTHS), 'plan' => Plans::referral()['plan']->id ?? null],
            ],
        ]);
    }

    public function stripe(Stripe $stripe): View
    {
        return view('admin.plans.stripe', [
            'connected' => $this->setup->isConnected() ? ['live' => $stripe->isLive(), 'at' => (string) Options::get('stripe.connected_at')] : null,
        ]);
    }

    /** Without what is tried out in Stripe's test account. @return array{paying: int, later: int, failing: int, tests: int, money: string} what they pay a month (a year's twelfth), each currency for itself */
    public static function income(): array
    {
        [$all, $tests] = Subscription::query()->whereIn('status', ['active', 'trialing', 'past_due'])->get()->partition(fn (Subscription $s) => $s->live);

        return [
            'tests' => $tests->count(),
            'paying' => $all->where('status', 'active')->count(),
            'later' => $all->where('status', 'trialing')->count(),
            'failing' => $all->where('status', 'past_due')->count(),
            'money' => collect(Currency::cases())->map(fn (Currency $in) => [$in, (int) $all->where('status', 'active')->filter(fn (Subscription $s) => $s->in() === $in)->sum(fn (Subscription $s) => $s->pays() / $s->by()->months())])
                ->filter(fn (array $of) => $of[0] === Currency::Eur || $of[1] > 0)->map(fn (array $of) => $of[0]->money($of[1]))->implode(' + '),
        ];
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'plans' => ['required', 'array'],
            ...self::rules('plans.*.'),
            'plans.*.features' => ['nullable', 'array'],
            'vat' => ['nullable', 'array'],
            'vat.*' => ['nullable', 'numeric', 'min:0', 'max:40'],
            'plans.*.features.*.limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ], attributes: ['vat.*' => 'VAT', 'plans.*.name' => 'name', 'plans.*.price' => 'price', 'plans.*.price_gbp' => 'price in pounds', 'plans.*.year_percent' => 'yearly percentage', 'plans.*.year_months' => 'free months', 'plans.*.year_amount' => 'yearly saving', 'plans.*.year_amount_gbp' => 'yearly saving in pounds', 'plans.*.tagline' => 'line below the name', 'plans.*.features.*.limit' => 'limit']);

        $plans = Plan::query()->whereKey(array_keys($data['plans']))->get();
        $price = fn (Plan $p) => (int) round(((float) ($data['plans'][$p->id]['price'] ?? $p->price_cents / 100)) * 100);
        $free = $plans->filter(fn (Plan $p) => $price($p) === 0);
        if ($free->count() > 1) {
            return back()->withInput()->with('admin_error', 'Only one plan can cost nothing.');
        }
        foreach ($free as $plan) {
            if (! $plan->isFree() && Subscription::query()->where('plan_id', $plan->id)->get()->contains(fn (Subscription $s) => $s->isRunning())) {
                return back()->withInput()->with('admin_error', "Brands pay for {$plan->name}, so it can’t cost nothing. Untick “Offered” and add another plan instead.");
            }
        }
        $pounds = fn (Plan $p) => $price($p) === 0 ? null : self::cents($data['plans'][$p->id]['price_gbp'] ?? null);
        foreach ($plans as $plan) {
            if ($plan->price_gbp_cents !== null && $pounds($plan) === null && Subscription::query()->where('currency', Currency::Gbp->value)->get()->contains(fn (Subscription $s) => $s->isRunning())) {
                return back()->withInput()->with('admin_error', "Brands pay in pounds, so {$plan->name} keeps a price in them.");
            }
        }
        foreach ($plans as $plan) {
            if ($problem = self::yearProblem($data['plans'][$plan->id], $price($plan), $pounds($plan))) {
                return back()->withInput()->with('admin_error', $data['plans'][$plan->id]['name'].': '.$problem);
            }
        }
        $wasFree = $plans->first(fn (Plan $p) => $p->isFree() && $price($p) > 0);
        DB::transaction(function () use ($plans, $data, $request, $price, $pounds) {
            foreach ($plans as $plan) {
                $row = $data['plans'][$plan->id];
                $plan->forceFill([
                    'name' => $row['name'],
                    'tagline' => $row['tagline'] ?? null,
                    'offered' => $price($plan) === 0 || ($plan->isFree() && $price($plan) > 0) || $request->boolean("plans.{$plan->id}.offered"),
                    'price_cents' => $price($plan),
                    'price_gbp_cents' => $pounds($plan),
                    ...self::year($row),
                    'features' => self::features($request, $plan->id) ?: null,
                ])->save();
            }
        });

        foreach (Currency::cases() as $in) {
            if (isset($data['vat'][$in->value])) {
                Options::set('plans.vat_'.$in->value, (float) $data['vat'][$in->value]);
            }
        }

        $done = 'Plans saved. They apply to every brand from now on.';
        if ($wasFree !== null) {
            $n = Plans::endFree($wasFree);
            $done .= ' No plan is free now: '.($n === 1 ? '1 brand keeps' : "{$n} brands keep")." {$wasFree->name} for another month, and they have been told.";
        }

        return $this->tellStripe($plans->all(), $done);
    }

    /** Another plan, with everything in it. */
    public function store(Request $request): RedirectResponse
    {
        abort_if(Plan::query()->count() >= Plan::MAX, 422);
        $data = $request->validate(['price' => ['required', 'decimal:0,2', 'min:1', 'max:10000'], 'price_gbp' => ['nullable', 'decimal:0,2', 'min:1', 'max:10000']] + self::rules(), attributes: ['price_gbp' => 'price in pounds']);
        $base = Str::limit(Str::slug($data['name'], '_'), 26, '') ?: 'plan';
        $base = $base === 'none' ? 'plan' : $base;
        for ($slug = $base, $n = 2; Plan::query()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'_'.$n;
        }
        $plan = Plan::query()->create(['slug' => $slug, 'name' => $data['name'], 'tagline' => $data['tagline'] ?? null, 'price_cents' => (int) round($data['price'] * 100), 'price_gbp_cents' => self::cents($data['price_gbp'] ?? null), 'position' => (int) Plan::query()->max('position') + 1]);

        return $this->tellStripe([$plan], $plan->name.' added. It includes everything until you change that.');
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        if ($plan->isFree()) {
            return back()->with('admin_error', 'Brands without a paid plan are on this one, so it stays.');
        }
        if (PlanGrant::query()->where('plan_id', $plan->id)->exists() || Subscription::query()->where('plan_id', $plan->id)->exists()) {
            return back()->with('admin_error', "Brands have or had {$plan->name}. Untick “Brands can choose it” instead: nobody new gets it, and nobody loses it.");
        }
        $plan->delete();

        return $this->tellStripe([], $plan->name.' removed.');
    }

    /** How many free months new brands get, and what bringing in a business is worth. */
    public function options(Request $request): RedirectResponse
    {
        $plan = ['required', 'integer', 'exists:plans,id'];
        $data = $request->validate([
            'welcome_months' => ['required', 'integer', 'min:0', 'max:24'],
            'welcome_plan' => $plan,
            'referral_months' => ['required', 'integer', 'min:0', 'max:12'],
            'referral_plan' => $plan,
        ]);
        foreach ($data as $key => $value) {
            Options::set('plans.'.$key, (int) $value);
        }

        return back()->with('admin_success', 'Saved. It counts for brands we let in from now on; free months already given stay.');
    }

    /** With a new key, or everything at Stripe set up once more. */
    public function connect(Request $request): RedirectResponse
    {
        $data = $request->validate(['secret' => [$this->setup->isConnected() ? 'nullable' : 'required', 'string', 'max:255', 'regex:/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/']], ['secret.regex' => 'That is not a secret key. It starts with sk_test_ or sk_live_.', 'secret.required' => 'Paste the secret key of the Stripe account.']);
        try {
            $this->setup->connect($data['secret'] ?? null);
        } catch (StripeException $e) {
            return back()->with('admin_error', 'Stripe is not connected: '.$e->getMessage());
        } catch (\RuntimeException $e) {
            report($e);

            return back()->with('admin_error', 'Stripe is not connected: '.$e->getMessage());
        }

        return back()->with('admin_success', 'Stripe is connected. Plans, prices and events are set up there, and brands can pay now.');
    }

    /** @param list<Plan> $plans */
    private function tellStripe(array $plans, string $done): RedirectResponse
    {
        if ($this->setup->isConnected()) {
            try {
                foreach ($plans as $plan) {
                    $this->setup->publish($plan);
                }
                $this->setup->pages();
            } catch (StripeException $e) {
                report($e);

                return back()->with('admin_error', $done.' But Stripe doesn’t know yet, so nobody can choose a changed plan: '.$e->getMessage().' Try “Set up again” under Stripe.');
            }
        }

        return back()->with('admin_success', $done);
    }

    /** @return array<string, list<string>> */
    private static function rules(string $prefix = ''): array
    {
        return [
            $prefix.'name' => ['required', 'string', 'max:40'],
            $prefix.'tagline' => ['nullable', 'string', 'max:160'],
            ...($prefix === '' ? [] : [$prefix.'price' => ['nullable', 'decimal:0,2', 'min:0', 'max:10000', self::notPennies(...)], $prefix.'price_gbp' => ['nullable', 'decimal:0,2', 'min:1', 'max:10000'],
                $prefix.'year_kind' => ['nullable', 'in:percent,amount,months'], $prefix.'year_percent' => ['nullable', 'integer', 'min:0', 'max:50'], $prefix.'year_months' => ['nullable', 'integer', 'min:0', 'max:6'],
                $prefix.'year_amount' => ['nullable', 'decimal:0,2', 'min:0', 'max:100000'], $prefix.'year_amount_gbp' => ['nullable', 'decimal:0,2', 'min:0', 'max:100000']]),
        ];
    }

    /** What a year saves, as the form says it. @param array<string, mixed> $row @return array{year_off_kind: string|null, year_off: int, year_off_gbp: int} */
    private static function year(array $row): array
    {
        $kind = $row['year_kind'] ?? null;

        return [
            'year_off_kind' => $kind,
            'year_off' => match ($kind) {
                'percent' => (int) ($row['year_percent'] ?? 0),
                'months' => (int) ($row['year_months'] ?? 0),
                'amount' => (int) self::cents($row['year_amount'] ?? null),
                default => 0,
            },
            'year_off_gbp' => $kind === 'amount' ? (int) self::cents($row['year_amount_gbp'] ?? null) : 0,
        ];
    }

    /** An amount off has to be there in every currency, and to leave something to pay. @param array<string, mixed> $row */
    private static function yearProblem(array $row, int $price, ?int $pounds): ?string
    {
        if (($row['year_kind'] ?? null) !== 'amount' || $price === 0) {
            return null;
        }
        $year = self::year($row);
        if ($year['year_off'] === 0 || ($pounds !== null && $year['year_off_gbp'] === 0)) {
            return 'Say how much a year saves'.($pounds === null ? '.' : ', in euros and in pounds.');
        }

        return $year['year_off'] > $price * 6 || ($pounds !== null && $year['year_off_gbp'] > $pounds * 6) ? 'A year can save half of twelve months at most.' : null;
    }

    private static function cents(mixed $price): ?int
    {
        return $price === null || $price === '' ? null : (int) round(((float) $price) * 100);
    }

    /** Nothing at all, or at least a euro: Stripe takes no less than 50 cents. */
    private static function notPennies(string $field, mixed $value, callable $fail): void
    {
        if ((float) $value > 0 && (float) $value < 1) {
            $fail('A price is 0 or at least €1.');
        }
    }

    /** Only what a plan leaves out or limits is kept. @return array<string, array{on: bool, limit: int|null}> */
    private static function features(Request $request, int $id): array
    {
        $kept = [];
        foreach (Feature::cases() as $f) {
            $on = $request->boolean("plans.{$id}.features.{$f->value}.on");
            $limit = $f->isCounted() && $request->filled("plans.{$id}.features.{$f->value}.limit") ? $request->integer("plans.{$id}.features.{$f->value}.limit") : null;
            if (! $on || $limit !== null) {
                $kept[$f->value] = ['on' => $on, 'limit' => $limit];
            }
        }

        return $kept;
    }
}
