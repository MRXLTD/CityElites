<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Collaboration\CardStyle;
use App\Domain\Collaboration\Reputation;
use App\Domain\Membership\Setup;
use App\Domain\Notices\NoticeKind;
use App\Models\User;
use App\Services\ApnsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $brand = $this->account_type === 'brand' ? $this->brandProfile : null;

        return [
            'id' => $this->id,
            'code' => (string) $this->code,
            'name' => $this->name,
            /** How others see the account: a brand's business name, a creator's "known as" or name. */
            'display_name' => (string) $this->resource->displayName(),
            'username' => $this->username,
            'email' => $this->email,
            'account_type' => $this->account_type,
            'email_verified' => (int) $this->account_status >= 1,
            /** Reviewed by the team; until then the app only shows that the account is waiting. */
            'approved' => $this->resource->isApproved(),
            /** The app shows only that they are suspended, with Get support and Log out; everything else is refused. */
            'suspended' => $this->resource->isSuspended(),
            /**
             * The steps of the first setup still to do, in order (POST /me/setup). The app shows nothing else until it is empty.
             *
             * @var list<string>
             */
            'setup' => $this->resource->isApproved() ? Setup::open($this->resource) : [],
            /** A brand that has set itself up and waits for our approval: it can look around, not publish or invite. */
            'brand_waiting' => $brand !== null && ! $brand->isApproved() && $brand->declined_at === null,
            /** A brand we didn't take: the app shows only this reason, with Get support and Log out. */
            'declined' => $brand?->declined_at !== null ? (string) $brand->decline_reason : null,
            /** Logging in ended their pause: the app welcomes them back once (POST /me/welcomed). */
            'welcome_back' => $this->resource->isBackFromPause(),
            // Creators finish their profile when approved; brands still add locations.
            'profile_complete' => (bool) (match ($this->account_type) {
                'influencer' => $this->influencerProfile?->profile_completed_at,
                'brand' => $this->brandProfile?->profile_completed_at,
                default => true,
            }),
            'theme_mode' => (string) ($this->theme_mode ?: 'dark'),
            'accent_color' => (string) ($this->accent_color ?: 'lime'),
            'notification_sound_enabled' => (bool) $this->notification_sound_enabled,
            // The member's pick; the card shows it while their status allows (GET /me/card).
            'card_finish' => (string) ($this->card_finish ?: CardStyle::DEFAULT_FINISH),
            'card_shimmer' => (string) ($this->card_shimmer ?: CardStyle::DEFAULT_SHIMMER),
            'image_url' => match ($this->account_type) {
                'influencer' => $this->influencerProfile?->profileImageUrl(),
                'brand' => $this->brandProfile?->profileImageUrl(),
                default => null,
            },
            /** A City Elite creator: their photo wears the crown, for themselves too. */
            'elite' => $this->account_type === 'influencer' && (Reputation::elite([$this->influencerProfile?->id])[$this->influencerProfile?->id] ?? false),
            // Where "near me" falls back to when the device denies its location.
            'home' => $this->home(),
            /** A creator's niches in their order (Discover's Eligible pills); empty for others. */
            'niches' => $this->account_type === 'influencer'
                ? array_values(array_filter(array_map(
                    fn ($n) => (string) $n->contentNiche?->name,
                    $this->influencerProfile?->niches()->with('contentNiche')->orderBy('id')->get()->all() ?? [],
                )))
                : [],
            'push_key' => config('services.webpush.public_key') ? (string) config('services.webpush.public_key') : null,
            /** Apple's key is in place: the iPhone app can offer push. */
            'iphone_push' => (bool) app(ApnsService::class)->isConfigured(),
            /**
             * What they can be told about, in the order of App settings: each kind has an Email and a Push switch.
             *
             * @var list<array{kind: string, label: string, hint: string, email: bool, push: bool}>
             */
            'notifications' => NoticeKind::settings($this->resource),
        ];
    }

    /** @return array{city: string, lat: float, lng: float}|null */
    private function home(): ?array
    {
        if ($this->account_type === 'influencer') {
            $loc = $this->influencerProfile?->locations()->with('location')->first()?->location;

            return $loc && $loc->latitude !== null ? ['city' => (string) $loc->name, 'lat' => (float) $loc->latitude, 'lng' => (float) $loc->longitude] : null;
        }
        if ($this->account_type === 'brand') {
            $loc = $this->brandProfile?->locations()->first();

            return $loc ? ['city' => (string) ($loc->city ?? $loc->formatted_address), 'lat' => (float) $loc->latitude, 'lng' => (float) $loc->longitude] : null;
        }

        return null;
    }
}
