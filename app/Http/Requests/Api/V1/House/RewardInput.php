<?php

namespace App\Http\Requests\Api\V1\House;

use App\Models\Offer;

/** Validation for an invitation's rewards, shared by the house API and admin. */
final class RewardInput
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(bool $required = true): array
    {
        $min = (int) config('app.description_min_length');

        return [
            /** One to four rewards: experience, product, gift_card or custom, each once, each with your own words. Cash is not offered. */
            'rewards' => [$required ? 'required' : 'sometimes', 'array', 'min:1', 'max:'.count(Offer::REWARD_TYPES)],
            'rewards.*.type' => ['required', 'string', 'distinct', 'in:'.implode(',', Offer::REWARD_TYPES)],
            /** What the creator receives. For custom terms, anything involving money is agreed between you and the creator directly. */
            'rewards.*.details' => ['required', 'string', "min:$min", 'max:'.Offer::REWARD_DETAILS_MAX],
        ];
    }
}
