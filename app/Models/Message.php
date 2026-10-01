<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Message extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'conversation_id',
        'sender_user_id',
        'body',
        'read_at',
        'attachment_type',
        'attachment_path',
        'attachment_name',
        'attachment_size',
        'attachment_lat',
        'attachment_lng',
        'event_type',
        'event_title',
        'event_subtitle',
        'event_note',
        'visit_id',
        'edited_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'attachment_size' => 'integer',
            'attachment_lat' => 'decimal:7',
            'attachment_lng' => 'decimal:7',
            'edited_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /**
     * File/Photo attachments store a real uploaded path under
     * storage/app/public/chat-attachments/ — resolved the same way
     * Campaign::featureImageUrl() resolves its own storage/-prefixed
     * uploads. Location messages have no attachment_path at all (see
     * ChatController::formatMessage()'s own attachment_lat/lng fields
     * instead).
     */
    public function attachmentUrl(): ?string
    {
        if (! $this->attachment_path) {
            return null;
        }

        return asset('storage/'.$this->attachment_path);
    }

    public function isEventCard(): bool
    {
        return $this->event_type !== null;
    }

    public function eventIcon(): ?string
    {
        return match ($this->event_type) {
            'chat_opened' => 'chatbubbles',
            'offer_accepted' => 'checkmark-circle',
            'offer_declined' => 'close-circle',
            'offer_cancelled' => 'close-circle',
            'visit_proposed' => 'calendar',
            'visit_scheduled' => 'checkmark-circle',
            'visit_reschedule_requested' => 'sync',
            'visit_reschedule_declined' => 'close-circle',
            'visit_cancelled' => 'close-circle',
            'visit_completed' => 'qr-code',
            'visit_no_show' => 'alert-circle',
            'content_submitted' => 'document-text',
            'content_approved' => 'checkmark-circle',
            'content_changes_requested' => 'alert-circle',
            default => null,
        };
    }

    public function eventGradientClass(): ?string
    {
        return match ($this->event_type) {
            'chat_opened' => 'gradient-blue',
            'offer_accepted' => 'gradient-green',
            'offer_declined' => 'gradient-red',
            'offer_cancelled' => 'gradient-gray',
            'visit_proposed' => 'gradient-blue',
            'visit_scheduled' => 'gradient-teal',
            'visit_reschedule_requested' => 'gradient-blue',
            'visit_reschedule_declined' => 'gradient-orange',
            'visit_cancelled' => 'gradient-gray',
            'visit_completed' => 'gradient-magenta',
            'visit_no_show' => 'gradient-gray',
            'content_submitted' => 'gradient-blue',
            'content_approved' => 'gradient-green',
            'content_changes_requested' => 'gradient-orange',
            default => null,
        };
    }

    /**
     * Every existing event type (offer/application sent/declined/
     * cancelled) stays a static, non-tappable divider — the exceptions in
     * this app's chat are these visit events, which open the same shared
     * sheet (visit-schedule/visit-complete/visit-rate) reachable from the
     * Applications pages, via $this->visit_id (kept as its own check
     * rather than just "visit_id is set" so a future event type that
     * happens to reference a visit for informational purposes only
     * doesn't silently become clickable too), and 'offer_accepted' —
     * which has no visit yet (nothing's been proposed at that point), so
     * it's checked separately and opens the application/offer detail
     * sheet instead (see eventAction() below and window.
     * openApplicationSheetForId() in chat/show.blade.php).
     */
    public function isClickableEventCard(): bool
    {
        if ($this->event_type === 'offer_accepted') {
            return true;
        }

        return in_array($this->event_type, [
            'visit_proposed',
            'visit_scheduled',
            'visit_reschedule_requested',
            'visit_reschedule_declined',
            'visit_cancelled',
            'visit_completed',
            'visit_no_show',
            'content_submitted',
            'content_approved',
            'content_changes_requested',
        ], true) && $this->visit_id !== null;
    }

    /**
     * Perspective-aware event card title, computed at render time instead
     * of read back from the old denormalized event_title column (which
     * used to store one neutral, third-person sentence identical for both
     * viewers — see Conversation::logEvent()'s own docblock). $conversation
     * is passed explicitly rather than lazy-loaded off $this->conversation
     * so callers rendering a mixed list of messages across several
     * conversations (e.g. a dashboard's Recent Activity feed) can eager-
     * load it once and avoid an N+1.
     *
     * brand/influencer identities come from the conversation itself, not
     * the (possibly since-deleted) Application — Conversation and its
     * BrandProfile/InfluencerProfile never get deleted while a message
     * referencing them still exists (the only delete path is
     * AccountSettingsController::destroy(), which removes the whole User
     * and cascades the Conversation itself along with it).
     */
    public function eventTitleFor(Conversation $conversation, int $viewerUserId): string
    {
        $viewerIsActor = (int) $this->sender_user_id === $viewerUserId;
        $actorIsBrand = (int) $this->sender_user_id === (int) $conversation->brandProfile?->user_id;

        $brandName = $conversation->brandProfile?->business_name ?? 'The brand';
        $influencerProfile = $conversation->influencerProfile;
        $influencerName = $influencerProfile?->known_as
            ?: $influencerProfile?->user?->name
            ?: 'The influencer';

        $actorName = $actorIsBrand ? $brandName : $influencerName;

        return match ($this->event_type) {
            'chat_opened' => $viewerIsActor ? 'You started chatting' : "{$actorName} started chatting",
            'offer_accepted' => $viewerIsActor ? 'You accepted the offer' : "{$actorName} accepted the offer",
            'offer_declined' => $viewerIsActor ? 'You declined the offer' : "{$actorName} declined the offer",
            'offer_cancelled' => $viewerIsActor ? 'You cancelled the offer' : "{$actorName} cancelled the offer",
            'visit_proposed' => $viewerIsActor ? 'You proposed a visit date' : "{$actorName} proposed a visit date",
            'visit_scheduled' => $viewerIsActor ? 'You confirmed the visit' : "{$actorName} confirmed the visit",
            'visit_reschedule_requested' => $viewerIsActor ? 'You requested rescheduling' : "{$actorName} requested rescheduling",
            'visit_reschedule_declined' => $viewerIsActor ? 'You declined the reschedule' : "{$actorName} declined the reschedule",
            'visit_cancelled' => $viewerIsActor ? 'You cancelled the visit' : "{$actorName} cancelled the visit",
            'visit_completed' => 'Visit completed',
            // Party-agnostic by design, unlike every other arm above —
            // completion requires BOTH an influencer-generated QR/PIN and
            // a brand scan, so an unscanned visit doesn't actually prove
            // which side (if either) is at fault. Sent by a scheduled
            // command with no real human actor (see FlagNoShowVisits),
            // so the usual You/{actorName} branching wouldn't mean
            // anything here anyway.
            'visit_no_show' => 'Visit marked as a no-show',
            'content_submitted' => $viewerIsActor ? 'You submitted content for review' : "{$actorName} submitted content for review",
            'content_approved' => $viewerIsActor ? 'You approved the content' : "{$actorName} approved the content",
            'content_changes_requested' => $viewerIsActor ? 'You requested changes' : "{$actorName} requested changes",
            default => $this->event_title ?? '',
        };
    }

    /**
     * The button label shown on a clickable event card, describing what
     * tapping it actually opens right now — not a property of this
     * specific historical card, but of the visit's CURRENT live state
     * (every clickable card for the same visit_id already opens the
     * exact same fresh state via window.openVisitSheetForId(), tapping
     * an old "proposed" card after the visit has since been scheduled
     * opens today's scheduled-visit sheet, not a stale proposal — this
     * label reflects that same reality rather than inventing a
     * per-card-historical label that wouldn't match what actually
     * opens). Mirrors the branching in visit-schedule-sheet.blade.php's
     * own window.openVisitSheetForId router exactly — keep the two in
     * sync if that router's logic ever changes. Returns null for a
     * non-clickable card (nothing to label) or a visit that's gone
     * missing (defensive only).
     *
     * 'primary' distinguishes a real call-to-action (something this
     * viewer can actively do right now — respond, complete, rate,
     * submit/review content, re-propose after a no-show) from a purely
     * informational one (nothing left to do, or waiting on the other
     * party) — the blade/JS render layer uses it to pick an accent vs.
     * neutral pill, same visual language as the existing "Complete
     * Offer" (accent) vs. "Scheduled" (neutral) badges on
     * influencer/offers.blade.php's own Upcoming Visits card.
     */
    public function eventAction(Conversation $conversation, int $viewerUserId): ?array
    {
        if (! $this->isClickableEventCard()) {
            return null;
        }

        $isBrand = $viewerUserId === (int) $conversation->brandProfile?->user_id;

        // No visit exists at this point (nothing's been proposed yet) —
        // reads the application's OWN current state instead, via the
        // conversation (a conversation has at most one application, so
        // this reflects "the current live state" the same way every
        // other arm below does for a visit, just one level up).
        if ($this->event_type === 'offer_accepted') {
            $application = $conversation->application;

            if ($application && $application->status === 'accepted' && ! $application->visit) {
                return ['label' => $isBrand ? 'Cancel Offer' : 'Withdraw', 'primary' => false];
            }

            return ['label' => 'View Details', 'primary' => false];
        }

        $visit = $this->visit;

        if (! $visit) {
            return null;
        }

        return match ($visit->status) {
            'cancelled' => ['label' => 'View Details', 'primary' => false],
            'no_show' => ['label' => 'Propose New Date', 'primary' => true],
            // A reschedule request (previous_scheduled_date set) gets its
            // own wording, distinguishing it from a first-time proposal —
            // window.openVisitSheetForId()'s router doesn't need an
            // equivalent branch since it just opens the sheet either way,
            // renderFromVisitData() itself handles the wording once open.
            'proposed' => (int) $visit->proposed_by_user_id === $viewerUserId
                ? ['label' => $visit->previous_scheduled_date ? 'View Reschedule Request' : 'View Proposal', 'primary' => false]
                : ['label' => $visit->previous_scheduled_date ? 'Respond to Reschedule' : 'Respond to Proposal', 'primary' => true],
            'scheduled' => $visit->isVisitDateReached()
                ? ['label' => 'Complete Offer', 'primary' => true]
                : ['label' => 'View Visit', 'primary' => false],
            'completed' => $this->completedEventAction($visit, $isBrand),
            default => ['label' => 'View Visit', 'primary' => false],
        };
    }

    /**
     * Split out of eventAction() above purely for readability — the
     * 'completed' branch has real sub-logic (content approval, if this
     * offer needs it, gates rating) rather than a flat one-line match.
     * The needsContentAction condition is a direct mirror of
     * window.openVisitSheetForId()'s own needsContentAction check —
     * keep both in sync.
     */
    private function completedEventAction(Visit $visit, bool $isBrand): array
    {
        if ($visit->requiresContentApproval()) {
            $needsContentAction = $isBrand
                ? $visit->content_status === 'pending'
                : ! in_array($visit->content_status, ['approved', 'pending'], true);

            if ($needsContentAction) {
                $label = match (true) {
                    $isBrand => 'Review Content',
                    $visit->content_status === 'changes_requested' => 'Resubmit Content',
                    default => 'Submit Content',
                };

                return ['label' => $label, 'primary' => true];
            }
        }

        $hasRated = $isBrand ? $visit->brand_rated_influencer_at !== null : $visit->influencer_rated_brand_at !== null;

        return $hasRated
            ? ['label' => 'View Rating', 'primary' => false]
            : ['label' => 'Rate This Visit', 'primary' => true];
    }

    /**
     * Editing is text-only (an attachment/location has nothing to
     * "edit") and time-boxed to 15 minutes after sending, matching
     * isUnsendable()'s own window — see that method for why a window
     * exists at all.
     */
    public function isEditable(): bool
    {
        return ! $this->isEventCard()
            && $this->attachment_type === null
            && $this->created_at->addMinutes(15)->isFuture();
    }

    /**
     * Unsend ("delete for both", via SoftDeletes — see this migration's
     * own comment for why there's no separate tombstone state) is
     * time-boxed to 15 minutes after sending, per explicit product
     * decision — an unbounded window would let either party silently
     * rewrite conversation history arbitrarily far back, including
     * messages the other party has already acted on.
     */
    public function isUnsendable(): bool
    {
        return ! $this->isEventCard()
            && $this->created_at->addMinutes(15)->isFuture();
    }
}
