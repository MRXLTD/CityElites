<?php

namespace App\Http\Requests\Api\V1\Join;

use Illuminate\Foundation\Http\FormRequest;

class AcceptRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            /** The token from the invitation link. */
            'token' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            /** Send from native apps to receive a bearer token instead of a session. */
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
