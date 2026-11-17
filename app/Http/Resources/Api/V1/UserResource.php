<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array{id: int, name: string, username: string, email: string, account_type: string, email_verified: bool, profile_complete: bool, theme_mode: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'account_type' => $this->account_type,
            'email_verified' => (int) $this->account_status >= 1,
            // Creators finish their profile when approved; brands still add locations.
            'profile_complete' => (bool) (match ($this->account_type) {
                'influencer' => $this->influencerProfile?->profile_completed_at,
                'brand' => $this->brandProfile?->profile_completed_at,
                default => true,
            }),
            'theme_mode' => $this->theme_mode,
        ];
    }
}
