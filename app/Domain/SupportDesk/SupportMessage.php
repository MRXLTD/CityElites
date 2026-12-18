<?php

namespace App\Domain\SupportDesk;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message in a Support ticket: from the member, or from the team
 * (`staff`), with text and/or one photo or file (private disk).
 *
 * @property int $id
 * @property int $ticket_id
 * @property ?int $user_id
 * @property bool $staff
 * @property ?string $body
 * @property ?string $attachment_path
 * @property ?string $attachment_mime
 * @property ?string $attachment_name
 * @property Carbon $created_at
 */
class SupportMessage extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['staff' => 'boolean'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
