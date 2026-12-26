<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ListInvitationsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            /** Matches the invitation, collection or brand name. */
            'q' => ['nullable', 'string', 'max:100'],
            /** Only invitations the creator qualifies for. */
            'eligible' => ['nullable', 'boolean'],
            /** `newest` (default) or `soonest`. */
            'sort' => ['nullable', 'in:newest,soonest'],
            /** One of the creator's own trips (its id): what is open there on those days. */
            'trip' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
