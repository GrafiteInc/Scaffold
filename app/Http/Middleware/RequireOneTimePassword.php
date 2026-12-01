<?php

namespace App\Http\Middleware;

use App\Enums\OneTimePasswordPurpose;
use App\Services\OneTimePasswordService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Step-up confirmation: the user must enter an emailed one-time code before
 * the route runs. Confirmation lasts `otp.confirm_timeout` seconds per purpose.
 *
 *   otp:{purpose}          always challenge
 *   otp:{purpose},{field}  challenge only when the request changes $user->{field}
 *
 * Web only. Refused outright while impersonating, since the code would go to
 * the impersonated user.
 */
class RequireOneTimePassword
{
    public const MESSAGE = 'Confirm this action with the code we email you.';

    public const IMPERSONATING_MESSAGE = 'This action isn\'t available while logged in as another user.';

    public function __construct(
        protected OneTimePasswordService $otp,
    ) {}

    public function handle(Request $request, Closure $next, string $purpose, ?string $field = null): Response
    {
        $purpose = OneTimePasswordPurpose::from($purpose);
        $user = $request->user();

        if (! $user || ($field !== null && ! $this->changes($request, $field))) {
            return $next($request);
        }

        $wantsJson = $request->is('ajax/*') || $request->expectsJson();

        if ($request->session()->has('original_user')) {
            return $wantsJson
                ? response()->json(['message' => self::IMPERSONATING_MESSAGE], 403)
                : redirect()->back()->withErrors(self::IMPERSONATING_MESSAGE);
        }

        if ($this->otp->isConfirmed($purpose)) {
            return $next($request);
        }

        if ($wantsJson) {
            return response()->json([
                'message' => self::MESSAGE,
                'otp_required' => true,
                'purpose' => $purpose->value,
            ], 403);
        }

        // A PUT or DELETE can't be replayed by a redirect, so send the user
        // back to the form they submitted from to submit it again.
        $intended = $request->isMethod('GET') ? $request->fullUrl() : url()->previous();

        $request->session()->put('url.intended', $intended);
        $request->session()->put('otp.resubmit', ! $request->isMethod('GET'));

        return redirect()->route('otp.challenge', $purpose);
    }

    protected function changes(Request $request, string $field): bool
    {
        return trim((string) $request->input($field)) !== trim((string) $request->user()->getAttribute($field));
    }
}
