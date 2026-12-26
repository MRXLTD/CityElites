<?php

namespace App\Http\Requests\Api\V1\House;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInvitationRequest extends FormRequest
{
    public function rules(): array
    {
        $min = (int) config('app.description_min_length');
        $max = (int) config('app.description_max_length');

        return array_merge(RewardInput::rules(required: false), [
            'title' => ['sometimes', 'string', 'min:5', 'max:60'],
            'brief' => ['sometimes', 'string', "min:$min", "max:$max"],
            'description' => ['sometimes', 'nullable', 'string', "max:$max"],
            'min_followers' => ['sometimes', 'integer', 'min:'.(int) config('app.min_followers_threshold')],
            'allow_ineligible_to_apply' => ['sometimes', 'boolean'],
            'guests_allowed' => ['sometimes', 'integer', 'min:0', 'max:'.\App\Models\Offer::GUESTS_MAX],
            /** Days after the visit to deliver the content: 3, 7, 14 (standard) or 30. */
            'deliver_days' => ['sometimes', 'integer', \Illuminate\Validation\Rule::in(\App\Domain\Collaboration\Terms::DELIVER_DAYS)],
            /** What you may do with the content: none, own (your own channels) or ads (also paid ads). */
            'content_reuse' => ['sometimes', 'in:'.implode(',', \App\Domain\Collaboration\Terms::REUSE)],
            /** Creators who have been there may ask again for another date. */
            'repeat_allowed' => ['sometimes', 'boolean'],
            /** Only this status and above can ask (insider, club, city_elite); null or left out: everyone. */
            'min_status' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', \App\Models\Offer::PERK_STATUSES)],
            /** Something on top from a status up: more guests, your own words, or both. Null: nothing. */
            'extra' => ['sometimes', 'nullable', 'array'],
            'extra.status' => ['required_with:extra', 'string', 'in:'.implode(',', \App\Models\Offer::PERK_STATUSES)],
            'extra.guests' => ['nullable', 'integer', 'min:0', 'max:'.\App\Models\Offer::GUESTS_MAX],
            'extra.details' => ['nullable', 'string', 'max:'.\App\Models\Offer::EXTRA_DETAILS_MAX],
            /** Every location of the brand, also later ones, or only the ones in `location_ids`. */
            'location_mode' => ['sometimes', 'in:all,specific'],
            'location_ids' => ['array', 'min:1', 'required_if:location_mode,specific'],
            'location_ids.*' => ['integer', 'distinct'],
            /** Pause or resume the invitation (its collection's status). */
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
    }
}
