<?php

namespace App\Domain\Collaboration;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Once;

/**
 * One membership level for brands. The rows are the whole definition (Admin →
 * Brand levels): the first is where every brand starts and asks for nothing,
 * each next one asks for all of its requirements and those below it. Nothing
 * stores a brand's level, so a change here applies everywhere at once. `key`
 * never changes; a level fixed by an admin points at it.
 *
 * @property string $key
 * @property string $name
 * @property int $min_rated
 * @property int $min_score
 * @property int $min_partners
 * @property int|null $no_cancel_months
 * @property int|null $active_months
 * @property int $position
 */
class BrandLevel extends Model
{
    public const MAX = 8;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'min_rated' => 'integer', 'min_score' => 'integer', 'min_partners' => 'integer',
            'no_cancel_months' => 'integer', 'active_months' => 'integer', 'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Once::flush());
        static::deleted(fn () => Once::flush());
    }

    /** Whether anyone sees brands' levels (Admin → Settings → Club rules; off since 2026-12-23, the levels stay). */
    public static function shown(): bool
    {
        return (bool) config('app.brand_statuses');
    }

    /** @return Collection<int, self> lowest to highest, read once per request */
    public static function ladder(): Collection
    {
        return once(fn () => self::query()->orderBy('position')->orderBy('id')->get());
    }
}
