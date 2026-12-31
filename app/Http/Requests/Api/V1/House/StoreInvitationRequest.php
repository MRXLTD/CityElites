<?php

namespace App\Http\Requests\Api\V1\House;

use App\Models\Offer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'images' => ['nullable', 'array', 'min:1', 'max:'.Offer::MAX_IMAGES],
            'images.*' => ['required', 'string', 'max:64', 'distinct'],
            /** The invitation's name, shown to creators. */
            'title' => ['required', 'string', 'min:5', 'max:60'],
            /** More about the experience. */
            'description' => ['nullable', 'string', "max:$max"],
            /** What to show, in your words. A review or an advertisement needs it, unless `content` says what you would like. */
            'brief' => [Rule::requiredIf(fn () => in_array($this->input('collaboration_type', 'review'), ['review', 'advertisement'], true) && ! $this->filled('content')), 'nullable', 'string', "min:$min", "max:$max"],
            /** A gift is sent or collected: nobody visits, and nothing has to be posted. */
            'collaboration_type' => ['sometimes', 'in:'.implode(',', array_keys(Offer::COLLABORATION_TYPES))],
            /** From apps before 0.20.0, which send no `content`: one of these is enough. */
            'platforms' => ['sometimes', 'array', 'min:1'],
            'platforms.*' => ['string', 'in:instagram,tiktok,youtube,facebook,x'],
            /** Gifts: how it reaches the creator. By post: they give their address once the gift is theirs. */
            'gift_by' => ['required_if:collaboration_type,gift', 'nullable', 'in:'.implode(',', array_keys(Offer::GIFT_BY))],
            /** Creators to invite as soon as it is online, by username. */
            'invite' => ['sometimes', 'array', 'max:10'],
            'invite.*' => ['string', 'max:255', 'distinct'],
            'location_mode' => ['sometimes', 'in:all,specific'],
            'location_ids' => ['nullable', 'array', Rule::requiredIf(fn () => $this->input('location_mode') === 'specific' && ! $this->filled('place_id'))],
            'location_ids.*' => ['integer'],
            /** A gift has one: the last day to ask for it, and how many there are. */
            'slots' => ['required', 'array', 'min:1', 'max:60'],
        ], ContentInput::rules(), ContentInput::details(), ['gift_details' => ['required_if:gift_by,code', 'nullable', 'string', 'max:'.Offer::GIFT_DETAILS_MAX]], RewardInput::rules(), SlotInput::rules('slots.*.'));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['gift_details.required_if' => w('Add the code or the link.'), 'gift_by.required_if' => w('Choose how the gift reaches the creator.'), 'brief.required' => w('Say what you would like the creator to make or show.')];
    }
}
