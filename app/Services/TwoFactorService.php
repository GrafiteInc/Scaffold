<?php

namespace App\Services;

use App\Enums\OneTimePasswordPurpose;
use App\Models\User;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Login two factor. Verification is kept in the individual session (bound to
 * the user id and the time of verification), never on the user record, so
 * verifying in one session cannot authorize any other session.
 *
 * Emailed login codes are issued and checked by OneTimePasswordService;
 * authenticator codes are checked against the user's TOTP secret.
 */
class TwoFactorService
{
    public const SESSION_KEY = 'two_factor';

    /** The platform this session chose but hasn't confirmed. */
    public const PENDING_PLATFORM_KEY = 'auth.two_factor_platform_temp';

    public const PLATFORMS = ['email', 'authenticator'];

    public const MAX_ATTEMPTS = 5;

    public const ATTEMPT_DECAY_SECONDS = 900;

    public function __construct(
        protected OneTimePasswordService $otp,
    ) {}

    /**
     * Does the user's saved setting require two factor at login? A platform
     * still being set up (the session's pending platform) does not count.
     */
    public function isRequiredFor(User $user): bool
    {
        return in_array($user->two_factor_platform, self::PLATFORMS, true);
    }

    /**
     * Has this session completed two factor for this user, recently enough?
     */
    public function isVerified(Request $request, User $user): bool
    {
        $state = $request->session()->get(self::SESSION_KEY);

        if (! is_array($state) || ($state['user_id'] ?? null) !== $user->id) {
            return false;
        }

        $verifiedAt = (int) ($state['verified_at'] ?? 0);
        $validFor = (int) config('auth.two_factor_valid_hours', 24) * 3600;

        return $verifiedAt > 0
            && ($verifiedAt + $validFor) > now()->getTimestamp()
            && ! $this->isIdle($state);
    }

    /**
     * Note that a verified user is active, which holds off the idle timeout.
     */
    public function recordActivity(Request $request): void
    {
        if ($this->idleSeconds() === 0 || $this->isPolling($request)) {
            return;
        }

        $request->session()->put(self::SESSION_KEY.'.active_at', now()->getTimestamp());
    }

    /**
     * Has a verified session gone unused for `auth.two_factor_idle_minutes`?
     */
    protected function isIdle(array $state): bool
    {
        $idleSeconds = $this->idleSeconds();

        if ($idleSeconds === 0) {
            return false;
        }

        $activeAt = (int) ($state['active_at'] ?? $state['verified_at'] ?? 0);

        return ($activeAt + $idleSeconds) <= now()->getTimestamp();
    }

    protected function idleSeconds(): int
    {
        return max(0, (int) config('auth.two_factor_idle_minutes', 0)) * 60;
    }

    /**
     * A Livewire request made only of wire:poll calls, so nobody is behind it.
     */
    protected function isPolling(Request $request): bool
    {
        if (! $request->hasHeader('X-Livewire')) {
            return false;
        }

        $components = collect($request->input('components', []));
        $calls = $components->flatMap(fn ($component) => $component['calls'] ?? []);

        return $calls->isNotEmpty()
            && $components->every(fn ($component) => empty($component['updates']))
            && $calls->every(fn ($call) => ($call['metadata']['type'] ?? null) === 'poll');
    }

    /**
     * Mark the current session as two factor verified for the user.
     */
    public function markVerified(Request $request, User $user): void
    {
        $request->session()->regenerate();

        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $user->id,
            'verified_at' => now()->getTimestamp(),
        ]);
    }

    /**
     * Drop the current session's two factor state.
     */
    public function forget(Request $request): void
    {
        $request->session()->forget([self::SESSION_KEY, self::PENDING_PLATFORM_KEY]);
    }

    /**
     * Check a submitted login code, tracking failed attempts per user on top of
     * the per-code limit in OneTimePasswordService.
     *
     * @throws ThrottleRequestsException once the attempt limit is reached
     */
    public function attempt(Request $request, User $user, ?string $input): bool
    {
        $verified = $this->check($user, $input, fn (string $code) => $this->otp->verify($user, OneTimePasswordPurpose::Login, $code));

        if ($verified) {
            $this->markVerified($request, $user);
        }

        return $verified;
    }

    /**
     * Check a code for a login without a session (DeviceLoginService), against
     * the token its emailed code was sent with. Counts towards the same limit.
     *
     * @throws ThrottleRequestsException once the attempt limit is reached
     */
    public function checkDeviceCode(User $user, ?string $input, ?string $otpToken): bool
    {
        return $this->check($user, $input, fn (string $code) => $this->otp->verifyToken($user, OneTimePasswordPurpose::DeviceLogin, $otpToken, $code));
    }

    /**
     * @param  callable(string): bool  $verifyEmailCode
     */
    protected function check(User $user, ?string $input, callable $verifyEmailCode): bool
    {
        $key = $this->attemptKey($user);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw new ThrottleRequestsException('Too many attempts. Please try again later.', null, [
                'Retry-After' => RateLimiter::availableIn($key),
            ]);
        }

        $code = trim((string) $input);

        if ($this->codeIsValid($user, $code, $verifyEmailCode)) {
            RateLimiter::clear($key);

            return true;
        }

        RateLimiter::hit($key, self::ATTEMPT_DECAY_SECONDS);

        return false;
    }

    /**
     * Does the code match the secret from the user's authenticator app?
     */
    public function verifyAuthenticatorCode(?string $secret, string $code): bool
    {
        if (is_null($secret) || preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        return (bool) app('pragmarx.google2fa')->verifyKey(
            $secret,
            $code,
            (int) config('google2fa.window', 1),
        );
    }

    protected function codeIsValid(User $user, string $code, callable $verifyEmailCode): bool
    {
        if (ctype_digit($code) === false) {
            return false;
        }

        return match ($user->two_factor_platform) {
            'email' => $verifyEmailCode($code),
            'authenticator' => $this->verifyAuthenticatorCode($user->two_factor_code, $code),
            default => false,
        };
    }

    protected function attemptKey(User $user): string
    {
        return 'two-factor-verify:'.$user->id;
    }
}
