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

    /**
     * Brand onboarding hard cap — enforced in BrandOnboardingController::
     * addLocation(), not at the DB level, matching how every other
     * app-level cap in this codebase (e.g. the 5-date limit on a single
     * "specific dates" offer submission) is just a PHP constant checked
     * before insert rather than a DB constraint.
     */
    public const MAX_LOCATIONS = 10;

    protected function casts(): array
    {
        return [
            'profile_completed_at' => 'datetime',
            'status_override_at' => 'datetime',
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

    /** The admin who fixed this brand's level, if one did. */
    public function statusSetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_override_by');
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

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * "storage/brands/{uuid}.webp" — same upload-and-crop pipeline as
     * campaign/offer cover images (see BrandOnboardingController::
     * uploadProfileImage()), just its own square-cropped directory. No
     * "legacy stock" fallback branch (unlike Campaign::featureImageUrl())
     * — this field never had a pre-upload era, uploads are the only path
     * that's ever existed for it.
     */
    public function profileImageUrl(): ?string
    {
        return $this->profile_image ? asset($this->profile_image) : null;
    }

    /**
     * brand/profile/show.blade.php's "Completed Collabs" stat — accepted
     * applications, across every one of this brand's campaigns, whose
     * visit has actually been QR/PIN-completed (Application::scopeCompleted(),
     * the same shared predicate InfluencerProfile::completedApplicationsCount()
     * already uses from the influencer side).
     */
    public function completedCollaborationsCount(): int
    {
        return Application::whereIn('campaign_id', $this->campaigns()->pluck('id'))
            ->completed()
            ->count();
    }

    /**
     * Mirrors InfluencerProfile::collaborationScorePercent() exactly, roles
     * reversed — the percentage of this brand's completed visits where the
     * INFLUENCER recommended working with them. Same mutual-rating gate
     * (Visit::isMutuallyRated()), same null-not-zero "nobody's rated yet"
     * behavior.
     */
    public function collaborationScorePercent(): ?int
    {
        $decisions = Visit::whereHas('application', fn ($query) => $query->whereIn('campaign_id', $this->campaigns()->pluck('id')))
            ->whereNotNull('brand_rated_influencer_at')
            ->whereNotNull('influencer_rated_brand_at')
            ->pluck('influencer_rated_brand');

        if ($decisions->isEmpty()) {
            return null;
        }

        return (int) round($decisions->filter()->count() / $decisions->count() * 100);
    }

    /**
     * Mirrors InfluencerProfile::mutuallyRatedVisitsCount() exactly,
     * roles reversed.
     */
    public function mutuallyRatedVisitsCount(): int
    {
        return Visit::whereHas('application', fn ($query) => $query->whereIn('campaign_id', $this->campaigns()->pluck('id')))
            ->whereNotNull('brand_rated_influencer_at')
            ->whereNotNull('influencer_rated_brand_at')
            ->count();
    }

    /**
     * Mirrors InfluencerProfile::reputationBadge() exactly, roles
     * reversed — see that method's own docblock for the design reasoning.
     */
    public function reputationBadge(): ?array
    {
        $ratedCount = $this->mutuallyRatedVisitsCount();
        $score = $this->collaborationScorePercent();

        if ($score === null || $ratedCount < 3) {
            return null;
        }

        if ($score >= 90 && $ratedCount >= 10) {
            return ['tier' => 'gold', 'label' => 'City Elite'];
        }

        if ($score >= 70) {
            return ['tier' => 'silver', 'label' => 'Well regarded'];
        }

        return null;
    }
}
