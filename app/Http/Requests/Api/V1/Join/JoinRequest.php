<?php

namespace App\Http\Requests\Api\V1\Join;

use App\Http\Controllers\Api\V1\AccountController;
use App\Models\InfluencerProfile;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JoinRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'handle' => ltrim(strtolower(trim((string) $this->input('handle'))), '@'),
        ]);
    }

    public function rules(): array
    {
        $creator = $this->input('type') === 'creator';

        return array_merge([
            'type' => ['required', 'in:creator,brand'],
            'email' => ['required', 'email', 'max:255'],
            /** The creator's name, or the brand's contact person. */
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            /** Why you want to join. */
            'why' => ['required', 'string', 'min:20', 'max:500'],
        ], $creator ? [
            /** The username you would like. Lowercase letters, numbers and dashes. */
            'handle' => ['required', 'regex:/^[a-z0-9-]{3,30}$/', Rule::notIn(User::reservedUsernames()), 'unique:users,username'],
            'socials' => ['required', 'array', 'min:1', 'max:5'],
            'socials.*.platform' => ['required', 'distinct', Rule::in(AccountController::PLATFORMS)],
            'socials.*.username' => ['required', 'string', 'max:60'],
            'niche_ids' => ['required', 'array', 'min:1', 'max:'.InfluencerProfile::MAX_NICHES],
            'niche_ids.*' => ['integer', 'distinct', 'exists:content_niches,id'],
            /** A screenshot of your audience statistics. */
            'proof' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
        ] : [
            'business_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'website' => ['nullable', 'url', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
