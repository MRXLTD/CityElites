<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Collaboration\CardStyle;
use App\Domain\Collaboration\Reputation;
use App\Domain\Identity\Languages;
use App\Domain\Membership\Setup;
use App\Domain\Notices\NoticeKind;
use App\Domain\Team\Acting;
use App\Domain\Team\TeamMember;
use App\Domain\Words\Language;
use App\Domain\Words\Words;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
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
        // Somebody who works for a brand gets the brand's account, with their own login beside it.
        $acting = Acting::for($this->resource);
        $me = $acting->account;
        $login = $acting->login;
        $brand = $me->account_type === 'brand' ? $me->brandProfile : null;
        $creator = $me->account_type === 'influencer' ? $me->influencerProfile : null;

        $request = ($brand !== null ? $brand->declined_at !== null : ! $me->isApproved()) ? $me->membershipRequest() : null;
        $refused = $request?->status === 'declined' ? $request : null;

        return [
            'id' => (int) $me->id,
            'code' => (string) $me->code,
            'name' => (string) $login->name,
            /** How others see the account: a brand's business name, a creator's "known as" or name. */
            'display_name' => (string) $me->displayName(),
            'username' => (string) $me->username,
            /** Where the person signed in gets their emails and codes. */
            'email' => (string) $login->email,
            'account_type' => $me->isBrandSide() ? 'brand' : (string) $me->account_type,
            'email_verified' => (int) $login->account_status >= 1,
            /** Reviewed by the team; until then the app only shows that the account is under review. */
            'approved' => $me->isApproved(),
            /** The app shows only that they are suspended, with Get support and Log out; everything else is refused. */
            'suspended' => $me->isSuspended() || $login->isSuspended(),
            /**
             * The steps of the first setup still to do, in order (POST /me/setup). The app shows nothing else until it is empty.
             *
             * @var list<string>
             */
            // A brand's staff can't do it (EnsureManager).
            'setup' => $me->isApproved() && $acting->isManager() ? Setup::open($me) : [],
            /**
             * All of their steps, done or not.
             *
             * @var list<string>
             */
            'setup_steps' => Setup::steps($me),
            /**
             * What the first setup doesn't ask again, as they said it when they asked to join: `name`, `city`, `contact_name`.
             *
             * @var list<string>
             */
            'setup_told' => array_values(array_intersect(['name', 'city', 'contact_name'], Setup::told($me))),
            /** A brand that has set itself up and waits for our approval: it can look around, not publish or invite. */
            'brand_waiting' => $brand !== null && ! $brand->isApproved() && $brand->declined_at === null,
            /** Somebody we couldn't take: the app shows only this reason, with Get support and Log out. */
            'declined' => $refused === null ? null : (string) ($brand->decline_reason ?? $refused->decision_reason),
            /** From when they may ask again; null when they may now (POST /me/request), or when nobody declined them. */
            'ask_again_at' => $refused?->ask_again_at?->isFuture() ? $refused->ask_again_at->toIso8601String() : null,
            /** Our team has approved them: the app welcomes them once, before the first setup (POST /me/welcomed). */
            'welcome' => $me->greet_at !== null && $me->isApproved(),
            /** Logging in ended their pause: the app welcomes them back once (POST /me/welcomed). */
            'welcome_back' => $me->isBackFromPause(),
            // Creators finish their profile when approved; brands still add locations.
            'profile_complete' => (bool) (match (true) {
                $creator !== null => $creator->profile_completed_at,
                $brand !== null => $brand->profile_completed_at,
                default => true,
            }),
            /** What a person may do in a brand's team: `owner`, `manager` or `staff` (staff change no profile, team, locations or plan). Null for creators. */
            'access' => $acting->seat?->access(),
            /** Whether they own the brand: only they pause or end its membership, or hand it on. Always true for creators. */
            'main' => $acting->isMain(),
            /**
             * Every brand this login works for, the one shown now marked (POST /me/brand changes it). Empty for creators.
             *
             * @var list<array{code: string, name: string, image_url: string|null, current: bool, waiting: bool, paused: bool}>
             */
            'brands' => Acting::seats($login)->map(fn (TeamMember $s) => [
                'code' => (string) $s->brand->user->code,
                'name' => (string) $s->brand->business_name,
                'image_url' => $s->brand->profileImageUrl(),
                'current' => $s->brand->user->is($me),
                'waiting' => ! $s->brand->isApproved(),
                'paused' => $s->brand->user->paused_at !== null,
            ])->values()->all(),
            /** One login may hold several brands: the apps offer Your brands (POST /me/brands opens another). */
            'several_brands' => $me->isBrandSide() && config('membership.several_brands'),
            'theme_mode' => (string) ($login->theme_mode ?: 'dark'),
            'accent_color' => (string) ($login->accent_color ?: 'lime'),
            'notification_sound_enabled' => (bool) $login->notification_sound_enabled,
            /** Discover's invitations: `list` (large cards) or `grid` (tall ones side by side). */
            'discover_view' => (string) ($login->discover_view ?: 'list'),
            /** What they read the app and their emails in. */
            'language' => Words::of($login),
            /**
             * Those to choose from, English first; one alone is no choice.
             *
             * @var list<array{code: string, name: string}>
             */
            'languages' => Language::choices(),
            // The member's pick; the card shows it while their status allows (GET /me/card).
            'card_finish' => (string) ($login->card_finish ?: CardStyle::DEFAULT_FINISH),
            'card_shimmer' => (string) ($login->card_shimmer ?: CardStyle::DEFAULT_SHIMMER),
            'image_url' => ($creator ?? $brand)?->profileImageUrl(),
            /** A City Elite creator: their photo wears the crown, for themselves too. */
            'elite' => $creator !== null && (Reputation::elite([$creator->id])[$creator->id] ?? false),
            // Where "near me" falls back to when the device denies its location.
            'home' => $this->home($creator, $brand),
            /** A creator's niches in their order (Discover's Eligible pills); empty for others. */
            'niches' => array_values(array_filter(array_map(
                fn ($n) => (string) $n->contentNiche?->label(),
                $creator?->niches()->with('contentNiche')->orderBy('id')->get()->all() ?? [],
            ))),
            /** A creator who has not said yet which languages they make content in: Home asks (user decision 2026-12-30). */
            'languages_missing' => $creator !== null && Languages::of($creator) === [],
            'push_key' => config('services.webpush.public_key') ? (string) config('services.webpush.public_key') : null,
            /** Apple's key is in place: the iPhone app can offer push. */
            'iphone_push' => (bool) app(ApnsService::class)->isConfigured(),
            /**
             * What they can be told about, in the order of App settings: each kind has an Email and a Push switch.
             *
             * @var list<array{kind: string, label: string, hint: string, email: bool, push: bool}>
             */
            'notifications' => NoticeKind::settings($login),
        ];
    }

    /** @return array{city: string, lat: float, lng: float}|null */
    private function home(?InfluencerProfile $creator, ?BrandProfile $brand): ?array
    {
        if ($creator !== null) {
            $loc = $creator->locations()->with('location')->first()?->location;

            return $loc && $loc->latitude !== null ? ['city' => (string) $loc->name, 'lat' => (float) $loc->latitude, 'lng' => (float) $loc->longitude] : null;
        }
        $loc = $brand?->locations()->first();

        return $loc ? ['city' => (string) ($loc->city ?? $loc->formatted_address), 'lat' => (float) $loc->latitude, 'lng' => (float) $loc->longitude] : null;
    }
}
