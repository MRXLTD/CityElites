<?php

namespace App\Domain\Messaging;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Status;
use App\Domain\Team\Acting;
use App\Domain\Trust\Blocks;
use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The only place that decides who may write in a thread and how messages
 * change. One thread per collaboration.
 */
class ThreadService
{
    public const EDIT_WINDOW_MINUTES = 15;

    public const AFTER_COMPLETION_DAYS = 90;

    /** How many messages a conversation shows at first, and adds for each scroll up. */
    public const PAGE = 50;

    /** Why this user cannot write now, or null when they can. */
    public function lockReason(Collaboration $c, User $user): ?string
    {
        if (! $c->isParty($user)) {
            return 'not_party';
        }
        // One of them blocked the other; neither is told which.
        if (Blocks::between($c->influencer?->user_id, $c->brand?->user_id)) {
            return 'closed';
        }

        return match ($c->status) {
            // Before a decision nobody writes until the brand starts the
            // conversation (user decision 2026-12-18).
            Status::Requested, Status::Waitlisted => $c->conversation_opened_at !== null ? null
                : ($c->partyOf($user) === 'brand' ? 'not_started_brand' : 'not_started'),
            Status::Confirmed, Status::CheckedIn, Status::Delivered, Status::Disputed => null,
            Status::Completed => ($c->completed_at && $c->completed_at->lt(now()->subDays(self::AFTER_COMPLETION_DAYS))) ? 'closed' : null,
            default => 'closed',
        };
    }

    /** Until when a completed booking's conversation stays open; null while there is no end, or once it has passed. */
    public static function openUntil(Collaboration $c): ?\Carbon\CarbonInterface
    {
        $end = $c->status === Status::Completed ? $c->completed_at?->copy()->addDays(self::AFTER_COMPLETION_DAYS) : null;

        return $end?->isFuture() ? $end : null;
    }

    /**
     * The brand opens an undecided request's conversation for both sides.
     * Once only; the creator is told.
     */
    public function start(Collaboration $c, User $user): Collaboration
    {
        if ($c->partyOf($user) !== 'brand') {
            throw new MessagingException('brand_only', w('Only the brand can start the conversation.'), 403);
        }
        if (! in_array($c->status, [Status::Requested, Status::Waitlisted], true)) {
            throw new MessagingException('not_undecided', w('The conversation opens by itself once the request is accepted.'), 422);
        }
        if ($c->conversation_opened_at === null) {
            $c->forceFill(['conversation_opened_at' => now()])->save();
            $brand = $c->brand->user;
            AppNotification::send(
                $c->influencer->user,
                'v2_conversation_opened',
                w('{name} opened the conversation', ['name' => $brand->displayName()]),
                $c->offer?->displayName(),
                '/inbox/'.$c->code,
                $brand->brandProfile?->profileImageUrl(),
                $brand,
                $c,
            );
        }

        return $c;
    }

    /**
     * @param  array{lat: float, lng: float}|null  $location
     */
    public function send(Collaboration $c, User $sender, ?string $body, ?UploadedFile $photo = null, ?UploadedFile $file = null, ?array $location = null): CollabMessage
    {
        $body = $body !== null ? trim($body) : null;
        if (($body === null || $body === '') && ! $photo && ! $file && ! $location) {
            throw new MessagingException('empty', w('Write something or attach a photo.'));
        }
        if ($reason = $this->lockReason($c, $sender)) {
            throw new MessagingException($reason, w('You cannot write in this conversation right now.'), 409);
        }

        $path = null;
        $mime = null;
        $name = null;
        $upload = $photo ?? $file;
        if ($upload) {
            // The stored extension comes from the content, never the client's name.
            $path = $upload->store("chat/{$c->id}", 'local');
            $mime = $upload->getMimeType();
            $name = $file ? mb_substr(basename($file->getClientOriginalName()), 0, 255) : null;
        }

        $message = CollabMessage::query()->create([
            'collaboration_id' => $c->id,
            'sender_user_id' => $sender->id,
            // Who of a brand's team wrote it: only the team is told.
            'author_user_id' => Acting::now()?->account->is($sender) ? Acting::now()->login->id : $sender->id,
            'body' => $body === '' ? null : $body,
            'attachment_path' => $path,
            'attachment_mime' => $mime,
            'attachment_name' => $name,
            'attachment_lat' => $location['lat'] ?? null,
            'attachment_lng' => $location['lng'] ?? null,
        ]);

        $this->markRead($c, $sender, $message->id);
        $this->notifyOther($c, $sender, $message);

        return $message;
    }

