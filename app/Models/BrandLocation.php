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
        static::saving(function (self $l) {
            if ($l->timezone === null || $l->isDirty(['latitude', 'longitude', 'country_code'])) {
                $l->timezone = \App\Support\Timezones::near((float) $l->latitude, (float) $l->longitude, $l->country_code);
            }
        });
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
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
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

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'offer_location_id');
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

    /**
     * BrandOnboardingController::destroyLocation() and OfferController's
     * own location validation both need to know this before allowing a
     * location to be removed/excluded — deleting one still referenced by
     * a 'specific'-mode offer or a live application would silently orphan
     * that offer's availability or that application's stated visit site.
     */
    public function isInUse(): bool
    {
        return $this->offerLocations()->exists()
            || $this->applications()->exists()
            // An open v2 booking at this address (finished ones keep history via nullOnDelete).
            || Collaboration::query()->where('brand_location_id', $this->id)
                ->whereNotIn('status', ['completed', 'declined', 'expired', 'cancelled', 'no_show'])->exists();
    }
}
