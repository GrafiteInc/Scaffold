<?php

namespace App\Models\Concerns;

use App\Notifications\TwoFactorRecoveryNotification;
use App\Services\TwoFactorService;
use PragmaRX\Recovery\Recovery;

trait HasTwoFactor
{
    /**
     * The platform this session is setting up but hasn't confirmed yet.
     */
    public function hasUnconfirmedTwoFactor()
    {
        return session(TwoFactorService::PENDING_PLATFORM_KEY, false);
    }

    /**
     * The platform in use, or being set up, in this session. Login enforcement
     * reads the saved two_factor_platform instead (see TwoFactorService).
     */
    public function usesTwoFactor($type)
    {
        if (session(TwoFactorService::PENDING_PLATFORM_KEY)) {
            return session(TwoFactorService::PENDING_PLATFORM_KEY) === $type;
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

    /**
     * Has this session not yet passed two factor for this user?
     */
    public function notConfirmedTwoFactor()
    {
        return ! app(TwoFactorService::class)->isVerified(request(), $this);
    }

    public function hasConfirmedAuthenticator()
    {
        return ! is_null($this->two_factor_confirmed_at);
    }

    /**
     * Mark this session as having passed two factor for this user.
     */
    public function validateTwoFactorCode()
    {
        app(TwoFactorService::class)->markVerified(request(), $this);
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
