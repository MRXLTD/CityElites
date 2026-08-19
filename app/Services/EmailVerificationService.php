<?php

namespace App\Services;

use App\Models\EmailVerificationOtp;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class EmailVerificationService
{
    public function send(User $user): EmailVerificationOtp
    {
        $existing = $user->emailVerificationOtps()
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if ($existing && $existing->last_sent_at?->gt(now()->subMinute())) {
            throw ValidationException::withMessages([
                'otp' => 'Please wait before requesting another code.',
            ]);
        }

        $code = (string) random_int(1000, 9999);

        $otp = $user->emailVerificationOtps()->create([
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'last_sent_at' => now(),
        ]);

        Mail::raw(
            'Your '.config('app.name')." verification code is {$code}. It expires in 10 minutes.",
            function ($message) use ($user) {
                $message
                    ->to($user->email, $user->name)
                    ->subject('Your verification code');
            }
        );

        return $otp;
    }

    public function verify(User $user, string $code): void
    {
        $otp = $user->emailVerificationOtps()
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (!$otp) {
            throw ValidationException::withMessages([
                'otp' => 'No active verification code was found.',
            ]);
        }

        if ($otp->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'otp' => 'This verification code has expired.',
            ]);
        }

        if ($otp->attempts >= 5) {
            throw ValidationException::withMessages([
                'otp' => 'Too many incorrect attempts. Please request a new code.',
            ]);
        }

        if (!Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');

            throw ValidationException::withMessages([
                'otp' => 'The verification code is incorrect.',
            ]);
        }

        $otp->update([
            'verified_at' => now(),
        ]);

        $user->forceFill([
            'email_verified_at' => now(),
            'account_status' => max((int) $user->account_status, 1),
        ])->save();
    }
}