    public function edit(CollabMessage $message, User $user, string $body): CollabMessage
    {
        $this->assertOwnAndFresh($message, $user);
        $body = trim($body);
        if ($body === '') {
            throw new MessagingException('empty', w('A message cannot be empty.'));
        }
        $message->forceFill(['body' => $body, 'edited_at' => now()])->save();

        return $message;
    }

    public function unsend(CollabMessage $message, User $user): void
    {
        $this->assertOwnAndFresh($message, $user);
        $preview = self::preview($message);
        $message->forceFill(['deleted_at' => now(), 'body' => null])->save();
        $this->dropAttachment($message);
        $this->scrubNotification($message, $preview);
    }

    /** Admin moderation: hides the message for both parties. */
    public function adminRemove(CollabMessage $message): void
    {
        $preview = self::preview($message);
        $message->forceFill(['removed_by_admin_at' => now(), 'body' => null])->save();
        $this->dropAttachment($message);
        $this->scrubNotification($message, $preview);
    }

    /** The removed words also sit in the recipient's notification (one row per conversation, its latest message). */
    private function scrubNotification(CollabMessage $message, string $preview): void
    {
        $c = $message->collaboration;
        AppNotification::query()->where('type', 'message')->where('url', "/inbox/{$c->code}")->where('user_id', '!=', $message->sender_user_id)
            ->where('body', $preview)->update(['body' => w('This message was removed')]);
    }

    public static function preview(CollabMessage $message): string
    {
        return $message->body ? mb_strimwidth($message->body, 0, 120, '…') : ($message->attachment_lat !== null ? w('Shared a location') : ($message->attachment_name ? w('Sent a file') : w('Sent a photo')));
    }

    public function markRead(Collaboration $c, User $user, ?int $upTo = null): void
    {
        $upTo ??= (int) CollabMessage::query()->where('collaboration_id', $c->id)->max('id');
        DB::statement(
            'INSERT INTO collab_reads (collaboration_id, user_id, last_read_message_id, updated_at) VALUES (?, ?, ?, now())
             ON CONFLICT (collaboration_id, user_id) DO UPDATE SET last_read_message_id = GREATEST(collab_reads.last_read_message_id, EXCLUDED.last_read_message_id), updated_at = now()',
            [$c->id, $user->id, $upTo],
        );
    }

    public function lastReadBy(Collaboration $c, int $userId): int
    {
        return (int) DB::table('collab_reads')->where('collaboration_id', $c->id)->where('user_id', $userId)->value('last_read_message_id');
    }

    /** Total unread messages across every thread of this user. */
    public function unreadTotal(User $user): int
    {
        return (int) collect($this->unreadByCollaboration($user))->sum();
    }

