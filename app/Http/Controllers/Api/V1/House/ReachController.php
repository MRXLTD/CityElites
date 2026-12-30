<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\Content;
use App\Domain\Collaboration\Reach;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\SuggestedCreators;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\House\ContentInput;
use App\Models\InfluencerProfile;
use Illuminate\Http\Request;

/** While a brand writes an invitation: how many members fit it, and whom it could invite. */
class ReachController extends Controller
{
    /**
     * Count who fits
     *
     * For an invitation as it is being written. `best` is the one change that
     * would add the most members (null: none would).
     *
     * @return array{count: int, faces: list<array{name: string, image_url: string|null, elite: bool}>, best: array{change: string, value: string|null, count: int, words: string}|null}
     */
    public function show(Request $request): array
    {
        $reach = $this->reach($request);
        $faces = $reach->creators()->with('user')->whereNotNull('profile_image')->orderByDesc('status_rank')->orderBy('id')->limit(3)->get();
        $best = $reach->best();

        return [
            'count' => $reach->count(),
            'faces' => $faces->map(fn (InfluencerProfile $p) => [
                'name' => (string) ($p->known_as ?: $p->user->name),
                'image_url' => $p->profileImageUrl(),
                'elite' => (int) $p->status_rank === Reputation::rank('city_elite'),
            ])->values()->all(),
            'best' => $best === null ? null : ['change' => (string) $best['change'], 'value' => $best['value'] === null ? null : (string) $best['value'], 'count' => (int) $best['count'], 'words' => (string) $best['words']],
        ];
    }

    /**
     * Suggest creators for a draft
     *
     * Up to ten who fit, near one of its places first, higher statuses first.
     *
     * @return array{data: list<array{code: string, username: string, name: string, image_url: string|null, city: string|null, niches: list<string>, audience: int, badge: array{tier: string, label: string}|null}>}
     */
    public function creators(Request $request, SuggestedCreators $suggested): array
    {
        $brand = $request->user()->brandProfile;
        abort_unless($brand, 403);
        if (! Plans::allows($brand, Feature::Suggestions)) {
            return ['data' => []];
        }
        $ids = $request->validate([
            /** Left out: near any of your locations. Empty: nearness does not matter. */
            'location_ids' => ['sometimes', 'array', 'max:50'],
            'location_ids.*' => ['integer'],
        ])['location_ids'] ?? null;

        return ['data' => $suggested->forDraft($this->reach($request), $ids === null ? $brand->locations : $brand->locations->whereIn('id', $ids)->values())];
    }

    private function reach(Request $request): Reach
    {
        abort_unless($request->user()->brandProfile, 403);
        $data = $request->validate(ContentInput::rules());

        return new Reach(
            (int) $request->user()->id,
            $data['min_status'] ?? null,
            array_map('intval', $data['niche_ids'] ?? []),
            array_values($data['languages'] ?? []),
            Content::platforms(Content::from($data['content'] ?? [])),
        );
    }
}
