<?php

namespace App\Models;

use App\Domain\Billing\Plans;
use App\Models\Concerns\HasReplyTimeStat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrandProfile extends Model
{
    use HasReplyTimeStat;

    protected $fillable = [
        'user_id',
        'business_name',
        'contact_name',
        'contact_phone',
        'profile_image',
        'profile_completed_at',
    ];

    /** Places one brand can have. */
    public const MAX_LOCATIONS = 10;

    protected function casts(): array
    {
        return [
            'profile_completed_at' => 'datetime',
            'approved_at' => 'datetime',
            'declined_at' => 'datetime',
            'referral_rewarded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Who opens a brand with a login of its own is the first in its team.
        static::created(function (self $brand): void {
            if (filled($brand->user?->email)) {
                \App\Domain\Team\TeamMember::query()->firstOrCreate(['brand_profile_id' => $brand->id, 'user_id' => $brand->user_id], ['main' => true]);
            }
        });
        // Its free months begin the day it is let in, whoever let it in and where.
        static::saved(function (self $brand): void {
            if ($brand->approved_at !== null && ($brand->wasRecentlyCreated || $brand->wasChanged('approved_at'))) {
                Plans::welcomeBrand($brand);
            }
        });
        // A photo goes when another one takes its place, and with its profile.
        static::updated(fn (self $p) => $p->wasChanged('profile_image') ? \App\Services\Uploads::drop([$p->getOriginal('profile_image')]) : null);
        static::deleted(fn (self $p) => \App\Services\Uploads::drop([$p->profile_image]));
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

    public function locations(): HasMany
    {
        return $this->hasMany(BrandLocation::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function profileImageUrl(): ?string
    {
        return $this->profile_image ? asset($this->profile_image) : null;
    }
}
