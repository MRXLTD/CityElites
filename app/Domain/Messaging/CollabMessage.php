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
