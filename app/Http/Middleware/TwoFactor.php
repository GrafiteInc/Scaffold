<?php

namespace App\Http\Middleware;

use App\Services\TwoFactorService;
use Closure;
use Illuminate\Http\Request;

class TwoFactor
{
    public const MESSAGE = 'Two factor verification is required.';

    public function __construct(
        protected TwoFactorService $twoFactor,
    ) {}

    /**
     * Require the current session to have completed two factor.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user || ! $this->twoFactor->isRequiredFor($user)) {
            return $next($request);
        }

        if ($this->twoFactor->isVerified($request, $user)) {
            $this->twoFactor->recordActivity($request);

            return $next($request);
        }

        if ($request->is('ajax/*') || $request->expectsJson()) {
            return response()->json([
                'message' => self::MESSAGE,
                'two_factor_required' => true,
            ], 403);
        }

        // The code is sent by the verification page (TwoFactorController), which
        // returns to the page asked for here.
        return redirect()->guest(route('verification.two-factor.code'));
    }
}
