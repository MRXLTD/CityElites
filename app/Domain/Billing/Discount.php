<?php

namespace App\Domain\Billing;

use App\Models\BrandProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Something off the price of a plan (Admin → Plans, user decision 2026-12-30):
 * so much a month, for so many payments, for new brands, for those that never
 * paid, for those that pay already, or any mix of them. At Stripe it is a coupon.
 */
class Discount extends Model
{
    protected $table = 'plan_discounts';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'percent' => 'integer', 'amount_cents' => 'integer', 'months' => 'integer', 'plan_ids' => 'array',
            'for_new' => 'boolean', 'for_first' => 'boolean', 'for_existing' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $d) => $d->code ??= Str::upper(Str::random(10)));
        $forget = fn () => app()->forgetInstance(Discounts::OPEN);
        static::saved($forget);
        static::deleted($forget);
    }

    /** Those that can be taken now. */
    public function scopeOpen(Builder $query): void
    {
        $query->where('starts_at', '<=', now())->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function isOpen(): bool
    {
        return $this->starts_at->lte(now()) && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public function covers(?Plan $plan): bool
    {
        return $plan !== null && ! $plan->isFree() && in_array($plan->id, $this->plan_ids, true) && $this->price($plan->price_cents) < $plan->price_cents;
    }

    /** What is left to pay of a price. */
    public function price(int $cents): int
    {
        return max(0, $this->percent !== null ? $cents - (int) round($cents * $this->percent / 100) : $cents - (int) $this->amount_cents);
    }

    /**
     * Who it is for: a brand that joined while it runs, one that was here before
     * and never paid, and one that pays or has paid.
     */
    public function isFor(BrandProfile $brand, bool $hasPaid): bool
    {
        if ($hasPaid) {
            return $this->for_existing;
        }

        return $brand->created_at?->gte($this->starts_at) ? $this->for_new : $this->for_first;
    }

    /** "20%" or "€10". */
    public function off(): string
    {
        return $this->percent !== null ? $this->percent.'%' : Plan::money((int) $this->amount_cents);
    }

    /**
     * How many months the coupon has to last. Stripe counts from the day it is
     * put on, free time included, and we promise so many payments: the last of
     * them has to be in, the one after it not.
     */
    public function lasts(Carbon $firstPayment, ?int $payments = null): ?int
    {
        $payments ??= $this->months;
        if ($payments === null) {
            return null;
        }
        // Paid now: it runs from the same moment.
        if ($firstPayment->lte(now()->addMinute())) {
            return $payments;
        }
        $full = $firstPayment->copy()->addMonthsNoOverflow($payments);
        $months = max(1, (int) floor(now()->diffInMonths($full)));
        // Ends of months are of different lengths: a month too many is ours to bear.
        if (now()->addMonthsNoOverflow($months)->lte($firstPayment->copy()->addMonthsNoOverflow($payments - 1))) {
            $months++;
        }

        return $months;
    }
}
