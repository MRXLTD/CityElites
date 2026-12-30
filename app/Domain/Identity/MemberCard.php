<?php

namespace App\Domain\Identity;

use App\Domain\Collaboration\Reputation;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;

/** A member as a large photo with their name on it: Collaborators on a profile, a creator's saved brands. */
final class MemberCard
{
    /** @return array{username: string, name: string, image_url: string|null, city: string|null, audience: int|null, status: string, rating: float|null, elite: bool} */
    public static function creator(InfluencerProfile $p): array
    {
        $standing = Reputation::forCreator($p);

        return [
            'username' => (string) $p->user->username,
            'name' => (string) ($p->known_as ?: $p->user->name),
            'image_url' => $p->profileImageUrl(),
            'city' => ($city = $p->locations->first()?->location?->name) === null ? null : (string) $city,
            /** Null for a brand. */
            'audience' => (int) $p->audience(),
            /** What stands on the photo: a creator's status in words, a brand's rating ("4.9/5") or "New". */
            'status' => (string) ($standing['badge']['label'] ?? 'Member'),
            'elite' => (string) $standing['status'] === 'city_elite',
            'rating' => null,
        ];
    }

    /** @return array{username: string, name: string, image_url: string|null, city: string|null, audience: int|null, status: string, rating: float|null, elite: bool} */
    public static function brand(BrandProfile $p): array
    {
        $city = $p->locations->map(fn ($l) => (string) $l->city)->filter()->unique()->implode(' · ');

        return [
            'username' => (string) $p->user->username,
            'name' => (string) $p->business_name,
            'image_url' => $p->profileImageUrl(),
            'city' => $city === '' ? null : $city,
            'audience' => null,
            'status' => ($rating = Reputation::brandRating($p))['label'] ?? 'New',
            'rating' => $rating['average'],
            'elite' => false,
        ];
    }
}
