<?php

namespace App\Http\Controllers\User;

use App\Actions\ProcessUserTwoFactorSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\UserTwoFactorUpdateRequest;
use App\Services\TwoFactorService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PragmaRX\Google2FAQRCode\Google2FA;
use PragmaRX\Google2FAQRCode\QRCode\Bacon;

class TwoFactorSettingsController extends Controller
{
    public function __construct(
        protected TwoFactorService $twoFactor,
    ) {}

    public function update(UserTwoFactorUpdateRequest $request): RedirectResponse
    {
        if (ProcessUserTwoFactorSettings::handle($request)) {
            return redirect()->route('user.security.two-factor')
                ->withInfo('Setup your authorization app.');
        }

        return redirect()->route('user.security')->withMessage('Settings updated.');
    }

    /**
     * Setup the user 2Factor Auth, or show recovery codes once confirmed.
     */
    public function setup(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user->usesTwoFactor('authenticator') || ! $user->hasTwoFactorCode()) {
            return redirect()->route('user.security')->withInfo('Choose Authenticator as your two factor platform first.');
        }

        $data = [
            'manual' => null,
            'code' => null,
        ];

        if (! $user->hasConfirmedAuthenticator()) {
            $data = [
                'manual' => $user->two_factor_code,
                'code' => (new Google2FA)->setQrcodeService(
                    new Bacon(
                        new SvgImageBackEnd
                    )
                )->getQRCodeInline(
                    config('app.name'),
                    $user->email,
                    $user->two_factor_code,
                ),
            ];
        }

        // Show them the QR or manual code
        return view('user.authenticator', $data);
    }

    /**
     * Finish authenticator setup once the user enters a valid code from it.
     */
    public function confirm(Request $request): RedirectResponse
    {
        $request->validate([
            'one_time_password' => 'required|string|max:20',
        ]);

        $user = $request->user();

        if (! $user->hasUnconfirmedTwoFactor()) {
            return redirect()->route('user.security')->withErrors(['Authenticator setup has expired, please choose it again.']);
        }

        $code = trim((string) $request->input('one_time_password'));

        if (! $this->twoFactor->verifyAuthenticatorCode($user->two_factor_code, $code)) {
            return redirect()->route('user.security.two-factor')
                ->withErrors(['one_time_password' => 'Unable to confirm Two Factor. Check your app and try again.']);
        }

        $request->session()->forget(TwoFactorService::PENDING_PLATFORM_KEY);

        $user->update([
            'two_factor_platform' => 'authenticator',
            'two_factor_confirmed_at' => now(),
        ]);

        $user->setAndSendTwoFactorRecoveryCodes();
        $user->validateTwoFactorCode();

        activity('Enabled Two Factor Authenticator.');

        return redirect()->route('user.security')->withMessage('Two Factor confirmed');
    }
}
