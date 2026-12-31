<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Notices\AdminAlerts;
use App\Domain\Notices\NoticeKind;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAdminAccess;
use App\Mail\AdminEmailChangedMail;
use App\Models\AdminAction;
use App\Models\User;
use App\Services\EmailChangeService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Laravel\Fortify\RecoveryCode;
use Laravel\Fortify\TwoFactorAuthenticationProvider;

/**
 * An admin's own sign-in: email (changed with a code sent to the new
 * address), password, two-factor sign-in (an authenticator app) and the step
 * that asks for it.
 */
class SecurityController extends Controller
{
    public function __construct(private readonly TwoFactorAuthenticationProvider $totp) {}

    /** Dark, light or as the computer has it; dark to begin with (user decision 2026-12-30). */
    public function appearance(Request $request): RedirectResponse
    {
        $data = $request->validate(['mode' => ['required', 'in:dark,light,auto']]);
        $request->user()->forceFill(['theme_mode' => $data['mode']])->save();

        return back();
    }

    /** Sends a code to the new address; the email changes once it is typed in. */
    public function email(Request $request, EmailChangeService $emails): RedirectResponse
    {
        $admin = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($admin->id), 'different:current_email'],
        ], [], ['email' => 'new email']);
        $email = mb_strtolower(trim($data['email']));
        if (User::findByEmail($email) !== null) {
            throw ValidationException::withMessages(['email' => 'Another account already uses this email.']);
        }
        $emails->requestChange($admin, $email);

        return redirect()->route('admin.security.index')->with('admin_success', 'A code is on its way to '.$email.'.');
    }

    public function confirmEmail(Request $request, EmailChangeService $emails): RedirectResponse
    {
        $admin = $request->user();
        $old = $admin->email;
        $emails->confirmChange($admin, (string) $request->validate(['code' => ['required', 'string', 'max:10']])['code']);
        // The old address hears about it, in case it was not them.
        Mail::to($old)->send(new AdminEmailChangedMail($admin->email));

        return redirect()->route('admin.security.index')->with('admin_success', 'Your email is now '.$admin->email.'.');
    }

    public function cancelEmail(Request $request, EmailChangeService $emails): RedirectResponse
    {
        $emails->cancelChange($request->user());

        return redirect()->route('admin.security.index')->with('admin_success', 'Email change cancelled.');
    }

    /** A new password signs every other device out; this one stays signed in. */
    public function password(Request $request): RedirectResponse
    {
        $admin = $request->user();
        // Its own error bag: the email form also asks for the current password.
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', Password::min(12), 'confirmed', 'different:current_password'],
        ]);
        $admin->forceFill(['password' => Hash::make($data['password']), 'password_set_at' => now()])->save();
        $admin->signOutEverywhere($request->session()->getId());

        return redirect()->route('admin.security.index')->with('admin_success', 'Password changed. Other devices are signed out.');
    }

    /** Which emails about the site this admin wants. */
    public function emails(Request $request): RedirectResponse
    {
        $admin = $request->user();
        $on = (array) $request->input('on', []);
        $changes = [];
        foreach (array_keys(AdminAlerts::kindsFor($admin)) as $kind) {
            $changes[$kind] = ['email' => in_array($kind, $on, true)];
        }
        NoticeKind::save($admin, $changes);

        return redirect()->route('admin.security.index')->with('admin_success', 'Saved which emails you get.');
    }

    public function index(Request $request): View
    {
        $admin = $request->user();
        $pending = $admin->hasTwoFactor() ? null : $request->session()->get('admin_two_factor_setup');

        return view('admin.security.index', [
            'admin' => $admin,
            'secret' => $pending,
            'qr' => $pending ? $this->qr($this->totp->qrCodeUrl(config('app.name').' Admin', $admin->email, $pending)) : null,
            'codes' => $request->session()->get('admin_recovery_codes'),
            'emails' => array_map(fn (string $label, string $kind) => ['kind' => $kind, 'label' => $label, 'on' => NoticeKind::wants($admin, $kind, 'email')], $kinds = AdminAlerts::kindsFor($admin), array_keys($kinds)),
        ]);
    }

    /** Starts the setup: the secret waits in the session until a code from the app proves it was scanned. */
    public function enable(Request $request): RedirectResponse
    {
        abort_if($request->user()->hasTwoFactor(), 422);
        $request->session()->put('admin_two_factor_setup', $this->totp->generateSecretKey(32));

        return redirect()->route('admin.security.index');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $admin = $request->user();
        $secret = $request->session()->get('admin_two_factor_setup');
        abort_if($admin->hasTwoFactor() || ! $secret, 422);
        $this->throttled($request, fn () => $this->totp->verify($secret, $this->code($request)));

        $codes = $this->freshCodes();
        $admin->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => $codes, 'two_factor_confirmed_at' => now()])->save();
        $request->session()->forget('admin_two_factor_setup');
        $request->session()->put(EnsureAdminAccess::SESSION_KEY, $admin->id);

        return redirect()->route('admin.security.index')->with('admin_recovery_codes', $codes)->with('admin_success', 'Two-factor sign-in is on.');
    }

    public function codes(Request $request): RedirectResponse
    {
        $admin = $request->user();
        abort_unless($admin->hasTwoFactor(), 422);
        $request->validate(['password' => ['required', 'current_password']]);
        $codes = $this->freshCodes();
        $admin->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return redirect()->route('admin.security.index')->with('admin_recovery_codes', $codes)->with('admin_success', 'New recovery codes. The old ones no longer work.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $request->user()->clearTwoFactor();

        return redirect()->route('admin.security.index')->with('admin_success', 'Two-factor sign-in is off.');
    }

    /** An owner lets a colleague who lost their phone in again. */
    public function reset(User $user): RedirectResponse
    {
        abort_unless($user->account_type === 'admin' && $user->hasTwoFactor(), 404);
        $user->clearTwoFactor();
        $user->signOutEverywhere();

        return back()->with('admin_success', 'Two-factor sign-in reset. They sign in with their password and can set it up again.');
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        if (! $request->user()->hasTwoFactor() || (int) $request->session()->get(EnsureAdminAccess::SESSION_KEY) === (int) $request->user()->id) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.security.challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $admin = $request->user();
        abort_unless($admin->hasTwoFactor(), 422);

        $this->throttled($request, function () use ($request, $admin) {
            $code = $this->code($request);
            if (preg_match('/^\d{6}$/', $code)) {
                return $this->totp->verify($admin->two_factor_secret, $code);
            }
            // A recovery code works once.
            $left = $admin->two_factor_recovery_codes ?? [];
            $hit = collect($left)->first(fn (string $c) => hash_equals($c, $code));
            if ($hit === null) {
                return false;
            }
            $admin->forceFill(['two_factor_recovery_codes' => array_values(array_diff($left, [$hit]))])->save();
            AdminAction::query()->create(['admin_user_id' => $admin->id, 'admin_name' => $admin->name, 'action' => 'security.recovery-code-used', 'ip' => $request->ip()]);

            return true;
        });

        $request->session()->regenerate();
        $request->session()->put(EnsureAdminAccess::SESSION_KEY, $admin->id);

        return redirect()->intended(route('admin.dashboard'));
    }

    private function code(Request $request): string
    {
        return trim(str_replace(' ', '', (string) $request->validate(['code' => ['required', 'string', 'max:40']])['code']));
    }

    /** Five wrong codes a minute, then wait. */
    private function throttled(Request $request, callable $check): void
    {
        $key = 'admin-2fa:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Wait a minute and try again.']);
        }
        if (! $check()) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['code' => 'That code is not correct.']);
        }
        RateLimiter::clear($key);
    }

    /** @return list<string> */
    private function freshCodes(): array
    {
        return array_map(fn () => RecoveryCode::generate(), range(1, 8));
    }

    private function qr(string $url): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 0), new SvgImageBackEnd)))->writeString($url);

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }
}
