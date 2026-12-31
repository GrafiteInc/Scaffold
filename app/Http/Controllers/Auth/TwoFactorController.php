<?php

namespace App\Http\Controllers\Auth;

use App\Enums\OneTimePasswordPurpose;
use App\Http\Controllers\Controller;
use App\Services\OneTimePasswordService;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TwoFactorController extends Controller
{
    public function __construct(
        protected TwoFactorService $twoFactor,
        protected OneTimePasswordService $otp,
    ) {}

    /**
     * Email users get a code when they land here, unless this session
     * already has a live one.
     */
    public function showForm(Request $request): View
    {
        $user = $request->user();

        if ($user->two_factor_platform === 'email') {
            $this->otp->issueIfNeeded($user, OneTimePasswordPurpose::Login);
        }

        return view('auth.two-factor');
    }

    /**
     * Verification for Two Factor Auth
     */
    public function verify(Request $request): RedirectResponse
    {
        $request->validate([
            'one_time_password' => 'required|string|max:20',
        ]);

        if (! $this->twoFactor->attempt($request, $request->user(), $request->input('one_time_password'))) {
            return redirect()->route('verification.two-factor.code')
                ->withErrors(['one_time_password' => 'That code is invalid or has expired.']);
        }

        return $this->verified();
    }

    /**
     * Send a fresh email code (subject to the resend cooldown).
     */
    public function resend(Request $request): RedirectResponse
    {
        abort_unless($request->user()->two_factor_platform === 'email', 404);

        $this->otp->issue($request->user(), OneTimePasswordPurpose::Login);

        return redirect()->route('verification.two-factor.code')->withMessage('A new code is on its way.');
    }

    /**
     * Verification response.
     */
    public function verified(): RedirectResponse
    {
        return redirect()->intended(route('dashboard'))->withMessage('Two Factor verified.');
    }
}
