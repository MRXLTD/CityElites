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
        'application_id',
    ];

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }

    public function influencerProfile(): BelongsTo
    {
        return $this->belongsTo(InfluencerProfile::class);
    }

    /**
     * Nullable at the DB level — see the restructure migration's own
     * comment. ApplicationController::cancel() hard-deletes the
     * Application row, nulling this out via nullOnDelete() rather than
     * cascading the delete into the conversation, so its event history
     * survives a withdrawn/cancelled application.
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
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
     * The earliest event card in this conversation (chat_opened or
     * offer_accepted, whichever created it) — every event card's
     * subtitle carries the same offer display name (see the
     * logEvent() call sites), so this is the stable source for "what
     * offer is this thread about" on the Chats list, unlike
     * latestMessage() which stops being an event card the moment real
     * chat messages start flowing.
     */
    public function firstEventMessage(): HasMany
    {
        return $this->messages()->whereNotNull('event_type')->oldest('id')->limit(1);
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
     * One conversation per Application — created immediately at apply/
     * invite time now (`ApplicationController::store()`/
     * `InfluencerProfileController::invite()`), not deferred until
     * accept/chat as before 2026-08-20's "one opening message, then
     * lock until a decision" change (see canUserSendMessage()). Still
     * findOrCreate rather than a plain create(), now for two reasons
     * instead of one: idempotency for a repeat "Chat" tap or the
     * accept-after-chat sequence (the original reason), AND because
     * VisitController/BrandApplicationController/ApplicationController
     * all still call this defensively assuming a conversation might not
     * exist yet (harmless — it always will by the time any of them run,
     * but there's no reason to strip that safety net). Every call site
     * already has an Application in scope, so no extra lookup is needed
     * here.
     */
    public static function findOrCreateForApplication(Application $application): self
    {
        $application->loadMissing('campaign');

        return static::firstOrCreate(
            ['application_id' => $application->id],
            [
                'brand_profile_id' => $application->campaign->brand_profile_id,
                'influencer_profile_id' => $application->influencer_profile_id,
            ]
        );
    }

    /**
     * The other party's display name, from $viewer's perspective. Not a
     * behavior change — this centralizes logic that was already
     * duplicated inline in ChatController::index()/show() and both chat
     * Blade views, now that every one of those call sites is already
     * being touched by the per-application restructure.
     */
    public function otherPartyName(User $viewer): string
    {
        return $viewer->account_type === 'brand'
            ? ($this->influencerProfile?->user?->name ?? 'Influencer')
            : ($this->brandProfile?->business_name ?? 'Brand');
    }

    /**
     * The other party's profile picture, from $viewer's perspective —
     * same centralization reasoning as otherPartyName() above.
     */
    public function otherPartyImageUrl(User $viewer): ?string
    {
        return $viewer->account_type === 'influencer'
            ? $this->brandProfile?->profileImageUrl()
            : $this->influencerProfile?->profileImageUrl();
    }

    /**
     * The other party's actual User row, from $sender's perspective —
     * for AppNotification::send()'s recipient, where a display name/
     * image URL alone (otherPartyName()/otherPartyImageUrl() above)
     * isn't enough; the notification has to be attached to a real user.
     */
    public function otherUser(User $sender): ?User
    {
        return $sender->account_type === 'brand'
            ? $this->influencerProfile?->user
            : $this->brandProfile?->user;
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
     * True once a real (non-event) message has ever been sent in this
     * conversation — canUserSendMessage()'s own "exactly one opening
     * message, then lock until a decision" rule reads this, not a
     * permanent-unlock shortcut this time (that role was tried once,
     * reported live as chatting never re-locking after a cancel, and
     * removed — see canUserSendMessage()'s own docblock).
     */
    public function hasRealMessage(): bool
    {
        return $this->messages()->whereNull('event_type')->exists();
    }

    /**
     * The anti-spam gate: can $user send a plain message right now?
     *
     * Conversations are now created immediately at apply/invite time
     * (2026-08-20 — explicit request: "navigate automatically to the
     * conversation where the applying party can type 1 message"), not
     * deferred until accept/chat as before. That reopened exactly the
     * "cold, one side waiting on the other to respond" window the old
     * per-application model had deliberately designed away — so this
     * is now genuinely two different gates depending on whether a
     * decision has been made yet:
     *
     * - No lifecycle event logged yet at all (latestEventType() null —
     *   the conversation exists but neither side has accepted, declined,
     *   or chosen Chat): exactly ONE real message is allowed, from
     *   EITHER party, and it locks for BOTH the instant that message
     *   exists (hasRealMessage()) — not just for the sender. This is
     *   the applying/inviting party's one opening pitch; the receiving
     *   party reads it (via the Chats list or the notification chime)
     *   and has to actually Accept or choose Chat before anyone can
     *   reply. Symmetric by construction (event-state-based, not
     *   account-type-based) — works identically for an influencer's
     *   self-application and a brand's proactive offer.
     * - 'chat_opened'/'offer_accepted' unlock fully — Chat and Accept
     *   have identical unlock effect, per design, same as before.
     * - 'offer_declined'/'offer_cancelled'/'visit_cancelled' re-lock —
     *   always, even if messages were exchanged (a decline, a
     *   cancelled/withdrawn application, or a cancelled visit ends the
     *   collaboration; see the 2026-08-20 correction this file's own
     *   git history carries for why this can't be a permanent-unlock
     *   shortcut).
     * - 'visit_proposed'/'visit_scheduled'/'visit_completed' stay
     *   unlocked (default arm) — an active or successfully completed
     *   collaboration, not a terminated one.
     */
    public function canUserSendMessage(User $user): bool
    {
        $latestEvent = $this->latestEventType();

        if ($latestEvent === null) {
            return ! $this->hasRealMessage();
        }

        return match ($latestEvent) {
            'chat_opened', 'offer_accepted' => true,
            'offer_declined', 'offer_cancelled', 'visit_cancelled', 'visit_no_show' => false,
            default => true,
        };
    }

    /**
     * Short, client-facing explanation for why the composer is locked —
     * null when it isn't.
     */
    public function messagingLockReason(User $user): ?string
    {
        if ($this->canUserSendMessage($user)) {
            return null;
        }

        if ($this->latestEventType() === null) {
            return 'Waiting for a response — you can send another message once they accept or choose to chat.';
        }

        if ($this->latestEventType() === 'visit_no_show') {
            return 'This visit was marked as a no-show — propose a new date to reopen messaging.';
        }

        return 'This offer/application was declined or cancelled, so messaging is no longer available.';
    }
}
