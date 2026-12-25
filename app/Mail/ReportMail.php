<?php

namespace App\Mail;

use App\Domain\Trust\Report;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A report's three emails: it arrived, how it ended, and to the reported member the reason for what we did. */
class ReportMail extends Mailable
{
    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $facts
     */
    private function __construct(public string $heading, public array $lines, public array $facts, public string $why) {}

    public static function received(Report $report): self
    {
        return new self('We got your report', [
            'Thank you for telling us about '.$report->thing('the').'. A person on our team looks at every report. We’ll email you what we decide.',
        ], ['Reason' => Report::REASONS[$report->reason] ?? $report->reason, 'What you wrote' => (string) $report->details], 'You get this because you sent us a report.');
    }

    public static function decided(Report $report): self
    {
        return new self('Your report has been looked at', [
            $report->status === 'dismissed'
                ? 'We looked at '.$report->thing('the').' and found nothing that breaks our terms, so nothing changes.'
                : 'We looked at '.$report->thing('the').' and took action. To protect everybody’s privacy we don’t say which.',
            'If you see it differently, write to '.config('app.support_email').'.',
        ], [], 'You get this because you sent us a report.');
    }

    /** What we did, why, and how to object to it. */
    public static function reason(Report $report): self
    {
        $brand = $report->reported?->account_type === 'brand';
        $heading = match ($report->status) {
            'suspended' => $brand ? 'Your membership has been deactivated' : 'Your card has been deactivated',
            'removed' => match ($report->subject) {
                'invitation' => 'We removed your invitation',
                'conversation' => 'We removed your messages',
                default => 'We removed your photo',
            },
            default => 'A message from our team',
        };
        $after = match ($report->status) {
            'suspended' => 'You can still log in to write to us.',
            'removed' => $report->subject === 'profile' ? 'Please add another photo. You’re asked for it when you open the app.' : 'If it happens again, we may deactivate your '.($brand ? 'membership' : 'card').'.',
            default => 'Please change this. If it happens again, we may remove it or deactivate your '.($brand ? 'membership' : 'card').'.',
        };

        return new self($heading, [
            'Someone reported '.$report->thing('your').'. A person on our team looked at it.',
            trim((string) $report->decision_note),
            $after,
            'If you think we got this wrong, write to '.config('app.support_email').' and we’ll look at it again.',
        ], ['Reported as' => Report::REASONS[$report->reason] ?? $report->reason], 'You get this because it is about your account.');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => $this->heading,
            'lines' => array_values(array_filter($this->lines)),
            'facts' => array_filter($this->facts, fn (string $value) => $value !== ''),
            'sent' => $this->why,
        ]);
    }
}
