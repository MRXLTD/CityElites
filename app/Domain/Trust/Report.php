<?php

namespace App\Domain\Trust;

use App\Domain\Collaboration\Collaboration;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone tells us that a profile, an invitation or a conversation is not all right. */
class Report extends Model
{
    public const SUBJECTS = ['profile' => 'Profile', 'invitation' => 'Invitation', 'conversation' => 'Conversation'];

    public const REASONS = [
        'fake' => 'Pretends to be someone else',
        'scam' => 'A scam or spam',
        'abuse' => 'Harassment or hate',
        'explicit' => 'Nudity or violence',
        'false' => 'False or misleading',
        'illegal' => 'Something illegal',
        'other' => 'Something else',
    ];

    public const STATUSES = ['open' => 'Open', 'dismissed' => 'Dismissed', 'warned' => 'Warned', 'removed' => 'Content removed', 'suspended' => 'Member suspended'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reported(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<Collaboration, $this> */
    public function collaboration(): BelongsTo
    {
        return $this->belongsTo(Collaboration::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function reporterName(): string
    {
        return (string) ($this->reporter?->displayName() ?? $this->reporter_name ?? w('A former member'));
    }

    public function reporterEmail(): ?string
    {
        return $this->reporter?->mailbox()?->email ?? $this->reporter_email;
    }

    /** What it was about, in a sentence: "your invitation “Dinner for two”". */
    public function thing(string $whose): string
    {
        return match ($this->subject) {
            'invitation' => $whose === 'your' ? w('your invitation “{about}”', ['about' => $this->about]) : w('the invitation “{about}”', ['about' => $this->about]),
            'conversation' => $whose === 'your' ? w('your messages about “{about}”', ['about' => $this->about]) : w('the conversation about “{about}”', ['about' => $this->about]),
            default => $whose === 'your' ? w('your profile') : w('the profile of {about}', ['about' => $this->about]),
        };
    }
}
