<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            /** Send this from native apps to receive a bearer token. The web app omits it and uses the session cookie. */
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
