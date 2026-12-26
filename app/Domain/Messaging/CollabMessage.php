<?php

namespace App\Domain\Messaging;

use App\Domain\Collaboration\Collaboration;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollabMessage extends Model
{
    protected $table = 'collab_messages';

    protected $guarded = [];

    /** To the microsecond: `updated_at` is where the other side's next poll goes on from. */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'deleted_at' => 'datetime', 'removed_by_admin_at' => 'datetime'];
    }

    public function collaboration(): BelongsTo
    {
        return $this->belongsTo(Collaboration::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function isGone(): bool
    {
        return $this->deleted_at !== null || $this->removed_by_admin_at !== null;
    }
}
