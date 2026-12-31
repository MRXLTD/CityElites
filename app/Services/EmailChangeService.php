<?php

namespace App\Services;

use App\Domain\Identity\TakenContacts;
use App\Mail\ConfirmEmailMail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * A lighter-weight, dismissable cousin of EmailVerificationService — that
 * one backs the hard, non-dismissable account-verification gate
 * (EnsureEmailVerified); this one lets an ALREADY-verified user change
 * their email from Account Settings without ever touching account_status
 * or re-triggering that gate. `users.email` itself is never written until
 * confirmChange() succeeds — see AccountSettingsController for the
 * request/verify/cancel flow this drives.
 */
class EmailChangeService
{
    public function requestChange(User $user, string $newEmail): void
    {
        $existing = $user->emailChangeOtps()
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if ($existing && $existing->last_sent_at?->gt(now()->subMinute())) {
            throw ValidationException::withMessages([
                'email' => w('Please wait before requesting another code.'),
            ]);
        }

        $user->forceFill(['pending_email' => $newEmail])->save();

        $code = (string) random_int(100000, 999999);

        $user->emailChangeOtps()->create([
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'last_sent_at' => now(),
        ]);

        Mail::to($newEmail)->send(new ConfirmEmailMail($newEmail, $code, change: true));
    }

    public function confirmChange(User $user, string $code): void
    {
        $otp = $user->emailChangeOtps()
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $otp || ! $user->pending_email) {
            throw ValidationException::withMessages([
                'code' => w('No pending email change was found.'),
            ]);
        }

        if ($otp->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'code' => w('This confirmation code has expired.'),
            ]);
        }

        if ($otp->attempts >= 5) {
            throw ValidationException::withMessages([
                'code' => w('Too many incorrect attempts. Please request a new code.'),
            ]);
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');

            throw ValidationException::withMessages([
                'code' => w('The confirmation code is incorrect.'),
            ]);
        }

        // Somebody may have joined with it since the code was sent.
        if ($problem = TakenContacts::email($user, $user->pending_email)) {
            throw ValidationException::withMessages(['code' => $problem]);
        }

        $otp->update(['verified_at' => now()]);

        $user->forceFill([
            'email' => $user->pending_email,
            'pending_email' => null,
            'email_verified_at' => now(),
        ])->save();
    }

    public function cancelChange(User $user): void
    {
        $user->forceFill(['pending_email' => null])->save();

        $user->emailChangeOtps()->whereNull('verified_at')->delete();
    }
}
