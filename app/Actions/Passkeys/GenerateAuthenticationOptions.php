<?php

namespace App\Actions\Passkeys;

use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyAuthenticationOptionsAction;
use Spatie\LaravelPasskeys\Support\Config;
use Spatie\LaravelPasskeys\Support\Serializer;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * As the package's, but requires the device to check who is using it. See
 * GenerateRegisterOptions.
 */
class GenerateAuthenticationOptions extends GeneratePasskeyAuthenticationOptionsAction
{
    public const SESSION_KEY = 'passkey-authentication-options';

    public function execute(): string
    {
        $options = Serializer::make()->toJson(new PublicKeyCredentialRequestOptions(
            challenge: Str::random(32),
            rpId: Config::getRelyingPartyId(),
            allowCredentials: [],
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
        ));

        Session::put(self::SESSION_KEY, $options);

        return $options;
    }
}
