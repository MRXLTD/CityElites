<?php

namespace App\Domain\Collaboration;

use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Visit;

/**
 * Collaboration score and badge, combining the original app's rated visits
 * with v2 collaborations. Only mutually rated visits count (blind rating),
 * and the thresholds are the original ones: Well regarded (was Trusted) at
 * 70% with 3+ rated, City Elite (was Top Rated) at 90% with 10+.
 * Members never see the percentage; the app words the standing.
 *
 * @phpstan-type Standing array{score: int|null, rated: int, completed: int, badge: array{tier: string, label: string}|null}
 */
final class Reputation
{
    /** @return array{score: int|null, rated: int, completed: int, badge: array{tier: string, label: string}|null} */
    public static function forCreator(InfluencerProfile $p): array
    {
        $legacy = Visit::whereHas('application', fn ($q) => $q->where('influencer_profile_id', $p->id))
            ->whereNotNull('brand_rated_influencer_at')->whereNotNull('influencer_rated_brand_at')->pluck('brand_rated_influencer');
        $v2 = Collaboration::query()->where('influencer_profile_id', $p->id)
            ->whereNotNull('brand_rated_at')->whereNotNull('creator_rated_at')->pluck('brand_rates_creator');
        $completed = Collaboration::query()->where('influencer_profile_id', $p->id)->where('status', Status::Completed->value)->count()
            + $p->completedApplicationsCount();

        return self::standing($legacy->merge($v2)->map(fn ($v) => (bool) $v)->all(), $completed);
    }

    /** @return array{score: int|null, rated: int, completed: int, badge: array{tier: string, label: string}|null} */
    public static function forBrand(BrandProfile $p): array
    {
        $legacy = Visit::whereHas('application.campaign', fn ($q) => $q->where('brand_profile_id', $p->id))
            ->whereNotNull('brand_rated_influencer_at')->whereNotNull('influencer_rated_brand_at')->pluck('influencer_rated_brand');
        $v2 = Collaboration::query()->where('brand_profile_id', $p->id)
            ->whereNotNull('brand_rated_at')->whereNotNull('creator_rated_at')->pluck('creator_rates_brand');
        $completed = Collaboration::query()->where('brand_profile_id', $p->id)->where('status', Status::Completed->value)->count()
            + $p->completedCollaborationsCount();

        return self::standing($legacy->merge($v2)->map(fn ($v) => (bool) $v)->all(), $completed);
    }

    /**
     * The standing as members read it (client `standingLine()`): the badge, or
     * how far they are from one.
     *
     * @param  array{rated: int, badge: array{tier: string, label: string}|null}  $standing
     */
    public static function words(array $standing): string
    {
        return $standing['badge']['label'] ?? ($standing['rated'] < 3 ? 'New to the club' : 'Building their standing');
    }

    /**
     * @param  list<bool>  $ratings
     * @return array{score: int|null, rated: int, completed: int, badge: array{tier: string, label: string}|null}
     */
    public static function standing(array $ratings, int $completed): array
    {
        $rated = count($ratings);
        $score = $rated ? (int) round(count(array_filter($ratings)) / $rated * 100) : null;
        $badge = null;
        if ($score !== null && $rated >= 3) {
            $badge = $score >= 90 && $rated >= 10 ? ['tier' => 'gold', 'label' => 'City Elite'] : ($score >= 70 ? ['tier' => 'silver', 'label' => 'Well regarded'] : null);
        }

        return ['score' => $score, 'rated' => $rated, 'completed' => $completed, 'badge' => $badge];
    }
}
