<?php

namespace App\Http\Requests\Api\V1\Join;

use App\Http\Controllers\Api\V1\AccountController;
use App\Models\InfluencerProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JoinRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => strtolower(trim((string) $this->input('email')))]);
    }

    /**
     * A creator's request: the least we need to check them (user decision
     * 2026-12-18). Brands register themselves (POST /join/brand).
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'in:creator'],
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            /** Only our team sees it. Members are 18 or older. */
            'born_on' => ['required', ...AccountController::birthday()],
            'socials' => ['required', 'array', 'min:1', 'max:5'],
            'socials.*.platform' => ['required', 'distinct', Rule::in(AccountController::PLATFORMS)],
            'socials.*.username' => ['required', 'string', 'max:60'],
            'niche_ids' => ['required', 'array', 'min:1', 'max:'.InfluencerProfile::MAX_NICHES],
            'niche_ids.*' => ['integer', 'distinct', 'exists:content_niches,id'],
            /** Optional: a screenshot of your audience statistics. */
            'proof' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
        ];
    }
}
