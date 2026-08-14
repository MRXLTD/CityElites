<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Offer extends Model
{
    protected $fillable = [
        'campaign_id',
        'slots',
        'guests_allowed',
        'application_deadline',
        'visit_window_start',
        'visit_window_end',
    ];

    protected function casts(): array
    {
        return [
            'slots' => 'integer',
            'guests_allowed' => 'integer',
            'application_deadline' => 'date',
            'visit_window_start' => 'date',
            'visit_window_end' => 'date',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
