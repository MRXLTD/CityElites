<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Domain\Collaboration\SuggestedCreators;
use App\Domain\Membership\Setup;
use App\Domain\Notices\TonightAlert;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\House\ListInvitationsRequest;
use App\Http\Requests\Api\V1\House\SlotRequest;
use App\Http\Requests\Api\V1\House\StoreInvitationRequest;
use App\Http\Requests\Api\V1\House\UpdateInvitationRequest;
use App\Http\Resources\Api\V1\House\BrandInvitationResource;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\InfluencerSocial;
use App\Models\Offer;
use App\Models\User;
use App\Services\ImageCropService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Illuminate\Support\defer;

class InvitationController extends Controller
{
    /**
     * List my invitations
     *
     * Everything this brand has published, with bookings counts and slot
     * occupancy. `scope`: live (default), ended or all.
     */
    public function index(ListInvitationsRequest $request): AnonymousResourceCollection
    {
        $brand = $this->brand($request);
        $scope = $request->string('scope', 'live')->toString();

        $offers = Offer::query()
            ->whereHas('campaign', fn ($q) => $q->where('brand_profile_id', $brand->id))
            ->when($scope === 'live', fn ($q) => $q->bookable()->whereHas('campaign', fn ($c) => $c->where('status', 'active')))
            ->when($scope === 'ended', fn ($q) => $q->where(fn ($w) => $w->whereDate('visit_window_end', '<', now()->toDateString())->orWhereHas('campaign', fn ($c) => $c->where('status', '!=', 'active'))))
            ->with($this->relations())
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        request()->attributes->set('offer_counts', $this->counts($offers->pluck('id')));

        return BrandInvitationResource::collection($offers);
    }

    /** Show an invitation */
    public function show(Request $request, Offer $offer): BrandInvitationResource
    {
        $this->owned($request, $offer);

        return $this->present($offer);
    }

    /**
     * Publish an invitation
     *
     * Creates the invitation (and its collection, unless you pass an existing
     * one) together with its bookable slots, in one step. It is live at once.
     */
    public function store(StoreInvitationRequest $request): JsonResponse
    {
        $brand = $this->brand($request);
        Setup::require($request->user());
        Plans::require($brand, Feature::LiveInvitations);
        if (collect($request->validated('slots'))->contains(fn (array $s) => (bool) ($s['instant_book'] ?? false))) {
            Plans::require($brand, Feature::InstantBook);
        }

        $data = $request->validated() + ['collaboration_type' => 'review', 'min_followers' => (int) config('app.min_followers_threshold'), 'platforms' => array_keys(InfluencerSocial::PLATFORM_LABELS), 'niche_ids' => [], 'location_mode' => 'all'];
        $data['description'] = trim((string) ($data['description'] ?? ''));
        $locationIds = collect($data['location_ids'] ?? []);
        if ($data['location_mode'] === 'specific'
            && $locationIds->diff($brand->locations()->pluck('id'))->isNotEmpty()) {
            throw CollaborationException::notBookable('location');
        }

        // The photos were cropped and uploaded first (POST /house/covers); they must be this brand's.
        $paths = array_map(fn (string $token) => $this->stagedPath($token, $brand) ?? $this->copyOfOwn($token, $brand) ?? throw ValidationException::withMessages(['cover' => 'Add a cover photo.']), $data['images'] ?? [$data['cover']]);
        $cover = ['path' => $paths[0]];
        $gallery = array_slice($paths, 1);

        $offer = DB::transaction(function () use ($data, $brand, $locationIds, $cover, $gallery) {
            $campaign = $data['collection_id'] ?? null
                ? Campaign::query()->where('brand_profile_id', $brand->id)->findOrFail($data['collection_id'])
                : tap(Campaign::query()->create([
                    'brand_profile_id' => $brand->id,
                    'name' => Str::limit($data['title'], 30, ''),
                    'description' => $data['description'],
                    'capacity_mode' => 'offer',
                    'status' => 'active',
                    'feature_image' => $cover['path'],
                ]), function (Campaign $campaign) use ($data) {
                    foreach ($data['niche_ids'] as $nicheId) {
                        $campaign->niches()->create(['content_niche_id' => $nicheId]);
                    }
                });

            $slots = collect($data['slots']);
            $offer = $campaign->offers()->create([
                'name' => $data['title'],
                'feature_image' => $cover['path'],
                'gallery' => $gallery ?: null,
                'collaboration_type' => $data['collaboration_type'],
                'brand_brief' => $data['brief'],
                'rewards' => $rewards = Offer::rewardsFrom($data['rewards']),
                'payment_type' => $rewards[0]['type'],
                'min_followers' => $data['min_followers'],
                'allow_ineligible_to_apply' => $data['allow_ineligible_to_apply'] ?? false,
                'guests_allowed' => $data['guests_allowed'] ?? 0,
                'deliver_days' => $data['deliver_days'] ?? 14,
                'content_reuse' => $data['content_reuse'] ?? 'none',
                'repeat_allowed' => $data['repeat_allowed'] ?? false,
                'min_status' => $data['min_status'] ?? null,
                ...Offer::extraFrom($data['extra'] ?? null),
                'location_mode' => $data['location_mode'],
                'slots' => $slots->sum('capacity'),
                'visit_window_start' => $slots->min(fn ($s) => substr($s['starts_at'], 0, 10)),
                'visit_window_end' => $slots->max(fn ($s) => substr($s['starts_at'], 0, 10)),
            ]);

            foreach ($data['platforms'] as $platform) {
                $offer->platforms()->create(['platform' => $platform]);
            }
            if ($data['location_mode'] === 'specific') {
                foreach ($locationIds as $id) {
                    $offer->locations()->create(['brand_location_id' => $id]);
                }
            }
            foreach ($slots as $slot) {
                $offer->bookingSlots()->create(OfferSlot::attributesFrom($slot));
            }
            // The window from the stored (UTC) dates, not the raw input.
            $offer->syncWindowFromSlots();

            return $offer;
        });

        return $this->present($offer)->response()->setStatusCode(201);
    }

