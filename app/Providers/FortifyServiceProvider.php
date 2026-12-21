<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\ChurchAwareLoginResponse;
use App\Support\ChurchDomainContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponse::class, ChurchAwareLoginResponse::class);
        $this->app->singleton(RegisterResponse::class, ChurchAwareLoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponse::class, ChurchAwareLoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(function (Request $request) {
            $redirect = $request->string('redirect')->toString();

            if ($redirect === '' && $request->session()->has('url.intended')) {
                $intended = (string) $request->session()->get('url.intended');
                $parts = parse_url($intended);
                if ($parts !== false && ! empty($parts['path'])) {
                    $redirect = $parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '');
                }
            }

            if ($redirect === '') {
                $referer = (string) $request->headers->get('referer', '');
                $refererParts = $referer !== '' ? parse_url($referer) : false;
                $refererHost = is_array($refererParts) ? ($refererParts['host'] ?? null) : null;
                $refererPath = is_array($refererParts) ? ($refererParts['path'] ?? null) : null;

                if (
                    is_string($refererHost)
                    && strcasecmp($refererHost, $request->getHost()) === 0
                    && is_string($refererPath)
                    && $refererPath !== ''
                    && ! Str::startsWith($refererPath, ['/login', '/register', '/forgot-password', '/reset-password', '/two-factor-challenge', '/logout'])
                ) {
                    $redirect = $refererPath.(isset($refererParts['query']) ? '?'.$refererParts['query'] : '');
                }
            }

            if ($redirect !== '') {
                $request->session()->put('auth.login_redirect', $redirect);
            } else {
                $request->session()->forget('auth.login_redirect');
            }

            return Inertia::render('auth/Login', [
                'canResetPassword' => Features::enabled(Features::resetPasswords()),
                'status' => $request->session()->get('status'),
                'church' => app(ChurchDomainContext::class)->church()?->only(['id', 'name', 'domain']),
                'redirect' => $redirect ?: null,
            ]);
        });

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(function (Request $request) {
            $redirect = $request->string('redirect')->toString();

            if ($redirect !== '') {
                $request->session()->put('auth.login_redirect', $redirect);
            }

            return Inertia::render('auth/Register', [
                'passwordRules' => Password::defaults()->toPasswordRulesString(),
                'redirect' => $redirect ?: null,
            ]);
        });

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
