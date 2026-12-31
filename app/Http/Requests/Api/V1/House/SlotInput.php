<?php

namespace App\Http\Requests\Api\V1\House;

/** Shared rules for a bookable slot, used by the builder and the slot endpoints. */
final class SlotInput
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(string $prefix = ''): array
    {
        return [
            /** With a time: an ISO 8601 moment with its offset, in the future. With any_time: the calendar day (YYYY-MM-DD), today or later. */
            $prefix.'starts_at' => ['required', 'date', function (string $attribute, mixed $value, \Closure $fail) {
                $anyTime = filter_var(request()->input(preg_replace('/starts_at$/', 'any_time', $attribute)), FILTER_VALIDATE_BOOLEAN);
                $at = \Illuminate\Support\Carbon::parse((string) $value);
                if ($anyTime ? $at->copy()->startOfDay()->lt(today()) : $at->lte(now())) {
                    $fail(w('Choose a date in the future.'));
                }
            }],
            /** No time of day: the date is shown as "Any time". */
            $prefix.'any_time' => ['nullable', 'boolean'],
            /** With any_time: between these two ("10:00", "18:00") on the clock of the place; an end before the start is after midnight. Both or neither. */
            $prefix.'any_from' => ['nullable', 'date_format:H:i', 'required_with:'.$prefix.'any_until', 'different:'.$prefix.'any_until'],
            $prefix.'any_until' => ['nullable', 'date_format:H:i', 'required_with:'.$prefix.'any_from'],
            $prefix.'capacity' => ['required', 'integer', 'min:1', 'max:200'],
            $prefix.'party_size_max' => ['nullable', 'integer', 'min:1', 'max:10'],
            /** Confirm eligible creators at once, without a decision from you. */
            $prefix.'instant_book' => ['nullable', 'boolean'],
            /** With instant_book: only for this status and above (insider, club, city_elite); others ask. Left out: for everyone eligible. */
            $prefix.'instant_status' => ['nullable', 'string', 'in:'.implode(',', \App\Models\Offer::PERK_STATUSES)],
        ];
    }
}