    /**
     * Edit an invitation or pause and resume it
     *
     * Creators already booked keep what they agreed on until they accept a new
     * reward, brief, number of guests or use of the content.
     */
    public function update(UpdateInvitationRequest $request, Offer $offer, CollaborationMachine $machine): BrandInvitationResource
    {
        $this->owned($request, $offer);
        $data = $request->validated();
        $places = isset($data['location_mode']) ? $this->placesFor($offer, $data) : null;
        if (($data['status'] ?? null) === 'active' && $offer->campaign->status !== 'active' && $offer->isBookable()) {
            Plans::require($this->brand($request), Feature::LiveInvitations);
        }

        DB::transaction(function () use ($data, $offer, $places) {
            if ($places !== null) {
                $offer->forceFill(['location_mode' => $data['location_mode']])->save();
                $offer->locations()->delete();
                foreach ($data['location_mode'] === 'specific' ? $places : [] as $id) {
                    $offer->locations()->create(['brand_location_id' => $id]);
                }
            }
            $map = ['title' => 'name', 'brief' => 'brand_brief'];
            $attrs = [];
            if (isset($data['rewards'])) {
                $rewards = Offer::rewardsFrom($data['rewards']);
                $attrs['rewards'] = $rewards;
                $attrs['payment_type'] = $rewards[0]['type'];
            }
            foreach (['title', 'brief', 'min_followers', 'allow_ineligible_to_apply', 'guests_allowed', 'deliver_days', 'content_reuse', 'repeat_allowed', 'min_status'] as $key) {
                if (array_key_exists($key, $data)) {
                    $attrs[$map[$key] ?? $key] = $data[$key];
                }
            }
            if (array_key_exists('extra', $data)) {
                $attrs += Offer::extraFrom($data['extra']);
            }
            if ($attrs) {
                $offer->forceFill($attrs)->save();
            }
            if (array_key_exists('guests_allowed', $attrs)) {
                $offer->syncPartySize();
            }
            if (isset($data['status'])) {
                $offer->campaign->forceFill(['status' => $data['status']])->save();
            }
            if (array_key_exists('description', $data)) {
                $offer->campaign->forceFill(['description' => trim((string) $data['description'])])->save();
            }
        });
        $machine->termsChanged($offer->refresh(), $request->user());

        return $this->present($offer);
    }

