<?php

namespace App\Models;

use App\Domain\Collaboration\Collaboration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrandLocation extends Model
{
    /** The zone follows the coordinates, whoever adds or moves the place. */
    protected static function booted(): void
    {
        // Whoever worked only here hears about every place from now on, not about none.
        static::deleted(fn (self $location) => self::nobodyWithoutPlaces((int) $location->brand_profile_id));
        static::saving(function (self $l) {
            if ($l->timezone === null || $l->isDirty(['latitude', 'longitude', 'country_code'])) {
                $l->timezone = \App\Support\Timezones::near((float) $l->latitude, (float) $l->longitude, $l->country_code);
            }
        });
    }

    public static function nobodyWithoutPlaces(int $brandId): void
    {
        \App\Domain\Team\TeamMember::query()->where('brand_profile_id', $brandId)->where('all_locations', false)->whereDoesntHave('locations')->update(['all_locations' => true]);
    }

    protected $fillable = [
        'brand_profile_id',
        'formatted_address',
        'address_line1',
        'city',
        'admin_area',
        'country',
        'country_code',
        'postal_code',
        'latitude',
        'longitude',
        'provider',
        'external_id',
        'one_off',
        'hours',
        'remote',
        'radius_km',
    ];

    /** What a search result (LocationIQ) becomes. @param array<string, mixed> $found @return array<string, mixed> */
    public static function attributesFrom(array $found): array
    {
        return [
            'formatted_address' => mb_substr((string) $found['display_name'], 0, 500),
            'address_line1' => $found['address_line1'] ?: null,
            'city' => $found['city'],
            'admin_area' => $found['admin_area'],
            'country' => $found['country'],
            'country_code' => $found['country_code'],
            'postal_code' => $found['postal_code'],
            'latitude' => (float) $found['latitude'],
            'longitude' => (float) $found['longitude'],
            'provider' => 'locationiq',
            'external_id' => (string) $found['place_id'],
        ];
    }

    /** Where a brand's search results wait until it picks one. */
    public static function searchKey(BrandProfile $brand, string $placeId): string
    {
        return "locationiq:{$brand->id}:".sha1($placeId);
    }

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'one_off' => 'boolean',
            /** No address: a city a brand without a place of its own works in, and how far around it. */
            'remote' => 'boolean',
            'radius_km' => 'integer',
            /** A week of its own (Identity\OpeningHours); null: the brand's. */
            'hours' => 'array',
        ];
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }

    public function offerLocations(): HasMany
    {
        return $this->hasMany(OfferLocation::class);
    }

    /**
     * Label for the offer-creation/apply-flow pill selectors and every
     * "which location was this for" display. The FULL formatted_address,
     * not just city — city alone was tried first, but a brand with two
     * locations in the same city (e.g. two Riga branches) would show two
     * indistinguishable "Riga" pills with no way to tell which is which.
     * No dedicated "label" column (deliberately, to avoid an extra field
     * the brand has to fill in on top of the address search they already
     * do) — the full address is always unique enough on its own.
     */
    public function displayLabel(): string
    {
        return $this->formatted_address;
    }

    /** Countries that write the house number before the street. */
    private const NUMBER_FIRST = ['US', 'GB', 'IE', 'FR', 'CA', 'AU', 'NZ', 'LU', 'MT', 'IN', 'ZA', 'SG', 'MY', 'PH', 'TH', 'IL', 'MC'];

    /**
     * Street and city, as members read it wherever a place is chosen or listed
     * (user decision 2026-12-25): "Purvciema iela 5, Riga". The city alone would
     * not tell two places in Riga apart; the whole address is too long for a pill.
     */
    public function label(): string
    {
        if ($this->remote) {
            return trim(w('Remote').' · '.$this->city, ' ·');
        }
        $parts = array_values(array_filter(array_map('trim', explode(',', (string) $this->formatted_address)), fn ($p) => $p !== ''));
        $street = trim((string) $this->address_line1);
        if ($street === '') {
            // Without one the address begins with the street's or the place's name, perhaps after a number.
            $street = (string) (collect($parts)->first(fn ($p) => ! preg_match('/^\d+\s*\p{L}?$/u', $p)) ?? '');
        }
        if (! in_array(strtoupper((string) $this->country_code), self::NUMBER_FIRST, true)
            && preg_match('#^(\d+\s?\p{L}?(?:[/-]\d+\p{L}?)?)\s+(.+)$#u', $street, $m)) {
            $street = "{$m[2]} {$m[1]}";
        }
        $city = trim((string) $this->city) ?: (string) ($parts[1] ?? '');

        return $street === '' || $street === $city ? ($city ?: (string) $this->formatted_address) : ($city === '' ? $street : "$street, $city");
    }

    /**
     * A location somebody still needs cannot go: an invitation that names it,
     * or an open booking there.
     */
    public function isInUse(): bool
    {
        return $this->offerLocations()->exists()
            // An open booking at this address (finished ones keep history via nullOnDelete).
            || Collaboration::query()->where('brand_location_id', $this->id)
                ->whereNotIn('status', ['completed', 'declined', 'expired', 'cancelled', 'no_show', 'not_delivered'])->exists();
    }
}
