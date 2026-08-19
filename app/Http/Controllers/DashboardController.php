<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Campaign;
use App\Models\InfluencerProfile;
use App\Models\InfluencerSocial;
use App\Models\Message;
use App\Models\User;
use App\Services\CampaignEligibilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * /dashboard — split by account type, both real data now (previously
 * home.brand/home.influencer were mostly hardcoded placeholder numbers,
 * see CLAUDE.md's "Home / Dashboard" entry). Every stat here reuses an
 * existing shared definition rather than re-deriving one (Application::
 * scopeCompleted(), CampaignEligibilityService, HasReplyTimeStat) for
 * the same "one definition, not two copies that can drift" reasoning
 * already established across this app — a dashboard number disagreeing
 * with the same stat shown on Discover/Offers/Applications/a public
 * profile would be a real, confusing bug.
 *
 * Cards with no real backing data (engagement %, budget-used %,
 * fabricated notifications) were dropped rather than left as fake
 * numbers — see the removed sections' history in git if reviving any
 * of them later; each would need its own tracked data source first
 * (page-view analytics, a budget field, a notifications table — none
 * of which exist yet).
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly CampaignEligibilityService $eligibilityService
    ) {}

    private const RECENT_ACTIVITY_LIMIT = 5;

    private const RECOMMENDED_CAMPAIGNS_LIMIT = 3;

    private const TOP_APPLICANTS_LIMIT = 5;

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->account_status !== 1) {
            return redirect()->route('home');
        }

        return $user->account_type === 'brand'
            ? $this->brand($user)
            : $this->influencer($user);
    }

    private function influencer(User $user): View
    {
        $profile = $user->influencerProfile;

        $profile->loadMissing([
            'locations.location',
            'socials',
            'niches.contentNiche',
        ]);

        $displayName = $profile?->known_as ?: explode(' ', trim($user->name))[0];

        $today = now()->toDateString();

        $applicationsTotal = $profile->applications()->count();
        $pendingCount = $profile->applications()->where('status', 'pending')->count();

        // "Accepted, visit still ahead" — distinct from completedVisits
        // below (accepted AND the visit date has passed), so the two
        // numbers never double-count the same application.
        $upcomingCount = $profile->applications()
            ->where('status', 'accepted')
            ->whereHas('offer', fn ($query) => $query->whereDate('visit_window_end', '>=', $today))
            ->count();

        $completedVisits = $profile->completedApplicationsCount();
        $collaborationScore = $profile->collaborationScorePercent();
        $replyTimeLabel = $profile->averageReplyTimeLabel();

        [$eligibleOffersNow, $newThisWeek, $recommendedCampaigns] = $this->recommendedForInfluencer($profile, $today);

        $recentActivity = Message::whereIn('conversation_id', $profile->conversations()->pluck('id'))
            ->whereNotNull('event_type')
            ->with(['conversation.brandProfile', 'conversation.influencerProfile.user'])
            ->latest()
            ->take(self::RECENT_ACTIVITY_LIMIT)
            ->get();

        return view('home.influencer', [
            'displayName' => $displayName,
            'profileImageUrl' => $profile->profileImageUrl(),
            'cities' => $profile->locations->pluck('location')->filter(),
            'niches' => $profile->niches->pluck('contentNiche')->filter(),
            'socials' => $profile->socials,
            'applicationsTotal' => $applicationsTotal,
            'pendingCount' => $pendingCount,
            'upcomingCount' => $upcomingCount,
            'completedVisits' => $completedVisits,
            'collaborationScore' => $collaborationScore,
            'replyTimeLabel' => $replyTimeLabel,
            'eligibleOffersNow' => $eligibleOffersNow,
            'newThisWeek' => $newThisWeek,
            'recommendedCampaigns' => $recommendedCampaigns,
            'recentActivity' => $recentActivity,
        ]);
    }

    /**
     * Shared source for both the "Offers For You" highlight card and the
     * "Recommended For You" list — one pass over the same active/
     * bookable campaigns rather than querying twice. Mirrors
     * CampaignDiscoveryController::searchCampaigns()'s own eligibility
     * loop (per-offer, via the same service) but deliberately skips its
     * distance/search/sort machinery — this is a small "here's what's
     * new for you" preview, not the full discovery list.
     *
     * @return array{0: int, 1: int, 2: Collection}
     */
    private function recommendedForInfluencer(InfluencerProfile $profile, string $today): array
    {
        $campaigns = Campaign::where('status', 'active')
            ->whereHas('offers', fn ($query) => $query->whereDate('visit_window_end', '>=', $today))
            ->with(['niches', 'offers.platforms', 'brandProfile.user'])
            ->get();

        $inputs = $this->eligibilityService->inputsFor($profile);

        $eligibleOffersNow = 0;
        $newThisWeek = 0;
        $recommended = collect();
        $weekAgo = now()->subDays(7);

        foreach ($campaigns as $campaign) {
            $bookableOffers = $campaign->offers->filter(
                fn ($offer) => $offer->visit_window_end && $offer->visit_window_end->toDateString() >= $today
            );

            $eligibleBookable = $bookableOffers->filter(
                fn ($offer) => $this->eligibilityService->isEligible($campaign, $offer, $inputs)
            );

            if ($eligibleBookable->isEmpty()) {
                continue;
            }

            $eligibleOffersNow += $eligibleBookable->count();

            if ($campaign->created_at->gte($weekAgo)) {
                $newThisWeek += $eligibleBookable->count();
            }

            $campaign->setRelation('offers', $bookableOffers->values());
            $recommended->push($campaign);
        }

        $recommendedCampaigns = $recommended
            ->sortByDesc('created_at')
            ->sortByDesc('is_featured')
            ->take(self::RECOMMENDED_CAMPAIGNS_LIMIT)
            ->values();

        return [$eligibleOffersNow, $newThisWeek, $recommendedCampaigns];
    }

    private function brand(User $user): View
    {
        $profile = $user->brandProfile;

        $profile->loadMissing(['locations']);

        $campaignIds = $profile->campaigns()->pluck('id');

        $campaignCount = $profile->campaigns()->count();
        $applicationsTotal = Application::whereIn('campaign_id', $campaignIds)->count();
        $pendingCount = Application::whereIn('campaign_id', $campaignIds)->where('status', 'pending')->count();
        $acceptedCount = Application::whereIn('campaign_id', $campaignIds)->where('status', 'accepted')->count();
        $rejectedCount = Application::whereIn('campaign_id', $campaignIds)->where('status', 'rejected')->count();
        $completedCount = $profile->completedCollaborationsCount();
        $replyTimeLabel = $profile->averageReplyTimeLabel();

        $approvalRate = ($acceptedCount + $rejectedCount) > 0
            ? (int) round($acceptedCount / ($acceptedCount + $rejectedCount) * 100)
            : null;

        $applicationsThisWeek = Application::whereIn('campaign_id', $campaignIds)
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        $totalReach = $this->totalReachFor($campaignIds);

        $topApplicants = Application::whereIn('campaign_id', $campaignIds)
            ->with(['influencerProfile.user', 'influencerProfile.socials'])
            ->latest()
            ->take(self::TOP_APPLICANTS_LIMIT)
            ->get()
            ->filter(fn ($application) => $application->influencerProfile && $application->influencerProfile->user)
            ->map(fn ($application) => [
                'name' => $application->influencerProfile->known_as ?: $application->influencerProfile->user->name,
                'username' => $application->influencerProfile->user->username,
                'image_url' => $application->influencerProfile->profileImageUrl(),
                'followers_label' => self::abbreviateNumber($application->influencerProfile->socials->max('following_count') ?? 0),
                'status' => $application->status,
            ])
            ->values();

        // "Top" = most applications received, not most recently created
        // (the old placeholder's actual behavior) — a more honest reading
        // of "top" for a brand checking which campaign is performing.
        // Tie-broken by newest, so equally-applied-to campaigns don't
        // flip between requests on DB return order alone.
        $topCampaign = $profile->campaigns()
            ->withCount('applications')
            ->with('offers')
            ->orderByDesc('applications_count')
            ->latest()
            ->first();

        $topCampaignOffer = $topCampaign?->offers->first();
        $topCampaignSlots = $topCampaign && $topCampaign->capacity_mode === 'campaign'
            ? $topCampaign->total_slots
            : $topCampaignOffer?->slots;

        $recentActivity = Message::whereIn('conversation_id', $profile->conversations()->pluck('id'))
            ->whereNotNull('event_type')
            ->with(['conversation.brandProfile', 'conversation.influencerProfile.user'])
            ->latest()
            ->take(self::RECENT_ACTIVITY_LIMIT)
            ->get();

        return view('home.brand', [
            'profile' => $profile,
            'location' => $profile->locations->first(),
            'campaignCount' => $campaignCount,
            'applicationsTotal' => $applicationsTotal,
            'pendingCount' => $pendingCount,
            'completedCount' => $completedCount,
            'approvalRate' => $approvalRate,
            'replyTimeLabel' => $replyTimeLabel,
            'applicationsThisWeek' => $applicationsThisWeek,
            'totalReachLabel' => self::abbreviateNumber($totalReach),
            'topApplicants' => $topApplicants,
            'topCampaign' => $topCampaign,
            'topCampaignOffer' => $topCampaignOffer,
            'topCampaignSlots' => $topCampaignSlots,
            'recentActivity' => $recentActivity,
        ]);
    }

    /**
     * Sum of each ACCEPTED applicant's own follower count (max across
     * their platforms, same aggregate CampaignEligibilityService uses
     * for the eligibility check itself) — deliberately not pending/
     * rejected applicants, so this reads as "reach actually delivered
     * through confirmed collaborations", not "reach of everyone who
     * merely applied". A plain SQL SUM(following_count) would double
     * count an influencer with several platforms linked, hence the
     * per-influencer MAX first, then summed in PHP.
     */
    private function totalReachFor(Collection $campaignIds): int
    {
        $influencerProfileIds = Application::whereIn('campaign_id', $campaignIds)
            ->where('status', 'accepted')
            ->distinct()
            ->pluck('influencer_profile_id');

        if ($influencerProfileIds->isEmpty()) {
            return 0;
        }

        return (int) InfluencerSocial::whereIn('influencer_profile_id', $influencerProfileIds)
            ->select('influencer_profile_id', DB::raw('MAX(following_count) as max_followers'))
            ->groupBy('influencer_profile_id')
            ->get()
            ->sum('max_followers');
    }

    /**
     * Compact "15.2K"/"1.2M" style — same abbreviation convention
     * brand/influencers/show.blade.php's own hero badge already uses.
     */
    private static function abbreviateNumber(int $count): string
    {
        if ($count >= 1000000) {
            return round($count / 1000000, 1).'M';
        }

        if ($count >= 1000) {
            return round($count / 1000, 1).'K';
        }

        return (string) $count;
    }
}
