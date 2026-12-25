<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An iPhone that takes push notifications, by the token Apple gave the app. It goes with the sign-in it came from. */
class Device extends Model
{
    protected $fillable = ['user_id', 'personal_access_token_id', 'platform', 'token', 'sandbox', 'app_version', 'last_used_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['sandbox' => 'boolean', 'last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
