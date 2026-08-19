<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The negotiated/scheduled/completed real-world visit behind an accepted
 * Application — 1:1. Usually created the moment a brand (or influencer,
 * countering) first proposes a date (VisitController::propose()), OR
 * auto-created straight into 'scheduled' the moment the application is
 * accepted, with no negotiation step at all, when the Offer already pins
 * one exact date rather than a range (see autoScheduleIfSpecificDate() —
 * there's nothing to negotiate when the influencer already agreed to that
 * exact day by applying to that specific-dated offer). Lifecycle: proposed
 * (date pending a response) -> scheduled (accepted, scheduled_date locked
 * in) -> completed (brand scanned the influencer's QR or matched their
 * PIN on-site) — or cancelled at any point before completed (see
 * VisitController::cancel(), which also rejects the Application). A
 * declined proposal doesn't get its own status — propose() again (by
 * either side) just overwrites the pending proposal, status stays
 * 'proposed'.
 */
class Visit extends Model
{
    protected $fillable = [
        'application_id',
        'status',
        'proposed_date',
        'proposed_by_user_id',
        'proposed_at',
        'scheduled_date',
        'scheduled_at',
        'qr_token',
        'pin_code',
        'code_expires_at',
        'completed_at',
        'completed_by_user_id',
        'brand_rated_influencer',
        'brand_rated_influencer_at',
        'influencer_rated_brand',
        'influencer_rated_brand_at',
    ];

    protected function casts(): array
    {
        return [
            'proposed_date' => 'date',
            'proposed_at' => 'datetime',
            'scheduled_date' => 'date',
            'scheduled_at' => 'datetime',
            'code_expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'brand_rated_influencer' => 'boolean',
            'brand_rated_influencer_at' => 'datetime',
            'influencer_rated_brand' => 'boolean',
            'influencer_rated_brand_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function proposedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by_user_id');
    }

    public function completedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    /**
     * Called from both accept paths (BrandApplicationController::
     * updateStatus() accepting an influencer's application,
     * ApplicationController::updateStatus() accepting a brand's proactive
     * offer) right after status flips to 'accepted'. When the Offer's own
     * visit_window_start/end is a single exact day (not a real range),
     * there's nothing to negotiate — the influencer already agreed to
     * that specific date the moment they applied to (or accepted) that
     * specific-dated offer — so this skips VisitController::propose()/
     * accept() entirely and creates the Visit straight into 'scheduled'.
     * A real date RANGE still needs the normal propose/accept flow, since
     * which exact day within it is genuinely undecided. No-ops (returns
     * null) for a range offer, or one missing dates entirely — those
     * cases leave the application accepted with no Visit yet, same as
     * before this method existed, so the brand's own "Propose Visit"
     * button in application-detail-sheet.blade.php is what starts things.
     */
    public static function autoScheduleIfSpecificDate(Application $application, int $actorUserId): ?self
    {
        $application->loadMissing('offer', 'campaign.brandProfile');
        $offer = $application->offer;

        if (! $offer || ! $offer->visit_window_start || ! $offer->visit_window_end) {
            return null;
        }

        if (! $offer->visit_window_start->equalTo($offer->visit_window_end)) {
            return null;
        }

        $visit = static::create([
            'application_id' => $application->id,
            'status' => 'scheduled',
            'scheduled_date' => $offer->visit_window_start,
            'scheduled_at' => now(),
        ]);

        $conversation = Conversation::findOrCreateFor(
            $application->campaign->brand_profile_id,
            $application->influencer_profile_id
        );

        $conversation->logEvent(
            'visit_scheduled',
            "{$application->campaign->name} · {$offer->visit_window_start->format('M j, Y')}",
            $actorUserId,
            null,
            $visit->id
        );

        return $visit;
    }

    /**
     * A rating only counts toward either side's collaboration score (or
     * becomes visible to the other party) once BOTH have rated —
     * deliberate anti-retaliation design, explicit user decision. Single
     * shared check so the mutual-gate can't drift between where it's read
     * (InfluencerProfile/BrandProfile::collaborationScorePercent()) and
     * where it's revealed (VisitController::show()).
     */
    public function isMutuallyRated(): bool
    {
        return $this->brand_rated_influencer_at !== null
            && $this->influencer_rated_brand_at !== null;
    }

    /**
     * Whether today has reached the scheduled visit date — the gate for
     * both generating a completion code (influencer) and completing a
     * visit (brand). Date-string comparison, not Carbon::isPast(), so the
     * scheduled day itself counts as eligible from midnight onward rather
     * than needing the exact moment to have passed — same reasoning as
     * Application::isCompleted()'s own date-string comparison.
     */
    public function isVisitDateReached(): bool
    {
        return $this->scheduled_date !== null
            && $this->scheduled_date->toDateString() <= now()->toDateString();
    }

    public function isCodeValid(): bool
    {
        return $this->code_expires_at !== null && $this->code_expires_at->isFuture();
    }
}
