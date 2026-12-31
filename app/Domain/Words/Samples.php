<?php

namespace App\Domain\Words;

use App\Domain\Billing\Invoice;
use App\Domain\Membership\MembershipRequest;
use App\Domain\SupportDesk\SupportMessage;
use App\Domain\SupportDesk\SupportTicket;
use App\Domain\Team\TeamInvite;
use App\Domain\Trust\Report;
use App\Mail;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\ContactMessage;
use App\Models\InfluencerProfile;
use App\Models\User;
use Illuminate\Mail\Mailable;

/** One of each email with made-up people, to look at in the admin and for the tests. Nothing here is saved. */
final class Samples
{
    /** What an email is called in the admin, and when it is sent. A new one belongs in this list. */
    public const NAMES = [
        'LoginCodeMail' => ['Login code', 'When somebody asks for a code to log in.'],
        'JoinCodeMail' => ['Code to join', 'Confirms the address of somebody who asks to join.'],
        'PasswordResetMail' => ['Password reset', 'When somebody has forgotten their password.'],
        'ConfirmCodeMail' => ['Code to confirm', 'Before a password is changed, a card cancelled or a brand handed on.'],
        'ConfirmEmailMail' => ['Confirm an email address', 'When a member changes their address.'],
        'MembershipWelcome' => ['Welcome', 'When a membership is approved, with the card.'],
        'MembershipDecision' => ['Declined or on the waitlist', 'Our answer when we can’t take somebody.'],
        'AskAgainMail' => ['You may apply again', 'Once, on the day the declined page named.'],
        'PausedCardWarningMail' => ['Paused for a year', 'A week before a paused membership is cancelled.'],
        'NoticeMail' => ['Every update about a booking', 'The frame around a notice; the notices themselves are under Notices and answers.'],
        'UnreadMessagesMail' => ['Unread messages', 'Once, when a message has waited for an hour.'],
        'WeeklyInvitationsMail' => ['New invitations of the week', 'To creators, once a week.'],
        'TeamInviteMail' => ['Invitation to a team', 'When a brand invites somebody to its team.'],
        'PlanMail' => ['Plans and invoices', 'Invoices, payments that failed, free time that ends.'],
        'ReportMail' => ['Reports', 'What we decided about a report, to both sides.'],
        'SupportTicketReplyMail' => ['Answer from Member Support', 'When the team answers a member.'],
        'SupportReplyMail' => ['Answer to the contact form', 'When the team answers a message from the website.'],
    ];

    /** @return array<string, Mailable> */
    public static function all(): array
    {
        $user = (new User)->forceFill(['name' => 'Elena Ozola', 'email' => 'elena@studio.example', 'account_type' => 'influencer', 'code' => 'MABCD', 'card_number' => '88112345']);
        $user->setRelation('influencerProfile', (new InfluencerProfile)->forceFill(['known_as' => 'Elena']))->setRelation('brandProfile', null);
        $brand = (new BrandProfile)->forceFill(['business_name' => "Anna's Table"]);
        $request = (new MembershipRequest)->forceFill(['type' => 'influencer', 'name' => 'Elena', 'email' => 'elena@studio.example', 'status' => 'declined', 'decision_reason' => 'Riga is full & busy at the moment.', 'ask_again_at' => now()->addMonths(3)]);
        $contact = (new ContactMessage)->forceFill(['name' => 'Ana', 'email' => 'ana@studio.example', 'message' => 'Where is my card?', 'reply' => "It's on its way.", 'created_at' => now()]);
        $ticket = (new SupportTicket)->forceFill(['code' => 'TABCD', 'subject' => 'My card'])->setRelation('user', $user);
        $message = (new SupportMessage)->forceFill(['body' => 'Try updating the app.']);
        $notice = (new AppNotification)->forceFill(['type' => 'v2_requested', 'title' => w('{brand} invited you', ['brand' => "Anna's Table"]), 'body' => 'Lunch & wine', 'url' => '/bookings/CABCD']);
        $day = now()->addWeeks(2);

        $mails = [
            new Mail\LoginCodeMail($user, '482913', url('/login')),
            new Mail\JoinCodeMail('elena@studio.example', '482913'),
            new Mail\PasswordResetMail($user, '482913', url('/login')),
            new Mail\ConfirmCodeMail($user, '482913', 'password'),
            new Mail\ConfirmEmailMail('elena@studio.example', '482913', change: true),
            new Mail\MembershipWelcome($user),
            new Mail\MembershipDecision($request),
            new Mail\AskAgainMail($request),
            new Mail\PausedCardWarningMail($user, now()->addWeek()),
            new Mail\NoticeMail($user, $notice, 'requests', ['Invitation' => 'Lunch & wine', 'Brand' => "Anna's Table", 'When' => $day->format('d.m.Y').', 19:00', 'Where' => 'Tirgoņu iela 5, Riga']),
            new Mail\UnreadMessagesMail($user, [
                ['name' => "Anna's Table", 'code' => 'CABCD', 'title' => 'Lunch & wine', 'count' => 2, 'preview' => "See you at 7? It's on us."],
                ['name' => 'Harbour Kitchen', 'code' => 'CABCE', 'title' => 'Sunday brunch', 'count' => 1, 'preview' => w('Photo')],
            ]),
            new Mail\WeeklyInvitationsMail($user, [
                ['title' => 'Lunch & wine', 'brand' => "Anna's Table", 'place' => 'Riga', 'dates' => w('{count} dates from {day}', ['count' => 3, 'day' => $day->format('d.m.Y')]), 'image' => null, 'url' => url('/discover')],
            ], 4),
            new Mail\TeamInviteMail((new TeamInvite)->forceFill(['email' => 'ana@studio.example'])->setRelation('brand', $brand)->setRelation('inviter', $user), 'sample'),
            Mail\PlanMail::invoice($brand, (new Invoice)->forceFill(['number' => 'CE-0001', 'total_cents' => 9900, 'issued_at' => now(), 'page_url' => url('/settings/plan')])),
            Mail\ReportMail::reason((new Report)->forceFill(['subject' => 'invitation', 'about' => 'Lunch & wine', 'reason' => 'false', 'status' => 'removed', 'decision_note' => "The dinner it promises isn't on your menu."])->setRelation('reported', $user)),
            new Mail\SupportTicketReplyMail($ticket, $message),
            new Mail\SupportReplyMail($contact),
        ];

        return array_combine(array_map(fn (Mailable $m) => class_basename($m), $mails), $mails);
    }

    /** @return array{subject: string, html: string} as somebody reading this language gets it */
    public static function look(string $name, string $language): array
    {
        $now = app()->getLocale();
        app()->setLocale($language);
        try {
            $mail = self::all()[$name];

            return ['subject' => (string) $mail->envelope()->subject, 'html' => $mail->render()];
        } finally {
            app()->setLocale($now);
        }
    }
}
