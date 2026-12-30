<?php

namespace App\Domain\SupportDesk;

use App\Models\BrandProfile;
use App\Models\Concerns\HasPublicCode;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A member's Support request (code TXXXX): a conversation with the team.
 * Open until the member or the team closes it; closed ones stay readable.
 *
 * @property int $id
 * @property string $code
 * @property int $user_id
 * @property string $subject
 * @property ?string $topic a key of SupportDesk::TOPICS
 * @property ?Carbon $last_message_at
 * @property int $member_read_up_to
 * @property int $staff_read_up_to
 * @property ?Carbon $closed_at
 * @property ?int $closed_by
 * @property bool $closed_by_staff
 */
class SupportTicket extends Model
{
    use HasPublicCode;

    protected $guarded = ['id'];

    protected $casts = [
        'last_message_at' => 'datetime',
        'closed_at' => 'datetime',
        'closed_by_staff' => 'boolean',
        'member_read_up_to' => 'integer',
        'staff_read_up_to' => 'integer',
    ];

    public function publicCodePrefix(): string
    {
        return 'T';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "Mia Hart", or "Ana Reis (Harbour Kitchen)" for somebody in a brand's team. */
    public function from(): string
    {
        $name = (string) $this->user?->displayName();
        $brand = $this->user?->account_type === 'team' ? $this->brand?->business_name : null;

        return $brand ? "{$name} ({$brand})" : $name;
    }

    /** The brand they were working for when they asked. */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'ticket_id')->orderBy('id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(SupportMessage::class, 'ticket_id')->latestOfMany();
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /** Messages from the other side the member has not seen. */
    public function unreadForMember(): int
    {
        return $this->messages()->where('staff', true)->where('id', '>', $this->member_read_up_to)->count();
    }

    /** Messages from the member the team has not seen. */
    public function unreadForStaff(): int
    {
        return $this->messages()->where('staff', false)->where('id', '>', $this->staff_read_up_to)->count();
    }

    /** Tickets with a member message the team has not read. */
    public function scopeAwaitingStaff(Builder $q): Builder
    {
        return $q->whereRaw('(SELECT NOT m.staff FROM support_messages m WHERE m.ticket_id = support_tickets.id ORDER BY m.id DESC LIMIT 1)');
    }
}
