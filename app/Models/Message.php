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
            'offer_sent' => 'paper-plane',
            'application_sent' => 'document-text',
            'offer_accepted' => 'checkmark-circle',
            'offer_declined' => 'close-circle',
            'offer_cancelled' => 'close-circle',
            default => null,
        };
    }

    public function eventGradientClass(): ?string
    {
        return match ($this->event_type) {
            'offer_sent' => 'gradient-blue',
            'application_sent' => 'gradient-teal',
            'offer_accepted' => 'gradient-green',
            'offer_declined' => 'gradient-red',
            'offer_cancelled' => 'gradient-gray',
            default => null,
        };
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
            'offer_sent' => $viewerIsActor
                ? "You sent an offer to {$influencerName}"
                : "{$brandName} sent you an offer",
            'application_sent' => $viewerIsActor
                ? "You sent an application to {$brandName}"
                : "{$influencerName} sent you an application",
            'offer_accepted' => $viewerIsActor ? 'You accepted the offer' : "{$actorName} accepted the offer",
            'offer_declined' => $viewerIsActor ? 'You declined the offer' : "{$actorName} declined the offer",
            'offer_cancelled' => $viewerIsActor ? 'You cancelled the offer' : "{$actorName} cancelled the offer",
            default => $this->event_title ?? '',
        };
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
