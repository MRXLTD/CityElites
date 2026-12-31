<?php

namespace App\Http\Requests\Api\V1\Join;

use App\Domain\Identity\Languages;
use App\Domain\Membership\Countries;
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
     * A creator's request: the least we need to check them. A brand's is POST /join/brand.
     */
    public function rules(): array
    {
        return ['email' => ['required', 'email', 'max:255']] + self::creator();
    }

    /** What a brand looks over when it asks again (the first time: JoinController::brand()). @return array<string, mixed> */
    public static function brand(): array
    {
        return [
            'business_name' => ['required', 'string', 'min:2', 'max:255'],
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'city_id' => Countries::cityRules(),
            'socials' => ['required', 'array', 'min:'.config('membership.min_platforms_brand'), 'max:5'],
            'socials.*.platform' => ['required', 'distinct', Rule::in(AccountController::PLATFORMS)],
            'socials.*.username' => ['required', 'string', 'max:60'],
        ];
    }

    /** What we ask a creator, the first time and when they ask again. @return array<string, mixed> */
    public static function creator(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            /** From GET /join/cities, in one of the countries of GET /join/options. */
            'city_id' => Countries::cityRules(),
            /** Only our team sees it. Members are 18 or older. */
            'born_on' => ['required', ...AccountController::birthday()],
            'socials' => ['required', 'array', 'min:'.config('membership.min_platforms'), 'max:5'],
            'socials.*.platform' => ['required', 'distinct', Rule::in(AccountController::PLATFORMS)],
            'socials.*.username' => ['required', 'string', 'max:60'],
            'niche_ids' => ['required', 'array', 'min:1', 'max:'.InfluencerProfile::MAX_NICHES],
            'niche_ids.*' => ['integer', 'distinct', 'exists:content_niches,id'],
            /** The languages they make content in. */
            'languages' => ['required', 'array', 'min:1', 'max:'.Languages::MAX],
            'languages.*' => ['string', 'distinct', Rule::in(array_keys(Languages::NAMES))],
        ];
    }
}
