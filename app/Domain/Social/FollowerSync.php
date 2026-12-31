<?php

namespace App\Domain\Social;

use App\Models\BrandProfile;
use App\Models\InfluencerSocial;
use App\Models\SocialLookup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Keeps influencer_social_accounts.following_count true. The crawled number
 * is the only one there is (nobody can type one): a new handle starts from
 * its last good reading or 0 (knownCount, via the model), is overwritten
 * when found (apply) and zeroed when the platform says the account does not
 * exist or hides its count. A transient failure or a block never changes a
 * number. A platform the crawler cannot reach right now keeps what it had.
 */
class FollowerSync
{
    /** @var array<string,int> unix ms of the last fetch per platform (pacing) */
    private array $lastFetch = [];

    public function __construct(private FollowerSources $sources) {}

    public function isCrawled(string $platform): bool
    {
        return $this->sources->supports($platform);
    }

    /**
     * The count a newly saved handle starts with: the crawler's last good
     * reading of it, else 0. Nobody types follower numbers.
     *
     * @return array{0:int,1:?Carbon} count and when it was verified
     */
    public function knownCount(string $platform, string $username): array
    {
        $handle = Handle::normalize($platform, $username);
        $lookup = $handle ? SocialLookup::where(['platform' => $platform, 'handle' => $handle, 'status' => 'ok'])->first() : null;

        return $lookup ? [min((int) $lookup->followers, 2147483647), $lookup->checked_at] : [0, null];
    }

    /**
     * Crawl every handle of one creator now: after signup and after any
     * profile save. Ignores the daily freshness and the not-found back-off
     * (the creator may just have fixed or opened the account), but a handle
     * checked in the last 15 minutes is reused, and a creator can trigger
     * this at most `immediate_per_hour` times an hour.
     */
    public function crawlCreator(int $profileId): void
    {
        $this->crawl('creator:'.$profileId, InfluencerSocial::where('influencer_profile_id', $profileId)->get(['platform', 'username'])->map(fn (InfluencerSocial $a) => ['platform' => (string) $a->platform, 'username' => (string) $a->username])->all());
    }

    /** The same for a brand's accounts (user decision 2026-12-30): their counts are read where they are shown, see `counts()`. */
    public function crawlBrand(int $profileId): void
    {
        $this->crawl('brand:'.$profileId, BrandProfile::query()->find($profileId)?->socials ?? []);
    }

    /**
     * What is known of these accounts, in their order; null: not counted yet, or it cannot be.
     *
     * @param  array<int, array{platform: string, username: string}>  $handles
     * @return list<array{platform: string, username: string, followers: int|null}>
     */
    public static function counts(array $handles): array
    {
        $known = collect($handles)->map(fn (array $h) => ['platform' => (string) $h['platform'], 'username' => (string) $h['username'], 'handle' => Handle::normalize((string) $h['platform'], (string) $h['username'])]);
        $found = SocialLookup::query()->where('status', 'ok')->whereIn('handle', $known->pluck('handle')->filter()->unique()->all())->get()->keyBy(fn (SocialLookup $l) => $l->platform.' '.$l->handle);

        return $known->map(fn (array $h) => ['platform' => $h['platform'], 'username' => $h['username'], 'followers' => ($l = $found->get($h['platform'].' '.$h['handle'])) === null ? null : (int) $l->followers])->values()->all();
    }

    /** @param  array<int, array{platform: string, username: string}>  $handles */
    private function crawl(string $whose, array $handles): void
    {
        if (! $handles || ! $this->sources->platforms()
            || ! RateLimiter::attempt('socials:'.$whose, (int) config('socials.immediate_per_hour'), fn () => true, 3600)) {
            return;
        }

        foreach ($handles as $account) {
            $platform = $account['platform'];
            if (! $this->isCrawled($platform)) {
                continue;
            }
            $handle = Handle::normalize($platform, $account['username']);
            if (! $handle) {
                $this->clear($platform, $account['username']);

                continue;
            }
            $lookup = SocialLookup::where(['platform' => $platform, 'handle' => $handle])->first();
            if ($lookup && $lookup->checked_at->gt(now()->subMinutes(15))) {
                $this->apply($lookup);

                continue;
            }
            if (! $this->withinDailyLimit($platform) || (PageClient::usesProxy($platform) && ! PageClient::proxyReachable())) {
                continue; // the nightly run picks it up
            }

            try {
                $this->lookup($platform, $handle);
            } catch (FetchFailed $e) {
                Log::warning('socials: creator crawl failed', ['platform' => $platform, 'kind' => $e->kind, 'why' => $e->getMessage()]);
            }
        }
    }

