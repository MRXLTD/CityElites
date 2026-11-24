<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing an admin did (Middleware\LogAdminAction writes it, nothing changes it). */
class AdminAction extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }

    /** "users.suspend" → "Suspend" under "Users". */
    public function label(): string
    {
        return ucfirst(str_replace(['.', '-', '_'], ' ', $this->action));
    }
}
