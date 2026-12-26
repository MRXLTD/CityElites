<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an invitation is about. */
class OfferNiche extends Model
{
    protected $fillable = ['content_niche_id'];

    public function contentNiche(): BelongsTo
    {
        return $this->belongsTo(ContentNiche::class);
    }
}
