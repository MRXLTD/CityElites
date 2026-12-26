<?php

namespace App\Domain\Stats;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How the club is doing, counted from our own tables (user decision
 * 2026-12-25): who finds us, applies, books, comes and comes back. For one
 * period and, to compare, the same time before it.
 */
final class Statistics
{
    public const PERIODS = [30 => '30 days', 90 => '90 days', 365 => '12 months'];

    /** The steps from the application to a second booking. */
    public const STEPS = [
        'creator' => ['applied' => 'Applied', 'approved' => 'Approved', 'ready' => 'Finished the first setup', 'asked' => 'First request', 'booked' => 'First booking', 'visited' => 'First visit', 'again' => 'Booked again'],
        'brand' => ['applied' => 'Registered', 'approved' => 'Approved', 'ready' => 'Finished the first setup', 'asked' => 'First invitation online', 'booked' => 'First booking', 'visited' => 'First visit', 'again' => 'Booked again'],
    ];

    public readonly Carbon $from;

    public readonly Carbon $before;

    private readonly Carbon $to;

    public function __construct(public readonly int $days)
    {
        $this->to = now()->addDay()->startOfDay();
        $this->from = $this->to->copy()->subDays($days);
        $this->before = $this->from->copy()->subDays($days);
    }

    /** @return list<array{key: string, label: string, help: string, now: int, before: int}> */
    public function figures(): array
    {
        $rows = [];
        foreach (self::measures() as $key => [$label, $help]) {
            $rows[] = ['key' => $key, 'label' => $label, 'help' => $help, 'now' => $this->total($key, $this->from, $this->to), 'before' => $this->total($key, $this->before, $this->from)];
        }

        return $rows;
    }

    /**
     * The same figures over time: a column for every day, week or month.
     *
     * @return array{columns: list<array{label: string, title: string}>, rows: array<string, list<int>>}
     */
    public function series(): array
    {
        $columns = $this->columns();
        $rows = [];
        foreach (array_diff(array_keys(self::measures()), ['active']) as $key) {
            $byDay = $this->query($key, $this->from, $this->to)->selectRaw($key === 'site' ? 'day::date as d, sum(count) as n' : self::column($key).'::date as d, count(*) as n')->groupByRaw('1')->pluck('n', 'd');
            $rows[$key] = array_map(fn (array $c) => (int) $byDay->filter(fn ($n, $d) => $d >= $c['from'] && $d <= $c['to'])->sum(), $columns);
        }
        // Whoever comes on several days of a week is one person.
        $rows['active'] = array_map(fn (array $c) => (int) DB::table('member_days')->whereBetween('day', [$c['from'], $c['to']])->distinct()->count('user_id'), $columns);

        return ['columns' => array_map(fn (array $c) => ['label' => $c['label'], 'title' => $c['title']], $columns), 'rows' => array_replace(array_fill_keys(array_keys(self::measures()), []), $rows)];
    }

    /**
     * How far those got who applied in this period.
     *
     * @return list<array{label: string, count: int}>
     */
    public function path(string $type): array
    {
        $applied = DB::table('membership_requests as r')->where('r.type', $type)->whereBetween('r.created_at', [$this->from, $this->to]);
        $profile = $type === 'brand' ? 'brand_profiles' : 'influencer_profiles';
        $column = $type === 'brand' ? 'brand_profile_id' : 'influencer_profile_id';
        // Accounts, each once, with what they have done so far.
        $people = (clone $applied)->whereNotNull('r.user_id')->join('users as u', 'u.id', '=', 'r.user_id')->leftJoin("{$profile} as p", 'p.user_id', '=', 'u.id')
            ->selectRaw("u.id, max(case when r.status = 'approved' then 1 else 0 end) as approved, max(case when u.setup_completed_at is not null then 1 else 0 end) as ready")
            ->selectRaw($type === 'brand'
                ? '(select count(*) from offers o join campaigns c on c.id = o.campaign_id where c.brand_profile_id = max(p.id)) as asked'
                : "(select count(*) from collaborations b where b.{$column} = max(p.id)) as asked")
            ->selectRaw("(select count(*) from collaborations b where b.{$column} = max(p.id) and b.confirmed_at is not null) as booked")
            ->selectRaw("(select count(*) from collaborations b where b.{$column} = max(p.id) and b.checked_in_at is not null) as visited")
            ->groupBy('u.id')->get();
        $counts = [
            'applied' => (clone $applied)->count(),
            'approved' => (clone $applied)->where('r.status', 'approved')->count(),
            'ready' => $people->where('ready', '>', 0)->count(),
            'asked' => $people->where('asked', '>', 0)->count(),
            'booked' => $people->where('booked', '>', 0)->count(),
            'visited' => $people->where('visited', '>', 0)->count(),
            'again' => $people->where('booked', '>', 1)->count(),
        ];

        return array_values(array_map(fn (string $key, string $label) => ['label' => $label, 'count' => (int) $counts[$key]], array_keys(self::STEPS[$type]), self::STEPS[$type]));
    }

