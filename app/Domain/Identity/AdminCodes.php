<?php

namespace App\Domain\Identity;

use App\Mail\LoginCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Codes for the admins' own login at /admin: a member's code opens nothing there, nor the other way round. */
class AdminCodes extends LoginCodes
{
    protected const PURPOSE = 'admin';

    public function send(string $email, ?string $appScheme = null): void
    {
        $admin = User::findByEmail($email);
        if ($admin?->account_type !== 'admin' || $admin->isSuspended() || $this->throttled($admin)) {
            return;
        }
        Mail::to($admin->email)->locale('en')->send(new LoginCodeMail($admin, $this->issue($admin, Str::random(48)), null));
    }
}
