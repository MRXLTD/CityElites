<?php

namespace App\Domain\Words;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A language of the app (Admin → Texts). English came with it and can neither
 * be switched off nor removed: whoever chose another that is gone reads English.
 */
class Language extends Model
{
    public const ENGLISH = 'en';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Words::forget());
        static::deleted(fn () => Words::forget());
    }

    /**
     * Those members can choose, English first.
     *
     * @return array<string, array{name: string, version: int}>
     */
    public static function active(): array
    {
        return Cache::rememberForever('languages', fn () => self::query()->where('is_active', true)
            ->orderByRaw("code <> 'en'")->orderBy('name')->get()
            ->mapWithKeys(fn (self $l) => [$l->code => ['name' => (string) $l->name, 'version' => $l->version]])->all());
    }

    /** The one asked for while it is on, else English. */
    public static function orEnglish(?string $code): string
    {
        return $code !== null && isset(self::active()[$code]) ? $code : self::ENGLISH;
    }

    /** @return list<array{code: string, name: string}> */
    public static function choices(): array
    {
        return array_map(fn (string $code, array $l) => ['code' => $code, 'name' => $l['name']], array_keys(self::active()), array_values(self::active()));
    }
}
