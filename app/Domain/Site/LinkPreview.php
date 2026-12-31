<?php

namespace App\Domain\Site;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Status;
use App\Http\Controllers\Api\V1\PastController;
use App\Models\Offer;
use App\Models\User;
use App\Support\PublicCode;
use Illuminate\Http\Request;

/**
 * What a link to us looks like in a chat or a post (user decision 2026-12-25):
 * a profile with its photo, name and city, an invitation with its cover photo,
 * title and brand, every other page with the logo and the slogan. Whoever
 * unfolds a link is not signed in, so it shows only what guests may see.
 */
final class LinkPreview
{
    /** The tags for the page's head. */
    public static function tags(Request $request): string
    {
        $p = self::of('/'.ltrim($request->path(), '/'));
        $tag = fn (string $name, string $value, string $attribute = 'property') => sprintf('<meta %s="%s" content="%s" />', $attribute, $name, e($value));

        return $tag('description', $p['description'], 'name')
            .$tag('og:site_name', (string) config('app.name'))
            .$tag('og:type', $p['kind'] === 'profile' ? 'profile' : 'website')
            .$tag('og:url', url($p['path']))
            .$tag('og:title', $p['title'])
            .$tag('og:description', $p['description'])
            .$tag('og:image', url($p['image']))
            .$tag('og:image:width', (string) $p['width'])
            .$tag('og:image:height', (string) $p['height'])
            // A photo of somebody is small and square, everything else wide.
            .$tag('twitter:card', $p['kind'] === 'profile' ? 'summary' : 'summary_large_image', 'name');
    }

    /** @return array{kind: string, path: string, title: string, description: string, image: string, width: int, height: int} */
    public static function of(string $path): array
    {
        $parts = explode('/', trim($path, '/'));
        $user = count($parts) === 1 && $parts[0] !== '' ? self::profile($parts[0]) : null;
        if ($user && ($photo = self::photoOf($user))) {
            return [
                'kind' => 'profile', 'path' => '/'.$user->username, 'title' => (string) $user->displayName(), 'description' => self::place($user),
                'image' => self::image((string) $user->code, $photo), 'width' => SharePicture::PROFILE, 'height' => SharePicture::PROFILE,
            ];
        }
        $offer = count($parts) === 2 && $parts[0] === 'discover' ? self::invitation($parts[1]) : null;
        if ($offer && ($cover = $offer->imagePaths()[0] ?? null)) {
            return [
                'kind' => 'invitation', 'path' => '/discover/'.$offer->code, 'title' => (string) $offer->displayName(), 'description' => (string) $offer->brandProfile->business_name,
                'image' => self::image((string) $offer->code, $cover), 'width' => SharePicture::WIDTH, 'height' => SharePicture::HEIGHT,
            ];
        }

        $past = count($parts) === 2 && $parts[0] === 'past' ? self::past($parts[1]) : null;
        if ($past && ($cover = $past->offer->imagePaths()[0] ?? null)) {
            return [
                'kind' => 'invitation', 'path' => '/past/'.$past->code, 'title' => (string) $past->offer->displayName(), 'description' => $past->brand->business_name.' · '.$past->influencer->user->displayName(),
                'image' => self::image((string) $past->code, $cover), 'width' => SharePicture::WIDTH, 'height' => SharePicture::HEIGHT,
            ];
        }

        return [
            'kind' => $user ? 'profile' : 'site', 'path' => $user ? '/'.$user->username : $path, 'title' => $user ? (string) $user->displayName() : (string) config('app.name'), 'description' => $user ? self::place($user) : (string) config('app.slogan'),
            'image' => '/gfx/images/share.png', 'width' => SharePicture::WIDTH, 'height' => SharePicture::HEIGHT,
        ];
    }

    /** The photo a code may show to anybody, as a path below public/; null when there is none, or it isn't for everybody. */
    public static function photo(string $code): ?string
    {
        return match (true) {
            str_starts_with($code, 'E') => self::invitation($code)?->imagePaths()[0] ?? null,
            str_starts_with($code, 'C') => self::past($code)?->offer->imagePaths()[0] ?? null,
            ($user = self::profile($code)) !== null => self::photoOf($user),
            default => null,
        };
    }

    /** Whether guests may see this profile. */
    public static function shows(User $user): bool
    {
        return self::profile((string) $user->code) !== null;
    }

    /** A profile that guests may see (as in ProfileController). */
    private static function profile(string $name): ?User
    {
        return User::query()
            ->when(PublicCode::isCode($name), fn ($q) => $q->where('code', $name), fn ($q) => $q->where('username', strtolower($name)))
            ->whereIn('account_type', ['influencer', 'brand'])->where('account_status', '>=', 2)->whereNull('suspended_at')->whereNull('paused_at')->where('guests_see_profile', true)
            ->where(fn ($q) => $q->where('account_type', 'influencer')->orWhereHas('brandProfile', fn ($b) => $b->whereNotNull('approved_at')))
            ->with('influencerProfile.locations.location', 'brandProfile.locations')->first();
    }

    private static function invitation(string $code): ?Offer
    {
        return PublicCode::isCode($code) ? Offer::query()->openToCreators()->where('code', $code)->with('brandProfile')->first() : null;
    }

    /** One that took place, if guests may read about it (as in PastController). */
    private static function past(string $code): ?Collaboration
    {
        $c = PublicCode::isCode($code) ? Collaboration::query()->where('code', $code)->where('status', Status::Completed->value)->visits()->with('offer', 'brand.user', 'influencer.user')->first() : null;

        return $c !== null && PastController::visible($c) && $c->brand->user->guests_see_profile && $c->influencer->user->guests_see_profile ? $c : null;
    }

    private static function photoOf(User $user): ?string
    {
        return ($user->influencerProfile ?? $user->brandProfile)?->profile_image ?: null;
    }

    private static function place(User $user): string
    {
        $cities = $user->account_type === 'brand'
            ? $user->brandProfile?->locations->pluck('city')
            : $user->influencerProfile?->locations->sortBy('sort_order')->map(fn ($l) => $l->location?->name);

        return collect($cities)->filter()->unique()->take(3)->implode(' · ') ?: (string) config('app.slogan');
    }

    /** The end changes with the photo, so nobody keeps showing the old one. */
    private static function image(string $code, string $photo): string
    {
        return "/share/{$code}.jpg?v=".substr(md5($photo), 0, 8);
    }
}
