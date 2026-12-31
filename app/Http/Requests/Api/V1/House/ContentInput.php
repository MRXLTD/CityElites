<?php

namespace App\Http\Requests\Api\V1\House;

use App\Domain\Collaboration\Content;
use App\Domain\Collaboration\Terms;
use App\Domain\Identity\Languages;
use App\Models\Offer;
use Closure;

/** Who an invitation is for and what they make: the same whether it is written, changed or only tried out. */
final class ContentInput
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            /** What the creator makes, piece by piece (`content` in the options lists what there is); `platform` null: on whichever they like. Whoever asks has to be on every platform named here. */
            'content' => ['sometimes', 'nullable', 'array', 'max:30'],
            'content.*' => ['array', function (string $attribute, mixed $piece, Closure $fail) {
                if (! is_array($piece) || Content::kindOf($piece['platform'] ?? null, (string) ($piece['format'] ?? '')) === null) {
                    $fail(w('This kind of content isn’t offered there.'));
                }
            }],
            'content.*.platform' => ['nullable', 'string', 'in:'.implode(',', array_keys(Content::PLATFORMS))],
            'content.*.format' => ['required', 'string', 'max:20'],
            'content.*.count' => ['required', 'integer', 'min:1', 'max:'.Content::MAX_COUNT],
            /** Languages the content may be in, by their codes; empty: any. Creators who have not said theirs count for every one. */
            'languages' => ['sometimes', 'nullable', 'array', 'max:10'],
            'languages.*' => ['string', 'distinct', 'in:'.implode(',', array_keys(Languages::NAMES))],
            /** Left out or empty: creators of every niche. */
            'niche_ids' => ['sometimes', 'array', 'max:'.Offer::MAX_NICHES],
            'niche_ids.*' => ['integer', 'distinct', 'exists:content_niches,id'],
            /** Only this status and above can ask (insider, club, city_elite); null or left out: everyone. */
            'min_status' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', Offer::PERK_STATUSES)],
        ];
    }

    /** Everything else an invitation has besides its name, photos and dates. @return array<string, array<int, mixed>> */
    public static function details(): array
    {
        return [
            /** Those who miss something else than the status may still ask. */
            'allow_ineligible_to_apply' => ['sometimes', 'boolean'],
            'guests_allowed' => ['sometimes', 'integer', 'min:0', 'max:'.Offer::GUESTS_MAX],
            /** Days after the visit for the content: 7 (standard), 14 or any number from 3 to 90; 0: flexible, no deadline. */
            'deliver_days' => ['sometimes', 'integer', 'min:0', 'max:'.Terms::DELIVER_DAYS_MAX, 'not_in:1,2'],
            /** Creators who have been there may ask again for another date. */
            'repeat_allowed' => ['sometimes', 'boolean'],
            /** Gifts: whoever asks first gets it, without an answer from you. */
            'gift_first_come' => ['sometimes', 'boolean'],
            /** Gifts: the code or the link, or when to collect it. Only those who have the gift see it. */
            'gift_details' => ['sometimes', 'nullable', 'string', 'max:'.Offer::GIFT_DETAILS_MAX],
            /** An address for this invitation alone: the `place_id` of a result of the address search. It takes the place of your locations. */
            'place_id' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
