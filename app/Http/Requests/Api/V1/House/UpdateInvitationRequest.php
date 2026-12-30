<?php

namespace App\Http\Requests\Api\V1\House;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInvitationRequest extends FormRequest
{
    public function rules(): array
    {
        $min = (int) config('app.description_min_length');
        $max = (int) config('app.description_max_length');

        return array_merge(RewardInput::rules(required: false), ContentInput::rules(), ContentInput::details(), [
            'title' => ['sometimes', 'string', 'min:5', 'max:60'],
            'brief' => ['sometimes', 'nullable', 'string', "min:$min", "max:$max"],
            'description' => ['sometimes', 'nullable', 'string', "max:$max"],
            /** Every location of the brand, also later ones, or only the ones in `location_ids`. */
            'location_mode' => ['sometimes', 'in:all,specific'],
            'location_ids' => ['array', Rule::requiredIf(fn () => $this->input('location_mode') === 'specific' && ! $this->filled('place_id'))],
            'location_ids.*' => ['integer', 'distinct'],
            /** Pause or resume the invitation (its collection's status). */
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
    }
}