    /**
     * Look these handles up now (an admin asked, or a join request came in),
     * within each platform's daily limit. A handle checked in the last 15
     * minutes is not fetched again.
     *
     * @param  array<int, array{platform: string, username: string}>  $handles
     * @return array<string, string> platform => what happened, in words
     */
    public function lookupHandles(array $handles): array
    {
        $out = [];
        foreach ($handles as $h) {
            $platform = (string) $h['platform'];
            $handle = $this->isCrawled($platform) ? Handle::normalize($platform, (string) $h['username']) : null;
            if (! $handle) {
                $out[$platform] = $this->isCrawled($platform) ? 'not a valid handle' : 'not crawled right now';

                continue;
            }
            $lookup = SocialLookup::where(['platform' => $platform, 'handle' => $handle])->first();
            if ($lookup && $lookup->checked_at->gt(now()->subMinutes(15))) {
                $this->apply($lookup);
            } elseif (! $this->withinDailyLimit($platform)) {
                $out[$platform] = 'today\'s limit is used up';

                continue;
            } elseif (PageClient::usesProxy($platform) && ! PageClient::proxyReachable()) {
                $out[$platform] = 'the proxy is offline';

                continue;
            } else {
                try {
                    $lookup = $this->lookup($platform, $handle);
                } catch (FetchFailed $e) {
                    $out[$platform] = 'failed: '.$e->getMessage();

                    continue;
                }
            }
            $out[$platform] = $lookup->status === 'ok' ? number_format((int) $lookup->followers).' followers' : 'not found, or the count is hidden';
        }

        return $out;
    }

    /** Defer a creator crawl until after the response (signup, profile saves). */
    public static function afterResponse(?int $profileId): void
    {
        if ($profileId) {
            defer(fn () => app(self::class)->crawlCreator($profileId));
        }
    }

    /** The same for a brand that has saved its accounts. */
    public static function afterBrandResponse(?int $profileId): void
    {
        if ($profileId) {
            defer(fn () => app(self::class)->crawlBrand($profileId));
        }
    }

    /**
     * The nightly pass: stalest handles first, within each platform's daily limit.
     *
     * @return array{checked:int,updated:int,not_found:int,failed:int,skipped:int,stopped:array<string,string>}
     */
    public function run(int $limit = 500, ?string $only = null, ?bool $proxied = null): array
    {
        $out = ['checked' => 0, 'updated' => 0, 'not_found' => 0, 'failed' => 0, 'skipped' => 0, 'stopped' => []];
        $platforms = $only ? array_intersect([$only], $this->sources->platforms()) : $this->sources->platforms();
        // proxied true/false: only the platforms that go (or don't go) through the proxy.
        if ($proxied !== null) {
            $platforms = array_filter($platforms, fn ($p) => PageClient::usesProxy($p) === $proxied);
        }
        if (! $platforms) {
            return $out;
        }
        foreach ($platforms as $p) {
            if (PageClient::usesProxy($p) && ! PageClient::proxyReachable()) {
                $out['stopped'][$p] = 'Proxy/relay offline';
            }
        }
        $platforms = array_values(array_diff($platforms, array_keys($out['stopped'])));
        if (! $platforms) {
            return $out;
        }

        // Members' accounts alone: an application is counted when it comes in.
        $creators = DB::table('influencer_social_accounts as s')->join('influencer_profiles as p', 'p.id', '=', 's.influencer_profile_id')->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('u.account_status', '>=', 2)->select('s.platform', 's.username');
        $brands = DB::table('brand_profiles as b')->join('users as u', 'u.id', '=', 'b.user_id')->crossJoin(DB::raw("jsonb_array_elements(coalesce(b.socials, '[]')::jsonb) as x"))
            ->whereNotNull('b.approved_at')->selectRaw("x->>'platform' as platform, x->>'username' as username");
        $rows = DB::query()->fromSub($creators->unionAll($brands), 'a')
            ->leftJoin('social_lookups as l', fn ($j) => $j->on('l.platform', '=', 'a.platform')->whereRaw('l.handle = lower(a.username)'))
            ->whereIn('a.platform', $platforms)
            ->where(function ($q) use ($platforms) {
                $q->whereNull('l.id');
                foreach ($platforms as $p) { // each platform's own freshness (paid sources refresh less often)
                    $q->orWhere(fn ($w) => $w->where('a.platform', $p)->where('l.checked_at', '<', now()->subHours(FollowerSources::freshHours($p))));
                }
            })
            ->where(fn ($q) => $q->whereNull('l.retry_after')->orWhere('l.retry_after', '<=', now()))
            ->groupBy('a.platform', DB::raw('lower(a.username)'))
            ->orderByRaw('min(l.checked_at) asc nulls first')
            ->limit($limit)
            ->selectRaw('a.platform, lower(a.username) as handle')
            ->get();

        foreach ($rows as $row) {
            $platform = $row->platform;
            if (isset($out['stopped'][$platform])) {
                continue;
            }
            $handle = Handle::normalize($platform, $row->handle);
            if (! $handle) {
                $this->clear($platform, $row->handle);

                continue;
            }
            if (! $this->withinDailyLimit($platform)) {
                $out['skipped']++;

                continue;
            }

            $this->pace($platform);
            try {
                $lookup = $this->lookup($platform, $handle);
                $out['checked']++;
                $lookup->status === 'ok' ? $out['updated']++ : $out['not_found']++;
            } catch (FetchFailed $e) {
                if ($e->stopsRun()) {
                    $out['stopped'][$platform] = $e->getMessage();
                    Log::warning('socials: platform stopped for this run', ['platform' => $platform, 'why' => $e->getMessage()]);
                } else {
                    $out['failed']++;
                }
            }
        }

        return $out;
    }

