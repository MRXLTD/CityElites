<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Identity\LoginCodes;
use App\Domain\Membership\DataExport;
use App\Domain\Membership\SignIns;
use App\Domain\Team\Acting;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Privacy & security in the settings: password, sign-ins and the member's own data (user decision 2026-12-25). */
class SecurityController extends Controller
{
    /**
     * Set a password
     *
     * Confirmed with the `current_password`, or with a `code` from `POST
     * /auth/login-code` (who never chose a password has only that). Ends every
     * other sign-in.
     *
     * @return array{status: string}
     */
    public function password(Request $request, ResetUserPassword $action, LoginCodes $codes): array
    {
        $user = Acting::login($request);
        $data = $request->validate([
            'current_password' => ['required_without:code', 'nullable', 'string'],
            'code' => ['required_without:current_password', 'nullable', 'string', 'size:6'],
            'password' => ['required', 'string', 'confirmed'],
        ]);
        self::confirmIsMember($user, $codes, $data['current_password'] ?? null, $data['code'] ?? null, 'current_password');
        $action->reset($user, $request->only('password', 'password_confirmation'));

        $token = $user->currentAccessToken();
        $user->signOutEverywhere($request->hasSession() ? $request->session()->getId() : null, $token instanceof PersonalAccessToken ? (int) $token->getKey() : null);

        return ['status' => 'changed'];
    }

    /**
     * Where I am signed in
     *
     * Browsers and phones, this one first.
     *
     * @response array{data: list<array{id: string, kind: string, name: string, ip: string|null, last_active_at: string|null, current: bool}>}
     */
    public function index(Request $request): array
    {
        return ['data' => SignIns::of(Acting::login($request), $request)];
    }

    /**
     * Log out a device
     *
     * @response array{data: list<array{id: string, kind: string, name: string, ip: string|null, last_active_at: string|null, current: bool}>}
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        abort_unless(SignIns::end(Acting::login($request), $id), 404);

        return response()->json(['data' => SignIns::of(Acting::login($request), $request)]);
    }

    /**
     * Log out everywhere else
     *
     * @response array{data: list<array{id: string, kind: string, name: string, ip: string|null, last_active_at: string|null, current: bool}>}
     */
    public function destroyOthers(Request $request): JsonResponse
    {
        $token = Acting::login($request)->currentAccessToken();
        Acting::login($request)->signOutEverywhere($request->hasSession() ? $request->session()->getId() : null, $token instanceof PersonalAccessToken ? (int) $token->getKey() : null);

        return response()->json(['data' => SignIns::of(Acting::login($request), $request)]);
    }

    /**
     * Download my data
     *
     * Everything we keep about the signed-in member as one ZIP: a page to
     * read, the same as data, and the files they sent. Whoever opened a brand
     * gets the brand's data too; others in its team only what is about them.
     */
    public function export(Request $request, DataExport $export): BinaryFileResponse
    {
        $acting = Acting::for($request->user());
        $account = $acting->isMain() ? $acting->account : $acting->login;
        $name = Str::slug(config('app.name').' '.$account->displayName().' '.now()->toDateString()).'.zip';

        return response()->download($export->make($acting->login, $account), $name, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store'])->deleteFileAfterSend();
    }

    /** Whoever holds the phone need not be the member: the password, or a code sent to their email. */
    public static function confirmIsMember(User $user, LoginCodes $codes, ?string $password, ?string $code, string $field = 'password'): void
    {
        if (filled($code)) {
            if ($codes->verifyCode((string) $user->email, (string) $code)?->is($user) !== true) {
                throw ValidationException::withMessages(['code' => 'That code is not right.']);
            }
        } elseif (! Hash::check((string) $password, (string) $user->password)) {
            throw ValidationException::withMessages([$field => 'That password is not right.']);
        }
    }
}
