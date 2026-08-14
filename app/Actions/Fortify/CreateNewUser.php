<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\EmailVerificationService;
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
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'account_type' => $input['account_type'],
            'password' => $input['password'],
        ]);

        $this->emailVerificationService->send($user);

        session()->put('verification_pending', true);

        return $user;
    }
}