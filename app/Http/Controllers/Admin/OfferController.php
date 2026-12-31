<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\Content;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\InvitationResults;
use App\Domain\Collaboration\Reach;
use App\Domain\Collaboration\Removal;
use App\Domain\Collaboration\Status;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\House\ContentInput;
use App\Http\Requests\Api\V1\House\RewardInput;
use App\Models\ContentNiche;
use App\Models\Offer;
use App\Services\ImageCropService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin oversight of invitations (`offers` rows): the list across every
 * brand, editing with the brand API's own rules, and the bookable dates.
 * An invitation's window and capacity columns only mirror its dates.
 */
class OfferController extends Controller
{
    private const COVER_IMAGE_WIDTH = 1200;

    private const COVER_IMAGE_HEIGHT = 675;

    public const STATES = ['live' => 'Live', 'paused' => 'Paused', 'ended' => 'Ended', 'undated' => 'No dates'];

    public function __construct(
        private readonly ImageCropService $imageCropService
    ) {}

    public function index(Request $request): View
    {
        $state = $request->string('state', 'all')->toString();
        $type = $request->string('type', 'all')->toString();
        $reward = $request->string('reward', 'all')->toString();
        $search = trim($request->string('q')->toString());

        $offers = Offer::query()
            ->with(['brandProfile.user'])
            ->withCount([
                'bookingSlots',
                'collaborations as requests_count' => fn ($q) => $q->whereIn('status', [Status::Requested->value, Status::Waitlisted->value]),
                'collaborations as booked_count' => fn ($q) => $q->whereIn('status', Status::holdingValues()),
            ])
            ->withMin(['bookingSlots as next_date' => fn ($q) => $q->where('starts_at', '>', now())], 'starts_at')
            ->when(array_key_exists($state, self::STATES), fn ($q) => self::inState($q, $state))
            ->when(array_key_exists($type, Offer::COLLABORATION_TYPES), fn ($q) => $q->where('collaboration_type', $type))
            ->when(in_array($reward, Offer::REWARD_TYPES, true), fn ($q) => $q->whereJsonContains('rewards', [['type' => $reward]]))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('code', strtoupper($search))
                    ->orWhereHas('brandProfile', fn ($b) => $b->where('business_name', 'ilike', $like)->orWhereHas('user', fn ($u) => $u->where('code', strtoupper($search))->orWhere('username', 'ilike', $like))));
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.offers.index', [
            'offers' => $offers,
            'state' => $state,
            'type' => $type,
            'reward' => $reward,
            'search' => $search,
            'counts' => self::counts(),
        ]);
    }

    /** @return array<string, int> */
    public static function counts(): array
    {
        return collect(self::STATES)->map(fn ($label, $state) => self::inState(Offer::query(), $state)->count())->all();
    }

    /** The state an invitation is in, as creators meet it: exactly one of STATES. */
    public static function stateOf(Offer $offer): string
    {
        // The list selects both; a single invitation asks.
        $dates = $offer->booking_slots_count ?? $offer->bookingSlots()->count();
        $ahead = array_key_exists('next_date', $offer->getAttributes()) ? $offer->next_date !== null : $offer->bookingSlots()->where('starts_at', '>', now())->exists();

        return match (true) {
            $dates === 0 => 'undated',
            ! $ahead => 'ended',
            $offer->status !== 'active' => 'paused',
            default => 'live',
        };
    }

    /** @param Builder<Offer> $q @return Builder<Offer> */
    private static function inState(Builder $q, string $state): Builder
    {
        $ahead = fn ($s) => $s->where('starts_at', '>', now());

        return match ($state) {
            'undated' => $q->whereDoesntHave('bookingSlots'),
            'ended' => $q->whereHas('bookingSlots')->whereDoesntHave('bookingSlots', $ahead),
            'paused' => $q->whereHas('bookingSlots', $ahead)->where('status', '!=', 'active'),
            default => $q->whereHas('bookingSlots', $ahead)->where('status', 'active'),
        };
    }

    public function edit(Offer $offer): View
    {
        $offer->load('platforms', 'locations', 'niches', 'brandProfile.locations', 'brandProfile.user');

        return view('admin.offers.edit', [
            'offer' => $offer,
            'state' => self::stateOf($offer),
            'brandLocations' => $offer->brandProfile->locations,
            'selectedLocationIds' => $offer->locations->pluck('brand_location_id')->all(),
            'niches' => ContentNiche::query()->orderBy('sort_order')->get(),
            'selectedNicheIds' => $offer->niches->pluck('content_niche_id')->all(),
            'contentKinds' => Content::catalogue(),
            'contentCounts' => collect($offer->content ?? [])->mapWithKeys(fn (array $p) => [($p['platform'] ?? 'any').':'.$p['format'] => (int) $p['count']])->all(),
            'ownPlace' => $offer->ownPlace(),
            'reach' => Reach::of($offer)->count(),
            'results' => InvitationResults::of($offer),
            'live' => Removal::liveCount($offer),
            'total' => $offer->collaborations()->count(),
            'slots' => $offer->bookingSlots()->orderBy('starts_at')->get()->each(function (OfferSlot $slot) {
                $slot->held_count = $slot->heldCount();
                $slot->active_count = $slot->activeCount();
            }),
        ]);
    }

    /** Add a bookable date (same rules as the brand's own form). */
    public function storeSlot(Request $request, Offer $offer): RedirectResponse
    {
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'any_from' => ['nullable', 'date_format:H:i', 'required_with:any_until', 'different:any_until'],
            'any_until' => ['nullable', 'date_format:H:i', 'required_with:any_from'],
            'tz' => ['nullable', 'timezone:all'],
            'capacity' => ['required', 'integer', 'min:1', 'max:200'],
            'instant_book' => ['nullable', 'boolean'],
        ]);

        if ($offer->isGift()) {
            return back()->with('admin_error', 'A gift has one date: until when it can be asked for.');
        }
        $anyTime = empty($data['time']);
        $startsAt = $anyTime ? $data['day'] : Carbon::parse($data['day'].' '.$data['time'], $data['tz'] ?? 'UTC')->toIso8601String();
        if ($anyTime ? Carbon::parse($data['day'])->lt(today()) : Carbon::parse($startsAt)->lte(now())) {
            return back()->withErrors(['day' => 'Choose a date in the future.'])->withInput();
        }

        $offer->bookingSlots()->create(OfferSlot::attributesFrom([
            'starts_at' => $startsAt,
            'any_time' => $anyTime,
            'any_from' => $data['any_from'] ?? null,
            'any_until' => $data['any_until'] ?? null,
            'capacity' => $data['capacity'],
            'party_size_max' => (int) $offer->guests_allowed + 1,
            'instant_book' => (bool) ($data['instant_book'] ?? false),
        ]));
        $offer->syncWindowFromSlots();

        return back()->with('admin_success', 'Date added.');
    }

    /** Places and Instant Book of one date. Never below what is booked; new places move the waitlist up. */
    public function updateSlot(Request $request, OfferSlot $slot, CollaborationMachine $machine): RedirectResponse
    {
        $data = $request->validate([
            'capacity' => ['required', 'integer', 'min:1', 'max:200'],
            'instant_book' => ['nullable', 'boolean'],
            'instant_status' => ['nullable', Rule::in(Offer::PERK_STATUSES)],
        ]);
        $held = $slot->heldCount();
        if ((int) $data['capacity'] < $held) {
            return back()->with('admin_error', "This date already has {$held} booked, so it cannot hold fewer places.");
        }

        $added = (int) $data['capacity'] - (int) $slot->capacity;
        $instant = ! $slot->offer->isGift() && ($data['instant_book'] ?? false);
        $slot->forceFill(['capacity' => (int) $data['capacity'], 'instant_book' => $instant, 'instant_min_tier' => $instant ? ($data['instant_status'] ?? null) : null])->save();
        $slot->offer->syncWindowFromSlots();
        $promoted = $machine->placesAdded($slot, $added);

        return back()->with('admin_success', $promoted ? "Date saved. {$promoted} moved up from the waitlist." : 'Date saved.');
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

    public function update(Request $request, Offer $offer, CollaborationMachine $machine): RedirectResponse
    {
        // One textarea per reward type; a filled one means that reward is offered.
        $request->merge(['rewards' => collect((array) $request->input('reward_details', []))
            ->filter(fn ($d, $type) => is_string($d) && trim($d) !== '' && in_array($type, Offer::REWARD_TYPES, true))
            ->map(fn ($d, $type) => ['type' => $type, 'details' => $d])->values()->all()]);
        // One number per kind of content: "instagram:reel" => 2.
        $request->merge(['content' => collect((array) $request->input('content_counts', []))->filter(fn ($n) => is_numeric($n) && (int) $n > 0)
            ->map(fn ($n, $key) => ['platform' => ($p = strtok((string) $key, ':')) === 'any' ? null : $p, 'format' => (string) str((string) $key)->after(':'), 'count' => (int) $n])->values()->all()]);
        $validated = $request->validate($this->offerRules($offer));

        $this->authorizeLocationIds($offer, $validated);

        // The type decides how a booking completes (approval, attendance): it cannot change under live ones.
        if (($validated['collaboration_type'] === 'gift') !== $offer->isGift()) {
            return back()->withInput()->withErrors(['collaboration_type' => 'A gift stays a gift, and a visit a visit: they have different dates.']);
        }
        if ($validated['collaboration_type'] !== $offer->collaboration_type && ($live = Removal::liveCount($offer)) > 0) {
            return back()->withInput()->withErrors(['collaboration_type' => "The collaboration type cannot change while {$live} booking(s) are open."]);
        }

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

        DB::transaction(function () use ($offer, $validated, $featureImagePath, $gallery) {
            $offer->update([
                'name' => $validated['name'],
                'description' => trim((string) ($validated['description'] ?? '')),
                'location_mode' => $validated['location_mode'],
                'collaboration_type' => $validated['collaboration_type'],
                'brand_brief' => trim((string) ($validated['brand_brief'] ?? '')),
                'rewards' => Offer::rewardsFrom($validated['rewards']),
                'allow_ineligible_to_apply' => $validated['allow_ineligible_to_apply'] ?? false,
                'feature_image' => $featureImagePath,
                'gallery' => $gallery ?: null,
                'guests_allowed' => $validated['guests_allowed'] ?? 0,
                'min_status' => $validated['min_status'] ?? null,
                'languages' => ($validated['languages'] ?? []) ?: null,
                'deliver_days' => $validated['deliver_days'] ?? $offer->deliver_days,
                ...($offer->isGift() ? ['gift_first_come' => (bool) ($validated['gift_first_come'] ?? false), 'gift_details' => $validated['gift_details'] ?? null] : []),
            ]);
            $offer->syncPartySize();

            $offer->niches()->delete();
            foreach ($validated['niches'] ?? [] as $id) {
                $offer->niches()->create(['content_niche_id' => $id]);
            }

            // One from before 0.20.0 keeps its list of platforms until it says exactly what is wanted.
            if ($offer->content !== null || $validated['content'] !== []) {
                $offer->setContent($validated['content']);
            }

            $keep = $offer->ownPlace();
            $offer->locations()->delete();
            if ($keep !== null && $validated['location_mode'] === 'all') {
                $keep->delete();
            }

            if ($validated['location_mode'] === 'specific') {
                foreach ($validated['location_ids'] as $locationId) {
                    $offer->locations()->create(['brand_location_id' => $locationId]);
                }
            }
        });

        // Whoever is booked agreed to something: they're asked, as when the brand changes it.
        $machine->termsChanged($offer->refresh(), $request->user());

        return redirect()->route('admin.invitations.edit', $offer)->with('admin_success', 'Invitation updated.');
    }

    /** Pausing takes it out of Discover; bookings stay. */
    public function toggleStatus(Offer $offer): RedirectResponse
    {
        $offer->forceFill(['status' => $offer->isActive() ? 'inactive' : 'active'])->save();

        return back()->with('admin_success', $offer->isActive() ? 'Live again.' : 'Paused. Creators no longer see it; bookings stay.');
    }

    /** Live bookings are cancelled first (both parties are told), then the invitation and its history go. */
    public function destroy(Request $request, Offer $offer, Removal $removal): RedirectResponse
    {
        $removal->offer($offer, $request->user());

        return redirect()->route('admin.invitations.index')->with('admin_success', 'Invitation deleted.');
    }

    private function authorizeLocationIds(Offer $offer, array $offerData): void
    {
        if (($offerData['location_mode'] ?? 'all') !== 'specific') {
            return;
        }

        $ownLocationIds = $offer->brandProfile->locations()->pluck('id')->push((int) $offer->ownPlace()?->id);

        foreach ($offerData['location_ids'] ?? [] as $locationId) {
            abort_unless($ownLocationIds->contains($locationId), 422, 'Invalid location selected.');
        }
    }

    /** The brand API's rules (StoreInvitationRequest), minus what only the Builder sends. */
    private function offerRules(Offer $offer): array
    {
        return RewardInput::rules() + array_intersect_key(ContentInput::rules() + ContentInput::details(), array_flip(['content', 'content.*', 'content.*.platform', 'content.*.format', 'content.*.count', 'languages', 'languages.*', 'deliver_days', 'gift_first_come', 'gift_details'])) + [
            'name' => ['required', 'string', 'min:5', 'max:60'],
            'description' => ['nullable', 'string', 'max:'.config('app.description_max_length')],
            'niches' => ['nullable', 'array', 'max:'.Offer::MAX_NICHES],
            'niches.*' => ['integer', 'distinct', 'exists:content_niches,id'],
            'collaboration_type' => ['required', Rule::in(array_keys(Offer::COLLABORATION_TYPES))],
            'brand_brief' => ['nullable', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length')],
            'location_mode' => ['required', 'in:all,specific'],
            'location_ids' => ['exclude_if:location_mode,all', 'required_if:location_mode,specific', 'array', 'min:1'],
            'location_ids.*' => ['integer', 'distinct', 'exists:brand_locations,id'],
            'allow_ineligible_to_apply' => ['boolean'],
            'feature_image' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            'gallery_images' => ['nullable', 'array', 'max:'.(Offer::MAX_IMAGES - 1)],
            'gallery_images.*' => ['image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            'remove_gallery' => ['nullable', 'array'],
            'remove_gallery.*' => ['string', 'max:64'],
            'guests_allowed' => ['nullable', 'integer', 'min:0', 'max:'.Offer::GUESTS_MAX],
            'min_status' => ['nullable', Rule::in(Offer::PERK_STATUSES)],
        ];
    }
}
