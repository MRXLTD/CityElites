<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\PasswordResetResponse;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\PasswordResetResponse as PasswordResetResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(PasswordResetResponseContract::class, PasswordResetResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
		Fortify::loginView(fn () => redirect('/'));
		Fortify::registerView(fn () => redirect('/'));
        // The "send recovery email" step lives in-app as an action-sheet
        // (#menu-forgot, AJAX-submitted straight to password.email — see
        // app-theme.js's setupAjaxForgotPassword()), same as login/register
        // — nothing in-app ever links to this GET route, so it's the same
        // defensive redirect-to-home as loginView()/registerView() above,
        // not a real page.
        Fortify::requestPasswordResetLinkView(fn () => redirect('/'));
        // Unlike every other auth screen, this ONE step is a genuine
        // standalone page rather than an action-sheet — it's reached by
        // clicking a link in an emailed message from OUTSIDE the app
        // entirely, not by in-app navigation, so there's no sheet to open
        // it from. resources/views/auth/reset-password.blade.php.
        Fortify::resetPasswordView(fn ($request) => view('auth.reset-password', [
            'request' => $request,
        ]));
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        // Overrides Fortify's default Auth::attempt()-based check (which
        // has no way to know about suspended_at — that's an app-level
        // concern, not a real Authenticatable credential) so a suspended
        // account is rejected at login time regardless of a correct
        // password, with a message that surfaces through the SAME
        // generic login-error toast every other login failure already
        // uses (layouts/app.blade.php's $errors->any() block) — no
        // separate client-side handling needed for this case.
        Fortify::authenticateUsing(function (Request $request) {
            $user = User::where('email', $request->email)->first();

            if (! $user || ! Hash::check($request->password, $user->password)) {
                return null;
            }

            if ($user->isSuspended()) {
                throw ValidationException::withMessages([
                    Fortify::username() => 'Your account has been suspended.',
                ]);
            }

            return $user;
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });
    }
}
