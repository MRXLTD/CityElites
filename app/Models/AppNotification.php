<?php

namespace App\Models;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Notices\NoticeEmails;
use App\Domain\Notices\NoticeKind;
use App\Domain\Notices\Push;
use App\Domain\Team\Acting;
use App\Domain\Team\Team;
use App\Domain\Words\Words;
use App\Support\AppVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One update for one person. Everything goes through send() or toPerson(): the
 * row, the push and the email of its kind (Domain\Notices).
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

    /** What happened, without messages, support's answers among them (Me and its Support row have a mark of their own). */
    public function scopeUpdates(Builder $query): void
    {
        $query->whereNotIn('type', AppVersion::isBefore(request(), AppVersion::SUPPORT_IN_INBOX) ? ['message'] : ['message', 'support_reply']);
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
     * Messages of one conversation in a row share one row, which becomes new
     * again with each; every other type has a row each.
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
        $people = $brand ? Team::audience($brand, $booking?->brand_location_id, NoticeKind::isForManagers($type)) : collect();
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
        [$title, $body] = [Words::again($title, Words::of($recipient)), $body === null ? null : Words::again($body, Words::of($recipient))];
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
            'url' => $this->url ?: '/notifications',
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

    /** The word before the text of a push notification. */
    public function category(): string
    {
        return match ($this->type) {
            'message' => w('New Message'),
            // The booking flow (Listeners\NotifyParties, reminders).
            'v2_requested', 'v2_waitlisted', 'v2_promoted' => w('Request'),
            'v2_confirmed' => w('Confirmed'),
            'v2_declined' => w('Declined'),
            'v2_cancelled' => w('Cancelled'),
            'v2_expired' => w('Expired'),
            'v2_no_show' => w('No-show'),
            'v2_checked_in' => w('Checked in'),
            'v2_gift_address', 'v2_gift_sent', 'v2_gift_lapsed', 'v2_received' => w('Gift'),
            'v2_delivered' => w('Content delivered'),
            'v2_changes_requested' => w('Changes requested'),
            'v2_completed', 'v2_auto_released' => w('Completed'),
            'support_reply', 'support_closed' => w('Support'),
            'v2_reschedule_requested', 'v2_rescheduled', 'v2_reschedule_declined' => w('Date'),
            'v2_ratings_revealed' => w('Ratings'),
            'v2_reminder', 'v2_today', 'v2_answer_reminder', 'v2_delivery_reminder', 'v2_gift_address_reminder', 'v2_gift_send_reminder', 'v2_gift_arrived_reminder' => w('Reminder'),
            'v2_conversation_opened' => w('Conversation'),
            'new_invitation' => w('New invitation'),
            'v2_arrival_asked', 'v2_unresolved' => w('Your visit'),
            'v2_disputed' => w('In review'),
            'v2_terms_updated', 'v2_terms_proposed', 'v2_terms_accepted', 'v2_terms_kept' => w('Terms'),
            'v2_delivery_overdue', 'v2_delivery_extended', 'v2_not_delivered' => w('Content'),
            default => w('Notification'),
        };
    }
}