    /**
     * The locations an edited invitation will have. One where a creator is
     * booked cannot go (user decision 2026-12-25).
     *
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function placesFor(Offer $offer, array $data): array
    {
        $own = $offer->campaign->brandProfile->locations()->pluck('id')->map(fn ($id) => (int) $id);
        if ($data['location_mode'] === 'all') {
            return $own->values()->all();
        }
        $chosen = collect($data['location_ids'])->map(fn ($id) => (int) $id);
        if ($chosen->diff($own)->isNotEmpty()) {
            throw CollaborationException::notBookable('location');
        }
        $booked = $offer->collaborations()->where('status', Status::Confirmed->value)->whereNotNull('brand_location_id')->pluck('brand_location_id')->map(fn ($id) => (int) $id);
        if ($booked->diff($chosen)->isNotEmpty()) {
            throw CollaborationException::locationInUse();
        }

        return $chosen->values()->all();
    }

    /**
     * Upload a cover for a new invitation
     *
     * Before publishing: crops the photo to 16:9 (1200×675 WebP) using the
     * rectangle chosen in the cropper (source pixels; centred when omitted)
     * and returns a `cover` token to send with the publish request. Tokens
     * last a day.
     *
     * @return array{cover: string, url: string}
     */
    public function stageCover(Request $request, ImageCropService $images): array
    {
        $brand = $this->brand($request);
        $saved = $images->save($request->file('image'), 'campaigns', 1200, 675, $this->cropRect($request));
        $token = pathinfo($saved['path'], PATHINFO_FILENAME);
        Cache::put(self::coverKey($token), ['brand' => $brand->id, 'path' => $saved['path']], now()->addDay());

        return ['cover' => (string) $token, 'url' => (string) $saved['url']];
    }

    /**
     * Set the cover photo
     *
     * Crops to 16:9 with the cropper's rectangle (centred when omitted) and
     * stores it as WebP.
     */
    public function cover(Request $request, Offer $offer, ImageCropService $images): BrandInvitationResource
    {
        $this->owned($request, $offer);
        $saved = $images->save($request->file('image'), 'campaigns', 1200, 675, $this->cropRect($request));
        $offer->forceFill(['feature_image' => $saved['path']])->save();

        return $this->present($offer);
    }