    /** Fetch, record and apply. Rethrows failures other than not-found. */
    private function lookup(string $platform, string $handle): SocialLookup
    {
        $fetcher = $this->sources->for($platform);
        $lookup = SocialLookup::firstOrNew(['platform' => $platform, 'handle' => $handle]);
        $this->countFetch($platform);

        try {
            $count = $fetcher->read($handle)->count();
            $lookup = $this->record($platform, $handle, ['followers' => $count, 'status' => 'ok', 'error' => null, 'failures' => 0, 'checked_at' => now(), 'retry_after' => null]);
            $this->apply($lookup);
        } catch (FetchFailed $e) {
            if ($e->stopsRun()) {
                throw $e; // a block says nothing about this handle: record nothing
            }
            $notFound = $e->kind === FetchFailed::NOT_FOUND;
            $failures = (int) $lookup->failures + 1;
            $lookup = $this->record($platform, $handle, [
                'status' => $notFound ? 'not_found' : 'error',
                'followers' => $notFound ? null : $lookup->followers,
                'error' => mb_substr($e->getMessage(), 0, 255),
                'failures' => $failures,
                'checked_at' => now(),
                'retry_after' => $notFound ? now()->addDays(min(2 ** ($failures - 1), 30)) : now()->addHours(6),
            ]);
            if (! $notFound) {
                throw $e;
            }
            $this->apply($lookup);
        }

        return $lookup;
    }

    /** Two saves shortly after each other count the same new handle at the same time: the second finds the first one's row. */
    private function record(string $platform, string $handle, array $found): SocialLookup
    {
        return SocialLookup::query()->updateOrCreate(['platform' => $platform, 'handle' => $handle], $found);
    }

    /** Write a lookup onto every account using that handle (query update: fires no model events). */
    private function apply(SocialLookup $lookup): void
    {
        $values = match ($lookup->status) {
            'ok' => ['following_count' => min((int) $lookup->followers, 2147483647), 'verified_at' => $lookup->checked_at],
            'not_found' => ['following_count' => 0, 'verified_at' => null],
            default => null,
        };
        if ($values === null) {
            return;
        }

        InfluencerSocial::query()
            ->where('platform', $lookup->platform)
            ->whereRaw('lower(username) = ?', [$lookup->handle])
            ->update($values);
    }

    /** A handle that cannot be a real one is never looked up, so it has no followers either (an old number stayed for months). */
    private function clear(string $platform, string $username): void
    {
        InfluencerSocial::query()
            ->where('platform', $platform)
            ->whereRaw('lower(username) = ?', [strtolower($username)])
            ->where('following_count', '>', 0)
            ->update(['following_count' => 0, 'verified_at' => null]);
    }

    private function withinDailyLimit(string $platform): bool
    {
        return (int) Cache::get($this->counterKey($platform), 0) < $this->sources->dailyLimit($platform);
    }

    private function countFetch(string $platform): void
    {
        Cache::add($this->counterKey($platform), 0, now()->endOfDay());
        Cache::increment($this->counterKey($platform));
    }

    private function counterKey(string $platform): string
    {
        return 'socials:fetches:'.$platform.':'.now()->toDateString();
    }

    private function pace(string $platform): void
    {
        $delay = (int) config('socials.delay_ms');
        $now = (int) (microtime(true) * 1000);
        $wait = isset($this->lastFetch[$platform]) ? $this->lastFetch[$platform] + $delay - $now : 0;
        if ($wait > 0) {
            usleep($wait * 1000);
        }
        $this->lastFetch[$platform] = (int) (microtime(true) * 1000);
    }
}
