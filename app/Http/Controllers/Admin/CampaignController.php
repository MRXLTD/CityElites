<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Collaboration\Removal;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\ContentNiche;
use App\Services\ImageCropService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Collections (`campaigns` rows): what one or more invitations share, i.e.
 * the description, the niches and whether they are live or paused. The
 * Builder makes one per invitation; the invitations themselves are edited in
 * OfferController. The columns only the retired app read (dates, featured,
 * pooled capacity) are left alone.
 */
class CampaignController extends Controller
{
    private const PER_PAGE = 25;

    private const COVER_IMAGE_WIDTH = 1200;

    private const COVER_IMAGE_HEIGHT = 675;

    public function __construct(
        private readonly ImageCropService $imageCropService
    ) {}

    public function index(Request $request): View
    {
        $validStatuses = ['all', 'active', 'inactive'];
        $status = $request->query('status', 'all');
        $status = in_array($status, $validStatuses, true) ? $status : 'all';

        $search = trim((string) $request->query('q', ''));

        $campaigns = Campaign::query()
            ->with('brandProfile.user')
            ->withCount(['offers', 'collaborations'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'ilike', $like)
                        ->orWhereHas('brandProfile', fn ($q) => $q->where('business_name', 'ilike', $like));
                });
            })
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.campaigns.index', [
            'campaigns' => $campaigns,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function edit(Campaign $campaign): View
    {
        $campaign->load(['niches', 'brandProfile.user', 'offers' => fn ($q) => $q->with('platforms', 'campaign')->withCount(['collaborations', 'applications', 'bookingSlots'])->withMin(['bookingSlots as next_date' => fn ($s) => $s->where('starts_at', '>', now())], 'starts_at')->latest('id')]);

        return view('admin.campaigns.edit', [
            'campaign' => $campaign,
            'niches' => ContentNiche::orderBy('sort_order')->get(),
            'selectedNicheIds' => $campaign->niches->pluck('content_niche_id')->all(),
            'live' => Removal::liveCount($campaign),
        ]);
    }

    public function update(Request $request, Campaign $campaign): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:5', 'max:30'],
            'description' => ['required', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length')],
            'feature_image' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            'status' => ['required', 'in:active,inactive'],
            'niches' => ['required', 'array', 'min:1', 'max:'.\App\Models\Campaign::MAX_NICHES],
            'niches.*' => ['integer', 'distinct', 'exists:content_niches,id'],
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
                'status' => $validated['status'],
            ]);

            $campaign->niches()->delete();

            foreach ($validated['niches'] as $nicheId) {
                $campaign->niches()->create(['content_niche_id' => $nicheId]);
            }
        });

        return redirect()->route('admin.campaigns.edit', $campaign)->with('admin_success', 'Collection updated.');
    }

    /** Pausing hides every invitation in the collection from Discover; bookings stay. */
    public function toggleStatus(Campaign $campaign): RedirectResponse
    {
        $campaign->update([
            'status' => $campaign->status === 'active' ? 'inactive' : 'active',
        ]);

        return redirect()->back()->with('admin_success', $campaign->status === 'active' ? 'Live again.' : 'Paused. Creators no longer see it; bookings stay.');
    }

    /** Live bookings are cancelled first (both parties are told), then everything in the collection goes. */
    public function destroy(Request $request, Campaign $campaign, Removal $removal): RedirectResponse
    {
        $removal->campaign($campaign, $request->user());

        return redirect()->route('admin.campaigns.index')->with('admin_success', 'Collection deleted.');
    }
}
