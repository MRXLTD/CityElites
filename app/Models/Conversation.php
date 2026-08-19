<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $fillable = [
        'brand_profile_id',
        'influencer_profile_id',
    ];

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }

    public function influencerProfile(): BelongsTo
    {
        return $this->belongsTo(InfluencerProfile::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Ordered by id, not created_at — two messages created within the
     * same timestamp precision window (confirmed possible: attachments
     * sent back-to-back in the same request cycle can land on an
     * identical created_at) would otherwise tie under plain latest(),
     * making which one Postgres returns first non-deterministic. id is
     * unique and strictly insertion-ordered, so it can never tie.
     */
    public function latestMessage(): HasMany
    {
        return $this->messages()->latest('id')->limit(1);
    }

    /**
     * Drives the Chats list's per-row unread dot (chat/index.blade.php) —
     * true when this conversation has a message from the OTHER party
     * (sender_user_id != $userId) still sitting unread. Same predicate
     * as User::hasUnreadMessages(), just scoped to one conversation
     * instead of aggregated across all of them.
     */
    public function hasUnreadFor(int $userId): bool
    {
        return $this->messages()
            ->where('sender_user_id', '!=', $userId)
            ->whereNull('read_at')
            ->exists();
    }

    /**
     * One conversation per brand+influencer pair — findOrCreate rather
     * than a plain create(), since this is called both from the
     * Applications sheet's Accept action AND from the influencer
     * profile page's Message button, either of which might already
     * have an existing conversation from earlier contact between the
     * same two parties.
     */
    public static function findOrCreateFor(int $brandProfileId, int $influencerProfileId): self
    {
        return static::firstOrCreate([
            'brand_profile_id' => $brandProfileId,
            'influencer_profile_id' => $influencerProfileId,
        ]);
    }

    /**
     * A "system card" message dividing the conversation by offer —
     * offer/application sent/accepted/declined/cancelled. Just a normal
     * Message row with event_type/event_subtitle set instead of body, so
     * it sorts into the timeline, drives unread/preview state, and gets
     * picked up by poll() exactly like a real chat message — no separate
     * rendering pipeline needed beyond the Blade/JS branch on event_type
     * being non-null. $actorUserId is whoever performed the action (not
     * necessarily the conversation's own "current user" — this is called
     * from controllers with no chat request in flight).
     *
     * No longer takes a $title — event card text used to be a single
     * denormalized sentence, identical for both viewers ("neutral,
     * third-person"). It's now computed per-viewer at render time by
     * Message::eventTitleFor(), from event_type + sender_user_id + this
     * conversation's own (permanent) brand/influencer identities, so
     * "Brand sent you an offer" / "You sent an offer to Influencer" can
     * both be derived from the same one stored row. $note is the
     * optional personal message a brand/influencer attaches to their own
     * offer/application (applications.message, denormalized here the
     * same way subtitle already is — see the class-level reasoning that
     * predates this change: ApplicationController::cancel() hard-deletes
     * the Application row, so the card has to stay readable after that).
     */
    public function logEvent(string $eventType, ?string $subtitle, int $actorUserId, ?string $note = null, ?int $visitId = null): Message
    {
        $message = $this->messages()->create([
            'sender_user_id' => $actorUserId,
            'event_type' => $eventType,
            'event_subtitle' => $subtitle,
            'event_note' => $note,
            'visit_id' => $visitId,
        ]);

        $this->touch();

        return $message;
    }

    /**
     * True once a real (non-event) message has ever been sent in this
     * conversation — the permanent "unlocked" marker canUserSendMessage()
     * checks first, since once real messaging has started it never
     * re-locks regardless of what happens to the underlying Application
     * afterward (see that method's own docblock).
     */
    public function hasRealMessage(): bool
    {
        return $this->messages()->whereNull('event_type')->exists();
    }

    /**
     * The most recent offer/application lifecycle event logged in this
     * conversation, or null if none yet (a "cold" conversation — see
     * canUserSendMessage()). Deliberately reads the permanent event log,
     * not the live `applications` table — ApplicationController::cancel()
     * hard-deletes the Application row entirely when an influencer
     * withdraws a still-pending one, which would make a live lookup
     * silently look like "no application ever existed" and incorrectly
     * unlock messaging for what was actually a withdrawn, undecided
     * offer. The event log is never deleted by that action.
     */
    public function latestEventType(): ?string
    {
        return $this->messages()->whereNotNull('event_type')->latest('id')->value('event_type');
    }

    /**
     * The anti-spam gate: can $user send a plain message right now?
     *
     * - Once ANY real message has been sent by either party, always true
     *   from then on — never re-locks, regardless of a later decline/
     *   cancellation (see the plan's stated assumption: a resolved-either-
     *   way conversation isn't reopened by that alone, but nothing about
     *   an already-started conversation ever gets retroactively shut
     *   down either).
     * - A "cold" conversation with no event yet (e.g. the brand-side
     *   public-profile "Message" button, which has no offer/application
     *   prerequisite at all) stays open — this gate is specifically about
     *   offer/application spam, not a blanket restriction on every
     *   conversation.
     * - Otherwise, the party who did NOT initiate the most recent offer/
     *   application may always send the first message (their choice to
     *   engage, formal acceptance or not) — offer_sent only ever comes
     *   from a brand action, application_sent only ever from an
     *   influencer action, so the initiator side is implied by the event
     *   type itself, no extra bookkeeping needed. The initiating side
     *   must wait for an accept (or for the other party to message
     *   first, which the "real message" rule above already covers).
     * - accepted unlocks both; declined/cancelled stays locked (nothing
     *   left to negotiate, and — per the plan — taking "prevent spam
     *   until accepted" literally rather than reopening on a decline).
     */
    public function canUserSendMessage(User $user): bool
    {
        if ($this->hasRealMessage()) {
            return true;
        }

        return match ($this->latestEventType()) {
            null, 'offer_accepted' => true,
            'offer_declined', 'offer_cancelled' => false,
            'offer_sent' => $user->account_type === 'influencer',
            'application_sent' => $user->account_type === 'brand',
            default => true,
        };
    }

    /**
     * Short, client-facing explanation for why the composer is locked —
     * null when it isn't. Kept in sync with canUserSendMessage()'s own
     * branches by construction (same match arms), rather than trying to
     * derive one from the other.
     */
    public function messagingLockReason(User $user): ?string
    {
        if ($this->canUserSendMessage($user)) {
            return null;
        }

        return match ($this->latestEventType()) {
            'offer_sent' => "You'll be able to message once they respond to your offer.",
            'application_sent' => "You'll be able to message once they respond to your application.",
            default => 'Messaging is not available for this conversation right now.',
        };
    }
}
