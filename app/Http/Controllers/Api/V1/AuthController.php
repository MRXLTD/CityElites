<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Identity\EmailLogins;
use App\Domain\Identity\LoginCodes;
use App\Domain\Identity\ResetCodes;
use App\Domain\Identity\WebLinks;
use App\Domain\Membership\Leaving;
use App\Domain\Team\Acting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Support\AppVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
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
            return response()->json(['error' => ['code' => 'too_many_attempts', 'message' => w('Too many attempts. Wait a minute and try again.')]], 429);
        }

        $user = User::findByEmail((string) $request->input('email'));
        if (! $user?->mayLogIn() || ! Hash::check((string) $request->input('password'), $user->password)) {
            RateLimiter::hit($key, 60);

            return response()->json(['error' => ['code' => 'invalid_credentials', 'message' => w('The email or password is not correct.')]], 422);
        }
        RateLimiter::clear($key);

        return $this->signIn($user, $request);
    }

    /**
     * Begin to log in
     *
     * The email alone. Whoever has chosen a password picks between it and a code
     * (`password` is true); whoever has none is sent the code at once (user decision
     * 2026-12-31), as by Email a login code. An address nobody has gets the same
     * answer as one with a password.
     *
     * @unauthenticated
     */
    public function start(Request $request, LoginCodes $codes): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'app_scheme' => ['nullable', 'string', 'max:100'],
        ]);
        $user = User::findByEmail($data['email']);
        $password = ! $user?->mayLogIn() || $user->hasPassword();
        if (! $password) {
            $codes->send($data['email'], $data['app_scheme'] ?? null);
        }

        return response()->json(['password' => $password, 'resend_after' => LoginCodes::RESEND_SECONDS]);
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
        if (! $user?->mayLogIn()) {
            return response()->json(['error' => ['code' => 'invalid_code', 'message' => w('That code is not right or has expired.')]], 422);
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
    public function verifyLink(Request $request, LoginCodes $codes, WebLinks $web, EmailLogins $emails): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:100'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $codes->verifyLink($data['token']) ?? $web->verifyLink($data['token']) ?? $emails->verifyLink($data['token']);
        if (! $user?->mayLogIn()) {
            return response()->json(['error' => ['code' => 'invalid_link', 'message' => w('This link has been used or has expired. Ask for a new code.')]], 422);
        }

        return $this->signIn($user, $request);
    }

    /**
     * Activate your card
     *
     * A newly approved creator signs in with the card number from their
     * welcome email, nothing else (user decision 2026-12-18). It works once,
     * within ACTIVATION_DAYS of the welcome email, and not after the card has been
     * opened in the app (others may have seen it). Because the number alone
     * is the key, misses are counted per address (5 an hour) and for
     * everyone together (GLOBAL_MISSES an hour, then activation pauses; the
     * email code still works). Same answer as Log in.
     *
     * @unauthenticated
     */
    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'card_number' => ['required', 'string', 'max:20'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $ipMisses = 'card-activate-ip:'.sha1((string) $request->ip());
        $allMisses = 'card-activate-all:'.now()->format('YmdH');
        $refused = fn () => response()->json(['error' => ['code' => 'invalid_card', 'message' => w('Please check your card number. We sent it to you by e-mail.')]], 422);
        if ((int) Cache::get($ipMisses, 0) >= 5 || (int) Cache::get($allMisses, 0) >= self::GLOBAL_MISSES) {
            return $refused();
        }

        $number = preg_replace('/\D/', '', $data['card_number']);
        $user = strlen($number) === 8 && User::isCardNumber($number)
            ? User::query()->where('card_number', $number)->where('account_type', 'influencer')->whereNull('card_activated_at')
                // Within ACTIVATION_DAYS of the last welcome email (an admin can send it again).
                ->whereExists(fn ($q) => $q->from('membership_requests')->whereColumn('membership_requests.user_id', 'users.id')
                    ->where('membership_requests.invited_at', '>', now()->subDays(self::ACTIVATION_DAYS)))
                ->first()
            : null;
        if (! $user || ! $user->isApproved()) {
            foreach ([[$ipMisses, now()->addHour()], [$allMisses, now()->addHours(2)]] as [$key, $ttl]) {
                Cache::add($key, 0, $ttl);
                Cache::increment($key);
            }

            return $refused();
        }

        $user->forceFill(['card_activated_at' => now()])->save();

        return $this->signIn($user, $request);
    }

    /** How long after the welcome email the card number activates the account. */
    public const ACTIVATION_DAYS = 30;

    /** Wrong card numbers an hour, from everyone, before activation pauses. */
    public const GLOBAL_MISSES = 200;

    /**
     * A bearer token for a native app (`device_name`), else the web session. A
     * suspended member comes in too, and their app says so (`user.suspended`).
     */
    private function signIn(User $user, Request $request): JsonResponse
    {
        // Older iPhone builds have no page for it: they keep the refusal they know.
        $canSaySo = ! $request->filled('device_name') || AppVersion::atLeast($request, AppVersion::SAYS_SUSPENDED);
        $account = Acting::begin($user)->account;
        $shut = $user->isSuspended() ? $user : $account;
        if ($shut->isSuspended() && ! $canSaySo) {
            return response()->json(['error' => ['code' => 'account_suspended', 'message' => $shut->suspendedMessage()]], 403);
        }
        if (! $shut->isSuspended()) {
            app(Leaving::class)->resume($account);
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
        $token = Acting::login($request)?->currentAccessToken();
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
     * Emails a 6-digit code (valid 10 minutes) and a reset link (to
     * /password/reset/{token}, valid 60). Always answers 202, so the response
     * never reveals whether an account exists, with how many seconds to wait
     * before asking again.
     *
     * @unauthenticated
     */
    public function forgot(Request $request, ResetCodes $codes): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $codes->send($data['email']);

        return response()->json(['status' => 'sent', 'resend_after' => ResetCodes::RESEND_SECONDS], 202);
    }

    /**
     * Check a reset code
     *
     * Trades the emailed 6-digit code for the token Reset password takes (it
     * replaces the emailed link's). Five wrong tries spend the code.
     *
     * @unauthenticated
     */
    public function resetCode(Request $request, ResetCodes $codes): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $token = $codes->exchange($data['email'], $data['code']);
        if (! $token) {
            return response()->json(['error' => ['code' => 'invalid_code', 'message' => w('That code is not right or has expired.')]], 422);
        }

        return response()->json(['token' => (string) $token]);
    }

    /**
     * Reset password
     *
     * Sets a new password with the token from the emailed link or from Check a
     * reset code, ends every other sign-in and logs in. Same password rules as
     * registration; same answer as Log in (send `device_name` for a bearer token).
     *
     * @unauthenticated
     */
    public function reset(Request $request, ResetUserPassword $action, ResetCodes $codes): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'password_confirmation' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        // The broker matches the email exactly; members may type other capitals.
        $email = User::findByEmail($data['email'])?->email ?? $data['email'];

        $member = null;
        $status = Password::broker()->reset(['email' => $email] + Arr::except($data, 'device_name'), function (User $user, string $password) use ($action, $data, &$member) {
            $action->reset($user, ['password' => $password, 'password_confirmation' => $data['password_confirmation']]);
            $member = $user;
        });

        if ($status !== Password::PASSWORD_RESET || ! $member) {
            return response()->json(['error' => ['code' => 'invalid_reset_link', 'message' => w('This reset link is invalid or has expired. Ask for a new one.')]], 422);
        }
        $codes->spend($member);
        $member->signOutEverywhere();

        return $this->signIn($member, $request);
    }
}
