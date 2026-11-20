<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Collaboration\OfferSlot;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Offer;
use App\Services\ImageCropService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Admin-side offer editing — mirrors brand-side OfferController's
 * offerRules() field set for a single-offer edit (no store()/multi-date
 * creation here; admin only edits offers that already exist), with no
 * ownership check. Offers have no independent status of their own (only
 * Campaign does), so there's no toggle action here.
 */
class OfferController extends Controller
{
    private const COVER_IMAGE_WIDTH = 1200;

    private const COVER_IMAGE_HEIGHT = 675;

    public function __construct(
        private readonly ImageCropService $imageCropService
    ) {
    }

    public function edit(Campaign $campaign, Offer $offer): View
    {
        abort_unless($offer->campaign_id === $campaign->id, 404);

        $offer->load('platforms', 'locations');
        $campaign->load('brandProfile.locations');

        $timingMode = 'range';
        $prefillDate = null;

        if ($offer->visit_window_start && $offer->visit_window_end && $offer->visit_window_start->equalTo($offer->visit_window_end)) {
            $timingMode = 'specific';
            $prefillDate = $offer->visit_window_start->format('Y-m-d');
        }

        return view('admin.offers.edit', [
            'campaign' => $campaign,
            'offer' => $offer,
            'brandLocations' => $campaign->brandProfile->locations,
            'selectedLocationIds' => $offer->locations->pluck('brand_location_id')->all(),
            'selectedPlatforms' => $offer->platforms->pluck('platform')->all(),
            'timingMode' => $timingMode,
            'prefillDate' => $prefillDate,
            'hasSlots' => $offer->hasBookingSlots(),
            'slots' => $offer->bookingSlots()->orderBy('starts_at')->get()->each(function (OfferSlot $slot) {
                $slot->held_count = $slot->heldCount();
                $slot->active_count = $slot->activeCount();
            }),
        ]);
    }

