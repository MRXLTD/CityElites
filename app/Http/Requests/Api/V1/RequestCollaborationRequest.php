<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class RequestCollaborationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'slot_id' => ['nullable', 'integer'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:10'],
            'note' => ['nullable', 'string', 'max:500'],
            'location_id' => ['nullable', 'integer'],
        ];
    }
}
