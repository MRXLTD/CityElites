<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The negotiated/scheduled/completed real-world visit behind an accepted
 * Application — 1:1. Usually created the moment a brand (or influencer,
 * countering) first proposes a date (VisitController::propose()), OR
 * auto-created straight into 'scheduled' the moment the application is
 * accepted, with no negotiation step at all, whenever a date is already
 * known — either picked/suggested at application time
 * (Application::proposed_visit_date) or, absent that, because the Offer
 * itself pins one exact date rather than a range (see
 * autoScheduleIfDateKnown() — there's nothing to negotiate when a date
 * was already agreed by construction). Lifecycle: proposed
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
        'previous_scheduled_date',
        'qr_token',
        'pin_code',
        'code_expires_at',
        'reminder_sent_at',
        'ready_notified_at',
        'completed_at',
        'completed_by_user_id',
        'brand_rated_influencer',
        'brand_rated_influencer_at',
        'influencer_rated_brand',
        'influencer_rated_brand_at',
        'content_status',
        'content_url',
        'content_note',
        'content_submitted_at',
        'content_reviewed_at',
        'content_reviewed_by_user_id',
        'content_review_note',
    ];

    protected function casts(): array
    {
        return [
            'proposed_date' => 'date',
            'proposed_at' => 'datetime',
            'scheduled_date' => 'date',
            'scheduled_at' => 'datetime',
            'previous_scheduled_date' => 'date',
            'code_expires_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'ready_notified_at' => 'datetime',
            'completed_at' => 'datetime',
            'brand_rated_influencer' => 'boolean',
            'brand_rated_influencer_at' => 'datetime',
            'influencer_rated_brand' => 'boolean',
            'influencer_rated_brand_at' => 'datetime',
            'content_submitted_at' => 'datetime',
            'content_reviewed_at' => 'datetime',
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

    public function contentReviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'content_reviewed_by_user_id');
    }

    /**
     * Whether this visit's collaboration needs the content-approval step
     * at all — only an 'advertisement' offer does (brand-scripted content
     * needing sign-off before it counts as done); a 'review' offer's
     * influencer has full creative control and goes straight from
     * completed to rating, same as before this feature existed.
     */
    public function requiresContentApproval(): bool
    {
        return $this->application?->offer?->collaboration_type === 'advertisement';
    }

    /**
     * Called from both accept paths (BrandApplicationController::
     * updateStatus() accepting an influencer's application,
     * ApplicationController::updateStatus() accepting a brand's proactive
     * offer) right after status flips to 'accepted'. Auto-confirms the
     * FIRST visit date straight to 'scheduled' whenever a date is already
     * known and agreed by construction — no negotiation needed. Two
     * sources, in priority order:
     *   1. $application->proposed_visit_date — set at application/invite
     *      time whenever a date was actually picked or suggested (a
     *      range-offer self-apply, or ANY proactive invite regardless of
     *      offer shape — see ApplicationController::store()/
     *      InfluencerProfileController::invite()). Wins whenever present,
     *      since it's the most specific record of what was actually
     *      agreed for THIS application — a proactive invite's suggested
     *      date can legitimately differ from the offer's own date.
     *   2. $offer->visit_window_start, only when the offer itself pins a
     *      single exact day (Offer::isSpecificDate()) — the original
     *      case this method covered, for a self-applied application to a
     *      specific-date offer, which never gets a proposed_visit_date
     *      of its own since there was nothing to pick.
     * Renamed from autoScheduleIfSpecificDate() — that name became
     * misleading once this also covers the application-level-date case,
     * which has nothing to do with the offer itself being specific-date.
     * No-ops (returns null) if neither source has a date — that leaves
     * the application accepted with no Visit yet, same as before, so the
     * brand's own "Propose Visit" (VisitController::propose()) is what
     * starts things from there. This first-date auto-schedule never
     * invokes propose()/accept() itself — those remain available
     * afterward only for RE-negotiating a date once one already exists.
     */
    public static function autoScheduleIfDateKnown(Application $application, int $actorUserId): ?self
    {
        $application->loadMissing('offer', 'campaign.brandProfile');
        $offer = $application->offer;

        $scheduledDate = $application->proposed_visit_date
            ?? ($offer && $offer->isSpecificDate() ? $offer->visit_window_start : null);

        // A date that's already gone (a stale proposed_visit_date on a
        // still-open range offer) isn't auto-confirmed — the parties
        // negotiate a fresh one via VisitController::propose() instead of
        // landing on a visit visits:flag-no-shows flags the next night.
        if (! $scheduledDate || $scheduledDate->toDateString() < now()->toDateString()) {
            return null;
        }

        $visit = static::create([
            'application_id' => $application->id,
            'status' => 'scheduled',
            'scheduled_date' => $scheduledDate,
            'scheduled_at' => now(),
        ]);

        // Defensive only — this only runs right after an acceptance, so
        // the conversation should already exist by this point.
        $conversation = Conversation::findOrCreateForApplication($application);

        $subtitle = ($offer?->displayName() ?? $application->campaign->name).' · '.$scheduledDate->format('M j, Y');

        $conversation->logEvent('visit_scheduled', $subtitle, $actorUserId, null, $visit->id);

        // Same "date confirmed" notification as VisitController's own
        // explicit propose/accept flow (VisitController::logVisitEvent())
        // — this is the OTHER path a Visit can reach 'scheduled' through
        // (no negotiation needed when the date was already known), so it
        // needs its own copy of that same notification rather than
        // silently skipping it.
        $actor = User::find($actorUserId);
        $recipient = $actor ? $conversation->otherUser($actor) : null;

        if ($recipient) {
            AppNotification::send(
                recipient: $recipient,
                type: 'visit_scheduled',
                title: $conversation->otherPartyName($recipient),
                body: 'Visit scheduled: '.$subtitle,
                url: route('chats.show', $conversation->id, absolute: false),
                imageUrl: $conversation->otherPartyImageUrl($recipient)
            );
        }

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
