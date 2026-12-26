<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Stats\Statistics;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Who finds us, applies, books and comes back, in our own figures (Domain\Stats). */
class StatisticsController extends Controller
{
    public function index(Request $request): View
    {
        $days = (int) $request->query('days', '30');
        $stats = new Statistics(array_key_exists($days, Statistics::PERIODS) ? $days : 30);

        return view('admin.statistics.index', [
            'days' => $stats->days,
            'figures' => $stats->figures(),
            'series' => $stats->series(),
            'returning' => $stats->returning(),
            'paths' => ['Creators' => $stats->path('creator'), 'Brands' => $stats->path('brand')],
            'places' => $stats->places(),
        ]);
    }
}
