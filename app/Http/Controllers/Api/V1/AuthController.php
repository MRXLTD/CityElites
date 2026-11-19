<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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

        $user = User::query()->where('email', $request->string('email'))->first();
        if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
            RateLimiter::hit($key, 60);

            return response()->json(['error' => ['code' => 'invalid_credentials', 'message' => 'The email or password is not correct.']], 422);
        }
        if ($user->isSuspended()) {
            return response()->json(['error' => ['code' => 'account_suspended', 'message' => 'Your account has been suspended.']], 403);
        }
        RateLimiter::clear($key);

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
}
