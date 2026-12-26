<?php

namespace App\Domain\Collaboration;

use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Visit;
use Illuminate\Support\Carbon;

/**
 * A member's status: Member, Insider, Club or City Elite (user decision
 * 2026-12-18). A rating counts once both sides have rated or the 14 days for it
 * are over; four stars and more are positive (user decision 2026-12-25).
 * Every rule of a status must hold, and the status is worked out afresh each
 * time, so it can go down as well as up. Members never see the percentage;
 * the app words the status. An admin may fix a creator's status
 * (`influencer_profiles.status_override`); it then holds, whatever the rules
 * say, until they set it back to automatic. `earned` keeps what the rules say.
 * Brands have their own levels, kept in the database (`BrandLevel`).
 *
 * @phpstan-type Rating array{positive: bool, partner: int, at: Carbon|null}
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
     * a brand), no no-show in the last N months, and a counted collaboration
     * in the last N months.
     */
    public const RULES = [
        'insider' => ['rated' => 5, 'score' => 80, 'partners' => 0, 'no_show_months' => null, 'active_months' => null],
        'club' => ['rated' => 15, 'score' => 88, 'partners' => 5, 'no_show_months' => null, 'active_months' => null],
        'city_elite' => ['rated' => 30, 'score' => 95, 'partners' => 10, 'no_show_months' => 12, 'active_months' => 6],
    ];

    /** @return array{status: string, earned: string, set_by_admin: bool, score: int|null, rated: int, partners: int, completed: int, badge: array{tier: string, label: string}|null} */
    public static function forCreator(InfluencerProfile $p): array
    {
        $legacy = Visit::with('application.campaign:id,brand_profile_id')
            ->whereHas('application', fn ($q) => $q->where('influencer_profile_id', $p->id))
            ->whereNotNull('brand_rated_influencer_at')->whereNotNull('influencer_rated_brand_at')->get()
            ->map(fn (Visit $v) => [
                'positive' => (bool) $v->brand_rated_influencer,
                'partner' => (int) $v->application?->campaign?->brand_profile_id,
                'at' => self::later($v->brand_rated_influencer_at, $v->influencer_rated_brand_at),
            ]);
        $v2 = Collaboration::query()->where('influencer_profile_id', $p->id)->ratedBy('brand')
            ->get(['brand_profile_id', 'brand_rates_creator', 'brand_rated_at', 'creator_rated_at'])
            ->map(fn (Collaboration $c) => [
                'positive' => (bool) $c->brand_rates_creator,
                'partner' => (int) $c->brand_profile_id,
                'at' => self::later($c->brand_rated_at, $c->creator_rated_at),
            ]);
        $completed = Collaboration::query()->where('influencer_profile_id', $p->id)->where('status', Status::Completed->value)->count()
            + $p->completedApplicationsCount();
        $noShows = Collaboration::query()->where('influencer_profile_id', $p->id)->where('status', Status::NoShow->value)
            ->whereHas('slot', fn ($q) => $q->where('starts_at', '>=', now()->subMonths(12)))->count();
        // Three late cancellations within a year weigh as one no-show (user decision 2026-12-25).
        $noShows += intdiv(self::lateCancels('influencer', $p->id), (int) config('collaboration.late_cancels_per_no_show'));

        $standing = self::withOverride(self::standing($legacy->concat($v2)->values()->all(), $completed, $noShows), $p->status_override);
        self::remember($p, $standing['status']);

        return $standing;
    }

    /**
     * The status as a number on the profile, for what has to sort or filter
     * many creators: the Club, requests, waitlists, who sees an invitation.
     * Whoever works a status out leaves it there; `statuses:refresh` does it
     * for everybody once a day, because time alone can change it.
     */
    private static function remember(InfluencerProfile $p, string $status): void
    {
        $rank = self::rank($status);
        if ($p->exists && (int) $p->status_rank !== $rank) {
            InfluencerProfile::query()->whereKey($p->id)->toBase()->update(['status_rank' => $rank]);
            $p->forceFill(['status_rank' => $rank])->syncOriginalAttribute('status_rank');
        }
    }

    public static function rank(string $status): int
    {
        return (int) array_search($status, self::STATUSES, true);
    }

    /** "Club members and City Elite", for what a brand keeps for a status and above. */
    public static function andUp(string $status): string
    {
        return $status === 'city_elite' ? 'City Elite only' : self::LABELS[$status].' and up';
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
        $legacy = Visit::query()->with('application:id,influencer_profile_id')
            ->whereHas('application', fn ($q) => $q->whereIn('influencer_profile_id', $ids))
            ->whereNotNull('brand_rated_influencer_at')->whereNotNull('influencer_rated_brand_at')->get()
            ->countBy(fn (Visit $v) => (int) $v->application?->influencer_profile_id);

        return InfluencerProfile::query()->findMany($ids)->mapWithKeys(function (InfluencerProfile $p) use ($rated, $legacy) {
            $elite = in_array($p->status_override, self::STATUSES, true)
                ? $p->status_override === 'city_elite'
                : ($rated[$p->id] ?? 0) + ($legacy[$p->id] ?? 0) >= self::RULES['city_elite']['rated'] && self::forCreator($p)['status'] === 'city_elite';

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
            'badge' => $status === 'member' ? null : ['tier' => $status, 'label' => self::LABELS[$status]],
        ]);
    }

    /**
     * A brand's level (`brand_levels`, changed in Admin → Brand levels) from
     * the same counted collaborations, seen from the creators' side: every
     * requirement of a level and of those below it must hold. An admin may fix
     * a brand's level (`brand_profiles.status_override`). `top` = the highest.
     *
     * @return array{status: string, earned: string, set_by_admin: bool, label: string, score: int|null, rated: int, partners: int, completed: int, badge: array{tier: string, label: string, top: bool}|null}
     */
    public static function forBrand(BrandProfile $p): array
    {
        $legacy = Visit::with('application:id,influencer_profile_id')
            ->whereHas('application.campaign', fn ($q) => $q->where('brand_profile_id', $p->id))
            ->whereNotNull('brand_rated_influencer_at')->whereNotNull('influencer_rated_brand_at')->get()
            ->map(fn (Visit $v) => [
                'positive' => (bool) $v->influencer_rated_brand,
                'partner' => (int) $v->application?->influencer_profile_id,
                'at' => self::later($v->brand_rated_influencer_at, $v->influencer_rated_brand_at),
            ]);
        $v2 = Collaboration::query()->where('brand_profile_id', $p->id)->ratedBy('creator')
            ->get(['influencer_profile_id', 'creator_rates_brand', 'brand_rated_at', 'creator_rated_at'])
            ->map(fn (Collaboration $c) => [
                'positive' => (bool) $c->creator_rates_brand,
                'partner' => (int) $c->influencer_profile_id,
                'at' => self::later($c->brand_rated_at, $c->creator_rated_at),
            ]);
        $figures = self::standing($legacy->concat($v2)->values()->all(), Collaboration::query()->where('brand_profile_id', $p->id)->where('status', Status::Completed->value)->count()
            + $p->completedCollaborationsCount());
        $latest = $legacy->concat($v2)->pluck('at')->filter()->max();

        $levels = BrandLevel::ladder();
        $earned = $levels->first();
        foreach ($levels->skip(1) as $level) {
            $ok = $figures['rated'] >= $level->min_rated && ($level->min_score === 0 || ($figures['score'] ?? -1) >= $level->min_score)
                && $figures['partners'] >= $level->min_partners
                && ($level->active_months === null || ($latest !== null && $latest->greaterThanOrEqualTo(now()->subMonths($level->active_months))))
                && ($level->no_cancel_months === null || ! self::brandCancelledSince($p, now()->subMonths($level->no_cancel_months)));
            if (! $ok) {
                break;
            }
            $earned = $level;
        }
        $fixed = $p->status_override ? $levels->firstWhere('key', $p->status_override) : null;
        $level = $fixed ?? $earned;

        return ['status' => $level->key ?? 'member', 'earned' => $earned->key ?? 'member', 'set_by_admin' => $fixed !== null, 'label' => $level->name ?? self::LABELS['member'], 'badge' => $level === null || $level->is($levels->first()) ? null : [
            'tier' => $level->key, 'label' => $level->name, 'top' => $level->is($levels->last()),
        ]] + $figures;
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
        $stars = Collaboration::query()->where('brand_profile_id', $p->id)->ratedBy('creator')->whereNotNull('creator_stars')->pluck('creator_stars')
            ->concat(Visit::query()->whereHas('application.campaign', fn ($q) => $q->where('brand_profile_id', $p->id))
                ->whereNotNull('brand_rated_influencer_at')->whereNotNull('influencer_rated_brand_at')->get()->map(fn (Visit $v) => $v->influencer_rated_brand ? 5 : 2));
        $average = $stars->count() >= self::BRAND_RATINGS_SHOWN ? round((float) $stars->avg(), 1) : null;

        return ['average' => $average, 'count' => $stars->count(), 'label' => $average === null ? null : number_format($average, 1).'/5'];
    }

    /** The brand itself called off a confirmed booking. */
    private static function brandCancelledSince(BrandProfile $p, Carbon $since): bool
    {
        return Collaboration::query()->where('brand_profile_id', $p->id)->where('status', Status::Cancelled->value)
            ->where('cancelled_by', 'brand')->whereNotNull('confirmed_at')->where('cancelled_at', '>=', $since)->exists();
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
     * What members see of a brand: what it has done, and no status while
     * brand statuses are off (`BrandLevel::shown()`); the apps then leave the
     * status out.
     *
     * @return array{status: string|null, label: string|null, score: int|null, rated: int, partners: int, completed: int, badge: array{tier: string, label: string}|null}
     */
    public static function brandForMembers(BrandProfile $p): array
    {
        $standing = self::forMembers(self::forBrand($p));

        return BrandLevel::shown() ? $standing : ['status' => null, 'label' => null, 'badge' => null] + $standing;
    }

    /** The status as members read it. */
    public static function words(array $standing): string
    {
        return $standing['label'] ?? self::LABELS[$standing['status'] ?? 'member'] ?? 'Member';
    }

    /**
     * @param  list<Rating|bool>  $ratings  counted collaborations (a bare bool = positive or not, from one partner, now)
     * @return array{status: string, score: int|null, rated: int, partners: int, completed: int, badge: array{tier: string, label: string}|null}
     */
    public static function standing(array $ratings, int $completed, int $recentNoShows = 0, ?Carbon $now = null): array
    {
        $now ??= now();
        $ratings = array_map(fn ($r) => is_bool($r) ? ['positive' => $r, 'partner' => 0, 'at' => $now] : $r, $ratings);
        $rated = count($ratings);
        $score = $rated ? (int) floor(count(array_filter($ratings, fn ($r) => $r['positive'])) / $rated * 100) : null;
        $partners = count(array_unique(array_filter(array_column($ratings, 'partner'))));
        $latest = collect($ratings)->pluck('at')->filter()->max();

        $status = 'member';
        foreach (self::RULES as $name => $rule) {
            $ok = $rated >= $rule['rated'] && $score !== null && $score >= $rule['score'] && $partners >= $rule['partners']
                && ($rule['no_show_months'] === null || $recentNoShows === 0)
                && ($rule['active_months'] === null || ($latest !== null && $latest->greaterThanOrEqualTo($now->copy()->subMonths($rule['active_months']))));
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
            'badge' => $status === 'member' ? null : ['tier' => $status, 'label' => self::LABELS[$status]],
        ];
    }

    /** True when $status is at least $min. */
    public static function atLeast(string $status, string $min): bool
    {
        return array_search($status, self::STATUSES, true) >= array_search($min, self::STATUSES, true);
    }

    private static function later(mixed $a, mixed $b): ?Carbon
    {
        $a = $a ? Carbon::parse($a) : null;
        $b = $b ? Carbon::parse($b) : null;

        return $a && $b ? ($a->greaterThan($b) ? $a : $b) : ($a ?? $b);
    }
}
