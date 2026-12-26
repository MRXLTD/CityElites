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
            /** Token from POST /house/covers (the cropped cover photo). Send `images` instead for a gallery. */
            'cover' => ['required_without:images', 'nullable', 'string', 'max:64'],
            /** Tokens from POST /house/covers, 1 to 5, in order: the first is the cover. */
            'images' => ['nullable', 'array', 'min:1', 'max:'.\App\Models\Offer::MAX_IMAGES],
            'images.*' => ['required', 'string', 'max:64', 'distinct'],
            /** The invitation's name, shown to creators. */
            'title' => ['required', 'string', 'min:5', 'max:60'],
            /** More about the experience. */
            'description' => ['nullable', 'string', "max:$max"],
            /** What you need from the creator. */
            'brief' => ['required', 'string', "min:$min", "max:$max"],
            'collaboration_type' => ['sometimes', 'in:advertisement,review,attendance'],
            /** Left out: the least the platform allows. */
            'min_followers' => ['sometimes', 'integer', 'min:'.(int) config('app.min_followers_threshold')],
            /** Left out: every platform. */
            'platforms' => ['sometimes', 'array', 'min:1'],
            'platforms.*' => ['string', 'in:instagram,tiktok,youtube,facebook,x'],
            /** Left out or empty: creators of every niche. */
            'niche_ids' => ['sometimes', 'array', 'max:'.\App\Models\Campaign::MAX_NICHES],
            'niche_ids.*' => ['integer', 'exists:content_niches,id'],
            'allow_ineligible_to_apply' => ['nullable', 'boolean'],
            'guests_allowed' => ['nullable', 'integer', 'min:0', 'max:'.\App\Models\Offer::GUESTS_MAX],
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
            'location_mode' => ['sometimes', 'in:all,specific'],
            'location_ids' => ['nullable', 'array', 'required_if:location_mode,specific'],
            'location_ids.*' => ['integer'],
            /** Add to an existing collection instead of creating a new one. */
            'collection_id' => ['nullable', 'integer'],
            'slots' => ['required', 'array', 'min:1', 'max:60'],
        ], RewardInput::rules(), SlotInput::rules('slots.*.'));
    }
}
