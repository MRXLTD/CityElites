<?php

namespace App\Http\Requests\Api\V1\House;

use Illuminate\Foundation\Http\FormRequest;

class StoreInvitationRequest extends FormRequest
{
    public function rules(): array
    {
        $min = (int) config('app.description_min_length');
        $max = (int) config('app.description_max_length');

        return array_merge([
            /** Token from POST /house/covers (the cropped cover photo). */
            'cover' => ['required', 'string', 'max:64'],
            /** The invitation's name, shown to creators. */
            'title' => ['required', 'string', 'min:5', 'max:60'],
            /** What the experience is. Stored on the collection. */
            'description' => ['required', 'string', "min:$min", "max:$max"],
            /** What you need from the creator. */
            'brief' => ['required', 'string', "min:$min", "max:$max"],
            'collaboration_type' => ['required', 'in:advertisement,review'],
            'payment_type' => ['required', 'in:comped,cash,both'],
            'cash_amount' => ['nullable', 'numeric', 'min:1', 'required_if:payment_type,cash,both'],
            'cash_description' => ['nullable', 'string', "min:$min", "max:$max", 'required_if:payment_type,cash,both'],
            'comped_description' => ['nullable', 'string', "min:$min", "max:$max", 'required_if:payment_type,comped,both'],
            'min_followers' => ['required', 'integer', 'min:'.(int) config('app.min_followers_threshold')],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => ['string', 'in:instagram,tiktok,youtube,facebook,x'],
            'niche_ids' => ['required', 'array', 'min:1'],
            'niche_ids.*' => ['integer', 'exists:content_niches,id'],
            'allow_ineligible_to_apply' => ['nullable', 'boolean'],
            'guests_allowed' => ['nullable', 'integer', 'min:0', 'max:5'],
            'location_mode' => ['required', 'in:all,specific'],
            'location_ids' => ['nullable', 'array', 'required_if:location_mode,specific'],
            'location_ids.*' => ['integer'],
            /** Add to an existing collection instead of creating a new one. */
            'collection_id' => ['nullable', 'integer'],
            'slots' => ['required', 'array', 'min:1', 'max:60'],
        ], SlotInput::rules('slots.*.'));
    }
}
