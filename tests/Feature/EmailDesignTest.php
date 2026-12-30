<?php

namespace Tests\Feature;

use App\Domain\Billing\Invoice;
use App\Domain\Membership\MembershipRequest;
use App\Domain\SupportDesk\SupportMessage;
use App\Domain\SupportDesk\SupportTicket;
use App\Domain\Team\TeamInvite;
use App\Domain\Trust\Report;
use App\Mail\AdminEmailChangedMail;
use App\Mail\AdminNoticeMail;
use App\Mail\ConfirmCodeMail;
use App\Mail\ConfirmEmailMail;
use App\Mail\JoinCodeMail;
use App\Mail\AskAgainMail;
use App\Mail\LoginCodeMail;
use App\Mail\MembershipDecision;
use App\Mail\MembershipWelcome;
use App\Mail\NoticeMail;
use App\Mail\PasswordResetMail;
use App\Mail\PausedCardWarningMail;
use App\Mail\PlanMail;
use App\Mail\ReportMail;
use App\Mail\SupportReplyMail;
use App\Mail\SupportTicketMail;
use App\Mail\SupportTicketReplyMail;
use App\Mail\TeamInviteMail;
use App\Mail\UnreadMessagesMail;
use App\Mail\WeeklyInvitationsMail;
use App\Models\AppNotification;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\File;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Every email the system sends shares one design (emails/layout) and has a text version. */
class EmailDesignTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    /** @return array<string, Mailable> one of each, by class name */
    private function mails(): array
    {
        $user = $this->makeInfluencer()->user;
        $request = (new MembershipRequest)->forceFill(['name' => 'Elena', 'email' => 'elena@studio.test', 'status' => 'waitlisted', 'decision_reason' => 'Riga is full & busy.']);
        $contact = (new ContactMessage)->forceFill(['name' => 'Ana', 'email' => 'ana@example.test', 'message' => 'Where is my card?', 'reply' => "It's on its way.", 'created_at' => now()]);
        $ticket = (new SupportTicket)->forceFill(['code' => 'TABCD', 'subject' => 'My card'])->setRelation('user', $user);
        $message = (new SupportMessage)->forceFill(['body' => 'Try updating the app.']);
        $notice = (new AppNotification)->forceFill(['type' => 'v2_requested', 'title' => "Anna's Table invited you", 'body' => 'Lunch & wine', 'url' => '/bookings/CABCD']);

        $mails = [
            new LoginCodeMail($user, '482913', url('/login/link/abc')),
            new ConfirmCodeMail($user, '482913', 'leave'),
            new ConfirmCodeMail($user, '482913', 'password'),
            new JoinCodeMail('brand@example.test', '482913'),
            new PasswordResetMail($user, '482913', url('/password/reset/abc?email=a')),
            new ConfirmEmailMail('new@example.test', '4829', change: true),
            new AdminEmailChangedMail('new@example.test'),
            new MembershipWelcome($user),
            new MembershipDecision($request),
            new AskAgainMail($request),
            new PausedCardWarningMail($user, now()->addWeek()),
            new SupportReplyMail($contact),
            new SupportTicketMail($ticket, $message, true),
            new SupportTicketReplyMail($ticket, $message),
            new NoticeMail($user, $notice, 'requests', ['Invitation' => 'Lunch & wine', 'When' => '25.12.2026, 19:00', 'Where' => '1 Test Street, Riga']),
            new TeamInviteMail((new TeamInvite)->forceFill(['email' => 'ana@example.test'])->setRelation('brand', $this->makeBrand()->forceFill(['business_name' => "Anna's Table"]))->setRelation('inviter', $user), 'abc'),
            new UnreadMessagesMail($user, [
                ['name' => "Anna's Table", 'code' => 'CABCD', 'title' => 'Lunch & wine', 'count' => 2, 'preview' => "See you at 7? It's on us."],
                ['name' => 'Harbour Kitchen', 'code' => 'CABCE', 'title' => 'Sunday brunch', 'count' => 1, 'preview' => 'Photo'],
            ]),
            new WeeklyInvitationsMail($user, [
                ['title' => 'Lunch & wine', 'brand' => "Anna's Table", 'place' => 'Riga', 'dates' => '3 dates from 25.12.2026', 'image' => null, 'url' => url('/discover/EABCD')],
            ], 4),
            ReportMail::reason((new Report)->forceFill(['subject' => 'invitation', 'about' => 'Lunch & wine', 'reason' => 'false', 'status' => 'removed', 'decision_note' => "The dinner it promises isn't on your menu."])->setRelation('reported', $user)),
            PlanMail::invoice($this->makeBrand()->forceFill(['business_name' => "Anna's Table"]), (new Invoice)->forceFill(['number' => 'CE-0001', 'total_cents' => 9900, 'issued_at' => now(), 'page_url' => 'https://invoice.stripe.test/i/1'])),
            new AdminNoticeMail('applications', 'Elena asks to join', ['A new request to join waits for your answer.'], ['Name' => 'Elena', 'City' => ''], url('/admin/membership/1')),
        ];

        return array_combine(array_map(fn ($m) => class_basename($m), $mails), $mails);
    }

    public function test_every_email_uses_the_shared_design(): void
    {
        $mails = $this->mails();
        $classes = array_map(fn ($f) => $f->getFilenameWithoutExtension(), File::files(app_path('Mail')));
        $this->assertEqualsCanonicalizing($classes, array_keys($mails), 'A new email belongs in this list.');

        foreach ($mails as $name => $mail) {
            $content = $mail->content();
            $this->assertNotNull($content->text, "$name has a text version");
            $html = $mail->render();
            $this->assertStringContainsString('mark-email.png', $html, "$name uses emails/layout");
            $this->assertStringNotContainsString('&amp;amp;', $html, "$name escapes once");
            $this->assertStringNotContainsString('&amp;#', $html, "$name escapes once");
            // Reading an email tells nobody but us about it: pictures and the typeface come from here.
            preg_match_all('~(?:src="|url\(\'|<link[^>]*href=")(https?://[^"\']+)~', $html, $loaded);
            $this->assertNotEmpty($loaded[1]);
            foreach ($loaded[1] as $address) {
                $this->assertStringStartsWith(url('/'), $address, "$name loads nothing from elsewhere");
            }
            $text = view($content->text, $mail->buildViewData() + $content->with)->render();
            $this->assertStringNotContainsString('&#039;', $text, "$name text is plain");
            if ($dir = env('EMAIL_PREVIEW_DIR')) {
                File::put("$dir/$name.html", $html);
                File::put("$dir/$name.txt", $text);
            }
        }
    }

    public function test_mail_apps_may_load_the_typeface(): void
    {
        $this->get('/mail-font.woff2')->assertOk()
            ->assertHeader('Content-Type', 'font/woff2')
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertCookieMissing(config('session.cookie'));
    }

    public function test_no_email_is_sent_outside_a_mailable(): void
    {
        foreach (File::allFiles(app_path()) as $file) {
            $this->assertStringNotContainsString('Mail::raw(', $file->getContents(), $file->getRelativePathname());
        }
    }
}
