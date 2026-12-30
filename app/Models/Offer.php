<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Offer extends Model
{
    /**
     * What a creator receives: one or more rewards, each with the brand's own
     * words. Cash is not offered (compliance: the platform never handles
     * money); a gift card is the brand's own, and anything involving money in
     * custom terms is agreed between brand and creator directly.
     */
    public const REWARD_TYPES = ['experience', 'product', 'gift_card', 'custom'];

    public const REWARD_DETAILS_MAX = 1000;

    /** As the app words them (i18n `rewards`, `collabType`). */
    public const REWARD_LABELS = ['experience' => 'Experience', 'product' => 'Product', 'gift_card' => 'Gift card', 'custom' => 'Custom terms'];

    public const COLLABORATION_TYPES = ['review' => 'Review', 'advertisement' => 'Advertisement', 'attendance' => 'Attendance', 'gift' => 'Gift'];

    /** How a gift reaches the creator (user decision 2026-12-30). */
    public const GIFT_BY = ['post' => 'By post', 'pickup' => 'Pick-up', 'code' => 'Code or link'];

    public const GIFT_DETAILS_MAX = 1000;

    public const GUESTS_MAX = 5;

    use Concerns\HasPublicCode;

    /** Invitations are E-codes in URLs. */
    public function publicCodePrefix(): string
    {
        return 'E';
    }

    protected $fillable = [
        'brand_profile_id',
        'status',
        'name',
        'description',
        'location_mode',
        'collaboration_type',
        'brand_brief',
        'rewards',
        'allow_ineligible_to_apply',
        'feature_image',
        'gallery',
        'slots',
        'guests_allowed',
        'deliver_days',
        'repeat_allowed',
        'min_status',
        'content',
        'languages',
        'gift_by',
        'gift_first_come',
        'gift_details',
        'visit_window_start',
        'visit_window_end',
    ];

    protected static function booted(): void
    {
        // Photos go when they are taken out of an invitation, and with it.
        static::updated(function (self $offer): void {
            if ($offer->wasChanged(['feature_image', 'gallery'])) {
                \App\Services\Uploads::drop(array_diff([$offer->getOriginal('feature_image'), ...($offer->getOriginal('gallery') ?? [])], $offer->imagePaths()));
            }
        });
        // ... and so does an address typed for this one alone.
        static::deleting(fn (self $offer) => BrandLocation::query()->where('one_off', true)->whereIn('id', $offer->locations()->select('brand_location_id'))->get()->each->delete());
        static::deleted(fn (self $offer) => \App\Services\Uploads::drop($offer->imagePaths()));
    }

    protected function casts(): array
    {
        return [
            'allow_ineligible_to_apply' => 'boolean',
            'slots' => 'integer',
            'guests_allowed' => 'integer',
            'visit_window_start' => 'date',
            'visit_window_end' => 'date',
            'gallery' => 'array',
            'rewards' => 'array',
            'content' => 'array',
            'languages' => 'array',
            'gift_first_come' => 'boolean',
        ];
    }

    /** The statuses a brand can keep something for: everybody is a Member. */
    public const PERK_STATUSES = ['insider', 'club', 'city_elite'];

    /** An invitation's niches, at most (user decision 2026-12-18). None: every creator. */
    public const MAX_NICHES = 4;

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }

    public function niches(): HasMany
    {
        return $this->hasMany(OfferNiche::class);
    }

    /** Online, or paused by the brand or an admin. */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Bookable time slots (v2), never those made at the door for a walk-in. Not `slots`: that name is the legacy capacity column. */
    public function bookingSlots(): HasMany
    {
        return $this->hasMany(\App\Domain\Collaboration\OfferSlot::class)->where('offer_slots.walk_in', false);
    }

    /** Something to give away: nobody visits. Its one date is the last day to ask for it, its places how many there are. */
    public function isGift(): bool
    {
        return $this->collaboration_type === 'gift';
    }

    /** A gift that comes to the creator, by post or as a code: it has no place. */
    public function isSent(): bool
    {
        return $this->isGift() && $this->gift_by !== 'pickup';
    }

    /** Of a brand without a place: nobody goes anywhere. */
    public function isRemote(): bool
    {
        $places = $this->eligibleLocations();

        return $places->isNotEmpty() && $places->every(fn (BrandLocation $l) => $l->remote);
    }

    /** The address typed for this invitation alone (user decision 2026-12-30), or null. */
    public function ownPlace(): ?BrandLocation
    {
        return $this->eligibleLocations()->firstWhere('one_off', true);
    }

    /**
     * What the creator makes. The platforms it names are what they have to be on.
     *
     * @param  array<int, mixed>|null  $pieces
     */
    public function setContent(?array $pieces): void
    {
        $pieces = \App\Domain\Collaboration\Content::from($pieces);
        $this->forceFill(['content' => $pieces])->save();
        $this->platforms()->delete();
        foreach (\App\Domain\Collaboration\Content::platforms($pieces) as $platform) {
            $this->platforms()->create(['platform' => $platform]);
        }
        $this->unsetRelation('platforms');
    }

    /** @return HasMany<\App\Domain\Collaboration\OfferView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(\App\Domain\Collaboration\OfferView::class);
    }

    /** Keeps the legacy window and capacity columns (which isBookable() reads) in step with the slots. */
    public function syncWindowFromSlots(): void
    {
        $slots = $this->bookingSlots()->get();
        $this->forceFill([
            'slots' => $slots->sum('capacity'),
            'visit_window_start' => $slots->min(fn ($s) => $s->starts_at->toDateString()),
            'visit_window_end' => $slots->max(fn ($s) => $s->starts_at->toDateString()),
        ])->save();
    }

    /** Every date's party size follows the invitation: the creator plus their guests. */
    public function syncPartySize(): void
    {
        $this->bookingSlots()->update(['party_size_max' => (int) $this->guests_allowed + 1]);
    }

    /**
     * What a creator can still ask for: live, from an active member, with a
     * date ahead (a full one can be waitlisted). The window alone is not
     * enough: an old invitation without dates, or one whose last date was
     * earlier today, cannot be requested. For one creator (`$viewerId`, their
     * user id) also without the brands they blocked or that blocked them.
     */
    public function scopeOpenToCreators(Builder $query, ?int $viewerId = null): Builder
    {
        return $query->bookable()->where('offers.status', 'active')
            ->whereHas('brandProfile.user', fn ($u) => $u->whereNull('suspended_at')->whereNull('paused_at')
                ->when($viewerId !== null, fn ($b) => $b->whereNotIn('users.id', \App\Domain\Trust\Blocks::around($viewerId))))
            ->whereHas('bookingSlots', fn ($s) => $s->where('is_blackout', false)->where('starts_at', '>', now()));
    }

    public function platforms(): HasMany
    {
        return $this->hasMany(OfferPlatform::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(OfferLocation::class);
    }

    /** v2 bookings (requests, bookings and their history). Deleting the offer deletes them (cascade). */
    public function collaborations(): HasMany
    {
        return $this->hasMany(\App\Domain\Collaboration\Collaboration::class);
    }

    public function displayName(): string
    {
        return (string) $this->name;
    }

    /**
     * The actual set of BrandLocation rows this offer can be visited at —
     * 'all' mode resolves DYNAMICALLY against the brand's current
     * location list (so an offer created before a new location was added
     * automatically covers it too, no backfill needed), 'specific' mode
     * returns exactly the pivoted set. Callers in a loop (discovery,
     * apply-flow) should eager-load `brandProfile.locations` and
     * `locations.brandLocation` first to avoid N+1s — this method itself
     * doesn't force an eager load, matching EligibilityService's
     * own "caller's responsibility" convention.
     */
    public function eligibleLocations(): Collection
    {
        if ($this->isSent()) {
            return new Collection;
        }
        if ($this->location_mode === 'all') {
            return $this->brandProfile->locations;
        }

        return $this->locations
            ->map(fn (OfferLocation $offerLocation) => $offerLocation->brandLocation)
            ->filter()
            ->values();
    }

    /**
     * "Still bookable" — the offer's last visit day is today or later.
     * Date-string comparison, not ->isPast(): a date-only column is midnight, so
     * ->isPast() would expire an offer on the morning of its own last day.
     * scopeBookable() is the query-side twin — keep the two in step.
     */
    public function isBookable(): bool
    {
        return $this->visit_window_end !== null
            && $this->visit_window_end->toDateString() >= now()->toDateString();
    }

    public function scopeBookable(Builder $query): Builder
    {
        return $query->whereDate('visit_window_end', '>=', now()->toDateString());
    }

    public function featureImageUrl(): ?string
    {
        return $this->feature_image ? self::imageUrl($this->feature_image) : null;
    }

    /** Photos an invitation can show: the cover plus up to four more. */
    public const MAX_IMAGES = 5;

    /**
     * The photos in order: the cover (feature_image) first, then the gallery.
     *
     * @return list<string>
     */
    /**
     * The rewards in the brand's order, only known types with words.
     *
     * @return list<array{type: string, details: string}>
     */
    public function rewardList(): array
    {
        return collect($this->rewards ?? [])
            ->filter(fn ($r) => is_array($r) && in_array($r['type'] ?? null, self::REWARD_TYPES, true) && filled($r['details'] ?? null))
            ->map(fn ($r) => ['type' => (string) $r['type'], 'details' => (string) $r['details']])
            ->values()
            ->all();
    }

    /**
     * Normalises validated reward input: types in the canonical order, trimmed words.
     *
     * @param  array<int, array{type: string, details: string}>  $input
     * @return list<array{type: string, details: string}>
     */
    public static function rewardsFrom(array $input): array
    {
        $byType = collect($input)->keyBy('type');

        return collect(self::REWARD_TYPES)
            ->filter(fn ($t) => $byType->has($t))
            ->map(fn ($t) => ['type' => $t, 'details' => trim((string) $byType[$t]['details'])])
            ->values()
            ->all();
    }

    public function imagePaths(): array
    {
        return array_values(array_filter([$this->feature_image, ...($this->gallery ?? [])], fn ($p) => is_string($p) && $p !== ''));
    }

    /**
     * URLs of the photos in order.
     *
     * @return list<string>
     */
    public function imageUrls(): array
    {
        return array_map(fn (string $p) => self::imageUrl($p), $this->imagePaths());
    }

    /** A photo's key: its file name without the extension (also what POST /house/covers returns as the token). */
    public static function imageKey(string $path): string
    {
        return pathinfo($path, PATHINFO_FILENAME);
    }

    public static function imageUrl(string $path): string
    {
        return asset($path);
    }
}
