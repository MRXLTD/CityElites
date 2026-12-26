<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Small rules an admin changes on a page of their own (the free months, the
 * hours of early access …). Read once per request.
 */
final class Options
{
    private const LOADED = 'app.options';

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function set(string $key, mixed $value): void
    {
        DB::table('options')->upsert([['key' => $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_at' => now()]], ['key'], ['value', 'updated_at']);
        app()->instance(self::LOADED, [$key => $value] + self::all());
    }

    public static function forget(string $key): void
    {
        DB::table('options')->where('key', $key)->delete();
        app()->instance(self::LOADED, array_diff_key(self::all(), [$key => true]));
    }

    /** @return array<string, mixed> */
    private static function all(): array
    {
        if (! app()->bound(self::LOADED)) {
            app()->instance(self::LOADED, DB::table('options')->pluck('value', 'key')->map(fn (string $v) => json_decode($v, true))->all());
        }

        return (array) app(self::LOADED);
    }
}
