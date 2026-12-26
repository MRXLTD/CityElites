<?php

namespace App\Domain\Billing;

use App\Models\BrandProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A brand's invoice, made and kept by Stripe; here only what a list needs. */
class Invoice extends Model
{
    protected $table = 'brand_invoices';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'emailed_at' => 'datetime', 'total_cents' => 'integer'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }
}