    /**
     * Arrange the photos
     *
     * The whole gallery in order, 1 to 5 keys: each is a photo the invitation
     * already has (its `images[].key`) or a token from POST /house/covers.
     * The first becomes the cover; photos left out are removed.
     */
    public function images(Request $request, Offer $offer): BrandInvitationResource
    {
        $this->owned($request, $offer);
        $brand = $this->brand($request);
        $data = $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:'.Offer::MAX_IMAGES],
            'images.*' => ['required', 'string', 'max:64', 'distinct'],
        ]);
        $current = collect($offer->imagePaths())->keyBy(fn (string $p) => Offer::imageKey($p));
        $paths = [];
        foreach ($data['images'] as $i => $key) {
            $paths[] = $current->get($key) ?? $this->stagedPath($key, $brand)
                ?? throw ValidationException::withMessages(["images.$i" => 'That photo is no longer available. Add it again.']);
        }
        $offer->forceFill(['feature_image' => $paths[0], 'gallery' => array_slice($paths, 1) ?: null])->save();

        return $this->present($offer);
    }

    /** The stored path of a photo this brand staged with POST /house/covers. */
    private function stagedPath(string $token, BrandProfile $brand): ?string
    {
        $staged = Cache::get(self::coverKey($token));

        return is_array($staged) && (int) $staged['brand'] === (int) $brand->id ? (string) $staged['path'] : null;
    }

    /** Repeat invitation: a copy of a photo from one of the brand's own invitations, so each keeps its own file. */
    private function copyOfOwn(string $key, BrandProfile $brand): ?string
    {
        $path = Offer::query()->whereHas('campaign', fn ($q) => $q->where('brand_profile_id', $brand->id))->latest('id')->get()
            ->flatMap(fn (Offer $o) => $o->imagePaths())->first(fn (string $p) => Offer::imageKey($p) === $key);
        $file = $path === null ? null : Str::after($path, 'storage/');
        if ($file === null || ! Storage::disk('public')->exists($file)) {
            return null;
        }
        $copy = dirname($file).'/'.Str::random(40).'.'.pathinfo($file, PATHINFO_EXTENSION);
        Storage::disk('public')->copy($file, $copy);

        return 'storage/'.$copy;
    }

    /** @return array{x: float, y: float, width: float, height: float}|null */
    private function cropRect(Request $request): ?array
    {
        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            'crop_x' => ['nullable', 'numeric', 'min:0', 'required_with:crop_width'],
            'crop_y' => ['nullable', 'numeric', 'min:0', 'required_with:crop_width'],
            'crop_width' => ['nullable', 'numeric', 'min:1'],
            'crop_height' => ['nullable', 'numeric', 'min:1', 'required_with:crop_width'],
        ]);

        return isset($data['crop_width'])
            ? ['x' => (float) $data['crop_x'], 'y' => (float) $data['crop_y'], 'width' => (float) $data['crop_width'], 'height' => (float) $data['crop_height']]
            : null;
    }

    private static function coverKey(string $token): string
    {
        return 'house-cover:'.$token;
    }

    /**
     * Invite a creator
     *
     * From a creator's profile: offer them this invitation (optionally a
     * specific date). They accept or decline, as with any request.
     */
    public function invite(Request $request, Offer $offer, CollaborationMachine $machine): JsonResponse
    {
        $this->owned($request, $offer);
        Setup::require($request->user());
        Plans::require($this->brand($request), Feature::Invites);
        $data = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'slot_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'location_id' => ['nullable', 'integer'],
        ]);
        $creator = User::query()->where('username', strtolower($data['username']))->where('account_type', 'influencer')->whereNull('suspended_at')->firstOrFail()->influencerProfile;
        abort_unless($creator, 404);
        $slot = isset($data['slot_id']) ? OfferSlot::query()->where('offer_id', $offer->id)->find($data['slot_id']) : null;
        if (isset($data['slot_id']) && ! $slot) {
            throw CollaborationException::notBookable('slot_mismatch');
        }
        $c = $machine->invite($request->user(), $creator, $offer, $slot, $data['note'] ?? null, isset($data['location_id']) ? (int) $data['location_id'] : null);

        return response()->json(['id' => (int) $c->id, 'code' => (string) $c->code, 'status' => (string) $c->status->value], 201);
    }

    // ---- slots -------------------------------------------------------

    /** Add a bookable date */
    public function addSlot(SlotRequest $request, Offer $offer): JsonResponse
    {
        $this->owned($request, $offer);
        // A new date brings an ended invitation back: one more that is live.
        if (! $offer->isBookable() && $offer->campaign->status === 'active') {
            Plans::require($this->brand($request), Feature::LiveInvitations);
        }
        if ($request->boolean('instant_book')) {
            Plans::require($this->brand($request), Feature::InstantBook);
        }
        $offer->bookingSlots()->create(OfferSlot::attributesFrom($request->validated()));
        $offer->syncWindowFromSlots();

        return $this->present($offer)->response()->setStatusCode(201);
    }

    /**
     * Offer a place for tonight
     *
     * On an invitation that is online: a time later today at one of its
     * locations. Creators who fit it and are nearby hear about it at once, and
     * whoever takes it is booked without an answer from you. `told` is how many
     * hear about it.
     *
     * @response array{invitation: BrandInvitationResource, told: int}
     */
    public function tonight(Request $request, Offer $offer, TonightAlert $alert): JsonResponse
    {
        $this->owned($request, $offer);
        $data = $request->validate([
            /** An ISO 8601 moment with its offset. */
            'starts_at' => ['required', 'date'],
            'capacity' => ['required', 'integer', 'min:1', 'max:20'],
            /** Left out: the invitation's only location. */
            'location_id' => ['nullable', 'integer'],
        ]);
        Setup::require($request->user());
        Plans::require($this->brand($request), Feature::Tonight);
        if ($offer->campaign->status !== 'active') {
            throw CollaborationException::notBookable('campaign_inactive');
        }
        if (! $offer->isBookable()) {
            Plans::require($this->brand($request), Feature::LiveInvitations);
        }
        $places = $offer->eligibleLocations();
        $place = isset($data['location_id']) ? $places->firstWhere('id', (int) $data['location_id']) : ($places->count() === 1 ? $places->first() : null);
        if ($place === null) {
            throw isset($data['location_id']) ? CollaborationException::notBookable('location') : CollaborationException::missing('location');
        }
        $at = Carbon::parse($data['starts_at']);
        $zone = $place->timezone ?: 'UTC';
        if ($at->isPast() || ! $at->copy()->setTimezone($zone)->isSameDay(now($zone))) {
            throw CollaborationException::notToday();
        }

        $slot = $offer->bookingSlots()->create([
            'tonight' => true,
            'brand_location_id' => $place->id,
        ] + OfferSlot::attributesFrom(['starts_at' => $data['starts_at'], 'capacity' => $data['capacity'], 'party_size_max' => (int) $offer->guests_allowed + 1, 'instant_book' => true]));
        $offer->syncWindowFromSlots();
        $slot->load('location')->setRelation('offer', $offer);
        $creators = $alert->audience($slot);
        defer(fn () => $alert->send($slot, $creators));

        return response()->json(['invitation' => $this->present($offer)->resolve(), 'told' => $creators->count()], 201);
    }

    /** Change a date. Not possible once it has bookings, except for capacity above what is taken. */
    public function updateSlot(SlotRequest $request, OfferSlot $slot, CollaborationMachine $machine): BrandInvitationResource
    {
        $offer = $slot->offer;
        $this->owned($request, $offer);
        $data = $request->validated();

        $active = $slot->activeCount();
        $moved = ! $slot->starts_at->equalTo(Carbon::parse(OfferSlot::attributesFrom($data)['starts_at']));
        if ($active > 0 && $moved) {
            throw CollaborationException::slotInUse();
        }
        if ((int) $data['capacity'] < $slot->heldCount()) {
            throw CollaborationException::slotInUse();
        }

        if (($data['instant_book'] ?? false) && ! $slot->instant_book) {
            Plans::require($this->brand($request), Feature::InstantBook);
        }

        $added = (int) $data['capacity'] - (int) $slot->capacity;
        $changes = OfferSlot::attributesFrom($data);
        if ($slot->tonight) {
            // Still later today: a place for tonight, booked at once. Moved to another day it is a date like any other.
            $zone = $slot->location?->timezone ?: 'UTC';
            $changes = $changes['starts_at']->copy()->setTimezone($zone)->isSameDay(now($zone)) && ! $changes['any_time']
                ? ['instant_book' => true, 'instant_min_tier' => null] + $changes
                : ['tonight' => false] + $changes;
        }
        $slot->forceFill($changes)->save();
        $offer->syncWindowFromSlots();
        $machine->placesAdded($slot, $added);

        return $this->present($offer);
    }

    /**
     * Close or reopen a date
     *
     * A closed date takes no new requests; bookings already made for it stay.
     * Requests nobody has answered yet are kept too, for the brand to decide.
     */
    public function closeSlot(Request $request, OfferSlot $slot): BrandInvitationResource
    {
        $offer = $slot->offer;
        $this->owned($request, $offer);
        $data = $request->validate(['closed' => ['required', 'boolean']]);
        $slot->forceFill(['is_blackout' => (bool) $data['closed']])->save();

        return $this->present($offer);
    }

    /**
     * Suggested creators
     *
     * Up to ten who fit this invitation: niche, platform and followers as it
     * asks, near one of its locations first (at home, or on a trip on one of
     * its dates), higher statuses first. Not those already asked, booked or been.
     *
     * @return array{data: list<array{code: string, username: string, name: string, image_url: string|null, city: string|null, trip: array{id: int, city_id: int, city: string, country: string|null, lat: float|null, lng: float|null, starts_on: string, ends_on: string}|null, niches: list<string>, audience: int, badge: array{tier: string, label: string}|null}>}
     */
    public function suggestions(Request $request, Offer $offer, SuggestedCreators $suggested): array
    {
        $this->owned($request, $offer);

        // A plan without them: no list, and nothing to refuse.
        return ['data' => Plans::allows($this->brand($request), Feature::Suggestions) ? $suggested->for($offer) : []];
    }

    /** Remove a date that has no bookings */
    public function removeSlot(Request $request, OfferSlot $slot): BrandInvitationResource
    {
        $offer = $slot->offer;
        $this->owned($request, $offer);
        if ($slot->activeCount() > 0) {
            throw CollaborationException::slotInUse();
        }
        if ($offer->bookingSlots()->count() <= 1) {
            throw CollaborationException::lastDate();
        }
        $slot->delete();
        $offer->syncWindowFromSlots();

        return $this->present($offer);
    }

    // ---- helpers -----------------------------------------------------

    private function brand(Request $request): BrandProfile
    {
        $brand = $request->user()?->brandProfile;
        abort_unless($brand, 403);

        return $brand;
    }

    private function owned(Request $request, Offer $offer): void
    {
        $offer->loadMissing('campaign');
        abort_unless($offer->campaign->brand_profile_id === $this->brand($request)->id, 404);
    }

    private function relations(): array
    {
        return [
            'campaign.niches',
            'platforms',
            'bookingSlots' => fn ($q) => $q->withCount([
                'collaborations as held_count' => fn ($c) => $c->whereIn('status', Status::holdingValues()),
                'collaborations as pending_count' => fn ($c) => $c->whereIn('status', [Status::Requested->value, Status::Waitlisted->value]),
            ])->orderBy('starts_at'),
        ];
    }

    /** @return Collection<int, array<string, int>> */
    private function counts($offerIds): Collection
    {
        // Plain rows: `status` is an enum on the model and cannot be a plucked array key.
        return DB::table('collaborations')
            ->whereIn('offer_id', $offerIds)
            ->selectRaw('offer_id, status, count(*) as n')
            ->groupBy('offer_id', 'status')
            ->get()
            ->groupBy('offer_id')
            ->map(fn ($rows) => $rows->pluck('n', 'status')->map(fn ($n) => (int) $n)->all());
    }

    private function present(Offer $offer): BrandInvitationResource
    {
        $offer = Offer::query()->with($this->relations())->findOrFail($offer->id);
        request()->attributes->set('offer_counts', $this->counts(collect([$offer->id])));

        return new BrandInvitationResource($offer);
    }
}
