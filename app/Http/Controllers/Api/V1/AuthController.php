<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Identity\LoginCodes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\TransientToken;

class AuthController extends Controller
{
    /**
     * Log in
     *
     * Email and password. Web clients get a session cookie; send `device_name`
     * from a native app to receive a bearer token instead. Five attempts per
     * minute per email and address.
     *
     * @unauthenticated
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $key = Str::transliterate(Str::lower($request->string('email')).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['error' => ['code' => 'too_many_attempts', 'message' => 'Too many attempts. Wait a minute and try again.']], 429);
        }

        $user = User::findByEmail((string) $request->input('email'));
        if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
            RateLimiter::hit($key, 60);

            return response()->json(['error' => ['code' => 'invalid_credentials', 'message' => 'The email or password is not correct.']], 422);
        }
        if ($user->isSuspended()) {
            return response()->json(['error' => ['code' => 'account_suspended', 'message' => 'Your account has been suspended.']], 403);
        }
        RateLimiter::clear($key);

        return $this->signIn($user, $request);
    }

    /**
     * Email a login code
     *
     * Emails a 6-digit code and a one-time sign-in link, both valid 10
     * minutes. Always answers 202 (the same for any address), with how many
     * seconds to wait before asking again. The iPhone app sends `app_scheme`
     * so the emailed link opens the app.
     *
     * @unauthenticated
     */
    public function sendCode(Request $request, LoginCodes $codes): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'app_scheme' => ['nullable', 'string', 'max:100'],
        ]);
        $codes->send($data['email'], $data['app_scheme'] ?? null);

        return response()->json(['status' => 'sent', 'resend_after' => LoginCodes::RESEND_SECONDS, 'expires_in' => LoginCodes::MINUTES * 60], 202);
    }

    /**
     * Log in with a code
     *
     * The emailed 6-digit code. Same answer as Log in; send `device_name` for a
     * bearer token. Five wrong tries spend the code.
     *
     * @unauthenticated
     */
    public function verifyCode(Request $request, LoginCodes $codes): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'string', 'max:12'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $codes->verifyCode($data['email'], $data['code']);
        if (! $user) {
            return response()->json(['error' => ['code' => 'invalid_code', 'message' => 'That code is not right or has expired.']], 422);
        }

        return $this->signIn($user, $request);
    }

    /**
     * Log in with a link
     *
     * The token from the emailed sign-in link (/login/link/{token}). Same
     * answer as Log in; send `device_name` for a bearer token.
     *
     * @unauthenticated
     */
    public function verifyLink(Request $request, LoginCodes $codes): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:100'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $codes->verifyLink($data['token']);
        if (! $user) {
            return response()->json(['error' => ['code' => 'invalid_link', 'message' => 'This link has been used or has expired. Ask for a new code.']], 422);
        }

        return $this->signIn($user, $request);
    }

    /** A bearer token for a native app (`device_name`), else the web session. */
    private function signIn(User $user, Request $request): JsonResponse
    {
        if ($user->isSuspended()) {
            return response()->json(['error' => ['code' => 'account_suspended', 'message' => 'Your account has been suspended.']], 403);
        }

        $token = null;
        if ($request->filled('device_name')) {
            $token = $user->createToken((string) $request->input('device_name'))->plainTextToken;
        } else {
            Auth::guard('web')->login($user);
            if ($request->hasSession()) {
                $request->session()->regenerate();
            }
        }

        return response()->json(['user' => new UserResource($user), 'token' => $token]);
    }

    /**
     * Log out
     *
     * Revokes the bearer token used for the request, or ends the web session.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        if ($token && method_exists($token, 'delete') && ! ($token instanceof TransientToken)) {
            $token->delete();
        } else {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return response()->json(['status' => 'ok']);
    }

    /**
     * Forgot password
     *
     * Emails a reset link (to /password/reset/{token}). Always answers 202, so
     * the response never reveals whether an account exists.
     *
     * @unauthenticated
     */
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $user = User::findByEmail($data['email']);
        if ($user && ! $user->isSuspended()) {
            Password::broker()->sendResetLink(['email' => $user->email]);
        }

        return response()->json(['status' => 'sent'], 202);
    }

    /**
     * Reset password
     *
     * Sets a new password with the emailed token. Same password rules as
     * registration.
     *
     * @unauthenticated
     */
    public function reset(Request $request, ResetUserPassword $action): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'password_confirmation' => ['required', 'string'],
        ]);

        $status = Password::broker()->reset($data, function (User $user, string $password) use ($action, $data) {
            $action->reset($user, ['password' => $password, 'password_confirmation' => $data['password_confirmation']]);
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['error' => ['code' => 'invalid_reset_link', 'message' => 'This reset link is invalid or has expired. Ask for a new one.']], 422);
        }

        return response()->json(['status' => 'reset']);
    }
}
