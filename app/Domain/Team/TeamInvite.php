<?php

namespace App\Domain\Team;

use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Somebody asked into a brand's team by email. Gone once they joined.
 *
 * @property int $id
 * @property int $brand_profile_id
 * @property string $email
 * @property string $role `manager` or `staff`
 * @property bool $all_locations
 * @property ?list<int> $location_ids
 * @property Carbon $sent_at
 * @property Carbon $expires_at
 */
class TeamInvite extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['all_locations' => 'boolean', 'location_ids' => 'array', 'sent_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
