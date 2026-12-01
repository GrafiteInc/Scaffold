<?php

namespace App\Http\Controllers\Auth;

use App\Enums\OneTimePasswordPurpose;
use App\Http\Controllers\Controller;
use App\Services\OneTimePasswordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PragmaRX\Google2FALaravel\Support\Authenticator;

class TwoFactorController extends Controller
{
    public function __construct(
        protected OneTimePasswordService $otp,
    ) {}

    /**
     * Email users get a code when they land here, unless this session
     * already has a live one.
     */
    public function showForm(Request $request): View
    {
        $user = $request->user();

        if ($user->usesTwoFactor('email')) {
            $this->otp->issueIfNeeded($user, OneTimePasswordPurpose::Login);
        }

        return view('auth.two-factor');
    }

    /**
     * Verification for Two Factor Auth
     */
    public function verify(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->usesTwoFactor('email')
            && ! $this->otp->verify($user, OneTimePasswordPurpose::Login, $request->input('one_time_password'))
        ) {
            return back()->withErrors(['one_time_password' => 'That code is invalid or has expired.']);
        }

        if ($user->usesTwoFactor('authenticator')) {
            $authenticator = app(Authenticator::class)->boot($request);

            if (! $authenticator->isAuthenticated()) {
                abort(401, 'Invalid code.');
            }
        }

        $user->validateTwoFactorCode();

        return $this->verified();
    }

    /**
     * Send a fresh email code (subject to the resend cooldown).
     */
    public function resend(Request $request): RedirectResponse
    {
        abort_unless($request->user()->usesTwoFactor('email'), 404);

        $this->otp->issue($request->user(), OneTimePasswordPurpose::Login);

        return back()->withMessage('A new code is on its way.');
    }

    /**
     * Verification response.
     */
    public function verified(): RedirectResponse
    {
        return redirect()->route('dashboard')->withMessage('Two Factor verified.');
    }
}
