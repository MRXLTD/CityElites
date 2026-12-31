<?php

namespace App\Domain\SupportDesk;

use App\Domain\Words\Words;
use App\Domain\Notices\AdminAlerts;
use App\Domain\Team\Acting;
use App\Mail\SupportTicketReplyMail;
use App\Models\AppNotification;
use App\Models\User;
use App\Support\AppVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Support as conversations (user decision 2026-12-18). A member opens a
 * ticket with their first message; both sides write in it until either
 * closes it. A closed ticket can be read but never written to or reopened.
 * The team hears of member messages by email (AdminAlerts); the
 * member hears of the team's by notification (push) and email.
 */
class SupportDesk
{
    /** Who a member talks to, creators and brands alike (user decision 2026-12-26). */
    public const NAME = 'Member Support';

    /** What a request can be about (user decision 2026-12-30): key => its name, and who is offered it. */
    public const TOPICS = [
        'booking' => ['Booking', ['influencer', 'brand']],
        'invitation' => ['Invitation', ['influencer', 'brand']],
        'card' => ['Card and status', ['influencer']],
        'team' => ['Team and locations', ['brand']],
        'plan' => ['Plan and payment', ['brand']],
        'profile' => ['Profile', ['influencer', 'brand']],
        'login' => ['Login and security', ['influencer', 'brand']],
        'app' => ['Something isn’t working', ['influencer', 'brand']],
        'other' => ['Something else', ['influencer', 'brand']],
    ];

    public const BODY_MAX = 4000;

    public const FIRST_MIN = 10;

    /** @return list<array{key: string, label: string}> those a member can choose from */
    public static function topicsFor(User $member): array
    {
        $side = $member->isBrandSide() ? 'brand' : 'influencer';
        $topics = [];
        foreach (self::TOPICS as $key => [$label, $sides]) {
            if (in_array($side, $sides, true)) {
                $topics[] = ['key' => $key, 'label' => w($label)];
            }
        }

        return $topics;
    }

    public static function topicLabel(?string $topic): ?string
    {
        return isset(self::TOPICS[$topic ?? '']) ? w(self::TOPICS[$topic][0]) : null;
    }

    public function open(User $member, string $body, ?UploadedFile $photo = null, ?UploadedFile $file = null, ?string $topic = null): SupportTicket
    {
        $body = trim($body);
        if (mb_strlen($body) < self::FIRST_MIN) {
            throw new SupportDeskException('too_short', w('Tell us a little more (at least {first_min} characters).', ['first_min' => self::FIRST_MIN]));
        }

        [$ticket, $message] = DB::transaction(function () use ($member, $body, $photo, $file, $topic) {
            $ticket = SupportTicket::query()->create([
                'user_id' => $member->id,
                'brand_profile_id' => Acting::brand()?->id,
                'subject' => self::subjectFrom($body),
                'topic' => isset(self::TOPICS[$topic ?? '']) ? $topic : null,
                'last_message_at' => now(),
            ]);
            $message = $this->store($ticket, $member, false, $body, $photo, $file);

            return [$ticket, $message];
        });

        $this->tellStaff($ticket, $message, true);

        return $ticket;
    }

    /** A message from the member ($staff false) or the team ($staff true). */
    public function write(SupportTicket $ticket, User $author, bool $staff, ?string $body, ?UploadedFile $photo = null, ?UploadedFile $file = null): SupportMessage
    {
        if ($ticket->isClosed()) {
            throw new SupportDeskException('ticket_closed', w('This request is closed.'), 409);
        }
        $body = $body !== null ? trim($body) : null;
        if (($body === null || $body === '') && ! $photo && ! $file) {
            throw new SupportDeskException('empty', w('Write something or attach a photo.'));
        }

        $message = $this->store($ticket, $author, $staff, $body === '' ? null : $body, $photo, $file);
        $ticket->forceFill(['last_message_at' => $message->created_at] + ($staff ? ['staff_read_up_to' => $message->id] : ['member_read_up_to' => $message->id]))->save();

        $staff ? $this->tellMember($ticket, $message) : $this->tellStaff($ticket, $message, false);

        return $message;
    }

