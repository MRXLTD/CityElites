<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Five more parts of the app that a plan may leave out (user decision 2026-12-31): the numbers on
 * Home, advertisements and results from the first paid plan on, invitations for certain statuses and
 * all content in one place in the largest. A plan that leaves nothing out so far stays complete, and
 * everything can be switched in Admin → Plans.
 */
return new class extends Migration
{
    private const LEFT_OUT = [
        'free' => ['numbers', 'advertisements', 'results', 'by_status', 'content'],
        'plus' => ['by_status', 'content'],
    ];

    public function up(): void
    {
        foreach (self::LEFT_OUT as $slug => $keys) {
            $plan = DB::table('plans')->where('slug', $slug)->first(['id', 'features']);
            $features = json_decode((string) $plan?->features, true);
            if (! $features) {
                continue;
            }
            foreach ($keys as $key) {
                $features[$key] ??= ['on' => false, 'limit' => null];
            }
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);
        }
    }

    public function down(): void
    {
        foreach (self::LEFT_OUT as $slug => $keys) {
            foreach ($keys as $key) {
                DB::update('UPDATE plans SET features = features - ? WHERE slug = ?', [$key, $slug]);
            }
        }
    }
};
