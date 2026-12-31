<?php

namespace App\Domain\Billing;

use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Time on a plan a brand doesn't pay for (or has paid for already). */
class PlanGrant extends Model
{
    /** Why: as the admin reads it. */
    public const REASONS = [
        'welcome' => 'First months',
        'referral' => 'Brought in a business',
        'gift' => 'From the team',
        'notice' => 'Was free until then',
        'paid' => 'Paid until then',
        // Another plan from the admin (BillingDesk::set): it counts before a subscription that ends.
        'set' => 'Chosen by the team',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'warned_at' => 'datetime', 'told_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    /** The business of the other side of a referral. */
    public function fromBrand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'from_brand_id');
    }

    public function scopeRunning(Builder $query): void
    {
        $query->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }
}
