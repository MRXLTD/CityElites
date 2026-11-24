<?php

namespace App\Domain\Membership;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MembershipRequest extends Model
{
    public const OPEN = ['pending', 'waitlisted', 'approved'];

    protected $table = 'membership_requests';

    protected $guarded = [];

    protected $hidden = ['invite_token_hash'];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'reviewed_at' => 'datetime',
            'invited_at' => 'datetime',
            'invite_expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The crawler's reading of each handle in the request. @return array<string, \App\Models\SocialLookup> platform => lookup */
    public function lookups(): array
    {
        $found = [];
        foreach ($this->details['socials'] ?? [] as $s) {
            $handle = \App\Domain\Social\Handle::normalize((string) $s['platform'], (string) $s['username']);
            $lookup = $handle ? \App\Models\SocialLookup::query()->where(['platform' => $s['platform'], 'handle' => $handle])->first() : null;
            if ($lookup) {
                $found[$s['platform']] = $lookup;
            }
        }

        return $found;
    }

    public function isCreator(): bool
    {
        return $this->type === 'creator';
    }

    public function displayName(): string
    {
        return $this->isCreator() ? $this->name : ($this->business_name ?: $this->name);
    }
}
