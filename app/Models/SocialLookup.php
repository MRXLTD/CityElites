<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocialLookup extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'followers' => 'integer',
            'failures' => 'integer',
            'checked_at' => 'datetime',
            'retry_after' => 'datetime',
        ];
    }

    public function isFresh(): bool
    {
        return $this->checked_at && $this->checked_at->gt(now()->subHours((int) config('socials.fresh_hours')));
    }

    public function isBackingOff(): bool
    {
        return $this->retry_after && $this->retry_after->isFuture();
    }
}