    /** Of the members who used the app in the time before, how many did so again. @return array{before: int, again: int} */
    public function returning(): array
    {
        $before = $this->people($this->before, $this->from);

        return ['before' => $before->count(), 'again' => $before->intersect($this->people($this->from, $this->to))->count()];
    }

    /** Where visits to the website began. @return list<array{label: string, count: int}> the busiest first */
    public function places(): array
    {
        $found = DB::table('site_days')->where('day', '>=', $this->from->toDateString())->groupBy('kind')->selectRaw('kind, sum(count) as n')->pluck('n', 'kind');

        return collect(Usage::PLACES)->map(fn (string $label, string $kind) => ['label' => $label, 'count' => (int) ($found[$kind] ?? 0)])->sortByDesc('count')->values()->all();
    }

    /** @return array<string, array{0: string, 1: string}> key => name, what it counts */
    private static function measures(): array
    {
        return [
            'site' => ['Website visits', 'Times somebody who isn’t signed in opened the website'],
            'applied' => ['Applications', 'Creators who applied and brands that registered'],
            'requests' => ['Requests', 'Places creators asked for, and creators brands invited'],
            'booked' => ['Bookings', 'Confirmed'],
            'visits' => ['Visits', 'Checked in at the door'],
            'active' => ['Members using it', 'Creators and people of brands who opened the app'],
        ];
    }

    private static function column(string $key): string
    {
        return ['applied' => 'created_at', 'requests' => 'created_at', 'booked' => 'confirmed_at', 'visits' => 'checked_in_at'][$key];
    }

    private function query(string $key, Carbon $from, Carbon $to): Builder
    {
        return match ($key) {
            'site' => DB::table('site_days')->where('day', '>=', $from->toDateString())->where('day', '<', $to->toDateString()),
            'applied' => DB::table('membership_requests')->where('created_at', '>=', $from)->where('created_at', '<', $to),
            default => DB::table('collaborations')->where(self::column($key), '>=', $from)->where(self::column($key), '<', $to),
        };
    }

    private function total(string $key, Carbon $from, Carbon $to): int
    {
        return (int) match ($key) {
            'site' => $this->query($key, $from, $to)->sum('count'),
            'active' => $this->people($from, $to)->count(),
            default => $this->query($key, $from, $to)->count(),
        };
    }

    /** @return Collection<int, int> */
    private function people(Carbon $from, Carbon $to): Collection
    {
        return DB::table('member_days')->where('day', '>=', $from->toDateString())->where('day', '<', $to->toDateString())->distinct()->pluck('user_id');
    }

    /** @return list<array{from: string, to: string, label: string, title: string}> */
    private function columns(): array
    {
        $out = [];
        if ($this->days > 180) {
            for ($m = $this->from->copy()->startOfMonth(); $m->lt($this->to); $m = $m->copy()->addMonth()) {
                $first = $m->lt($this->from) ? $this->from : $m;
                $out[] = ['from' => $first->toDateString(), 'to' => $m->copy()->endOfMonth()->toDateString(), 'label' => $m->format('M'), 'title' => $m->format('F Y')];
            }

            return $out;
        }
        $step = $this->days > 45 ? 7 : 1;
        for ($d = $this->from->copy(); $d->lt($this->to); $d = $d->copy()->addDays($step)) {
            $last = $d->copy()->addDays($step - 1);
            $last = $last->gte($this->to) ? $this->to->copy()->subDay() : $last;
            $out[] = ['from' => $d->toDateString(), 'to' => $last->toDateString(), 'label' => $d->format('j M'), 'title' => $step === 1 ? $d->format('l j F') : $d->format('j M').' to '.$last->format('j M')];
        }

        return $out;
    }
}
