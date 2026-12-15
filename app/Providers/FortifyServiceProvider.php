<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\PhoneOtp;
use Illuminate\Auth\Events\Registered;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
    }

    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        // The "login" field accepts an email address or a Bangladeshi mobile number.
        Fortify::authenticateUsing(function (Request $request): ?User {
            $login = trim((string) $request->input('login'));
            $phone = PhoneNumber::normalize($login);

            $user = $phone !== null
                ? User::where('phone', $phone)->first()
                : User::where('email', mb_strtolower($login))->first();

            if (! $user || ! $user->password || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if ($user->isFrozen()) {
                throw ValidationException::withMessages(['login' => __('This account is frozen. Ask your organizer to unfreeze it.')]);
            }

            return $user;
        });

        // "login" is not a column, so Fortify's default confirmation lookup fails: check the signed-in user's password directly.
        Fortify::confirmPasswordsUsing(fn (User $user, ?string $password): bool => $user->password !== null && $password !== null && Hash::check($password, $user->password));

        $this->registerViews();

        // New accounts verify their phone next; send the first code straight away.
        Event::listen(Registered::class, function (Registered $event): void {
            if ($event->user instanceof User && $event->user->phone) {
                // A rate-limited send must not fail registration; the user can resend.
                rescue(fn () => app(PhoneOtp::class)->send($event->user->phone, PhoneOtp::PURPOSE_VERIFY), report: false);
            }
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($request));
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }

    private function registerViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
            'forOrganizer' => Str::is(['/organizer', '/organizer/*'], parse_url((string) $request->session()->get('url.intended'), PHP_URL_PATH) ?: ''),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register'));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'token' => $request->route('token'),
            'email' => $request->query('email'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        // Nothing to confirm yet on an account without a password: set one first.
        Fortify::confirmPasswordView(fn (Request $request) => $request->user()->password === null
            ? redirect()->route('settings.security')
            : Inertia::render('auth/confirm-password'));
    }
}
