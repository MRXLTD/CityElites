<?php

namespace App\Domain\Collaboration;

use App\Models\BrandProfile;
use App\Models\InfluencerProfile;

/**
 * A member's status: Member, Insider, Club or City Elite (user decision
 * 2026-12-18). A rating counts once both sides have rated or the 14 days for it
 * are over; four stars and more are positive (user decision 2026-12-25).
 * Every rule of a status must hold when it is reached; from then on it stays,
 * whatever comes after (`status_reached`; user decision 2026-12-30). Members never
 * see the percentage; the app words the status. An admin may fix a creator's status
 * (`influencer_profiles.status_override`), also a lower one; it then holds
 * until they set it back to automatic. `earned` is what was reached.
 *
 * @phpstan-type Rating array{positive: bool, partner: int}
 */
final class Reputation
{
    public const POSITIVE_STARS = 4;

    /** A brand's average is shown from this many ratings on; before that it is new. */
    public const BRAND_RATINGS_SHOWN = 3;

    /** Lowest to highest. */
    public const STATUSES = ['member', 'insider', 'club', 'city_elite'];

    public const LABELS = ['member' => 'Member', 'insider' => 'Insider', 'club' => 'Club', 'city_elite' => 'City Elite'];

    /**
     * What each status asks for: counted collaborations, share rated
     * positively (%), different partners (brands for a creator, creators for
     * a brand), and no no-show in the last N months.
     */
    public const RULES = [
        'insider' => ['rated' => 5, 'score' => 80, 'partners' => 0, 'no_show_months' => null],
        'club' => ['rated' => 15, 'score' => 88, 'partners' => 5, 'no_show_months' => null],
        'city_elite' => ['rated' => 30, 'score' => 95, 'partners' => 10, 'no_show_months' => 12],
    ];

    /** @return array{status: string, earned: string, set_by_admin: bool, score: int|null, rated: int, partners: int, completed: int, badge: array{tier: string, label: string}|null} */
    public static function forCreator(InfluencerProfile $p): array
    {
        $rated = Collaboration::query()->where('influencer_profile_id', $p->id)->ratedBy('brand')
            ->get(['brand_profile_id', 'brand_rates_creator'])
            ->map(fn (Collaboration $c) => [
                'positive' => (bool) $c->brand_rates_creator,
                'partner' => (int) $c->brand_profile_id,
            ]);
        $completed = Collaboration::query()->where('influencer_profile_id', $p->id)->where('status', Status::Completed->value)->visits()->count();
        $noShows = Collaboration::query()->where('influencer_profile_id', $p->id)->where('status', Status::NoShow->value)
            ->whereHas('slot', fn ($q) => $q->where('starts_at', '>=', now()->subMonths(12)))->count();
        // Three late cancellations within a year weigh as one no-show (user decision 2026-12-25).
        $noShows += intdiv(self::lateCancels('influencer', $p->id), (int) config('collaboration.late_cancels_per_no_show'));

        $now = self::standing($rated->values()->all(), $completed, $noShows);
        $reached = max(self::rank($now['status']), (int) $p->status_reached);
        $standing = self::withOverride(['status' => self::STATUSES[$reached]] + $now, $p->status_override);
        self::remember($p, $standing['status'], $reached);

        return $standing;
    }

    /**
     * The status as a number on the profile, for what has to sort or filter
     * many creators: the Club, requests, waitlists, who sees an invitation.
     * Whoever works a status out leaves it there; `statuses:refresh` does it
     * for everybody once a day, because time alone can change it. Beside it the
     * highest one ever earned.
     */
    private static function remember(InfluencerProfile $p, string $status, int $reached): void
    {
        $now = ['status_rank' => self::rank($status), 'status_reached' => $reached];
        if ($p->exists && ((int) $p->status_rank !== $now['status_rank'] || (int) $p->status_reached !== $reached)) {
            InfluencerProfile::query()->whereKey($p->id)->toBase()->update($now);
            $p->forceFill($now)->syncOriginalAttributes(['status_rank', 'status_reached']);
        }
    }

    public static function rank(string $status): int
    {
        return (int) array_search($status, self::STATUSES, true);
    }

