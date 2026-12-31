<?php

namespace App\Actions;

use App\Services\TwoFactorService;
use Illuminate\Http\Request;

/**
 * Apply a change of two factor platform from the security page.
 *
 * Email takes effect at once. An authenticator is only staged: the secret is
 * saved and the session remembers the pending platform, but the saved
 * platform doesn't change until TwoFactorSettingsController::confirm sees a
 * valid code, so abandoning setup can't lock the user out.
 *
 * Returns true when the user should be sent on to authenticator setup.
 */
class ProcessUserTwoFactorSettings
{
    public static function handle(Request $request): bool
    {
        $user = $request->user();
        $twoFactor = app(TwoFactorService::class);
        $platform = $request->input('two_factor_platform') ?: null;
        $pending = $request->session()->get(TwoFactorService::PENDING_PLATFORM_KEY);

        if ($platform === 'authenticator') {
            if ($user->two_factor_platform === 'authenticator' && $user->hasConfirmedAuthenticator()) {
                return false;
            }

            // Re-saving mid-setup keeps the secret the user may have scanned.
            if ($pending !== 'authenticator' || ! $user->hasTwoFactorCode()) {
                $user->update([
                    'two_factor_confirmed_at' => null,
                    'two_factor_recovery_codes' => null,
                ]);
                $user->setTwoFactorForAuthenticator();
            }

            $request->session()->put(TwoFactorService::PENDING_PLATFORM_KEY, 'authenticator');

            activity('Started Two Factor Authenticator setup.');

            return true;
        }

        $request->session()->forget(TwoFactorService::PENDING_PLATFORM_KEY);

        if ($platform === $user->two_factor_platform && is_null($pending)) {
            return false;
        }

        $user->update([
            'two_factor_platform' => $platform,
            'two_factor_code' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ]);

        if ($platform === 'email') {
            activity('Changed Two Factor Authenticator.');

            // The user is signed in and verified here, so this session stays verified.
            $twoFactor->markVerified($request, $user);
        } else {
            activity('Disabled Two Factor Authenticator.');

            $twoFactor->forget($request);
        }

        return false;
    }
}
