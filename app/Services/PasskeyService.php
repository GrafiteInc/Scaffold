<?php

namespace App\Services;

use App\Actions\Passkeys\GenerateAuthenticationOptions;
use App\Models\User;
use App\Notifications\InAppNotification;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyAuthenticationOptionsAction;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;
use Spatie\LaravelPasskeys\Support\Config;
use Throwable;

/**
 * Passkeys, on top of spatie/laravel-passkeys. Each set of options holds a
 * one-use challenge, kept in the session until the browser answers it.
 */
class PasskeyService
{
    protected const REGISTER_KEY = 'passkey-registration-options';

    /**
     * What the browser needs to log in with a passkey, as JSON.
     */
    public function loginOptions(): string
    {
        return Config::getAction('generate_passkey_authentication_options', GeneratePasskeyAuthenticationOptionsAction::class)
            ->execute();
    }

    /**
     * Whose passkey answered the challenge, if it's a valid answer.
     */
    public function userFor(string $response): ?User
    {
        $options = session()->pull(GenerateAuthenticationOptions::SESSION_KEY);

        if (blank($options)) {
            return null;
        }

        try {
            return Config::getAction('find_passkey', FindPasskeyToAuthenticateAction::class)
                ->execute($response, $options)
                ?->authenticatable;
        } catch (Throwable) {
            // The package throws on input it can't parse.
            return null;
        }
    }

    /**
     * What the browser needs to create a passkey, as JSON.
     */
    public function registerOptions(User $user): string
    {
        $options = Config::getAction('generate_passkey_register_options', GeneratePasskeyRegisterOptionsAction::class)
            ->execute($user);

        session()->put(self::REGISTER_KEY, $options);

        return $options;
    }

    /**
     * @throws ValidationException
     */
    public function register(User $user, string $name, string $response): Passkey
    {
        $options = (string) session()->pull(self::REGISTER_KEY);

        try {
            $passkey = Config::getAction('store_passkey', StorePasskeyAction::class)
                ->execute($user, $response, $options, Config::getRelyingPartyId(), ['name' => $name]);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'passkey' => 'That passkey could not be added, please try again.',
            ]);
        }

        activity("Passkey {$name} added.");

        $notification = new InAppNotification("A passkey was added to your account: {$name}");
        $notification->isImportant();

        $user->notify($notification);

        return $passkey;
    }

    public function delete(User $user, int $passkeyId): void
    {
        $passkey = $user->passkeys()->findOrFail($passkeyId);

        $passkey->delete();

        activity("Passkey {$passkey->name} deleted.");
    }
}
