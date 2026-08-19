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
            'offer_accepted' => 'gradient-green',
            'offer_declined' => 'gradient-red',
            'offer_cancelled' => 'gradient-gray',
            default => null,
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
