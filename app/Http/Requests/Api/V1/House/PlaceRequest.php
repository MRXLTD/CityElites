<?php

namespace App\Http\Requests\Api\V1\House;

use App\Domain\Collaboration\Places;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An address somebody picked from the search, or the city a brand without a place of its own works in. */
class PlaceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Of a result from the search for addresses.
            'place_id' => ['required_without:city_id', 'string', 'max:255'],
            // From the search for cities.
            'city_id' => ['sometimes', 'integer', Rule::exists('locations', 'id')->whereNotNull('latitude')],
            'radius_km' => ['required_with:city_id', 'integer', Rule::in(Places::RADIUS)],
        ];
    }
}
