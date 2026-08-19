<?php

namespace App\Models;

use App\Models\Concerns\HasReplyTimeStat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrandProfile extends Model
{
    use HasReplyTimeStat;

    protected $fillable = [
        'user_id',
        'business_name',
        'profile_completed_at',
    ];

    protected function casts(): array
    {
        return [
            'profile_completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(BrandLocation::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * brand/profile/show.blade.php's "Completed Collabs" stat — accepted
     * applications, across every one of this brand's campaigns, whose
     * offer's visit date has passed (Application::scopeCompleted(), the
     * same shared predicate InfluencerProfile::completedApplicationsCount()
     * already uses from the influencer side).
     */
    public function completedCollaborationsCount(): int
    {
        return Application::whereIn('campaign_id', $this->campaigns()->pluck('id'))
            ->completed()
            ->count();
    }
}
