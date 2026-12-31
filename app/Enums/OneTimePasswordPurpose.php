<?php

namespace App\Enums;

/**
 * What a one-time code was issued for. A code only verifies for the purpose it
 * was issued under, so a login code can't confirm an account deletion.
 */
enum OneTimePasswordPurpose: string
{
    case Login = 'login';
    case DeviceLogin = 'device-login';
    case AccountDeletion = 'account-deletion';
    case EmailChange = 'email-change';
    case TwoFactorChange = 'two-factor-change';
    case ApiTokenCreation = 'api-token-creation';
    case PasskeyChange = 'passkey-change';
    case AdminSwitch = 'admin-switch';

    /**
     * Completes "Enter the code to ..." in the email and challenge page.
     */
    public function label(): string
    {
        return match ($this) {
            self::Login, self::DeviceLogin => 'log in',
            self::AccountDeletion => 'delete your account',
            self::EmailChange => 'change your email address',
            self::TwoFactorChange => 'change your two factor settings',
            self::ApiTokenCreation => 'create an API token',
            self::PasskeyChange => 'manage your passkeys',
            self::AdminSwitch => 'log in as another user',
        };
    }

    /**
     * Whether this confirms an action for someone already signed in (the `otp`
     * middleware and its challenge page), rather than being part of a login.
     */
    public function isStepUp(): bool
    {
        return ! in_array($this, [self::Login, self::DeviceLogin], true);
    }
}
