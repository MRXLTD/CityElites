<?php

namespace App\Domain\Trust;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\Removal;
use App\Domain\Identity\About;
use App\Domain\Membership\Setup;
use App\Domain\Messaging\CollabMessage;
use App\Domain\Messaging\ThreadService;
use App\Domain\Notices\AdminAlerts;
use App\Domain\Notices\Outbox;
use App\Mail\ReportMail;
use App\Models\AppNotification;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Reports (user decision 2026-12-25). Anyone may report a public profile,
 * members also invitations and conversations. An admin decides: nothing
 * wrong, a warning, take the content away, or suspend. Whoever reported it
 * hears that it arrived and how it ended; the reported member gets the reason
 * for every step taken, by email, and can answer it.
 */
class Reports
{
    public function __construct(private readonly ThreadService $threads, private readonly Removal $removal, private readonly CollaborationMachine $machine) {}

    /** @param array{name?: string|null, email?: string|null} $guest who reports it, when nobody is signed in */
    public function file(?User $reporter, array $guest, string $subject, User $reported, string $about, string $reason, ?string $details, ?Offer $offer = null, ?Collaboration $c = null): Report
    {
        $report = Report::query()->create([
            'reporter_user_id' => $reporter?->id,
            'reporter_name' => $reporter ? null : ($guest['name'] ?? null),
            'reporter_email' => $reporter ? null : ($guest['email'] ?? null),
            'subject' => $subject,
            'reported_user_id' => $reported->id,
            'offer_id' => $offer?->id,
            'collaboration_id' => $c?->id,
            'about' => $about,
            'reason' => $reason,
            'details' => $details,
        ]);
        Outbox::to((string) $report->reporterEmail(), ReportMail::received($report));
        AdminAlerts::report($report);

        return $report;
    }

    public function dismiss(Report $report, User $admin, ?string $note): void
    {
        $this->decide($report, $admin, 'dismissed', $note, fn () => null);
    }

    public function warn(Report $report, User $admin, string $note): void
    {
        $this->decide($report, $admin, 'warned', $note, function () use ($report) {
            if ($report->reported) {
                AppNotification::send($report->reported, 'warning', w('A message from our team'), w('About {thing}. We sent you the details by email.', ['thing' => $report->thing('your')]));
            }
        });
    }

    /**
     * Their photos and texts, the invitation, or what the member wrote in the conversation.
     *
     * @param  list<string>  $what  of a profile: 'photos', 'texts'
     */
    public function remove(Report $report, User $admin, string $note, array $what = ['photos']): void
    {
        $this->decide($report, $admin, 'removed', $note, function () use ($report, $admin, $what) {
            match ($report->subject) {
                'invitation' => $report->offer ? $this->removal->offer($report->offer, $admin, w('Our team removed the invitation')) : null,
                'conversation' => CollabMessage::query()->where('collaboration_id', $report->collaboration_id)->where('sender_user_id', $report->reported_user_id)
                    ->whereNull('deleted_at')->whereNull('removed_by_admin_at')->get()->each(fn (CollabMessage $m) => $this->threads->adminRemove($m)),
                default => $this->clearProfile($report->reported, $what),
            };
        });
    }

    /** Suspended as from Admin → Members; `$cancelBookings` calls off what is still open. */
    public function suspend(Report $report, User $admin, string $note, bool $cancelBookings): void
    {
        $this->decide($report, $admin, 'suspended', $note, function () use ($report, $admin, $cancelBookings) {
            $member = $report->reported;
            if (! $member || $member->account_type === 'admin') {
                return;
            }
            $member->forceFill(['suspended_at' => $member->suspended_at ?? now()])->save();
            if ($cancelBookings) {
                foreach (Removal::live($member) as $c) {
                    $this->machine->adminCancel($c, $admin, w('The membership was deactivated'));
                }
            }
        });
    }

    public static function openCount(): int
    {
        return Report::query()->where('status', 'open')->count();
    }

    /** @param list<string> $what */
    private function clearProfile(?User $member, array $what): void
    {
        if ($member && in_array('texts', $what, true)) {
            About::clear($member);
        }
        if (! in_array('photos', $what, true)) {
            return;
        }
        $profile = $member?->influencerProfile ?? $member?->brandProfile;
        if ($profile?->profile_image) {
            // All of them go with the main one.
            $profile->forceFill(['profile_image' => null])->save();
            // They add another one before anything else.
            Setup::reopen($member, 'photo');
        }
    }

    private function decide(Report $report, User $admin, string $status, ?string $note, \Closure $act): void
    {
        DB::transaction(function () use ($report, $admin, $status, $note, $act) {
            $fresh = Report::query()->lockForUpdate()->findOrFail($report->id);
            if (! $fresh->isOpen()) {
                throw ReportException::decided();
            }
            $act();
            $report->forceFill(['status' => $status, 'decision_note' => $note, 'decided_by' => $admin->id, 'decided_at' => now()])->save();
        });

        Outbox::to((string) $report->reporterEmail(), ReportMail::decided($report));
        if ($status !== 'dismissed') {
            Outbox::to((string) $report->reported?->mailbox()?->email, ReportMail::reason($report));
        }
    }
}
