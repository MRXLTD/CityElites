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
}
