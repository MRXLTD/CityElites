<?php

namespace App\Domain\Collaboration;

use App\Domain\Identity\Languages;
use App\Domain\Trust\Blocks;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who fits an invitation, asked of all creators at once, also while a brand is
 * still writing it: how many there are, and the one change that would add the
 * most (user decision 2026-12-30). The same rules as EligibilityService.
 */
final class Reach
{
    /**
     * @param  list<int>  $niches
     * @param  list<string>  $languages
     * @param  list<string>  $platforms
     * @param  bool  $everyPlatform  the creator needs all of them, not only one
     */
    public function __construct(
        public readonly ?int $brandUserId,
        public readonly ?string $minStatus = null,
        public readonly array $niches = [],
        public readonly array $languages = [],
        public readonly array $platforms = [],
        public readonly bool $everyPlatform = true,
    ) {}

    public static function of(Offer $offer): self
    {
        $offer->loadMissing('niches', 'platforms', 'brandProfile');

        return new self(
            $offer->brandProfile?->user_id,
            $offer->min_status,
            $offer->niches->pluck('content_niche_id')->map(fn ($id) => (int) $id)->all(),
            array_values($offer->languages ?? []),
            $offer->platforms->pluck('platform')->all(),
            $offer->content !== null,
        );
    }

    /** Active creators who fit. @return Builder<InfluencerProfile> */
    public function creators(): Builder
    {
        return InfluencerProfile::query()->whereNotNull('profile_completed_at')
            ->whereHas('user', fn (Builder $u) => $u->where('account_type', 'influencer')->where('account_status', '>=', 2)->whereNull('suspended_at')->whereNull('paused_at'))
            ->whereNotIn('user_id', Blocks::around($this->brandUserId))
            ->when($this->minStatus !== null, fn (Builder $q) => $q->where('status_rank', '>=', Reputation::rank((string) $this->minStatus)))
            ->when($this->niches !== [], fn (Builder $q) => $q->whereHas('niches', fn (Builder $n) => $n->whereIn('content_niche_id', $this->niches)))
            // Who has not said which languages counts for every one.
            ->when($this->languages !== [], fn (Builder $q) => $q->where(fn (Builder $l) => $l
                ->whereRaw("COALESCE(jsonb_array_length(NULLIF(influencer_profiles.languages, 'null'::jsonb)), 0) = 0")
                ->orWhere(function (Builder $any) {
                    foreach ($this->languages as $code) {
                        $any->orWhereJsonContains('influencer_profiles.languages', $code);
                    }
                })))
            ->when($this->platforms !== [] && ! $this->everyPlatform, fn (Builder $q) => $q->whereHas('socials', fn (Builder $s) => $s->whereIn('platform', $this->platforms)))
            ->when($this->everyPlatform, function (Builder $q) {
                foreach ($this->platforms as $platform) {
                    $q->whereHas('socials', fn (Builder $s) => $s->where('platform', $platform));
                }
            });
    }

    public function count(): int
    {
        return $this->creators()->count();
    }

    /**
     * The one change that adds the most members, in words ready to show; null when
     * none does.
     *
     * @return array{change: string, value: string|null, count: int, words: string}|null
     */
    public function best(): ?array
    {
        $tries = [];
        if ($this->minStatus !== null) {
            $below = Reputation::STATUSES[max(0, Reputation::rank($this->minStatus) - 1)];
            $tries[] = ['status', $below === 'member' ? null : $below, $below === 'member' ? w('Open to every status') : w('With {andUp}', ['andUp' => Reputation::andUp($below)]), $this->with(minStatus: $below === 'member' ? null : $below)];
        }
        if ($this->languages !== []) {
            // The language most of the others make content in, and no language at all.
            $more = $this->with(languages: [])->creators()->whereNotNull('languages')->pluck('languages')->flatMap(fn ($l) => (array) $l)
                ->diff($this->languages)->countBy()->sortDesc()->keys()->first();
            if ($more !== null && isset(Languages::NAMES[$more])) {
                $tries[] = ['language', (string) $more, w('With {names} too', ['names' => Languages::NAMES[$more]]), $this->with(languages: [...$this->languages, (string) $more])];
            }
            $tries[] = ['languages', null, w('In any language'), $this->with(languages: [])];
        }
        if ($this->niches !== []) {
            $tries[] = ['niches', null, w('Open to every niche'), $this->with(niches: [])];
        }
        if ($this->platforms !== []) {
            $tries[] = ['platforms', null, w('If creators choose the platform'), $this->with(platforms: [])];
        }

        $now = $this->count();
        $best = null;
        foreach ($tries as [$change, $value, $words, $reach]) {
            $count = $reach->count();
            // The first of equals: the smaller step.
            if ($count > max($now, $best['count'] ?? 0)) {
                $best = ['change' => $change, 'value' => $value, 'count' => $count, 'words' => $words];
            }
        }
        if ($best !== null) {
            $best['words'] .= " it would be {$best['count']}.";
        }

        return $best;
    }

    /**
     * @param  list<int>|null  $niches
     * @param  list<string>|null  $languages
     * @param  list<string>|null  $platforms
     */
    private function with(string|null|false $minStatus = false, ?array $niches = null, ?array $languages = null, ?array $platforms = null): self
    {
        return new self($this->brandUserId, $minStatus === false ? $this->minStatus : $minStatus, $niches ?? $this->niches, $languages ?? $this->languages, $platforms ?? $this->platforms, $this->everyPlatform);
    }
}
