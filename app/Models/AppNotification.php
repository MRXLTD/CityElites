<?php

namespace App\Models;

use App\Services\WebPushService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single in-app notification — the banner/chime feature's own
 * durable record, independent of Message/event cards (a chat message's
 * OWN notification row references the same conversation via `url`, but
 * this table exists purely to drive NotificationController::poll() and
 * has no bearing on the chat thread itself). One row per recipient per
 * triggering event — send() is the single creation path every
 * controller that triggers a notification calls, so type/icon/category
 * mapping can never drift between call sites.
 *
 * Named AppNotification / app_notifications, not Notification —
 * Laravel's own Notifiable trait (User already `use`s it, for Fortify's
 * mail notifications) reserves the `notifications` relation/table name
 * for its own polymorphic DatabaseNotification schema, which this isn't.
 */
class AppNotification extends Model
{
    protected $table = 'app_notifications';

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'body',
        'url',
        'image_url',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A 'message' notification is deliberately NOT always a fresh row —
     * per explicit request, consecutive messages in the SAME conversation
     * update the recipient's existing notification instead of piling up
     * a new one each time (both live banners and the Notifications
     * history page would otherwise show one entry per message rather
     * than one per "you have something new here"). The check is just
     * "is my most recent notification also a message about this same
     * conversation" — regardless of whether it's already been read,
     * matching the literal condition as given. created_at is bumped and
     * read_at cleared on reuse so NotificationController::poll()'s
     * `since` cursor still picks it up as new and re-fires the banner/
     * chime for the latest message, even though the row itself isn't
     * new. Every other type always creates a fresh row.
     */
    public static function send(
        User $recipient,
        string $type,
        string $title,
        ?string $body = null,
        ?string $url = null,
        ?string $imageUrl = null
    ): self {
        if ($type === 'message') {
            $latest = static::where('user_id', $recipient->id)->latest('id')->first();

            if ($latest && $latest->type === 'message' && $latest->url === $url) {
                $latest->title = $title;
                $latest->body = $body;
                $latest->image_url = $imageUrl;
                $latest->read_at = null;
                $latest->created_at = now();
                $latest->save();

                $latest->deliverPush($recipient);

                return $latest;
            }
        }

        $notification = static::create([
            'user_id' => $recipient->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'image_url' => $imageUrl,
        ]);

        $notification->deliverPush($recipient);

        return $notification;
    }

    /**
     * Web push delivery of this row to every device the recipient opted
     * in on (WebPushService — sent after the response). Messages share a
     * tag per conversation so a burst replaces itself on the lock screen
     * instead of stacking, mirroring the in-place row update above.
     */
    public function deliverPush(User $recipient): void
    {
        app(WebPushService::class)->sendToUser($recipient, [
            'title' => $this->title,
            'body' => $this->type === 'message' ? $this->body : trim($this->category().' · '.$this->body, ' ·'),
            'url' => $this->url ?: '/notifications',
            'icon' => $this->image_url,
            'tag' => $this->type === 'message' ? 'chat:'.$this->url : 'n:'.$this->id,
            'type' => $this->type,
        ]);
    }

    /**
     * Same icon per type as Message::eventIcon() wherever the two
     * overlap (chat_opened/offer_accepted/offer_declined/offer_cancelled)
     * — one shared visual vocabulary for the same event, whether it's
     * rendered as a chat event card or a notification banner.
     */
    public function icon(): string
    {
        return match ($this->type) {
            'message' => 'chatbubbles',
            'chat_opened' => 'chatbubbles',
            'offer_invite' => 'gift',
            'application_received' => 'document-text',
            'offer_accepted' => 'checkmark-circle',
            'offer_declined' => 'close-circle',
            'offer_cancelled' => 'close-circle',
            'visit_proposed' => 'calendar',
            'visit_cancelled' => 'close-circle',
            'visit_scheduled' => 'calendar',
            'visit_reschedule_requested' => 'sync',
            'visit_reschedule_declined' => 'close-circle',
            'visit_reminder' => 'alarm',
            'visit_no_show' => 'alert-circle',
            'content_submitted' => 'document-text',
            'content_approved' => 'checkmark-circle',
            'content_changes_requested' => 'alert-circle',
            default => 'notifications',
        };
    }

    /**
     * The small category label (the notification-material style's
     * <em> slot — see theme-source/component-notifications-mobile.html's
     * "Hangouts"/"Messenger" pair, style 3).
     */
    public function category(): string
    {
        return match ($this->type) {
            'message' => 'New Message',
            'chat_opened' => 'Chat',
            'offer_invite' => 'New Offer',
            'application_received' => 'New Application',
            'offer_accepted' => 'Accepted',
            'offer_declined' => 'Declined',
            'offer_cancelled' => 'Cancelled',
            'visit_proposed' => 'Date Proposed',
            'visit_cancelled' => 'Visit Cancelled',
            'visit_scheduled' => 'Visit Scheduled',
            'visit_reschedule_requested' => 'Reschedule Requested',
            'visit_reschedule_declined' => 'Reschedule Declined',
            'visit_reminder' => 'Reminder',
            'visit_no_show' => 'No-Show',
            'content_submitted' => 'Content Submitted',
            'content_approved' => 'Content Approved',
            'content_changes_requested' => 'Changes Requested',
            default => 'Notification',
        };
    }

    /**
     * Which of the two uploaded chime files to play — a message gets
     * its own distinct sound from every other notification type, per
     * explicit request.
     */
    public function chime(): string
    {
        return $this->type === 'message' ? 'chat' : 'notification';
    }

    /**
     * The Notifications history page's card color — explicit request:
     * white/default for messages and every other neutral event
     * (chat_opened/offer_invite/application_received), red for a
     * decline or cancellation, green for an acceptance, blue for a
     * confirmed visit date. Independent of icon()/category() above,
     * since those map one-to-one with `type` while this deliberately
     * groups several types into the same 4 buckets.
     */
    public function historyColor(): string
    {
        return match ($this->type) {
            'offer_declined', 'offer_cancelled', 'visit_cancelled', 'visit_no_show', 'visit_reschedule_declined' => 'red',
            'offer_accepted', 'content_approved' => 'green',
            'visit_proposed', 'visit_scheduled', 'visit_reschedule_requested', 'visit_reminder', 'content_submitted', 'content_changes_requested' => 'blue',
            default => 'white',
        };
    }

    /**
     * Whether the Notifications history page renders this card as a
     * tappable link to its conversation — explicit request named only
     * messages and acceptances as clickable; declines/cancellations and
     * visit-scheduled cards are informational-only in that list. They
     * still carry a `url` — write-only today since the live banner UI
     * that used to read it was scrapped the same day it shipped (see
     * CLAUDE.md's "Banner notifications scrapped" entry) — kept on the
     * record in case a future banner-equivalent wants it again, not
     * currently read by anything.
     */
    public function isHistoryClickable(): bool
    {
        return in_array($this->type, [
            'message',
            'offer_accepted',
            'visit_proposed',
            'visit_reschedule_requested',
            'visit_reschedule_declined',
            'visit_reminder',
            'content_submitted',
            'content_approved',
            'content_changes_requested',
        ], true);
    }
}
