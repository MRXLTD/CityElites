<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\InvitationResults;
use App\Domain\Collaboration\Near;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Places;
use App\Domain\Collaboration\Reach;
use App\Domain\Collaboration\Status;
use App\Domain\Collaboration\SuggestedCreators;
use App\Domain\Collaboration\Terms;
use App\Domain\Membership\Setup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\House\ListInvitationsRequest;
use App\Http\Requests\Api\V1\House\SlotRequest;
use App\Http\Requests\Api\V1\House\StoreInvitationRequest;
use App\Http\Requests\Api\V1\House\UpdateInvitationRequest;
use App\Http\Resources\Api\V1\House\BrandInvitationResource;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\InfluencerSocial;
use App\Models\Offer;
use App\Models\User;
use App\Services\ImageCropService;
use App\Services\Uploads;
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
            ->where('brand_profile_id', $brand->id)
            ->when($scope === 'live', fn ($q) => $q->bookable()->where('status', 'active'))
            ->when($scope === 'ended', fn ($q) => $q->where(fn ($w) => $w->whereDate('visit_window_end', '<', now()->toDateString())->orWhere('status', '!=', 'active')))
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
     * Creates the invitation together with its bookable slots, in one step. It
     * is live at once, and those in `invite` are invited with it: for the first
     * date with a place, at the location nearest to them. They may propose another date.
     */
    public function store(StoreInvitationRequest $request, CollaborationMachine $machine): JsonResponse
    {
        $brand = $this->brand($request);
        Setup::require($request->user());
        Plans::require($brand, Feature::LiveInvitations);
        if (collect($request->validated('slots'))->contains(fn (array $s) => (bool) ($s['instant_book'] ?? false))) {
            Plans::require($brand, Feature::InstantBook);
        }

        if ($request->filled('invite')) {
            Plans::require($brand, Feature::Invites);
        }

        $data = $request->validated() + ['collaboration_type' => 'review', 'niche_ids' => [], 'location_mode' => 'all'];
        if ($data['collaboration_type'] === 'advertisement') {
            Plans::require($brand, Feature::Advertisements);
        }
        if (($data['min_status'] ?? null) !== null) {
            Plans::require($brand, Feature::ByStatus);
        }
        $gift = $data['collaboration_type'] === 'gift';
        if ($data['collaboration_type'] === 'attendance' && ($data['place_id'] ?? null) === null && Places::isRemote($brand)) {
            throw ValidationException::withMessages(['collaboration_type' => w('To invite somebody to come by, add a business location first.')]);
        }
        if ($gift) {
            // One date, the last day to ask for it; whoever has it needs no place at a table.
            $data['slots'] = [['any_time' => true, 'instant_book' => false, 'party_size_max' => 1] + $data['slots'][0]];
            $data['guests_allowed'] = 0;
        }
        $own = $this->ownAddress($data['place_id'] ?? null, $brand);
        $data['location_mode'] = $own === null ? $data['location_mode'] : 'specific';
        $data['description'] = trim((string) ($data['description'] ?? ''));
        $locationIds = collect($data['location_ids'] ?? []);
        if ($data['location_mode'] === 'specific' && $own === null
            && $locationIds->diff($brand->locations()->pluck('id'))->isNotEmpty()) {
            throw CollaborationException::notBookable('location');
        }

        // The photos were cropped and uploaded first (POST /house/covers); they must be this brand's.
        $paths = array_map(fn (string $token) => $this->stagedPath($token, $brand) ?? $this->copyOfOwn($token, $brand) ?? throw ValidationException::withMessages(['cover' => w('Add a cover photo.')]), $data['images'] ?? [$data['cover']]);
        $cover = ['path' => $paths[0]];
        $gallery = array_slice($paths, 1);

        $offer = DB::transaction(function () use ($data, $brand, $locationIds, $cover, $gallery, $gift, $own) {
            $slots = collect($data['slots']);
            $offer = Offer::query()->create([
                'brand_profile_id' => $brand->id,
                'status' => 'active',
                'description' => $data['description'],
                'name' => $data['title'],
                'feature_image' => $cover['path'],
                'gallery' => $gallery ?: null,
                'collaboration_type' => $data['collaboration_type'],
                'brand_brief' => (string) ($data['brief'] ?? ''),
                'rewards' => Offer::rewardsFrom($data['rewards']),
                'allow_ineligible_to_apply' => $data['allow_ineligible_to_apply'] ?? false,
                'guests_allowed' => $data['guests_allowed'] ?? 0,
                'deliver_days' => $data['deliver_days'] ?? Terms::DELIVER_DAYS,
                'repeat_allowed' => $data['repeat_allowed'] ?? false,
                'min_status' => $data['min_status'] ?? null,
                'languages' => ($data['languages'] ?? []) ?: null,
                'gift_by' => $gift ? $data['gift_by'] : null,
                'gift_first_come' => $gift && ($data['gift_first_come'] ?? false),
                'gift_details' => $gift ? ($data['gift_details'] ?? null) : null,
                'location_mode' => $data['location_mode'],
                'slots' => $slots->sum('capacity'),
                'visit_window_start' => $slots->min(fn ($s) => substr($s['starts_at'], 0, 10)),
                'visit_window_end' => $slots->max(fn ($s) => substr($s['starts_at'], 0, 10)),
            ]);

            foreach ($data['niche_ids'] as $nicheId) {
                $offer->niches()->create(['content_niche_id' => $nicheId]);
            }
            // Apps before 0.20.0 name platforms alone, all five of them for "whichever".
            if (! array_key_exists('content', $data) && isset($data['platforms'])) {
                foreach (count(array_unique($data['platforms'])) < count(InfluencerSocial::PLATFORM_LABELS) ? array_unique($data['platforms']) : [] as $platform) {
                    $offer->platforms()->create(['platform' => $platform]);
                }
            } else {
                $offer->setContent($data['content'] ?? []);
            }
            if ($own !== null) {
                $locationIds = collect([$brand->hasMany(BrandLocation::class)->create($own)->id]);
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
        $this->inviteAll($offer->fresh(), $data['invite'] ?? [], $request->user(), $machine);

        return $this->present($offer)->response()->setStatusCode(201);
    }

    /** @return array<string, mixed>|null the address picked from the search a moment ago, for one invitation alone */
    private function ownAddress(?string $placeId, BrandProfile $brand): ?array
    {
        if ($placeId === null || $placeId === '') {
            return null;
        }
        $found = Cache::get(BrandLocation::searchKey($brand, $placeId));
        if (! is_array($found)) {
            throw ValidationException::withMessages(['place_id' => w('Search for the address again, then pick it from the list.')]);
        }

        return BrandLocation::attributesFrom($found) + ['one_off' => true];
    }

    /** Whoever cannot be invited (paused a minute ago, say) is left out: the invitation is online all the same. @param list<string> $usernames */
    private function inviteAll(Offer $offer, array $usernames, User $brandUser, CollaborationMachine $machine): void
    {
        foreach ($usernames as $username) {
            $creator = User::query()->where('username', strtolower($username))->where('account_type', 'influencer')->first()?->influencerProfile;
            $slot = $offer->bookingSlots()->where('is_blackout', false)->where('starts_at', '>', now())->orderBy('starts_at')->get()->first(fn (OfferSlot $s) => ! $s->isFull());
            if ($creator === null || $slot === null) {
                continue;
            }
            $home = $creator->locations()->with('location')->orderBy('sort_order')->first()?->location;
            $place = $offer->eligibleLocations()->sortBy(fn (BrandLocation $l) => $home?->latitude === null ? 0 : Near::km((float) $l->latitude, (float) $l->longitude, (float) $home->latitude, (float) $home->longitude))->first();
            try {
                $machine->invite($brandUser, $creator, $offer, $slot, null, $place?->id);
            } catch (CollaborationException) {
                continue;
            }
        }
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
        $brand = $this->brand($request);
        $own = $this->ownAddress($data['place_id'] ?? null, $brand);
        if ($own !== null) {
            $data['location_mode'] = 'specific';
        }
        $places = isset($data['location_mode']) ? $this->placesFor($offer, $data) : null;
        if (($data['status'] ?? null) === 'active' && $offer->status !== 'active' && $offer->isBookable()) {
            Plans::require($brand, Feature::LiveInvitations);
            if ($offer->collaboration_type === 'advertisement') {
                Plans::require($brand, Feature::Advertisements);
            }
        }
        // One that has it keeps it, and may always open up again.
        if (($data['min_status'] ?? null) !== null && $data['min_status'] !== $offer->min_status) {
            Plans::require($brand, Feature::ByStatus);
        }

        DB::transaction(function () use ($data, $offer, $places, $own, $brand) {
            if ($places !== null) {
                $before = $offer->location_mode === 'specific' ? $offer->locations()->pluck('brand_location_id') : collect();
                $offer->forceFill(['location_mode' => $data['location_mode']])->save();
                $offer->locations()->delete();
                if ($own !== null) {
                    $places = [$brand->hasMany(BrandLocation::class)->create($own)->id];
                }
                foreach ($data['location_mode'] === 'specific' ? $places : [] as $id) {
                    $offer->locations()->create(['brand_location_id' => $id]);
                }
                // An address for this one alone goes with it.
                BrandLocation::query()->where('one_off', true)->whereIn('id', $before->diff($places))->get()->each->delete();
            }
            $map = ['title' => 'name', 'brief' => 'brand_brief'];
            $attrs = [];
            if (isset($data['rewards'])) {
                $attrs['rewards'] = Offer::rewardsFrom($data['rewards']);
            }
            foreach (['title', 'brief', 'allow_ineligible_to_apply', 'guests_allowed', 'deliver_days', 'repeat_allowed', 'min_status', 'languages', 'gift_first_come', 'gift_details'] as $key) {
                if (array_key_exists($key, $data)) {
                    $attrs[$map[$key] ?? $key] = $data[$key];
                }
            }
            if (array_key_exists('brand_brief', $attrs)) {
                $attrs['brand_brief'] = trim((string) $attrs['brand_brief']);
            }
            if (array_key_exists('languages', $attrs)) {
                $attrs['languages'] = $attrs['languages'] ?: null;
            }
            if ($offer->isGift()) {
                unset($attrs['guests_allowed']);
            }
            if ($attrs) {
                $offer->forceFill($attrs)->save();
            }
            if (array_key_exists('guests_allowed', $attrs)) {
                $offer->syncPartySize();
            }
            if (array_key_exists('content', $data)) {
                $offer->setContent($data['content']);
            }
            if (isset($data['niche_ids'])) {
                $offer->niches()->delete();
                foreach ($data['niche_ids'] as $id) {
                    $offer->niches()->create(['content_niche_id' => $id]);
                }
            }
            if (isset($data['status'])) {
                $offer->forceFill(['status' => $data['status']])->save();
            }
            if (array_key_exists('description', $data)) {
                $offer->forceFill(['description' => trim((string) $data['description'])])->save();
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
        $own = $offer->brandProfile->locations()->pluck('id')->map(fn ($id) => (int) $id);
        // Its own address may stay among the chosen ones.
        if ($place = $offer->ownPlace()) {
            $own->push((int) $place->id);
        }
        if ($data['location_mode'] === 'all') {
            return $own->values()->all();
        }
        $chosen = collect($data['location_ids'] ?? [])->map(fn ($id) => (int) $id);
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
        Cache::put(Uploads::waitingKey($token), ['brand' => $brand->id, 'path' => $saved['path']], now()->addDay());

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
                ?? throw ValidationException::withMessages(["images.$i" => w('That photo is no longer available. Add it again.')]);
        }
        $offer->forceFill(['feature_image' => $paths[0], 'gallery' => array_slice($paths, 1) ?: null])->save();

        return $this->present($offer);
    }

    /** The stored path of a photo this brand staged with POST /house/covers. */
    private function stagedPath(string $token, BrandProfile $brand): ?string
    {
        $staged = Cache::get(Uploads::waitingKey($token));

        return is_array($staged) && (int) $staged['brand'] === (int) $brand->id ? (string) $staged['path'] : null;
    }

    /** Repeat invitation: a copy of a photo from one of the brand's own invitations, so each keeps its own file. */
    private function copyOfOwn(string $key, BrandProfile $brand): ?string
    {
        $path = Offer::query()->where('brand_profile_id', $brand->id)->latest('id')->get()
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

    /**
     * Invite a creator
     *
     * From a creator's profile: offer them this invitation (optionally a
     * specific date). They accept or decline, as with any request. Anybody can
     * be invited, also who could not ask for it themselves: what the invitation
     * requires is for requests only (user decision 2026-12-26).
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
        abort_if($offer->isGift(), 422, w('A gift has one date: until when it can be asked for.'));
        // A new date brings an ended invitation back: one more that is live.
        if (! $offer->isBookable() && $offer->status === 'active') {
            Plans::require($this->brand($request), Feature::LiveInvitations);
            if ($offer->collaboration_type === 'advertisement') {
                Plans::require($this->brand($request), Feature::Advertisements);
            }
        }
        if ($request->boolean('instant_book')) {
            Plans::require($this->brand($request), Feature::InstantBook);
        }
        $offer->bookingSlots()->create(OfferSlot::attributesFrom($request->validated()));
        $offer->syncWindowFromSlots();

        return $this->present($offer)->response()->setStatusCode(201);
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
        if ($offer->isGift()) {
            $changes = ['any_time' => true, 'instant_book' => false, 'party_size_max' => 1] + $changes;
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
     * Up to ten who fit this invitation: status, niche, language and platforms as it
     * asks, near one of its locations first, higher statuses first. Not those already asked, booked or been.
     *
     * @return array{data: list<array{code: string, username: string, name: string, image_url: string|null, city: string|null, niches: list<string>, audience: int, badge: array{tier: string, label: string}|null}>}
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
        abort_unless($offer->brand_profile_id === $this->brand($request)->id, 404);
    }

    private function relations(): array
    {
        return [
            'niches.contentNiche',
            'platforms',
            'locations.brandLocation',
            'brandProfile.locations',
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
        request()->attributes->set('offer_reach', [$offer->id => ['eligible' => Reach::of($offer)->count(), 'seen' => $offer->views()->count()]]);
        if (Plans::allows($offer->brandProfile, Feature::Results)) {
            request()->attributes->set('offer_results', [$offer->id => InvitationResults::of($offer)]);
        }

        return new BrandInvitationResource($offer);
    }
}
