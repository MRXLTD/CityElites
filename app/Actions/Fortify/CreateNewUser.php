<?php

namespace App\Actions\Fortify;

use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\User;
use App\Services\EmailVerificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    public function __construct(
        protected EmailVerificationService $emailVerificationService
    ) {
    }

    /**
     * Validate and create a newly registered user.
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'account_type' => ['required', 'in:influencer,brand'],
            'business_name' => ['required_if:account_type,brand', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ])->validate();

        $user = DB::transaction(function () use ($input) {

            $user = User::create([
                'name' => $input['name'],
                // Throwaway placeholder only — satisfies the NOT NULL/
                // unique DB constraint until UsernameOnboardingController::
                // update() overwrites it with the user's own chosen
                // username at the first step of onboarding. Never shown
                // to the user; username_selected_at stays null until then.
                'username' => User::generateUsernameFrom(
                    $input['account_type'] === 'brand' ? $input['business_name'] : $input['name']
                ),
                'email' => $input['email'],
                'account_type' => $input['account_type'],
                'password' => $input['password'],
            ]);

            if ($input['account_type'] === 'brand') {
                BrandProfile::create([
                    'user_id' => $user->id,
                    'business_name' => $input['business_name'],
                ]);
            } else {
                // Created empty here (rather than only at the "About
                // You" onboarding step, via updateOrCreate — the
                // pre-existing behavior) so InfluencerOnboardingController::
                // uploadProfileImage() has a row to attach to even
                // before that step's own text fields are ever
                // submitted, same as a brand's profile picture upload
                // already could from account creation onward.
                InfluencerProfile::create([
                    'user_id' => $user->id,
                ]);
            }

            return $user;
        });

        $this->emailVerificationService->send($user);

        return $user;
    }
}