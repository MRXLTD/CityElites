<?php

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One emailed login: a 6-digit code and a sign-in link, both one-time, both
 * stored as hashes. See LoginCodes.
 */
class LoginCode extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
        'attempts' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture() && $this->attempts < LoginCodes::MAX_ATTEMPTS;
    }
}
