<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a brand is about, for its profile (user decision 2026-12-30). */
class BrandNiche extends Model
{
    protected $table = 'brand_content_niches';

    protected $fillable = ['brand_profile_id', 'content_niche_id'];

    public function contentNiche(): BelongsTo
    {
        return $this->belongsTo(ContentNiche::class);
    }
}
