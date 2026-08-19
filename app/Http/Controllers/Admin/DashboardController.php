<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Campaign;
use App\Models\Offer;
use App\Models\User;
use Illuminate\View\View;

/**
 * /admin's own landing page — real platform-wide counts, no fabricated
 * numbers (same "reuse real definitions, don't invent stats" convention
 * the brand/influencer dashboards already follow — see
 * DashboardController (top-level) / CLAUDE.md's "Home / Dashboard").
 */
class DashboardController extends Controller
{
    public function index(): View
    {
        $today = now()->toDateString();

        $campaignCounts = Campaign::query()
            ->withCount([
                'offers',
                'offers as future_offers_count' => function ($query) use ($today) {
                    $query->where(function ($inner) use ($today) {
                        $inner->whereNull('visit_window_end')
                            ->orWhereDate('visit_window_end', '>=', $today);
                    });
                },
            ])
            ->get()
            ->reduce(function (array $carry, Campaign $campaign) {
                $isEnded = $campaign->offers_count > 0 && $campaign->future_offers_count === 0;

                if ($isEnded) {
                    $carry['ended']++;
                } elseif ($campaign->status === 'active') {
                    $carry['active']++;
                } else {
                    $carry['inactive']++;
                }

                return $carry;
            }, ['active' => 0, 'inactive' => 0, 'ended' => 0]);

        return view('admin.dashboard.index', [
            'brandCount' => User::where('account_type', 'brand')->count(),
            'influencerCount' => User::where('account_type', 'influencer')->count(),
            'adminCount' => User::where('account_type', 'admin')->count(),
            'campaignCounts' => $campaignCounts,
            'campaignTotal' => array_sum($campaignCounts),
            'offerCount' => Offer::count(),
            'applicationCounts' => [
                'pending' => Application::where('status', 'pending')->count(),
                'accepted' => Application::where('status', 'accepted')->count(),
                'rejected' => Application::where('status', 'rejected')->count(),
            ],
            'recentUsers' => User::latest()->limit(10)->get(),
        ]);
    }
}
