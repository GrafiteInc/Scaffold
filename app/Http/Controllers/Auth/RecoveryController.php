<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Turn off two factor with one of the recovery codes emailed when the
 * authenticator was confirmed. The password is still needed to log in.
 */
class RecoveryController extends Controller
{
    public function show(Request $request): View
    {
        return view('auth.recovery');
    }

    /**
     * Verification for Two Factor Auth
     */
    public function verify(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => 'required|email',
            'recovery_code' => 'required|string|max:100',
        ]);

        $user = User::where('email', $request->email)->first();

        if ($user && $this->matches($user, (string) $request->recovery_code)) {
            $user->update([
                'two_factor_platform' => null,
                'two_factor_code' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_recovery_codes' => null,
            ]);

            app(TwoFactorService::class)->forget($request);

            return $this->verified();
        }

        return redirect()->route('recovery')
            ->withInput($request->only('email'))
            ->withErrors(['recovery_code' => 'Invalid Code.']);
    }

    /**
     * Verification response.
     */
    public function verified(): RedirectResponse
    {
        return redirect()->route('dashboard')->withMessage('Two Factor reset.');
    }

    protected function matches(User $user, string $input): bool
    {
        $input = trim($input);

        if ($input === '' || is_null($user->two_factor_recovery_codes)) {
            return false;
        }

        return Str::of($user->two_factor_recovery_codes)
            ->explode(',')
            ->contains(fn ($code) => hash_equals((string) $code, $input));
    }
}
