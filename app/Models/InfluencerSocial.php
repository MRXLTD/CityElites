<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfluencerSocial extends Model
{
    protected $table = 'influencer_social_accounts';

    /** Every platform the app knows, in the app's own spelling (client `PLATFORMS`). */
    public const PLATFORM_LABELS = ['instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'facebook' => 'Facebook', 'x' => 'X'];

    /**
     * following_count / verified_at are not fillable: nobody types a follower
     * number anywhere. A new or renamed account starts from what the crawler
     * already knows about that handle (else 0); after that only FollowerSync
     * writes them (query updates). Seeders and tests use forceCreate.
     */
    protected $fillable = [
        'influencer_profile_id',
        'platform',
        'username',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $social) {
            if ($social->following_count === null || ($social->exists && $social->isDirty(['platform', 'username']) && ! $social->isDirty('following_count'))) {
                [$count, $at] = app(\App\Domain\Social\FollowerSync::class)->knownCount((string) $social->platform, (string) $social->username);
                $social->forceFill(['following_count' => $count, 'verified_at' => $at]);
            }
            // Another handle is another account: it has to be shown to be theirs again.
            if ($social->exists && $social->isDirty(['platform', 'username']) && ! $social->isDirty('proven_at')) {
                $social->forceFill(['proven_at' => null, 'proof_status' => null, 'proof_checked_at' => null]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'following_count' => 'integer',
            'verified_at' => 'datetime',
            'proven_at' => 'datetime',
            'proof_checked_at' => 'datetime',
        ];
    }

    /** Admin: where this count comes from, in words. */
    public function crawlStatus(): string
    {
        if (! app(\App\Domain\Social\FollowerSync::class)->isCrawled($this->platform)) {
            return 'Not crawled right now, so it keeps its last crawled count (0 if never crawled)';
        }
        $handle = \App\Domain\Social\Handle::normalize($this->platform, $this->username);
        if (! $handle) {
            return 'Not a valid handle, so it counts as 0';
        }
        $lookup = SocialLookup::where(['platform' => $this->platform, 'handle' => $handle])->first();

        return match (true) {
            ! $lookup => 'Waiting for its first crawl',
            $lookup->status === 'ok' => 'Verified by the crawler '.$lookup->checked_at->diffForHumans(),
            $lookup->status === 'not_found' => 'Not found or count hidden, so it counts as 0 (next try '.$lookup->retry_after?->diffForHumans().')',
            default => 'Last crawl failed: '.$lookup->error.' (next try '.$lookup->retry_after?->diffForHumans().')',
        };
    }

    public function influencerProfile(): BelongsTo
    {
        return $this->belongsTo(InfluencerProfile::class);
    }
}