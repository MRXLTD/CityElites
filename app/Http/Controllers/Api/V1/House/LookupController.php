<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\Content;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Terms;
use App\Domain\Identity\Languages;
use App\Domain\Identity\OpeningHours;
use App\Http\Controllers\Controller;
use App\Models\ContentNiche;
use App\Models\Offer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    /**
     * Builder options
     *
     * Niches, the brand's own locations and the limits the builder must obey.
     * `plan` says before anything is filled in whether the brand's plan has room
     * for another live invitation (`full` is the reason when it hasn't), and
     * whether dates can have Instant Book. `content` is what a creator can be asked
     * to make, `languages` those it can be in, `gift_by` how a gift can reach them.
     * `statuses` are those a brand can keep something for. `hours` are the opening
     * hours (seven days, 1 = Monday, `opens` null = closed): a location's own or
     * the brand's; a date for any time starts with them.
     *
     * @response array{niches: array<int, array{id: int, name: string}>, platforms: list<string>, remote: bool, locations: array<int, array{id: int, label: string, address: string, city: string|null, hours: list<array{day: int, opens: string|null, closes: string|null}>|null}>, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, limits: array{min_followers: int, description_min: int, description_max: int, max_niches: int}, content: list<array{kind: string, label: string, hint: string, choices: list<array{platform: string|null, label: string, formats: list<array{format: string, label: string}>}>}>, languages: list<array{code: string, name: string}>, gift_by: list<array{by: string, label: string}>, deliver_days: array{standard: int, min: int, max: int}, statuses: list<array{status: string, label: string}>, plan: array{name: string, full: string|null, instant_book: bool, invites: bool, upgrades: list<array{feature: string, plan: string, text: string, photo: string}>}}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $brand = $request->user()->brandProfile;
        abort_unless($brand, 403);
        $plan = Plans::of($brand)->plan;

        $hours = OpeningHours::ofBrand($brand);

        return response()->json([
            'niches' => ContentNiche::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn ($n) => ['id' => (int) $n->id, 'name' => $n->label()])->all(),
            'platforms' => ClubController::PLATFORMS,
            /** No place of its own: `locations` are the cities it works in, and nobody can be invited to come by. */
            'remote' => (bool) $brand->locations->contains('remote', true),
            'locations' => $brand->locations->map(fn ($l) => ['id' => (int) $l->id, 'label' => $l->label(), 'address' => (string) $l->formatted_address, 'city' => $l->city, /** Its opening hours, its own or yours: the seven days, 1 = Monday, `opens` null = closed. A date for any time starts with them. */ 'hours' => OpeningHours::of($l, $hours)])->values()->all(),
            /** Yours, for every location without a week of its own. */
            'hours' => $hours,
            'limits' => [
                /** For iPhone builds before 0.20.0: nothing asks for a number of followers any more. */
                'min_followers' => 0,
                'description_min' => (int) config('app.description_min_length'),
                'description_max' => (int) config('app.description_max_length'),
                'max_niches' => Offer::MAX_NICHES,
            ],
            'content' => Content::catalogue(),
            'languages' => Languages::choices(),
            'gift_by' => array_map(fn (string $by, string $label) => ['by' => $by, 'label' => w($label)], array_keys(Offer::GIFT_BY), array_values(Offer::GIFT_BY)),
            'deliver_days' => ['standard' => Terms::DELIVER_DAYS, 'min' => Terms::DELIVER_DAYS_MIN, 'max' => Terms::DELIVER_DAYS_MAX],
            'statuses' => array_map(fn (string $s) => ['status' => $s, 'label' => Reputation::andUp($s)], Offer::PERK_STATUSES),
            'plan' => [
                'name' => (string) $plan->name,
                'full' => Plans::allows($brand, Feature::LiveInvitations) ? null : $plan->refusal(Feature::LiveInvitations),
                'instant_book' => Plans::allows($brand, Feature::InstantBook),
                'invites' => Plans::allows($brand, Feature::Invites),
                /** What the plan leaves out or has used up, each with the cheapest plan that opens it. */
                'upgrades' => Plans::upgrades($brand),
            ],
        ]);
    }
}
