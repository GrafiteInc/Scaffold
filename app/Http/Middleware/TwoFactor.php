<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use PragmaRX\Google2FALaravel\Support\Authenticator;

class TwoFactor
{
    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();

        if ($user->notConfirmedTwoFactor()) {
            // The code is sent by the verification page (TwoFactorController).
            if ($user->usesTwoFactor('email')) {
                return redirect(route('verification.two-factor.code'));
            }

            if ($user->usesTwoFactor('authenticator')) {
                $authenticator = app(Authenticator::class)->boot($request);

                if (! $authenticator->isAuthenticated()) {
                    return redirect(route('verification.two-factor'));
                }
            }
        }

        return $next($request);
    }
}
