<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use RyanChandler\LaravelCloudflareTurnstile\Rules\Turnstile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks the Cloudflare Turnstile token of a public form. Does nothing until
 * both TURNSTILE_* keys are set. If Cloudflare can't be reached the form is
 * refused, not let through.
 */
class VerifyTurnstile
{
    public const FIELD = 'cf-turnstile-response';

    public function handle(Request $request, Closure $next): Response
    {
        if (config('services.turnstile.enabled')) {
            Validator::make($request->only(self::FIELD), [
                self::FIELD => ['bail', 'required', 'string', 'max:2048', new Turnstile],
            ], [
                'required' => __('Please confirm that you are human.'),
            ])->validate();
        }

        return $next($request);
    }
}
