<?php

namespace App\Models\Concerns;

use App\Notifications\TwoFactorRecoveryNotification;
use PragmaRX\Recovery\Recovery;

trait HasTwoFactor
{
    public function hasUnconfirmedTwoFactor()
    {
        return session('auth.two_factor_platform_temp', false);
    }

    public function usesTwoFactor($type)
    {
        if (session('auth.two_factor_platform_temp')) {
            return session('auth.two_factor_platform_temp') === $type;
        }

        return $this->two_factor_platform === $type;
    }

    public function setTwoFactorCodeAttribute($value)
    {
        $this->attributes['two_factor_code'] = is_null($value) ? $value : encrypt($value);
    }

    public function setTwoFactorRecoveryCodesAttribute($value)
    {
        $this->attributes['two_factor_recovery_codes'] = is_null($value) ? $value : encrypt($value);
    }

    public function getTwoFactorCodeAttribute($value)
    {
        if (! is_null($value)) {
            return decrypt($value);
        }

        return null;
    }

    public function getTwoFactorRecoveryCodesAttribute($value)
    {
        if (! is_null($value)) {
            return decrypt($value);
        }

        return null;
    }

    public function setTwoFactorCode()
    {
        if ($this->usesTwoFactor('authenticator')) {
            return $this->setTwoFactorForAuthenticator();
        }

        // Email codes are issued per login by OneTimePasswordService.
        return null;
    }

    public function hasTwoFactorCode()
    {
        return ! is_null($this->two_factor_code);
    }

    public function notConfirmedTwoFactor()
    {
        return ! session('auth.two_factor_confirmed', false);
    }

    public function hasConfirmedAuthenticator()
    {
        return ! is_null($this->two_factor_confirmed_at);
    }

    public function validateTwoFactorCode()
    {
        session()->put('auth.two_factor_confirmed', true);
    }

    public function getTwoFactorPlatformAttribute($value)
    {
        return $value;
    }

    /**
     * two_factor_code only ever holds the authenticator (TOTP) secret.
     */
    public function setTwoFactorForAuthenticator()
    {
        $google2fa = app('pragmarx.google2fa');
        $code = $google2fa->generateSecretKey();

        $this->update([
            'two_factor_code' => $code,
        ]);

        return $code;
    }

    public function setAndSendTwoFactorRecoveryCodes()
    {
        $recovery = new Recovery;
        $recoveryCodes = $recovery->toArray();

        $this->update([
            'two_factor_recovery_codes' => implode(',', $recoveryCodes),
        ]);

        $this->notify(new TwoFactorRecoveryNotification($recoveryCodes));
    }
}
