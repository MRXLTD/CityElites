<?php

namespace App\Http\Requests\Api\V1\Contact;

use App\Models\ContactMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => strtolower(trim((string) $this->input('email')))]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            /** Who is writing: creator, brand, press or other. */
            'topic' => ['required', Rule::in(array_keys(ContactMessage::TOPICS))],
            /** Business or publication, optional. */
            'company' => ['nullable', 'string', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            /** Leave empty. A field people never see; bots fill it in. */
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }
}
