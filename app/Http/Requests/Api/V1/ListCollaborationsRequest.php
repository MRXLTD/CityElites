<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ListCollaborationsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            /** `requests`, `sent` (a brand's own invitations to creators), `upcoming`, `today` (confirmed for today), `delivery`, `past`, or omit for all. */
            'scope' => ['nullable', 'in:requests,sent,upcoming,delivery,past,today'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
