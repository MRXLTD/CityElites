<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Currency;
use App\Domain\Billing\Discount;
use App\Domain\Billing\Discounts;
use App\Domain\Billing\Plan;
use App\Domain\Billing\Plans;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Discounts on plans: for whom, how much and for how long (user decision 2026-12-30). */
class DiscountController extends Controller
{
    /** @var array<string, string> who can be ticked */
    public const WHO = ['new' => 'New sign-ups', 'first' => 'First upgrades', 'existing' => 'Existing brands'];

    public function store(Request $request, Discounts $discounts, Billing $billing): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'off' => ['required', 'decimal:0,2', 'min:1', $request->input('unit') === 'percent' ? 'max:100' : 'max:10000', ...($request->input('unit') === 'percent' ? ['integer'] : [])],
            'unit' => ['required', 'in:percent,euro'],
            // An amount needs its own in pounds, once there are prices in them.
            'off_gbp' => ['nullable', Rule::requiredIf($request->input('unit') === 'euro' && in_array(Currency::Gbp, Plans::currencies(), true)), 'decimal:0,2', 'min:1', 'max:10000'],
            'months' => ['nullable', 'integer', 'min:1', 'max:24'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'who' => ['required', 'array'],
            'who.*' => ['in:'.implode(',', array_keys(self::WHO))],
            'plans' => ['required', 'array'],
            'plans.*' => ['integer', 'exists:plans,id'],
        ], ['who.required' => 'Tick at least one group it is for.', 'plans.required' => 'Tick at least one plan.'], ['off' => 'discount', 'off_gbp' => 'discount in pounds', 'until' => 'last day']);

        $plans = Plan::query()->whereKey($data['plans'])->where('price_cents', '>', 0)->get();
        $percent = $data['unit'] === 'percent';
        $cents = $percent ? null : (int) round($data['off'] * 100);
        // Stripe takes no payment below 50 cents; nothing at all is all right.
        $discount = new Discount([
            'name' => $data['name'],
            'percent' => $percent ? (int) $data['off'] : null,
            'amount_cents' => $cents,
            'amount_gbp_cents' => $percent || ! isset($data['off_gbp']) ? null : (int) round($data['off_gbp'] * 100),
            'months' => $data['months'] ?? null,
            'for_new' => in_array('new', $data['who'], true),
            'for_first' => in_array('first', $data['who'], true),
            'for_existing' => in_array('existing', $data['who'], true),
            'plan_ids' => $plans->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'starts_at' => now(),
            'ends_at' => isset($data['until']) ? Carbon::createFromFormat('Y-m-d', $data['until'])->endOfDay() : null,
            'created_by' => $request->user()->id,
        ]);
        foreach ($plans as $plan) {
            foreach (Currency::cases() as $in) {
                $price = $plan->priceIn($in);
                if ($price === null) {
                    continue;
                }
                if (! $percent && ($in === Currency::Eur ? $cents : (int) $discount->amount_gbp_cents) > $price) {
                    return back()->withInput()->with('admin_error', "{$plan->name} costs less than that a month.");
                }
                $left = $discount->price($price, $in);
                if ($left > 0 && $left < 50) {
                    return back()->withInput()->with('admin_error', "{$plan->name} would cost ".$in->money($left).' a month, and Stripe takes no less than '.$in->money(50).'.');
                }
            }
        }
        $discount->save();
        $given = $discounts->giveToPaying($discount, $billing);

        return back()->with('admin_success', "{$discount->name} runs now.".($discount->for_existing ? ' '.($given === 1 ? '1 brand that pays has it' : "{$given} brands that pay have it").' from the next payment on, and has been told.' : ''));
    }

    /** Nobody new gets it; whoever has it keeps it for as long as they were promised. */
    public function end(Discount $discount): RedirectResponse
    {
        if ($discount->isOpen()) {
            $discount->update(['ends_at' => now()]);
        }

        return back()->with('admin_success', "{$discount->name} is over. Brands that have it keep it.");
    }
}
