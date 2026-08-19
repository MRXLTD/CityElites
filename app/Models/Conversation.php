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
     * offer sent/accepted/declined/cancelled. Just a normal Message row
     * with event_type/event_title/event_subtitle set instead of body,
     * so it sorts into the timeline, drives unread/preview state, and
     * gets picked up by poll() exactly like a real chat message — no
     * separate rendering pipeline needed beyond the Blade/JS branch on
     * event_type being non-null. $actorUserId is whoever performed the
     * action (not necessarily the conversation's own "current user" —
     * this is called from controllers with no chat request in flight),
     * so both sides see the same neutral, third-person card text.
     */
    public function logEvent(string $eventType, string $title, ?string $subtitle, int $actorUserId): Message
    {
        $message = $this->messages()->create([
            'sender_user_id' => $actorUserId,
            'event_type' => $eventType,
            'event_title' => $title,
            'event_subtitle' => $subtitle,
        ]);

        $this->touch();

        return $message;
    }
}
