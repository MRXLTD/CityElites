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

    protected $guarded = [];

    protected function casts(): array
    {
        return ['features' => 'array', 'offered' => 'boolean', 'price_cents' => 'integer', 'position' => 'integer', 'stripe_price_cents' => 'integer'];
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

    /** "€69" or "€69.50". */
    public static function money(int $cents): string
    {
        return '€'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    /** Whether brands can pay for it: it has its price at Stripe. */
    public function canBeBought(): bool
    {
        return ! $this->isFree() && $this->offered && $this->stripe_price_id !== null && $this->stripe_price_cents === $this->price_cents;
    }
}