    /** Add a bookable date to a v2 invitation (same rules as the brand's own form). */
    public function storeSlot(Request $request, Campaign $campaign, Offer $offer): RedirectResponse
    {
        abort_unless($offer->campaign_id === $campaign->id, 404);
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'tz' => ['nullable', 'timezone:all'],
            'capacity' => ['required', 'integer', 'min:1', 'max:200'],
            'instant_book' => ['nullable', 'boolean'],
        ]);

        $anyTime = empty($data['time']);
        $startsAt = $anyTime ? $data['day'] : Carbon::parse($data['day'].' '.$data['time'], $data['tz'] ?? 'UTC')->toIso8601String();
        if ($anyTime ? Carbon::parse($data['day'])->lt(today()) : Carbon::parse($startsAt)->lte(now())) {
            return back()->withErrors(['day' => 'Choose a date in the future.'])->withInput();
        }

        $offer->bookingSlots()->create(OfferSlot::attributesFrom([
            'starts_at' => $startsAt,
            'any_time' => $anyTime,
            'capacity' => $data['capacity'],
            'party_size_max' => (int) $offer->guests_allowed + 1,
            'instant_book' => (bool) ($data['instant_book'] ?? false),
        ]));
        $offer->syncWindowFromSlots();

        return back()->with('admin_success', 'Date added.');
    }

    /** Remove a date nobody is booked on. */
    public function destroySlot(OfferSlot $slot): RedirectResponse
    {
        if ($slot->activeCount() > 0) {
            return back()->with('admin_error', 'This date has bookings. Cancel or move them first.');
        }
        $offer = $slot->offer;
        if ($offer->bookingSlots()->count() <= 1) {
            return back()->with('admin_error', 'An invitation keeps at least one date. Pause it instead.');
        }
        $slot->delete();
        $offer->syncWindowFromSlots();

        return back()->with('admin_success', 'Date removed.');
    }

    public function update(Request $request, Campaign $campaign, Offer $offer): RedirectResponse
    {
        abort_unless($offer->campaign_id === $campaign->id, 404);

        // A v2 invitation's window and capacity mirror its dates: never overwrite them from this form.
        $hasSlots = $offer->hasBookingSlots();
        $rules = $this->offerRules($campaign);
        if ($hasSlots) {
            unset($rules['slots'], $rules['timing_mode'], $rules['visit_window_start'], $rules['visit_window_end'], $rules['dates'], $rules['dates.*']);
        }
        $validated = $request->validate($rules);

        $this->authorizeLocationIds($campaign, $validated);

        $featureImagePath = $offer->feature_image;

        if ($request->hasFile('feature_image')) {
            $featureImagePath = $this->imageCropService->saveCentered(
                $request->file('feature_image'),
                'campaigns',
                self::COVER_IMAGE_WIDTH,
                self::COVER_IMAGE_HEIGHT
            )['path'];
        }

        // Gallery: up to four photos after the cover; tick to remove, add more below.
        $removed = $validated['remove_gallery'] ?? [];
        $gallery = array_values(array_filter($offer->gallery ?? [], fn (string $p) => ! in_array(Offer::imageKey($p), $removed, true)));
        $adding = $request->file('gallery_images', []);
        if (count($gallery) + count($adding) > Offer::MAX_IMAGES - 1) {
            return back()->withInput()->withErrors(['gallery_images' => 'An invitation holds up to '.(Offer::MAX_IMAGES - 1).' photos besides the cover.']);
        }
        foreach ($adding as $file) {
            $gallery[] = $this->imageCropService->saveCentered($file, 'campaigns', self::COVER_IMAGE_WIDTH, self::COVER_IMAGE_HEIGHT)['path'];
        }

        $specificDate = ! $hasSlots && $validated['timing_mode'] === 'specific'
            ? ($validated['dates'][0] ?? null)
            : null;

        DB::transaction(function () use ($offer, $validated, $specificDate, $featureImagePath, $gallery, $hasSlots) {
            $timing = $hasSlots ? [] : [
                'slots' => $validated['slots'] ?? null,
                'visit_window_start' => $specificDate ?? $validated['visit_window_start'] ?? null,
                'visit_window_end' => $specificDate ?? $validated['visit_window_end'] ?? null,
            ];
            $offer->update($timing + [
                'name' => $validated['name'] ?? null,
                'location_mode' => $validated['location_mode'],
                'collaboration_type' => $validated['collaboration_type'],
                'brand_brief' => $validated['brand_brief'],
                'payment_type' => $validated['payment_type'],
                'cash_amount' => $validated['cash_amount'] ?? null,
                'cash_description' => $validated['cash_description'] ?? null,
                'comped_description' => $validated['comped_description'] ?? null,
                'min_followers' => $validated['min_followers'] ?? null,
                'allow_ineligible_to_apply' => $validated['allow_ineligible_to_apply'] ?? false,
                'feature_image' => $featureImagePath,
                'gallery' => $gallery ?: null,
                'guests_allowed' => $validated['guests_allowed'] ?? 0,
            ]);

            $offer->platforms()->delete();

            foreach ($validated['platforms'] as $platform) {
                $offer->platforms()->create(['platform' => $platform]);
            }

            $offer->locations()->delete();

            if ($validated['location_mode'] === 'specific') {
                foreach ($validated['location_ids'] as $locationId) {
                    $offer->locations()->create(['brand_location_id' => $locationId]);
                }
            }
        });

        return redirect()->route('admin.campaigns.offers.edit', [$campaign, $offer])->with('admin_success', 'Offer updated.');
    }

    /**
     * applications reference this offer with cascadeOnDelete() at the DB
     * level — deleting the offer deletes its applications too, hence the
     * confirm-dialog warning in the view before this is ever reached.
     */
    public function destroy(Campaign $campaign, Offer $offer): RedirectResponse
    {
        abort_unless($offer->campaign_id === $campaign->id, 404);

        $offer->delete();

        return redirect()->route('admin.campaigns.edit', $campaign)->with('admin_success', 'Offer deleted.');
    }

    private function authorizeLocationIds(Campaign $campaign, array $offerData): void
    {
        if (($offerData['location_mode'] ?? 'all') !== 'specific') {
            return;
        }

        $ownLocationIds = $campaign->brandProfile->locations()->pluck('id');

        foreach ($offerData['location_ids'] ?? [] as $locationId) {
            abort_unless($ownLocationIds->contains($locationId), 422, 'Invalid location selected.');
        }
    }

    private function offerRules(Campaign $campaign): array
    {
        $slotsRule = $campaign->capacity_mode === 'offer'
            ? ['required', 'integer', 'min:1']
            : ['nullable', 'integer', 'min:1'];

        return [
            'name' => ['nullable', 'string', 'max:255'],
            'collaboration_type' => ['required', 'in:advertisement,review,attendance'],
            'brand_brief' => ['required', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length')],
            'payment_type' => ['required', 'in:cash,comped,both'],
            'cash_amount' => ['nullable', 'integer', 'min:0', 'required_if:payment_type,cash,both'],
            'cash_description' => ['nullable', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length'), 'required_if:payment_type,cash,both'],
            'comped_description' => ['nullable', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length'), 'required_if:payment_type,comped'],
            // Same app-wide, admin-configurable floor the brand-side
            // OfferController enforces (config('app.min_followers_
            // threshold'), editable at /admin/settings) — admin edits
            // respect the same business rule, not a separate escape hatch.
            'min_followers' => ['required', 'integer', 'min:'.config('app.min_followers_threshold')],
            'location_mode' => ['required', 'in:all,specific'],
            'location_ids' => ['exclude_if:location_mode,all', 'required_if:location_mode,specific', 'array', 'min:1'],
            'location_ids.*' => ['integer', 'exists:brand_locations,id'],
            'allow_ineligible_to_apply' => ['boolean'],
            'feature_image' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            'gallery_images' => ['nullable', 'array', 'max:'.(Offer::MAX_IMAGES - 1)],
            'gallery_images.*' => ['image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            'remove_gallery' => ['nullable', 'array'],
            'remove_gallery.*' => ['string', 'max:64'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => ['string', 'in:instagram,tiktok,youtube,facebook,x'],
            'slots' => $slotsRule,
            'guests_allowed' => ['nullable', 'integer', 'min:0'],
            'timing_mode' => ['required', 'in:range,specific'],
            'visit_window_start' => ['nullable', 'date', 'required_if:timing_mode,range'],
            'visit_window_end' => ['nullable', 'date', 'after_or_equal:visit_window_start', 'required_if:timing_mode,range'],
            'dates' => ['exclude_if:timing_mode,range', 'nullable', 'array', 'min:1', 'max:1', 'required_if:timing_mode,specific'],
            'dates.*' => ['date'],
        ];
    }
}
