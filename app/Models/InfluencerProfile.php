<?php

namespace App\Models;

use App\Models\Concerns\HasReplyTimeStat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InfluencerProfile extends Model
{
    /** Niches a creator can have (join form, admin). */
    /** A creator's niches, at most (user decision 2026-12-18). */
    public const MAX_NICHES = 4;

    /**
     * Replaces the handles, one per platform. A handle that did not change is
     * left alone, so it keeps its follower count (a platform that is not
     * crawled right now could not count it again).
     *
     * @param  array<int, array{platform: string, username: string}>  $handles
     */
    public function syncSocials(array $handles): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($handles) {
            $wanted = collect($handles)->keyBy('platform');
            $this->socials()->whereNotIn('platform', $wanted->keys())->delete();
            foreach ($wanted as $platform => $h) {
                $social = $this->socials()->where('platform', $platform)->first();
                if (! $social) {
                    $this->socials()->create(['platform' => $platform, 'username' => $h['username']]);
                } elseif ($social->username !== $h['username']) {
                    $social->update(['username' => $h['username']]);
                }
            }
        });
    }

    use HasReplyTimeStat;

    protected $fillable = [
        'user_id',
        'known_as',
        'bio',
        'phone',
        'profile_image',
        'profile_completed_at',
    ];

    protected function casts(): array
    {
        return [
            'profile_completed_at' => 'datetime',
            'status_override_at' => 'datetime',
            'born_on' => 'date',
        ];
    }

    /** The admin who fixed this creator's status (Reputation::withOverride). */
    public function statusSetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_override_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(InfluencerLocation::class);
    }

    /** Where they are going, the next one first; one that is over is no longer there. */
    public function trips(): HasMany
    {
        return $this->hasMany(\App\Domain\Travel\Trip::class)->ahead();
    }

    public function socials(): HasMany
    {
        return $this->hasMany(InfluencerSocial::class);
    }

    /**
     * The creator's audience: the sum of their followers on every platform
     * (user decision 2026-11-20). The one definition for profiles, the Club,
     * Desk figures and booking cards; SQL callers use SUM(following_count).
     * Eligibility ("min followers") is a separate, per-platform rule.
     */
    public function audience(): int
    {
        return (int) $this->socials->sum('following_count');
    }

    public function niches(): HasMany
    {
        return $this->hasMany(InfluencerNiche::class);
    }

    public function audiences(): HasMany
    {
        return $this->hasMany(InfluencerAudience::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * "storage/influencers/{uuid}.webp" — the influencer-side mirror of
     * BrandProfile::profileImageUrl(). See InfluencerOnboardingController::
     * uploadProfileImage() for the upload/crop pipeline itself.
     */
    public function profileImageUrl(): ?string
    {
        return $this->profile_image ? asset($this->profile_image) : null;
    }

    /**
     * The public profile's "Followers" stat — completed applications
     * ACROSS EVERY BRAND, not just whichever brand happens to be
     * viewing this profile (explicit request: "not just the currently
     * logged in brand's profile but all campaigns the influencer has
     * completed"). Uses Application::scopeCompleted() rather than
     * re-deriving the completed predicate here — same "one shared
     * definition, not two copies that can drift" reasoning as
     * CampaignEligibilityService elsewhere in this app; Brand
     * ApplicationController's own display_status derivation calls the
     * exact same scope.
     */
    public function completedApplicationsCount(): int
    {
        return $this->applications()->completed()->count();
    }

    /**
     * The public profile's "Following" stat, repurposed as a
     * collaboration score: the percentage of this influencer's completed
     * visits where the brand recommended working with them. Requires
     * BOTH sides to have rated (Visit::isMutuallyRated()) — a one-sided
     * rating never counts toward either party's score, explicit
     * anti-retaliation design (see Visit's own docblock). Null (not 0)
     * when there are no mutually-rated visits yet, so the profile page
     * can show "—" instead of a misleading 0%.
     */
    public function collaborationScorePercent(): ?int
    {
        $decisions = Visit::whereHas('application', fn ($query) => $query->where('influencer_profile_id', $this->id))
            ->whereNotNull('brand_rated_influencer_at')
            ->whereNotNull('influencer_rated_brand_at')
            ->pluck('brand_rated_influencer');

        if ($decisions->isEmpty()) {
            return null;
        }

        return (int) round($decisions->filter()->count() / $decisions->count() * 100);
    }

    /**
     * How many of this influencer's collaborations have actually been
     * mutually rated — the same population collaborationScorePercent()
     * scores over. Used as reputationBadge()'s minimum-sample-size gate
     * below, so a lucky 1-for-1 doesn't read the same as a proven track
     * record.
     */
    public function mutuallyRatedVisitsCount(): int
    {
        return Visit::whereHas('application', fn ($query) => $query->where('influencer_profile_id', $this->id))
            ->whereNotNull('brand_rated_influencer_at')
            ->whereNotNull('influencer_rated_brand_at')
            ->count();
    }

    /**
     * A small trust signal surfaced at the moments a decision actually
     * gets made — a brand reviewing an applicant/invite, a public
     * profile, a Discover card — not just a number on a page nobody's
     * comparing. Deliberately null (no badge shown at all) below a
     * minimum sample size, not just a low score, so a single early
     * rating can't manufacture a badge either direction. Tier thresholds
     * are a reasonable default, not sacred — easy to tune later without
     * touching any call site.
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

    /**
     * The public profile's "Posts" stat, repurposed as average reply
     * time: for every message a BRAND sent this influencer across every
     * conversation they're part of, how long until this influencer's
     * own next message in that same conversation. Only the influencer's
     * side of the gap is measured (this stat exists specifically so a
     * brand evaluating this influencer can see how responsive they
     * are) — a brand sending several messages in a row before getting a
     * reply only starts the clock once, from the FIRST of that run, so
     * an eager brand doesn't inflate the influencer's own apparent
     * average. See Concerns\HasReplyTimeStat for the shared
     * implementation — BrandProfile uses the identical predicate with
     * the roles reversed for its own "how fast do we reply" stat.
     */
}