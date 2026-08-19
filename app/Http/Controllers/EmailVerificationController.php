<?php

namespace App\Http\Controllers;

use App\Services\EmailVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function verify(
        Request $request,
        EmailVerificationService $verificationService
    ): RedirectResponse {
        $request->validate([
            'code' => ['required', 'digits:4'],
        ]);

        $verificationService->verify(
            $request->user(),
            $request->string('code')->toString()
        );

        // Set once at registration (CreateNewUser::create()) and never
        // cleared until now — left stale, it would auto-reopen the OTP
        // sheet for whoever next logs in through this same browser
        // session, verified or not, since it's the last piece the
        // auto-open check in layouts/app.blade.php/home/guest.blade.php
        // relies on alongside account_status.
        session()->forget('verification_pending');
        session()->put('profile_setup_required', true);

        return redirect()->route('home');
    }

    public function resend(
        Request $request,
        EmailVerificationService $verificationService
    ): RedirectResponse {
        $verificationService->send($request->user());

        return back();
    }
}