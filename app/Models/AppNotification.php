<?php

namespace App\Models;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Notices\NoticeEmails;
use App\Domain\Notices\NoticeKind;
use App\Domain\Notices\Push;
use App\Domain\Team\Acting;
use App\Domain\Team\Team;
use Illuminate\Database\Eloquent\Builder;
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
        'brand_profile_id',
        'type',
        'title',
        'body',
        'url',
        'image_url',
        'subject_user_id',
        'subject_name',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    /** What happened, without chat messages (those are read in the conversation). */
    public function scopeUpdates(Builder $query): void
    {
        $query->where('type', '!=', 'message');
    }

    /** Those of whoever is signed in, about the brand they are working for (what is about no brand always shows). */
    public function scopeMine(Builder $query): void
    {
        $brand = Acting::brand();
        $query->where('user_id', Acting::login(request())?->id ?? 0)
            ->when($brand, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('brand_profile_id', $brand->id)->orWhereNull('brand_profile_id')));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The brand whose team this is for. */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    /** The member this row is about: their name opens the title, their photo is shown. */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    /** The title with the subject's current name in place of the one it was sent with. */
    public function currentTitle(): string
    {
        $title = (string) $this->title;
        $now = $this->subject?->displayName();
        if ($now === null || $this->subject_name === null || $this->subject_name === '' || ! str_starts_with($title, $this->subject_name)) {
            return $title;
        }

        return $now.substr($title, strlen($this->subject_name));
    }

    /** The subject's current photo; the stored one only for rows about nobody. */
    public function currentImageUrl(): ?string
    {
        return $this->subject_user_id ? $this->subject?->profileImageUrl() : $this->image_url;
    }

    /**
     * Whose photo this is: senders pass a member's current profile photo, so
     * it identifies them when the caller did not say who the row is about.
     */
    private static function subjectFromImage(?string $imageUrl): ?User
    {
        if (! $imageUrl) {
            return null;
        }
        $path = ltrim((string) parse_url($imageUrl, PHP_URL_PATH), '/');
        $userId = BrandProfile::query()->where('profile_image', $path)->value('user_id')
            ?? InfluencerProfile::query()->where('profile_image', $path)->value('user_id');

        return $userId ? User::query()->find($userId) : null;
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
        ?string $imageUrl = null,
        ?User $about = null,
        ?Collaboration $booking = null,
    ): self {
        $about ??= self::subjectFromImage($imageUrl);
        // A brand's update goes to everyone in its team whom the place concerns, each with a row and switches of their own.
        $brand = $recipient->account_type === 'brand' ? $recipient->brandProfile : null;
        $people = $brand ? Team::audience($brand, $booking?->brand_location_id) : collect();
        $rows = ($people->isEmpty() ? collect([$recipient]) : $people)
            ->map(fn (User $person) => self::tell($person, $brand, $type, $title, $body, $url, $imageUrl, $about, $booking));

        return $rows->first();
    }

    /** For one person alone, also when others work for the same brand: an answer to their own support request. */
    public static function toPerson(User $person, string $type, string $title, ?string $body = null, ?string $url = null, ?BrandProfile $brand = null): self
    {
        return self::tell($person, $brand, $type, $title, $body, $url, null, null, null);
    }

    private static function tell(User $recipient, ?BrandProfile $brand, string $type, string $title, ?string $body, ?string $url, ?string $imageUrl, ?User $about, ?Collaboration $booking): self
    {
        // A paused or suspended brand: the row is kept, its people hear nothing.
        $shut = $brand !== null && ($brand->user->paused_at !== null || $brand->user->isSuspended());
        $subject = ['subject_user_id' => $about?->id, 'subject_name' => $about && str_starts_with($title, (string) $about->displayName()) ? $about->displayName() : null];

        if ($type === 'message') {
            $latest = static::where('user_id', $recipient->id)->latest('id')->first();

            if ($latest && $latest->type === 'message' && $latest->url === $url) {
                $latest->title = $title;
                $latest->body = $body;
                $latest->image_url = $imageUrl;
                $latest->forceFill($subject);
                $latest->read_at = null;
                $latest->created_at = now();
                $latest->save();
                if (! $shut) {
                    $latest->deliverPush($recipient);
                }

                return $latest;
            }
        }

        $notification = static::create([
            'user_id' => $recipient->id,
            'brand_profile_id' => $brand?->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'image_url' => $imageUrl,
            ...$subject,
        ]);

        if (! $shut) {
            $notification->deliverPush($recipient);
            NoticeEmails::send($recipient, $notification, $booking);
        }

        return $notification;
    }

    /**
     * Push delivery of this row to every device the recipient opted in on
     * (sent after the response), unless its kind is switched off in App
     * settings. Messages share a tag per conversation so a burst replaces
     * itself on the lock screen instead of stacking, mirroring the in-place
     * row update above.
     */
    public function deliverPush(User $recipient): void
    {
        // Nothing reaches a paused member (user decision 2026-12-18).
        if ($recipient->paused_at !== null || ! NoticeKind::wants($recipient, NoticeKind::of((string) $this->type), 'push')) {
            return;
        }
        $body = $this->type === 'message' ? $this->body : trim($this->category().' · '.$this->body, ' ·');
        app(Push::class)->send($recipient, [
            'title' => $this->title,
            'body' => implode(' · ', array_filter([$this->brandToName($recipient), $body])),
            'url' => $this->url ?: '/inbox?tab=updates',
            'icon' => $this->image_url,
            // An announcement by push alone has no row, and no number.
            'tag' => $this->type === 'message' ? 'chat:'.$this->url : 'n:'.($this->id ?? substr(sha1((string) $this->title), 0, 8)),
            'type' => $this->type,
            // The iPhone changes over to it before it opens the page.
            'brand' => $this->brand?->user?->code,
        ]);
    }

    /** The brand this is about, for whoever works for several; null for everybody else. */
    public function brandToName(User $recipient): ?string
    {
        return $this->brand !== null && Acting::hasSeveral($recipient) ? (string) $this->brand->business_name : null;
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
            // The booking flow (Listeners\NotifyParties, reminders).
            'v2_requested', 'v2_waitlisted', 'v2_promoted' => 'Request',
            'v2_confirmed' => 'Confirmed',
            'v2_declined' => 'Declined',
            'v2_cancelled' => 'Cancelled',
            'v2_expired' => 'Expired',
            'v2_no_show' => 'No-show',
            'v2_checked_in' => 'Checked in',
            'v2_delivered' => 'Content delivered',
            'v2_changes_requested' => 'Changes requested',
            'v2_completed', 'v2_auto_released' => 'Completed',
            'support_reply', 'support_closed' => 'Support',
            'v2_reschedule_requested', 'v2_rescheduled', 'v2_reschedule_declined' => 'Date',
            'v2_ratings_revealed' => 'Ratings',
            'v2_reminder', 'v2_today', 'v2_answer_reminder', 'v2_delivery_reminder' => 'Reminder',
            'v2_conversation_opened' => 'Conversation',
            'new_invitation' => 'New invitation',
            'v2_arrival_asked', 'v2_unresolved' => 'Your visit',
            'v2_disputed' => 'In review',
            'v2_terms_updated', 'v2_terms_proposed', 'v2_terms_accepted', 'v2_terms_kept' => 'Terms',
            'v2_delivery_overdue', 'v2_delivery_extended', 'v2_not_delivered' => 'Content',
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
