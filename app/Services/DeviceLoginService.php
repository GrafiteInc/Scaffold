<?php

namespace App\Services;

use App\Enums\OneTimePasswordPurpose;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Exchanges credentials for a Sanctum token on a device (POST api/device-login).
 *
 * A user with two factor gets a challenge instead of a token, and exchanges it
 * with their code (POST api/device-login/verify). There is no session here, so
 * what the challenge stands for is held in the cache, under a hash of it.
 */
class DeviceLoginService
{
    public function __construct(
        protected TwoFactorService $twoFactor,
        protected OneTimePasswordService $otp,
    ) {}

    /**
     * Check the password. Returns a token, or a challenge when the user has
     * two factor on.
     *
     * @return array{token: string}|array{two_factor_required: true, platform: string, challenge: string, expires_in: int}
     *
     * @throws ValidationException
     */
    public function login(string $email, string $password, string $deviceName): array
    {
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $this->ensureActive($user);

        if (! $this->twoFactor->isRequiredFor($user)) {
            return ['token' => $user->createToken($deviceName)->plainTextToken];
        }

        return $this->challenge($user, $deviceName);
    }

    /**
     * Exchange a challenge and its code for a token. A challenge works once.
     *
     * @throws ValidationException
     */
    public function verify(string $challenge, string $code): string
    {
        $key = $this->key($challenge);
        $pending = Cache::get($key);
        $user = is_array($pending) ? User::find($pending['user_id']) : null;

        // A password change since the challenge was issued cancels it.
        if (! $user || ! hash_equals($pending['password'], $this->fingerprint($user))) {
            throw ValidationException::withMessages([
                'challenge' => ['This login has expired. Please log in again.'],
            ]);
        }

        $this->ensureActive($user);

        if (! $this->twoFactor->checkDeviceCode($user, $code, $pending['otp_token'])) {
            throw ValidationException::withMessages([
                'one_time_password' => ['That code is invalid or has expired.'],
            ]);
        }

        // add() is atomic, so two simultaneous requests can't both get a token.
        if (! Cache::add($key.':used', true, $this->lifetime())) {
            throw ValidationException::withMessages([
                'challenge' => ['This login has expired. Please log in again.'],
            ]);
        }

        Cache::forget($key);

        return $user->createToken($pending['device_name'])->plainTextToken;
    }

    protected function challenge(User $user, string $deviceName): array
    {
        $otpToken = $user->two_factor_platform === 'email'
            ? $this->otp->send($user, OneTimePasswordPurpose::DeviceLogin)->token
            : null;

        $challenge = Str::random(64);

        Cache::put($this->key($challenge), [
            'user_id' => $user->id,
            'password' => $this->fingerprint($user),
            'device_name' => $deviceName,
            'otp_token' => $otpToken,
        ], $this->lifetime());

        return [
            'two_factor_required' => true,
            'platform' => $user->two_factor_platform,
            'challenge' => $challenge,
            'expires_in' => $this->lifetime(),
        ];
    }

    protected function ensureActive(User $user): void
    {
        if ($user->isDisabled()) {
            throw ValidationException::withMessages([
                'email' => [EnsureUserIsActive::MESSAGE],
            ]);
        }
    }

    /**
     * Seconds a challenge lasts: as long as an emailed code.
     */
    protected function lifetime(): int
    {
        return (int) config('otp.ttl', 10) * 60;
    }

    protected function key(string $challenge): string
    {
        return 'device-login:'.hash('sha256', $challenge);
    }

    protected function fingerprint(User $user): string
    {
        return hash_hmac('sha256', (string) $user->password, (string) config('app.key'));
    }
}
