<?php

namespace App\Domain\Billing;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What a brand can be on. The one without a price is where everybody lands who
 * pays nothing; the admin changes names, prices and what each includes.
 */
class Plan extends Model
{
    public const MAX = 6;

    /** Never the short name of a real one. */
    private const NONE = 'none';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['features' => 'array', 'offered' => 'boolean', 'price_cents' => 'integer', 'position' => 'integer', 'stripe_price_cents' => 'integer', 'price_gbp_cents' => 'integer', 'stripe_gbp_price_cents' => 'integer'];
    }

    protected static function booted(): void
    {
        $forget = fn () => app()->forgetInstance(Plans::ALL);
        static::saved($forget);
        static::deleted($forget);
    }

    public function scopeInOrder(Builder $query): void
    {
        $query->orderBy('price_cents')->orderBy('position')->orderBy('id');
    }

    public function isFree(): bool
    {
        return $this->price_cents === 0;
    }

    /**
     * Where a brand is that pays nothing while every plan has a price (user
     * decision 2026-12-30: the free one may get one). What it has stays, and it
     * can finish its first setup; anything new needs a plan.
     */
    public static function none(): self
    {
        $features = [];
        foreach (Feature::cases() as $f) {
            $one = in_array($f, [Feature::Locations, Feature::Team], true);
            $features[$f->value] = ['on' => $one, 'limit' => $one ? 1 : null];
        }

        return new self(['slug' => self::NONE, 'name' => 'No plan', 'price_cents' => 0, 'features' => $features, 'offered' => false]);
    }

    public function isNone(): bool
    {
        return $this->slug === self::NONE;
    }

    public function includes(Feature $feature): bool
    {
        return (bool) ($this->features[$feature->value]['on'] ?? true);
    }

    /** How many of it; null = as many as they like. */
    public function limit(Feature $feature): ?int
    {
        $limit = $this->features[$feature->value]['limit'] ?? null;

        return $limit === null || ! $feature->isCounted() ? null : (int) $limit;
    }

    /** Why something more isn't possible. */
    public function refusal(Feature $feature): string
    {
        return $this->isNone() ? 'This isn’t possible while your brand is without a plan.' : $feature->refusal((string) $this->name, $this->limit($feature));
    }

    /** Whether it leaves nothing out. */
    public function isComplete(): bool
    {
        return array_filter(Feature::cases(), fn (Feature $f) => ! $this->includes($f) || $this->limit($f) !== null) === [];
    }

    /**
     * For a price list: every feature in the same order in every plan.
     *
     * @return list<array{key: string, text: string, included: bool}>
     */
    public function list(): array
    {
        return array_map(fn (Feature $f) => ['key' => $f->value, 'text' => $f->words($this->includes($f) ? $this->limit($f) : null), 'included' => $this->includes($f)], Feature::cases());
    }

    /** "€69", "£59.50". */
    public static function money(int $cents, Currency $in = Currency::Eur): string
    {
        return $in->money($cents);
    }

    /** What it costs a month; null = it can't be paid in that. The euro price is the one plans are compared by. */
    public function priceIn(Currency $in): ?int
    {
        return $in === Currency::Eur || $this->isFree() ? $this->price_cents : $this->price_gbp_cents;
    }

    /** Its price at Stripe. */
    public function stripePrice(Currency $in): ?string
    {
        return $in === Currency::Eur ? $this->stripe_price_id : $this->stripe_gbp_price_id;
    }

    /** Whether brands can pay for it: it has its price at Stripe. */
    public function canBeBought(Currency $in = Currency::Eur): bool
    {
        return ! $this->isFree() && $this->offered && $this->priceIn($in) !== null && $this->stripePrice($in) !== null
            && ($in === Currency::Eur ? $this->stripe_price_cents : $this->stripe_gbp_price_cents) === $this->priceIn($in);
    }
}
