<?php

namespace App\Http\Requests\Api\V1\House;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInvitationRequest extends FormRequest
{
    public function rules(): array
    {
        $min = (int) config('app.description_min_length');
        $max = (int) config('app.description_max_length');

        return [
            'title' => ['sometimes', 'string', 'min:5', 'max:60'],
            'brief' => ['sometimes', 'string', "min:$min", "max:$max"],
            'description' => ['sometimes', 'string', "min:$min", "max:$max"],
            'cash_amount' => ['sometimes', 'nullable', 'numeric', 'min:1'],
            'cash_description' => ['sometimes', 'nullable', 'string', "min:$min", "max:$max"],
            'comped_description' => ['sometimes', 'nullable', 'string', "min:$min", "max:$max"],
            'min_followers' => ['sometimes', 'integer', 'min:'.(int) config('app.min_followers_threshold')],
            'allow_ineligible_to_apply' => ['sometimes', 'boolean'],
            'guests_allowed' => ['sometimes', 'integer', 'min:0', 'max:5'],
            /** Pause or resume the invitation (its collection's status). */
            'status' => ['sometimes', 'in:active,inactive'],
        ];
    }
}
