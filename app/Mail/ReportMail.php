<?php

namespace App\Mail;

use App\Domain\Trust\Report;
use App\Mail\Concerns\InTheirLanguage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A report's three emails: it arrived, how it ended, and to the reported member the reason for what we did. */
class ReportMail extends Mailable
{
    use InTheirLanguage;

    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $facts
     */
    private function __construct(public string $heading, public array $lines, public array $facts, public string $why) {}

    public static function received(Report $report): self
    {
        return new self(w('We got your report'), [
            w('Thank you for telling us about {thing}. A person on our team looks at every report. We’ll email you what we decide.', ['thing' => $report->thing('the')]),
        ], ['Reason' => w(Report::REASONS[$report->reason] ?? $report->reason), 'What you wrote' => (string) $report->details], w('You get this because you sent us a report.'));
    }

    public static function decided(Report $report): self
    {
        return new self(w('Your report has been looked at'), [
            $report->status === 'dismissed'
                ? w('We looked at {thing} and found nothing that breaks our terms, so nothing changes.', ['thing' => $report->thing('the')])
                : w('We looked at {thing} and took action. To protect everybody’s privacy we don’t say which.', ['thing' => $report->thing('the')]),
            w('If you see it differently, write to {app}.'),
        ], [], w('You get this because you sent us a report.'));
    }

    /** What we did, why, and how to object to it. */
    public static function reason(Report $report): self
    {
        $brand = $report->reported?->account_type === 'brand';
        $heading = match ($report->status) {
            'suspended' => $brand ? w('Your membership has been deactivated') : w('Your card has been deactivated'),
            'removed' => match ($report->subject) {
                'invitation' => w('We removed your invitation'),
                'conversation' => w('We removed your messages'),
                default => w('We removed your photo'),
            },
            default => w('A message from our team'),
        };
        $after = match ($report->status) {
            'suspended' => w('You can still log in to write to us.'),
            'removed' => $report->subject === 'profile' ? w('Please add another photo. You’re asked for it when you open the app.') : ($brand ? w('If it happens again, we may deactivate your membership.') : w('If it happens again, we may deactivate your card.')),
            default => $brand ? w('Please change this. If it happens again, we may remove it or deactivate your membership.') : w('Please change this. If it happens again, we may remove it or deactivate your card.'),
        };

        return new self($heading, [
            w('Someone reported {thing}. A person on our team looked at it.', ['thing' => $report->thing('your')]),
            trim((string) $report->decision_note),
            $after,
            w('If you think we got this wrong, write to {app} and we’ll look at it again.'),
        ], ['Reported as' => w(Report::REASONS[$report->reason] ?? $report->reason)], w('You get this because it is about your account.'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->inTheirs($this->heading));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => $this->inTheirs($this->heading),
            'lines' => array_map($this->inTheirs(...), array_values(array_filter($this->lines))),
            'facts' => array_filter(array_map($this->inTheirs(...), $this->facts), fn (string $value) => $value !== ''),
            'sent' => $this->inTheirs($this->why),
        ]);
    }
}
