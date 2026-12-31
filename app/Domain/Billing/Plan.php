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
        return ['features' => 'array', 'offered' => 'boolean', 'price_cents' => 'integer', 'position' => 'integer', 'stripe_price_cents' => 'integer', 'price_gbp_cents' => 'integer', 'stripe_gbp_price_cents' => 'integer',
            'year_off' => 'integer', 'year_off_gbp' => 'integer', 'stripe_year_price_cents' => 'integer', 'stripe_year_gbp_price_cents' => 'integer'];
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

        return new self(['slug' => self::NONE, 'name' => w('No plan'), 'price_cents' => 0, 'features' => $features, 'offered' => false]);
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
        return $this->isNone() ? w('This isn’t possible while your brand is without a plan.') : $feature->refusal((string) $this->name, $this->limit($feature));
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

    /** What it costs a month, or a year paid at once; null = it can't be paid like that. The euro price of a month is the one plans are compared by. */
    public function priceIn(Currency $in, Period $by = Period::Month): ?int
    {
        $month = $in === Currency::Eur || $this->isFree() ? $this->price_cents : $this->price_gbp_cents;
        if ($by === Period::Month || $month === null) {
            return $month;
        }

        return match ($this->isFree() ? null : $this->year_off_kind) {
            'percent' => $month * 12 - (int) round($month * 12 * $this->year_off / 100),
            'amount' => $month * 12 - (int) ($in === Currency::Eur ? $this->year_off : $this->year_off_gbp),
            'months' => $month * (12 - $this->year_off),
            default => null,
        };
    }

    /** What a year saves, as the admin set it: "20%", "€100", or so many free months. @return array{off: string|null, free_months: int|null} */
    public function yearSaves(Currency $in): array
    {
        $off = match ($this->year_off_kind) {
            'percent' => $this->year_off > 0 ? $this->year_off.'%' : null,
            'amount' => ($cents = (int) ($in === Currency::Eur ? $this->year_off : $this->year_off_gbp)) > 0 ? $in->money($cents) : null,
            default => null,
        };

        return ['off' => $off, 'free_months' => $this->year_off_kind === 'months' && $this->year_off > 0 ? $this->year_off : null];
    }

    /** Where its price at Stripe is kept: the id and what it costs. @return array{string, string} */
    public static function stripeColumns(Currency $in, Period $by): array
    {
        $name = 'stripe_'.($by === Period::Year ? 'year_' : '').($in === Currency::Eur ? '' : $in->value.'_').'price_';

        return [$name.'id', $name.'cents'];
    }

    /** Its price at Stripe. */
    public function stripePrice(Currency $in, Period $by = Period::Month): ?string
    {
        return $this->{self::stripeColumns($in, $by)[0]};
    }

    /** Whether brands can pay for it: it has its price at Stripe. */
    public function canBeBought(Currency $in = Currency::Eur, Period $by = Period::Month): bool
    {
        return ! $this->isFree() && $this->offered && $this->priceIn($in, $by) !== null && $this->stripePrice($in, $by) !== null
            && $this->{self::stripeColumns($in, $by)[1]} === $this->priceIn($in, $by);
    }
}
