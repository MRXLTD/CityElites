<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\ContentNiche;
use App\Services\ImageCropService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Admin-side campaign oversight — same field set/validation shape as the
 * brand-facing CampaignController (see that class), but with no ownership
 * check: an admin can view/edit/toggle/delete ANY brand's campaign, not
 * just campaigns owned by the acting user. Kept as its own controller
 * (not reusing CampaignController's methods directly) since the brand
 * controller's every method hard-requires account_type==='brand' plus
 * ownership — mirroring the same reasoning BrandApplicationController vs.
 * ApplicationController already documents for this codebase.
 */
class CampaignController extends Controller
{
    private const PER_PAGE = 25;

    private const COVER_IMAGE_WIDTH = 1200;

    private const COVER_IMAGE_HEIGHT = 675;

    public function __construct(
        private readonly ImageCropService $imageCropService
    ) {
    }

    public function index(Request $request): View
    {
        $validStatuses = ['all', 'active', 'inactive', 'ended'];
        $status = $request->query('status', 'all');
        $status = in_array($status, $validStatuses, true) ? $status : 'all';

        $search = trim((string) $request->query('q', ''));

        $today = now()->toDateString();

        // 'ended' is derived (an offers_count/future_offers_count
        // comparison, not a stored column) — expressed here as real
        // whereHas/whereDoesntHave conditions so filtering happens before
        // pagination, letting this run as a real DB-level paginate()
        // instead of pulling every campaign into memory on every load.
        $hasFutureOffer = function ($query) use ($today) {
            $query->where(function ($inner) use ($today) {
                $inner->whereNull('visit_window_end')
                    ->orWhereDate('visit_window_end', '>=', $today);
            });
        };

        $campaigns = Campaign::query()
            ->with('brandProfile')
            ->withCount([
                'offers',
                'offers as future_offers_count' => $hasFutureOffer,
                'applications',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'ilike', $like)
                        ->orWhereHas('brandProfile', fn ($q) => $q->where('business_name', 'ilike', $like));
                });
            })
            ->when($status === 'ended', function ($query) use ($hasFutureOffer) {
                $query->whereHas('offers')->whereDoesntHave('offers', $hasFutureOffer);
            })
            ->when(in_array($status, ['active', 'inactive'], true), function ($query) use ($status, $hasFutureOffer) {
                $query->where('status', $status)
                    ->where(function ($inner) use ($hasFutureOffer) {
                        $inner->whereDoesntHave('offers')->orWhereHas('offers', $hasFutureOffer);
                    });
            })
            ->latest()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $campaigns->getCollection()->transform(function (Campaign $campaign) {
            $campaign->derived_status = $campaign->offers_count > 0 && $campaign->future_offers_count === 0
                ? 'ended'
                : $campaign->status;

            return $campaign;
        });

        return view('admin.campaigns.index', [
            'campaigns' => $campaigns,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function edit(Campaign $campaign): View
    {
        $campaign->load(['niches', 'brandProfile', 'offers' => fn ($q) => $q->with('platforms')->withCount(['collaborations', 'applications'])]);

        return view('admin.campaigns.edit', [
            'campaign' => $campaign,
            'niches' => ContentNiche::orderBy('sort_order')->get(),
            'selectedNicheIds' => $campaign->niches->pluck('content_niche_id')->all(),
        ]);
    }

    public function update(Request $request, Campaign $campaign): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:5', 'max:30'],
            'description' => ['required', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length')],
            'feature_image' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            'is_featured' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'capacity_mode' => ['required', 'in:campaign,offer'],
            'total_slots' => ['nullable', 'integer', 'min:1', 'required_if:capacity_mode,campaign'],
            'status' => ['required', 'in:active,inactive'],
            'niches' => ['required', 'array', 'min:1'],
            'niches.*' => ['integer', 'exists:content_niches,id'],
        ]);

        $featureImagePath = $campaign->feature_image;

        if ($request->hasFile('feature_image')) {
            $featureImagePath = $this->imageCropService->saveCentered(
                $request->file('feature_image'),
                'campaigns',
                self::COVER_IMAGE_WIDTH,
                self::COVER_IMAGE_HEIGHT
            )['path'];
        }

        DB::transaction(function () use ($campaign, $validated, $featureImagePath) {
            $campaign->update([
                'name' => $validated['name'],
                'description' => $validated['description'],
                'feature_image' => $featureImagePath,
                'is_featured' => $validated['is_featured'] ?? false,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
                'capacity_mode' => $validated['capacity_mode'],
                'total_slots' => $validated['total_slots'] ?? null,
                'status' => $validated['status'],
            ]);

            $campaign->niches()->delete();

            foreach ($validated['niches'] as $nicheId) {
                $campaign->niches()->create(['content_niche_id' => $nicheId]);
            }
        });

        return redirect()->route('admin.campaigns.edit', $campaign)->with('admin_success', 'Campaign updated.');
    }

    public function toggleStatus(Campaign $campaign): RedirectResponse
    {
        $campaign->update([
            'status' => $campaign->status === 'active' ? 'inactive' : 'active',
        ]);

        return redirect()->back()->with('admin_success', 'Campaign is now '.$campaign->status.'.');
    }

    /**
     * offers/campaign_niches/applications all cascade-delete at the DB
     * level (same as the brand-side CampaignController::destroy()).
     */
    public function destroy(Campaign $campaign): RedirectResponse
    {
        $campaign->delete();

        return redirect()->route('admin.campaigns.index')->with('admin_success', 'Campaign deleted.');
    }
}