    /**
     * @return array<int, int> collaboration id => unread count
     */
    public function unreadByCollaboration(User $user, ?array $ids = null): array
    {
        $profileCol = $user->account_type === 'brand' ? 'brand_profile_id' : 'influencer_profile_id';
        $profileId = $user->account_type === 'brand' ? optional($user->brandProfile)->id : optional($user->influencerProfile)->id;
        if (! $profileId) {
            return [];
        }

        $q = DB::table('collab_messages as m')
            ->join('collaborations as c', 'c.id', '=', 'm.collaboration_id')
            ->leftJoin('collab_reads as r', fn ($j) => $j->on('r.collaboration_id', '=', 'm.collaboration_id')->where('r.user_id', '=', $user->id))
            ->where("c.$profileCol", $profileId)
            ->where('m.sender_user_id', '!=', $user->id)
            ->whereNotIn('m.sender_user_id', Blocks::around($user->id))
            ->whereNull('m.deleted_at')->whereNull('m.removed_by_admin_at')
            ->whereRaw('m.id > COALESCE(r.last_read_message_id, 0)')
            ->groupBy('m.collaboration_id')
            ->selectRaw('m.collaboration_id as id, count(*) as n');
        if ($ids !== null) {
            $q->whereIn('m.collaboration_id', $ids);
        }

        return $q->pluck('n', 'id')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Messages newer than `$after` plus any changed since `$since` (edits and
     * unsends), and the marker for the next poll: the latest change among these,
     * never one that came in between and isn't here.
     *
     * @return array{messages: Collection<int, CollabMessage>, marker: string}
     */
    public function changes(Collaboration $c, int $after, ?string $since): array
    {
        $messages = $after > 0
            ? $this->newer($c, $after, $since)->orderBy('id')->limit(200)->get()
            : CollabMessage::query()->with(['sender.brandProfile', 'sender.influencerProfile', 'author.brandProfile'])->where('collaboration_id', $c->id)->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();
        $marker = $messages->max(fn (CollabMessage $m) => $m->updated_at?->format('Y-m-d H:i:s.u'));

        return ['messages' => $messages, 'marker' => max((string) $marker, (string) $since)];
    }

    /** Whether there is anything this side hasn't got yet: what a held poll looks for. */
    public function hasNews(Collaboration $c, int $after, ?string $since): bool
    {
        return $this->newer($c, $after, $since)->exists();
    }

    /**
     * What this side would see now, in a few letters: the messages, what the
     * other side has read, the booking and whether they may write. The same as
     * last time means there is nothing to send.
     */
    public function version(Collaboration $c, User $user): string
    {
        $messages = CollabMessage::query()->where('collaboration_id', $c->id)->toBase()->selectRaw('max(id) as id, max(updated_at) as at')->first();
        $other = $c->partyOf($user) === 'brand' ? $c->influencerUserId() : $c->brandUserId();

        return substr(sha1(implode('|', [
            $messages?->id, $messages?->at, $this->lastReadBy($c, $other),
            $c->status->value, (int) $c->events()->max('id'), $this->lockReason($c, $user),
        ])), 0, 16);
    }

    /** @return Builder<CollabMessage> */
    private function newer(Collaboration $c, int $after, ?string $since): Builder
    {
        return CollabMessage::query()->with(['sender.brandProfile', 'sender.influencerProfile', 'author.brandProfile'])->where('collaboration_id', $c->id)
            ->where(fn (Builder $w) => $w->where('id', '>', $after)->when($since, fn (Builder $w) => $w->orWhere('updated_at', '>', $since)));
    }

    /**
     * The messages before `$before`, for scrolling up.
     *
     * @return Collection<int, CollabMessage>
     */
    public function older(Collaboration $c, int $before): Collection
    {
        return CollabMessage::query()->with(['sender.brandProfile', 'sender.influencerProfile', 'author.brandProfile'])->where('collaboration_id', $c->id)->where('id', '<', $before)
            ->whereNull('deleted_at')->whereNull('removed_by_admin_at')
            ->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();
    }

    /** Whether there is anything to scroll up to. */
    public function hasBefore(Collaboration $c, ?int $id): bool
    {
        return $id !== null && CollabMessage::query()->where('collaboration_id', $c->id)->where('id', '<', $id)
            ->whereNull('deleted_at')->whereNull('removed_by_admin_at')->exists();
    }

    private function assertOwnAndFresh(CollabMessage $message, User $user): void
    {
        if (! $message->isBy($user)) {
            throw new MessagingException('forbidden', w('You can only change your own messages.'), 403);
        }
        if ($message->isGone()) {
            throw new MessagingException('gone', w('This message was already removed.'), 409);
        }
        if ($message->created_at->lt(now()->subMinutes(self::EDIT_WINDOW_MINUTES))) {
            throw new MessagingException('edit_window', w('Messages can only be changed for {edit_window_minutes} minutes.', ['edit_window_minutes' => self::EDIT_WINDOW_MINUTES]), 409);
        }
    }

    private function dropAttachment(CollabMessage $message): void
    {
        if ($message->attachment_path) {
            Storage::disk('local')->delete($message->attachment_path);
        }
        // A shared location has no file, but it goes too.
        if ($message->attachment_path || $message->attachment_lat !== null) {
            $message->forceFill(['attachment_path' => null, 'attachment_mime' => null, 'attachment_name' => null, 'attachment_lat' => null, 'attachment_lng' => null])->save();
        }
    }

    private function notifyOther(Collaboration $c, User $sender, CollabMessage $message): void
    {
        $c->loadMissing('influencer.user', 'brand.user');
        $recipient = $sender->id === $c->influencerUserId() ? $c->brand->user : $c->influencer->user;
        $name = $sender->account_type === 'brand' ? $c->brand->business_name : ($c->influencer->known_as ?: $c->influencer->user->name);
        AppNotification::send(
            $recipient,
            'message',
            $name,
            self::preview($message),
            "/inbox/{$c->code}",
            $sender->profileImageUrl(),
            $sender,
            $c,
        );
    }
}
