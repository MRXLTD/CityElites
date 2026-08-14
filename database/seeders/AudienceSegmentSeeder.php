<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AudienceSegmentSeeder extends Seeder
{
    public function run(): void
    {
        $segments = [
            [
                'name' => 'Teenagers',
                'min_age' => 16,
                'max_age' => 17,
                'sort_order' => 1,
            ],
            [
                'name' => 'Young Adults',
                'min_age' => 18,
                'max_age' => 24,
                'sort_order' => 2,
            ],
            [
                'name' => 'Adults',
                'min_age' => 25,
                'max_age' => 44,
                'sort_order' => 3,
            ],
            [
                'name' => 'Mature',
                'min_age' => 45,
                'max_age' => 59,
                'sort_order' => 4,
            ],
            [
                'name' => 'Senior',
                'min_age' => 60,
                'max_age' => 99,
                'sort_order' => 5,
            ],
        ];

        foreach ($segments as $segment) {
            DB::table('audience_segments')->updateOrInsert(
                [
                    'name' => $segment['name'],
                ],
                [
                    'min_age' => $segment['min_age'],
                    'max_age' => $segment['max_age'],
                    'sort_order' => $segment['sort_order'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }
}