    /** "Club members and City Elite", for what a brand keeps for a status and above. */
    public static function andUp(string $status): string
    {
        return $status === 'city_elite' ? w('City Elite only') : w('{labels} and up', ['labels' => w(self::LABELS[$status])]);
    }

    /**
     * Which of these creators are City Elite: their photo wears the
     * crown wherever it appears (user decision 2026-12-23). Made for lists:
     * only creators with enough rated collaborations are worked out in full.
     *
     * @param  iterable<int|null>  $creatorIds  influencer profile ids
     * @return array<int, bool> by profile id
     */
    public static function elite(iterable $creatorIds): array
    {
        $ids = collect($creatorIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }
        $rated = Collaboration::query()->whereIn('influencer_profile_id', $ids)->ratedBy('brand')
            ->groupBy('influencer_profile_id')->selectRaw('influencer_profile_id, count(*) as n')->pluck('n', 'influencer_profile_id');
        return InfluencerProfile::query()->findMany($ids)->mapWithKeys(function (InfluencerProfile $p) use ($rated) {
            $elite = in_array($p->status_override, self::STATUSES, true)
                ? $p->status_override === 'city_elite'
                : (int) $p->status_reached === self::rank('city_elite')
                    || (($rated[$p->id] ?? 0) >= self::RULES['city_elite']['rated'] && self::forCreator($p)['status'] === 'city_elite');

            return [(int) $p->id => $elite];
        })->all();
    }

    /**
     * The rules' result, then an admin's fixed status on top (an unknown
     * value is ignored).
     *
     * @param  array{status: string, score: int|null, rated: int, partners: int, completed: int, badge: array{tier: string, label: string}|null}  $standing
     * @return array{status: string, earned: string, set_by_admin: bool, score: int|null, rated: int, partners: int, completed: int, badge: array{tier: string, label: string}|null}
     */
    public static function withOverride(array $standing, ?string $override): array
    {
        $earned = $standing['status'];
        $fixed = in_array($override, self::STATUSES, true);
        $status = $fixed ? $override : $earned;

        return ['status' => $status, 'earned' => $earned, 'set_by_admin' => $fixed] + array_merge($standing, [
            'badge' => $status === 'member' ? null : ['tier' => $status, 'label' => w(self::LABELS[$status])],
        ]);
    }

    /**
     * What a brand has done, from the same counted collaborations seen from the
     * creators' side. Brands have stars and no status (user decision 2026-12-25).
     *
     * @return array{score: int|null, rated: int, partners: int, completed: int}
     */
    public static function forBrand(BrandProfile $p): array
    {
        $rated = Collaboration::query()->where('brand_profile_id', $p->id)->ratedBy('creator')
            ->get(['influencer_profile_id', 'creator_rates_brand'])
            ->map(fn (Collaboration $c) => [
                'positive' => (bool) $c->creator_rates_brand,
                'partner' => (int) $c->influencer_profile_id,
            ]);
        $completed = Collaboration::query()->where('brand_profile_id', $p->id)->where('status', Status::Completed->value)->visits()->count();
        $figures = self::standing($rated->values()->all(), $completed);

        return ['score' => $figures['score'], 'rated' => $figures['rated'], 'partners' => $figures['partners'], 'completed' => $figures['completed']];
    }

    /** Confirmed bookings this side called off within the last 24 hours before the visit, in the last 12 months. */
    public static function lateCancels(string $party, int $profileId): int
    {
        return Collaboration::query()->where($party === 'brand' ? 'brand_profile_id' : 'influencer_profile_id', $profileId)
            ->where('late_cancel', true)->where('cancelled_by', $party)->where('cancelled_at', '>=', now()->subMonths(12))->count();
    }

    /**
     * What creators gave a brand, on average, as members read it: "4.9/5".
     * Null until there are three ratings: the brand is new (user decision 2026-12-25).
     *
     * @return array{average: float|null, count: int, label: string|null}
     */
    public static function brandRating(BrandProfile $p): array
    {
        $stars = Collaboration::query()->where('brand_profile_id', $p->id)->ratedBy('creator')->whereNotNull('creator_stars')->pluck('creator_stars');
        $average = $stars->count() >= self::BRAND_RATINGS_SHOWN ? round((float) $stars->avg(), 1) : null;

        return ['average' => $average, 'count' => $stars->count(), 'label' => $average === null ? null : self::outOfFive($average)];
    }

