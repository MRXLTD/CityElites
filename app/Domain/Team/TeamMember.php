<?php

namespace App\Domain\Team;

use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One person's place in a brand's team.
 *
 * @property int $id
 * @property int $brand_profile_id
 * @property int $user_id
 * @property bool $main
 * @property string $role
 * @property bool $all_locations
 */
class TeamMember extends Model
{
    protected $table = 'brand_team';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['main' => 'boolean', 'all_locations' => 'boolean'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    /** The login of this person. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Where they work, unless it is everywhere (`all_locations`). */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(BrandLocation::class, 'brand_team_locations', 'team_member_id', 'brand_location_id');
    }

    /** Whether something at this location (null: at none in particular) concerns them. */
    public function covers(?int $locationId): bool
    {
        return $this->all_locations || $locationId === null || $this->locations->contains('id', $locationId);
    }
}
