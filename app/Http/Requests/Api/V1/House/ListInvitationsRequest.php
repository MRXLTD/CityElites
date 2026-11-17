<?php

namespace App\Http\Requests\Api\V1\House;

use Illuminate\Foundation\Http\FormRequest;

class ListInvitationsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            /** `live` (default), `ended` (past or paused) or `all`. */
            'scope' => ['nullable', 'in:live,ended,all'],
        ];
    }
}
