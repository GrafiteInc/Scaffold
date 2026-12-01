<?php

namespace App\Http\Controllers\Auth;

use App\Enums\OneTimePasswordPurpose;
use App\Http\Controllers\Controller;
use App\Services\OneTimePasswordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The step-up challenge page that RequireOneTimePassword redirects to. The
 * email 2FA login has its own page (TwoFactorController).
 */
class OneTimePasswordController extends Controller
{
    public function __construct(
        protected OneTimePasswordService $service,
    ) {}

    public function show(Request $request, OneTimePasswordPurpose $purpose): View
    {
        $this->ensureStepUp($purpose);

        $sent = $this->service->issueIfNeeded($request->user(), $purpose) !== null;

        return view('auth.one-time-password', [
            'purpose' => $purpose,
            'sent' => $sent,
            'wait' => $sent ? 0 : $this->service->cooldownRemaining($request->user(), $purpose),
        ]);
    }

    public function verify(Request $request, OneTimePasswordPurpose $purpose): RedirectResponse
    {
        $this->ensureStepUp($purpose);

        $request->validate([
            'one_time_password' => 'required|digits:'.config('otp.length', 6),
        ]);

        if (! $this->service->verify($request->user(), $purpose, $request->input('one_time_password'))) {
            return back()->withErrors(['one_time_password' => 'That code is invalid or has expired.']);
        }

        $this->service->confirm($purpose);

        $message = $request->session()->pull('otp.resubmit', false)
            ? 'Code confirmed. Submit your change again to finish.'
            : 'Code confirmed.';

        return redirect()->intended(route('dashboard'))->withMessage($message);
    }

    public function resend(Request $request, OneTimePasswordPurpose $purpose): RedirectResponse
    {
        $this->ensureStepUp($purpose);

        $this->service->issue($request->user(), $purpose);

        return back()->withMessage('A new code is on its way.');
    }

    protected function ensureStepUp(OneTimePasswordPurpose $purpose): void
    {
        abort_if($purpose === OneTimePasswordPurpose::Login, 404);
    }
}