    /** Either side closes; nobody reopens. */
    public function close(SupportTicket $ticket, User $by, bool $staff): SupportTicket
    {
        if ($ticket->isClosed()) {
            return $ticket;
        }
        $ticket->forceFill(['closed_at' => now(), 'closed_by' => $by->id, 'closed_by_staff' => $staff])->save();

        if ($staff && $ticket->user) {
            AppNotification::toPerson(
                $ticket->user,
                'support_closed',
                w('{name} closed your request', ['name' => w(self::NAME)]),
                $ticket->subject,
                self::path($ticket),
                $ticket->brand,
            );
        }

        return $ticket;
    }

    /** Where a request is read: Me, then Support (user decision 2026-12-30). */
    public static function path(SupportTicket $ticket): string
    {
        return '/me/support/'.$ticket->code;
    }

    /** iPhone builds from 0.18.0 until 0.19.0 have the conversations in the Inbox, beside all the others. */
    public static function inInbox(): bool
    {
        return request()->hasHeader(AppVersion::HEADER)
            && AppVersion::atLeast(request(), AppVersion::SUPPORT_IN_INBOX) && AppVersion::isBefore(request(), AppVersion::HAS_BELL);
    }

    /** What the team wrote and this person has not read. */
    public static function unread(User $person): int
    {
        return SupportMessage::query()->where('staff', true)
            ->join('support_tickets as t', 't.id', '=', 'support_messages.ticket_id')
            ->where('t.user_id', $person->id)->whereColumn('support_messages.id', '>', 't.member_read_up_to')->count();
    }

    public function markReadByMember(SupportTicket $ticket): void
    {
        $last = (int) $ticket->messages()->max('id');
        if ($last > $ticket->member_read_up_to) {
            $ticket->forceFill(['member_read_up_to' => $last])->save();
        }
    }

    public function markReadByStaff(SupportTicket $ticket): void
    {
        $last = (int) $ticket->messages()->max('id');
        if ($last > $ticket->staff_read_up_to) {
            $ticket->forceFill(['staff_read_up_to' => $last])->save();
        }
    }

    /** Deletes a member's tickets' files (the rows go with the account). */
    public static function forget(User $member): void
    {
        SupportTicket::query()->where('user_id', $member->id)->pluck('id')
            ->each(fn ($id) => Storage::disk('local')->deleteDirectory("support/{$id}"));
    }

    public static function subjectFrom(string $body): string
    {
        $line = trim((string) Str::of($body)->explode("\n")->first(fn ($l) => trim($l) !== ''));

        return Str::limit($line, 100, '…');
    }

    private function store(SupportTicket $ticket, User $author, bool $staff, ?string $body, ?UploadedFile $photo, ?UploadedFile $file): SupportMessage
    {
        $upload = $photo ?? $file;

        return SupportMessage::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $author->id,
            'staff' => $staff,
            'body' => $body,
            // The stored extension comes from the content, never the client's name.
            'attachment_path' => $upload?->store("support/{$ticket->id}", 'local'),
            'attachment_mime' => $upload?->getMimeType(),
            'attachment_name' => $file ? mb_substr(basename($file->getClientOriginalName()), 0, 255) : null,
        ]);
    }

    private function tellStaff(SupportTicket $ticket, SupportMessage $message, bool $first): void
    {
        AdminAlerts::support($ticket, $message, $first);
    }

    private function tellMember(SupportTicket $ticket, SupportMessage $message): void
    {
        $member = $ticket->user;
        if (! $member) {
            return;
        }
        AppNotification::toPerson(
            $member,
            'support_reply',
            w('{name} replied', ['name' => w(self::NAME)]),
            Str::limit((string) ($message->body ?? w('Sent an attachment')), 140),
            self::path($ticket),
            $ticket->brand,
        );
        if (! $member->paused_at) {
            Mail::to((string) $member->email, (string) $member->displayName())->locale(Words::ofEmail((string) $member->email))->send(new SupportTicketReplyMail($ticket, $message));
        }
    }
}
