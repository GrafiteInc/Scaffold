<?php

namespace App\Services;

use App\Enums\OneTimePasswordPurpose;
use App\Events\OneTimePasswordLocked;
use App\Models\OneTimePassword;
use App\Models\User;
use App\Notifications\OneTimePasswordNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Issues and verifies emailed one-time codes, for the email 2FA login and for
 * step-up confirmation of sensitive actions (RequireOneTimePassword).
 *
 * A code is bound to a challenge token, kept in the issuing session (or, where
 * there is no session, by whoever called send()). Only an
 * HMAC of it is stored, issuing a new code expires the previous one, and a code
 * is thrown away after `otp.max_attempts` wrong guesses.
 */
class OneTimePasswordService
{
    /**
     * Send a new code for this session, expiring any earlier one for this purpose.
     *
     * @throws ValidationException when the resend cooldown hasn't passed
     */
    public function issue(User $user, OneTimePasswordPurpose $purpose): OneTimePassword
    {
        $otp = $this->send($user, $purpose);

        session()->put($this->challengeKey($purpose), $otp->token);

        return $otp;
    }

    /**
     * Send a new code without tying it to a session. The caller keeps the
     * token and passes it to verifyToken().
     *
     * @throws ValidationException when the resend cooldown hasn't passed
     */
    public function send(User $user, OneTimePasswordPurpose $purpose): OneTimePassword
    {
        $wait = $this->cooldownRemaining($user, $purpose);

        if ($wait > 0) {
            throw ValidationException::withMessages([
                'one_time_password' => "Please wait {$wait} seconds before requesting another code.",
            ]);
        }

        $user->oneTimePasswords()
            ->where('purpose', $purpose)
            ->active()
            ->update(['expires_at' => now()]);

        $length = (int) config('otp.length', 6);
        $ttl = (int) config('otp.ttl', 10);
        $code = str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
        $token = (string) Str::uuid();

        $otp = $user->oneTimePasswords()->forceCreate([
            'purpose' => $purpose,
            'token' => $token,
            'code_hash' => $this->hash($token, $code),
            'expires_at' => now()->addMinutes($ttl),
            'ip' => request()?->ip(),
        ]);

        $user->notify(new OneTimePasswordNotification($code, $purpose, $ttl));

        activity('One-time code issued: '.$purpose->value, $user);

        return $otp;
    }

    /**
     * Send a code unless this session already has a live one. Returns null,
     * without sending, while the resend cooldown is running.
     */
    public function issueIfNeeded(User $user, OneTimePasswordPurpose $purpose): ?OneTimePassword
    {
        $current = $this->currentChallenge($user, $purpose);

        if ($current) {
            return $current;
        }

        if ($this->cooldownRemaining($user, $purpose) > 0) {
            return null;
        }

        return $this->issue($user, $purpose);
    }

    /**
     * Check a code against this session's challenge. A correct code is
     * consumed, so it can't be used twice.
     */
    public function verify(User $user, OneTimePasswordPurpose $purpose, mixed $code): bool
    {
        $verified = $this->verifyToken($user, $purpose, session()->get($this->challengeKey($purpose)), $code);

        if ($verified) {
            session()->forget($this->challengeKey($purpose));
        }

        return $verified;
    }

    /**
     * Check a code against the challenge token from send().
     */
    public function verifyToken(User $user, OneTimePasswordPurpose $purpose, mixed $token, mixed $code): bool
    {
        if (! is_string($token) || ! is_string($code) || $code === '') {
            return false;
        }

        $locked = false;

        $verified = DB::transaction(function () use ($user, $purpose, $code, $token, &$locked) {
            $otp = $user->oneTimePasswords()
                ->where('purpose', $purpose)
                ->where('token', $token)
                ->active()
                ->lockForUpdate()
                ->first();

            if (! $otp) {
                return false;
            }

            $otp->attempts++;

            if (hash_equals($otp->code_hash, $this->hash($token, $code))) {
                $otp->consumed_at = now();
                $otp->save();

                return true;
            }

            if ($otp->attempts >= (int) config('otp.max_attempts', 5)) {
                $otp->expires_at = now();
                $locked = true;
            }

            $otp->save();

            return false;
        });

        if ($locked) {
            OneTimePasswordLocked::dispatch($user, $purpose, request()?->ip());
            activity('One-time code locked after too many attempts: '.$purpose->value, $user);
        }

        if ($verified) {
            activity('One-time code verified: '.$purpose->value, $user);
        }

        return $verified;
    }

    /**
     * Mark the purpose as confirmed for this session (`otp.confirm_timeout`).
     */
    public function confirm(OneTimePasswordPurpose $purpose): void
    {
        session()->put($this->confirmedKey($purpose), now()->getTimestamp());
    }

    public function isConfirmed(OneTimePasswordPurpose $purpose): bool
    {
        $confirmedAt = (int) session()->get($this->confirmedKey($purpose), 0);

        return (now()->getTimestamp() - $confirmedAt) < (int) config('otp.confirm_timeout', 300);
    }

    /**
     * Seconds until another code may be sent. Only unused codes count, so a
     * code that was just verified never blocks the next one.
     */
    public function cooldownRemaining(User $user, OneTimePasswordPurpose $purpose): int
    {
        $latest = $user->oneTimePasswords()
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $latest) {
            return 0;
        }

        $availableAt = $latest->created_at->addSeconds((int) config('otp.resend_cooldown', 60));

        return max(0, (int) ceil(now()->diffInSeconds($availableAt, false)));
    }

    protected function currentChallenge(User $user, OneTimePasswordPurpose $purpose): ?OneTimePassword
    {
        $token = session()->get($this->challengeKey($purpose));

        if (! is_string($token)) {
            return null;
        }

        return $user->oneTimePasswords()
            ->where('purpose', $purpose)
            ->where('token', $token)
            ->active()
            ->first();
    }

    protected function hash(string $token, string $code): string
    {
        return hash_hmac('sha256', $token.'|'.$code, (string) config('app.key'));
    }

    protected function challengeKey(OneTimePasswordPurpose $purpose): string
    {
        return 'otp.challenge.'.$purpose->value;
    }

    protected function confirmedKey(OneTimePasswordPurpose $purpose): string
    {
        return 'auth.otp_confirmed.'.$purpose->value;
    }
}
