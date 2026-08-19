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