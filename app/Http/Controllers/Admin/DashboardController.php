<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Status;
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
            // v2 bookings by stage (the legacy applications are retired; their admin list stays for reference).
            'bookingCounts' => (function () {
                $by = Collaboration::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
                $n = fn (Status ...$s) => (int) collect($s)->sum(fn (Status $x) => $by[$x->value] ?? 0);

                return [
                    'requests' => $n(Status::Requested, Status::Waitlisted),
                    'today' => Collaboration::query()->where('status', Status::Confirmed->value)->whereHas('slot', fn ($q) => $q->whereBetween('starts_at', [now()->startOfDay(), now()->endOfDay()]))->count(),
                    'upcoming' => $n(Status::Confirmed),
                    'delivery' => $n(Status::CheckedIn, Status::Delivered),
                    'completed' => $n(Status::Completed),
                    'ended' => $n(Status::Cancelled, Status::Declined, Status::Expired, Status::NoShow),
                ];
            })(),
            'recentUsers' => User::latest()->limit(10)->get(),
        ]);
    }
}
