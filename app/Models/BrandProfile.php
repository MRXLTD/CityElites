<?php

namespace App\Models;

use App\Domain\Billing\Plans;
use App\Domain\Team\TeamMember;
use App\Models\Concerns\HasReplyTimeStat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrandProfile extends Model
{
    use Concerns\HasProfilePhoto;
    use HasReplyTimeStat;

    protected $fillable = [
        'user_id',
        'business_name',
        'contact_name',
        'contact_phone',
        'profile_image',
        'profile_completed_at',
    ];

    /** Places one brand can have. A limit in the background: the apps say "all your locations" (user decision 2026-12-30). */
    public const MAX_LOCATIONS = 20;

    public const MAX_NICHES = 4;

    protected function casts(): array
    {
        return [
            'profile_completed_at' => 'datetime',
            'approved_at' => 'datetime',
            'declined_at' => 'datetime',
            'referral_rewarded_at' => 'datetime',
            'socials' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Who opens a brand with a login of its own is the first in its team.
        static::created(function (self $brand): void {
            if (filled($brand->user?->email)) {
                TeamMember::query()->firstOrCreate(['brand_profile_id' => $brand->id, 'user_id' => $brand->user_id], ['main' => true]);
            }
        });
        // Its free months begin the day it is let in, whoever let it in and where.
        static::saved(function (self $brand): void {
            if ($brand->approved_at !== null && ($brand->wasRecentlyCreated || $brand->wasChanged('approved_at'))) {
                Plans::welcomeBrand($brand);
            }
        });
    }

    /**
     * Its social accounts, one per platform: links on its profile, counted by
     * the crawler like a creator's (user decision 2026-12-30; FollowerSync::counts).
     *
     * @param  array<int, array{platform: string, username: string}>  $handles
     */
    public function syncSocials(array $handles): void
    {
        $this->forceFill(['socials' => array_values(array_map(fn (array $h) => ['platform' => $h['platform'], 'username' => $h['username']], $handles)) ?: null])->save();
    }

    /** The brand whose link they joined with. */
    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by_id');
    }

    /** Our team has looked at this brand and let it in: it may publish and invite, and others see it (user decision 2026-12-25). */
    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A brand's profile is complete once it has a photo and at least one
     * location (same rule as the retired onboarding). Called after either changes.
     */
    public function completeIfReady(): void
    {
        if (! $this->profile_completed_at && $this->profile_image && $this->locations()->exists()) {
            $this->forceFill(['profile_completed_at' => now()])->save();
        }
    }

    /** What the brand is about. @return HasMany<BrandNiche, $this> */
    public function niches(): HasMany
    {
        return $this->hasMany(BrandNiche::class);
    }

    /** Its places; an address typed for one invitation alone is not one of them. */
    public function locations(): HasMany
    {
        return $this->hasMany(BrandLocation::class)->where('brand_locations.one_off', false);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }
}
