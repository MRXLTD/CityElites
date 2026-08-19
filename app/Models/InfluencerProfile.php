<?php

namespace App\Models;

use App\Models\Concerns\HasReplyTimeStat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InfluencerProfile extends Model
{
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
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(InfluencerLocation::class);
    }

    public function socials(): HasMany
    {
        return $this->hasMany(InfluencerSocial::class);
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
     * collaboration score: the percentage of this influencer's
     * completed applications a brand actually recommended afterward,
     * out of every completed application a brand has actually made a
     * recommend/don't-recommend call on (applications still awaiting
     * that decision don't count either way — see the "Recommend this
     * influencer?" prompt in application-detail-sheet.blade.php, only
     * shown once for a given completed application). Null (not 0) when
     * nobody has ever recommended-or-not this influencer yet, so the
     * profile page can show "—" instead of a misleading 0%.
     */
    public function collaborationScorePercent(): ?int
    {
        $decisions = $this->applications()
            ->completed()
            ->whereNotNull('recommended')
            ->pluck('recommended');

        if ($decisions->isEmpty()) {
            return null;
        }

        return (int) round($decisions->filter()->count() / $decisions->count() * 100);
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