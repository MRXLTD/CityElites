<?php

namespace App\Domain\Messaging;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Team\Acting;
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

    /** The person who wrote it, when a brand's team did. */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /** Written by this account, and by the person signed in to it: a team edits its own words, not each other's. */
    public function isBy(User $account): bool
    {
        return $this->sender_user_id === $account->id
            && ($this->author_user_id === null || $this->author_user_id === (Acting::now()?->account->is($account) ? Acting::now()->login->id : $account->id));
    }

    public function isGone(): bool
    {
        return $this->deleted_at !== null || $this->removed_by_admin_at !== null;
    }
}
