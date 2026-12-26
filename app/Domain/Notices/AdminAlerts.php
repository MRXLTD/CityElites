<?php

namespace App\Domain\Notices;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Reputation;
use App\Domain\Membership\MembershipRequest;
use App\Domain\Ops\ErrorReport;
use App\Domain\SupportDesk\SupportMessage;
use App\Domain\SupportDesk\SupportTicket;
use App\Domain\Trust\Report;
use App\Mail\AdminNoticeMail;
use App\Mail\SupportTicketMail;
use App\Models\ContactMessage;
use App\Models\User;
use App\Support\AdminRoles;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Str;

/**
 * Emails to the admins about what waits for them (user decision 2026-12-25):
 * each at their own login address, about what their role may open, with a
 * switch for every kind (Admin → Your account).
 */
final class AdminAlerts
{
    private const PAGES = [
        'applications' => 'admin.membership.index',
        'contact' => 'admin.contact.reply',
        'support' => 'admin.support.reply',
        'reports' => 'admin.reports.index',
        'bookings' => 'admin.collaborations.index',
        'errors' => 'admin.errors.index',
    ];

    /** @return array<string, string> kind => its name, those this admin's role may open */
    public static function kindsFor(User $admin): array
    {
        return array_filter(NoticeKind::ADMIN_LABELS, fn (string $kind) => AdminRoles::allows($admin, self::PAGES[$kind]), ARRAY_FILTER_USE_KEY);
    }

    public static function application(MembershipRequest $request): void
    {
        self::send('applications', new AdminNoticeMail('applications', $request->displayName().' asks to join', [
            $request->isCreator() ? 'A new request to join waits for your answer.' : 'A new brand has set itself up. It can’t publish or invite before you approve it.',
        ], [
            'Name' => (string) $request->name,
            'City' => (string) ($request->details['city'] ?? ''),
            'Address' => (string) ($request->details['address'] ?? ''),
            'Accounts' => implode(', ', array_map(fn (array $s) => ucfirst((string) $s['platform']).' @'.$s['username'], $request->details['socials'] ?? [])),
            'Email' => (string) $request->email,
        ], route('admin.membership.show', $request), 'See the request'));
    }

    public static function contact(ContactMessage $message): void
    {
        self::send('contact', new AdminNoticeMail('contact', $message->name.' wrote through the contact form', [
            Str::limit((string) $message->message, 600),
        ], [
            'From' => $message->email,
            'About' => (string) $message->topic,
            'Company' => (string) $message->company,
        ], route('admin.contact.show', $message), 'Answer in the admin'));
    }

    public static function support(SupportTicket $ticket, SupportMessage $message, bool $first): void
    {
        self::send('support', new SupportTicketMail($ticket, $message, $first));
    }

    public static function report(Report $report): void
    {
        self::send('reports', new AdminNoticeMail('reports', Report::SUBJECTS[$report->subject].' reported: '.$report->about, [
            $report->details ? Str::limit((string) $report->details, 600) : 'They wrote nothing more about it.',
        ], [
            'Reason' => Report::REASONS[$report->reason] ?? $report->reason,
            'About' => (string) $report->reported?->displayName(),
            'From' => $report->reporterName(),
        ], route('admin.reports.show', $report), 'Look at it'));
    }

    /** A creator says they were there: only the team can settle it. */
    public static function disputed(Collaboration $c): void
    {
        self::send('bookings', new AdminNoticeMail('bookings', 'A no-show needs your decision', [
            'The brand says the creator didn’t come. The creator says they were there: “'.Str::limit((string) $c->objection_note, 300).'”',
        ], BookingFacts::of($c, 'brand') + ['Brand' => (string) $c->brand?->business_name], route('admin.collaborations.show', $c), 'Decide'));
    }

    /** Every third time a brand calls a booking off within the last 24 hours (user decision 2026-12-25). */
    public static function lateBrand(Collaboration $c): void
    {
        $times = Reputation::lateCancels('brand', (int) $c->brand_profile_id);
        if ($times === 0 || $times % (int) config('collaboration.late_cancels_per_no_show') !== 0) {
            return;
        }
        self::send('bookings', new AdminNoticeMail('bookings', $c->brand?->business_name.' keeps cancelling late', [
            "They cancelled {$times} bookings less than ".config('collaboration.late_cancel_hours').' hours before the visit within 12 months. This is the latest.',
        ], BookingFacts::of($c, 'brand'), route('admin.collaborations.show', $c), 'See the booking'));
    }

    public static function error(ErrorReport $error, bool $again): void
    {
        self::send('errors', new AdminNoticeMail('errors', $again ? 'An error is back' : 'A new kind of error', [
            $error->title,
        ], [
            'Where' => ErrorReport::SOURCES[$error->source],
            'Place' => (string) $error->place,
            'Version' => (string) $error->version,
        ], route('admin.errors.show', $error), 'See the error'));
    }

    private static function send(string $kind, Mailable $mail): void
    {
        User::query()->where('account_type', 'admin')->whereNull('suspended_at')->orderBy('id')->get()
            ->filter(fn (User $admin) => isset(self::kindsFor($admin)[$kind]) && NoticeKind::wants($admin, $kind, 'email'))
            ->each(fn (User $admin) => Outbox::send($admin, clone $mail));
    }
}
