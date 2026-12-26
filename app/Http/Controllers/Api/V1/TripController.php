<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Travel\Trip;
use App\Http\Controllers\Controller;
use App\Models\InfluencerProfile;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** A creator's trips (user decision 2026-12-25): city and days, on their profile until they are over. */
class TripController extends Controller
{
    /**
     * List my trips
     *
     * Those ahead and the one they are on, the next first.
     *
     * @return array{data: list<array{id: int, city_id: int, city: string, country: string|null, lat: float|null, lng: float|null, starts_on: string, ends_on: string}>, max: int}
     */
    public function index(Request $request): array
    {
        return $this->listing($this->creator($request));
    }

    /**
     * Add a trip
     *
     * `city_id` comes from the city search (`GET /account/cities/search`); days
     * as YYYY-MM-DD.
     *
     * @return array{data: list<array{id: int, city_id: int, city: string, country: string|null, lat: float|null, lng: float|null, starts_on: string, ends_on: string}>, max: int}
     */
    public function store(Request $request): array
    {
        $creator = $this->creator($request);
        $data = $request->validate([
            'city_id' => ['required', 'integer', 'exists:locations,id'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:yesterday', 'before:'.today()->addDays(Trip::AHEAD)->toDateString()],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], $this->words());
        if ($creator->trips()->count() >= Trip::MAX) {
            throw ValidationException::withMessages(['city_id' => 'You can have up to '.Trip::MAX.' trips ahead.']);
        }
        $this->check($creator, $data);
        $creator->trips()->create(['location_id' => $data['city_id'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on']]);

        return $this->listing($creator);
    }

    /**
     * Change a trip
     *
     * @return array{data: list<array{id: int, city_id: int, city: string, country: string|null, lat: float|null, lng: float|null, starts_on: string, ends_on: string}>, max: int}
     */
    public function update(Request $request, int $trip): array
    {
        $creator = $this->creator($request);
        $mine = $creator->trips()->findOrFail($trip);
        $data = $request->validate([
            'city_id' => ['required', 'integer', 'exists:locations,id'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'before:'.today()->addDays(Trip::AHEAD)->toDateString()],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'after_or_equal:yesterday'],
        ], $this->words());
        $this->check($creator, $data, (int) $mine->id);
        $mine->update(['location_id' => $data['city_id'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on']]);

        return $this->listing($creator);
    }

    /**
     * Remove a trip
     *
     * @return array{data: list<array{id: int, city_id: int, city: string, country: string|null, lat: float|null, lng: float|null, starts_on: string, ends_on: string}>, max: int}
     */
    public function destroy(Request $request, int $trip): array
    {
        $creator = $this->creator($request);
        $creator->trips()->findOrFail($trip)->delete();

        return $this->listing($creator);
    }

    /** Nobody is in two places: a trip may begin on the day another ends, not sooner. @param array<string, mixed> $data */
    private function check(InfluencerProfile $creator, array $data, ?int $except = null): void
    {
        if (now()->parse($data['starts_on'])->diffInDays(now()->parse($data['ends_on'])) > Trip::LONGEST) {
            throw ValidationException::withMessages(['ends_on' => 'A trip can last up to '.Trip::LONGEST.' days.']);
        }
        $other = $creator->trips()->with('location')->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where('starts_on', '<', $data['ends_on'])->where('ends_on', '>', $data['starts_on'])->first();
        if ($other) {
            throw ValidationException::withMessages(['starts_on' => "You’re in {$other->location?->name} on some of these days."]);
        }
    }

    /** @return array<string, string> */
    private function words(): array
    {
        return [
            'city_id.required' => 'Choose a city from the list.',
            'starts_on.after_or_equal' => 'Choose a day that is still ahead.',
            'starts_on.before' => 'Choose a day within the next year.',
            'ends_on.after_or_equal' => 'The last day comes after the first.',
        ];
    }

    /** @return array{data: list<array{id: int, city_id: int, city: string, country: string|null, lat: float|null, lng: float|null, starts_on: string, ends_on: string}>, max: int} */
    private function listing(InfluencerProfile $creator): array
    {
        return ['data' => $creator->trips()->with('location')->get()->map(fn (Trip $t) => $t->row())->values()->all(), 'max' => Trip::MAX];
    }

    private function creator(Request $request): InfluencerProfile
    {
        $profile = $request->user()?->account_type === 'influencer' ? $request->user()->influencerProfile : null;
        abort_unless($profile, 403, 'Only creators have trips.');

        return $profile;
    }
}
