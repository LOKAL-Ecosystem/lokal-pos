<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Answer an unknown email exactly like a known one, so the endpoint
        // cannot be used to discover which addresses have accounts.
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, fn () => new class implements FailedPasswordResetLinkRequestResponse
        {
            public function toResponse($request): JsonResponse
            {
                return new JsonResponse(['message' => trans(Password::RESET_LINK_SENT)]);
            }
        });
    }

    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // Deactivated accounts get the same answer as a wrong password.
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()->where('email', $request->string(Fortify::username())->value())->first();

            return $user !== null && $user->is_active && Hash::check($request->string('password')->value(), $user->password)
                ? $user
                : null;
        });

        // The reset link in the email opens the SPA, not the API.
        ResetPassword::createUrlUsing(fn ($user, string $token): string => rtrim(config()->string('app.frontend_url'), '/')
            .'/reset-password?'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]));

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->string(Fortify::username())->value()).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}
