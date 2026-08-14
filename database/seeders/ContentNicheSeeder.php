<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ContentNicheSeeder extends Seeder
{
    public function run(): void
    {
        $niches = [
            ['name' => 'Fashion', 'slug' => 'fashion', 'sort_order' => 1],
            ['name' => 'Music', 'slug' => 'music', 'sort_order' => 2],
            ['name' => 'Health & Wellness', 'slug' => 'health-wellness', 'sort_order' => 3],
            ['name' => 'Fitness', 'slug' => 'fitness', 'sort_order' => 4],
            ['name' => 'Beauty', 'slug' => 'beauty', 'sort_order' => 5],
            ['name' => 'Lifestyle', 'slug' => 'lifestyle', 'sort_order' => 6],
            ['name' => 'Travel', 'slug' => 'travel', 'sort_order' => 7],
            ['name' => 'Food & Drink', 'slug' => 'food-drink', 'sort_order' => 8],
            ['name' => 'Adventure', 'slug' => 'adventure', 'sort_order' => 9],
            ['name' => 'Culture', 'slug' => 'culture', 'sort_order' => 10],
            ['name' => 'Entertainment', 'slug' => 'entertainment', 'sort_order' => 11],
            ['name' => 'Technology', 'slug' => 'technology', 'sort_order' => 12],
            ['name' => 'Mindfulness', 'slug' => 'mindfulness', 'sort_order' => 13],
            ['name' => 'Humour', 'slug' => 'humour', 'sort_order' => 14],
            ['name' => 'Arts', 'slug' => 'arts', 'sort_order' => 15],
        ];

        foreach ($niches as $niche) {
            DB::table('content_niches')->updateOrInsert(
                ['slug' => $niche['slug']],
                [
                    'name' => $niche['name'],
                    'sort_order' => $niche['sort_order'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }
}