<?php

namespace App\Http\Requests\Api\V1\House;

/** Shared rules for a bookable slot, used by the builder and the slot endpoints. */
final class SlotInput
{
    /** @return array<string, array<int, string>> */
    public static function rules(string $prefix = ''): array
    {
        return [
            $prefix.'starts_at' => ['required', 'date', 'after:now'],
            /** No time of day: the date is shown as "Any time". */
            $prefix.'any_time' => ['nullable', 'boolean'],
            $prefix.'capacity' => ['required', 'integer', 'min:1', 'max:200'],
            $prefix.'party_size_max' => ['nullable', 'integer', 'min:1', 'max:10'],
            /** Confirm eligible creators at once, without a decision from you. */
            $prefix.'instant_book' => ['nullable', 'boolean'],
        ];
    }
}
