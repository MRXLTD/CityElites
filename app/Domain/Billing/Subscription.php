<?php

namespace App\Domain\Billing;

use App\Models\BrandProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What Stripe last said about a brand's subscription (Billing::sync). A brand
 * keeps this row, and its customer number there, when a subscription is over.
 */
class Subscription extends Model
{
    /** A payment that failed: Stripe tries again for about two weeks, and so long nothing changes for the brand. */
    public const GRACE_DAYS = 14;

    protected $table = 'brand_subscriptions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['live' => 'boolean', 'price_cents' => 'integer', 'sale_cents' => 'integer', 'sale_until' => 'datetime', 'free_months' => 'integer', 'renews_at' => 'datetime', 'ends_at' => 'datetime', 'past_due_since' => 'datetime', 'synced_at' => 'datetime'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    /** What it goes on with when the paid year is over, by the month. */
    public function next(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'next_plan_id');
    }

    /** Paid by the month or by the year. */
    public function by(): Period
    {
        return Period::tryFrom((string) $this->period) ?? Period::Month;
    }

    /** What they pay in, for good. */
    public function in(): Currency
    {
        return Currency::of($this->currency);
    }

    /** What the next payment is, with a discount that runs. */
    public function pays(): int
    {
        return $this->hasSale() ? (int) $this->sale_cents : (int) $this->price_cents;
    }

    public function hasSale(): bool
    {
        return $this->sale_cents !== null && ($this->sale_until === null || $this->sale_until->gt($this->renews_at ?? now()));
    }

    /** It exists at Stripe and isn't over. */
    public function isRunning(): bool
    {
        return in_array($this->status, ['active', 'trialing', 'past_due', 'unpaid', 'paused'], true);
    }

    /** It gives the brand its plan. */
    public function counts(): bool
    {
        return match ($this->status) {
            'active', 'trialing' => true,
            'past_due' => $this->past_due_since === null || $this->past_due_since->gt(now()->subDays(self::GRACE_DAYS)),
            default => false,
        };
    }

    /** They have called it off; it runs until `ends_at`. */
    public function isEnding(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isFuture();
    }
}
