<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\AdminCodes;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAdminConfinement;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * The admins' own way in, at /admin (user decision 2026-12-31): password or an
 * emailed code, then the second step where it is on (EnsureAdminAccess). The
 * page itself is shown by EnsureAdminConfinement. A member is refused with the
 * same words as somebody nobody knows.
 */
class LoginController extends Controller
{
    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'max:255']]);

        return $this->attempt($request, $data['email'], 'password', function (?User $admin) use ($data) {
            return Hash::check($data['password'], $admin->password ?? '$2y$12$'.str_repeat('a', 53)) ? $admin : null;
        }, 'The email or password is not correct.');
    }

    public function code(Request $request, AdminCodes $codes): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $codes->send($data['email']);

        return redirect()->route('admin.dashboard')->withInput(['email' => $data['email']])->with('code_sent', $data['email']);
    }

    public function verify(Request $request, AdminCodes $codes): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'code' => ['required', 'string', 'max:12']]);
        $request->session()->flash('code_sent', $data['email']);

        return $this->attempt($request, $data['email'], 'code', fn (?User $admin) => $admin === null ? null : $codes->verifyCode($data['email'], $data['code']), 'That code is not right or has expired.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.dashboard')->withCookie(Cookie::forget(EnsureAdminConfinement::PASS, '/'));
    }

    /** @param callable(?User): ?User $proves */
    private function attempt(Request $request, string $email, string $field, callable $proves, string $refusal): RedirectResponse
    {
        $key = 'admin-login:'.mb_strtolower($email).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([$field => 'Too many attempts. Wait a minute and try again.']);
        }
        $admin = User::findByEmail($email);
        $admin = $proves($admin?->account_type === 'admin' && ! $admin->isSuspended() ? $admin : null);
        if ($admin === null) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages([$field => $refusal]);
        }
        RateLimiter::clear($key);
        Auth::guard('web')->login($admin);
        $request->session()->regenerate();
        $request->session()->forget('code_sent');

        return redirect()->intended(route('admin.dashboard'));
    }
}