    /** "4.7/5", and "5/5" for a whole number: never "5.0" (user decision 2026-12-26). */
    public static function outOfFive(float $average): string
    {
        return round($average, 1).'/5';
    }

    /**
     * What other members may see of a member's standing: the status, never
     * that an admin set it or what the rules would give.
     *
     * @param  array<string, mixed>  $standing
     * @return array{status: string, label: string, score: int|null, rated: int, partners: int, completed: int, badge: array{tier: string, label: string}|null}
     */
    public static function forMembers(array $standing): array
    {
        $standing['label'] = self::words($standing);
        unset($standing['earned'], $standing['set_by_admin']);

        return $standing;
    }

    /**
     * What members see of a brand, in the shape of a creator's standing: never a status.
     *
     * @return array{status: null, label: null, score: int|null, rated: int, partners: int, completed: int, badge: null}
     */
    public static function brandForMembers(BrandProfile $p): array
    {
        return ['status' => null, 'label' => null, 'badge' => null] + self::forBrand($p);
    }

    /** The status as members read it. */
    public static function member(string $status): string
    {
        return ['insider' => 'an Insider Member', 'club' => 'a Club Member', 'city_elite' => 'an Elite Member'][$status] ?? 'a Member';
    }

    public static function words(array $standing): string
    {
        return $standing['label'] ?? w(self::LABELS[$standing['status'] ?? 'member'] ?? 'Member');
    }

    /**
     * @param  list<Rating|bool>  $ratings  counted collaborations (a bare bool = positive or not, from one partner)
     * @return array{status: string, score: int|null, rated: int, partners: int, completed: int, badge: array{tier: string, label: string}|null}
     */
    public static function standing(array $ratings, int $completed, int $recentNoShows = 0): array
    {
        $ratings = array_map(fn ($r) => is_bool($r) ? ['positive' => $r, 'partner' => 0] : $r, $ratings);
        $rated = count($ratings);
        $score = $rated ? (int) floor(count(array_filter($ratings, fn ($r) => $r['positive'])) / $rated * 100) : null;
        $partners = count(array_unique(array_filter(array_column($ratings, 'partner'))));

        $status = 'member';
        foreach (self::RULES as $name => $rule) {
            $ok = $rated >= $rule['rated'] && $score !== null && $score >= $rule['score'] && $partners >= $rule['partners']
                && ($rule['no_show_months'] === null || $recentNoShows === 0);
            if (! $ok) {
                break;
            }
            $status = $name;
        }

        return [
            'status' => $status,
            'score' => $score,
            'rated' => $rated,
            'partners' => $partners,
            'completed' => $completed,
            // The seal beside a name: from Insider up.
            'badge' => $status === 'member' ? null : ['tier' => $status, 'label' => w(self::LABELS[$status])],
        ];
    }

    /**
     * The way from a creator's status to the next one, for a bar without numbers on their own
     * profile (user decision 2026-12-30): how far they are with whatever is furthest behind,
     * counted from where their present status begins. Never full before the next one is theirs:
     * how they were rated and a no-show count as well, and the bar does not say so.
     *
     * @return array{from: string, to: string, share: int}|null null: the highest there is
     */
    public static function next(InfluencerProfile $p): ?array
    {
        $now = self::forCreator($p);
        $to = self::STATUSES[self::rank($now['status']) + 1] ?? null;
        if ($to === null) {
            return null;
        }
        $begin = self::RULES[$now['status']] ?? ['rated' => 0, 'partners' => 0];
        $parts = [];
        foreach (['rated', 'partners'] as $what) {
            $way = self::RULES[$to][$what] - $begin[$what];
            $parts[] = $way > 0 ? ($now[$what] - $begin[$what]) / $way : 1;
        }

        return ['from' => w(self::LABELS[$now['status']]), 'to' => w(self::LABELS[$to]), 'share' => (int) round(max(0, min(0.95, ...$parts)) * 100)];
    }

    /** True when $status is at least $min. */
    public static function atLeast(string $status, string $min): bool
    {
        return array_search($status, self::STATUSES, true) >= array_search($min, self::STATUSES, true);
    }
}
