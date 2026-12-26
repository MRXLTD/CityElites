<?php

namespace App\Models;

use App\Models\Concerns\HasReplyTimeStat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InfluencerProfile extends Model
{
    /** A creator's niches, at most (user decision 2026-12-18). */
    public const MAX_NICHES = 4;

    /**
     * Replaces the handles, one per platform. A handle that did not change is
     * left alone, so it keeps its follower count (a platform that is not
     * crawled right now could not count it again).
     *
     * @param  array<int, array{platform: string, username: string}>  $handles
     */
    public function syncSocials(array $handles): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($handles) {
            $wanted = collect($handles)->keyBy('platform');
            $this->socials()->whereNotIn('platform', $wanted->keys())->delete();
            foreach ($wanted as $platform => $h) {
                $social = $this->socials()->where('platform', $platform)->first();
                if (! $social) {
                    $this->socials()->create(['platform' => $platform, 'username' => $h['username']]);
                } elseif ($social->username !== $h['username']) {
                    $social->update(['username' => $h['username']]);
                }
            }
        });
    }

    use HasReplyTimeStat;

    protected $fillable = [
        'user_id',
        'known_as',
        'phone',
        'profile_image',
        'profile_completed_at',
    ];

    protected function casts(): array
    {
        return [
            'profile_completed_at' => 'datetime',
            'status_override_at' => 'datetime',
            'born_on' => 'date',
        ];
    }

    /** The admin who fixed this creator's status (Reputation::withOverride). */
    public function statusSetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_override_by');
    }

    protected static function booted(): void
    {
        // A photo goes when another one takes its place, and with its profile.
        static::updated(fn (self $p) => $p->wasChanged('profile_image') ? \App\Services\Uploads::drop([$p->getOriginal('profile_image')]) : null);
        static::deleted(fn (self $p) => \App\Services\Uploads::drop([$p->profile_image]));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(InfluencerLocation::class);
    }

    public function socials(): HasMany
    {
        return $this->hasMany(InfluencerSocial::class);
    }

    /**
     * The creator's audience: the sum of their followers on every platform
     * (user decision 2026-11-20). The one definition for profiles, the Club,
     * Desk figures and booking cards; SQL callers use SUM(following_count).
     * Eligibility ("min followers") is a separate, per-platform rule.
     */
    public function audience(): int
    {
        return (int) $this->socials->sum('following_count');
    }

    public function niches(): HasMany
    {
        return $this->hasMany(InfluencerNiche::class);
    }

    public function profileImageUrl(): ?string
    {
        return $this->profile_image ? asset($this->profile_image) : null;
    }
}
