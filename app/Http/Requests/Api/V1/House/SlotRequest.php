<?php

namespace App\Http\Requests\Api\V1\House;

use Illuminate\Foundation\Http\FormRequest;

class SlotRequest extends FormRequest
{
    public function rules(): array
    {
        return SlotInput::rules();
    }
}
