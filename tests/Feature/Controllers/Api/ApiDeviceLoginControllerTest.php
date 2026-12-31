<?php

namespace Tests\Feature\Controllers\Api;

use App\Notifications\OneTimePasswordNotification;
use App\Services\TwoFactorService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\ApiTestCase;

class ApiDeviceLoginControllerTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    protected function login(string $password = 'secret')
    {
        return $this->postJson(route('device.login'), [
            'email' => $this->user->email,
            'password' => $password,
            'device_name' => 'phone',
        ]);
    }

    protected function verify(string $challenge, string $code)
    {
        return $this->postJson(route('device.login.verify'), [
            'challenge' => $challenge,
            'one_time_password' => $code,
        ]);
    }

    protected function useAuthenticator(): string
    {
        $secret = app('pragmarx.google2fa')->generateSecretKey();

        $this->user->update([
            'two_factor_platform' => 'authenticator',
            'two_factor_code' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        return $secret;
    }

    protected function emailedCode(): string
    {
        $code = '';

        Notification::assertSentTo($this->user, OneTimePasswordNotification::class, function ($notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        return $code;
    }

    protected function assertNoTokens(): void
    {
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_a_user_without_two_factor_gets_a_token()
    {
        $token = $this->login()->assertOk()->json('data.token');

        $this->withToken($token)->getJson(route('api.users.me'))->assertOk();
    }

    public function test_a_wrong_password_is_rejected()
    {
        $this->login('nope')->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertNoTokens();
    }

    public function test_a_password_alone_never_yields_a_token_for_an_email_user()
    {
        $this->user->update(['two_factor_platform' => 'email']);

        $response = $this->login()
            ->assertStatus(202)
            ->assertJsonPath('data.two_factor_required', true)
            ->assertJsonPath('data.platform', 'email')
            ->assertJsonMissingPath('data.token');

        $this->assertNoTokens();

        $token = $this->verify($response->json('data.challenge'), $this->emailedCode())
            ->assertOk()
            ->json('data.token');

        $this->withToken($token)->getJson(route('api.users.me'))->assertOk();
        $this->assertSame('phone', $this->user->tokens()->sole()->name);
    }

    public function test_a_password_alone_never_yields_a_token_for_an_authenticator_user()
    {
        $secret = $this->useAuthenticator();

        $response = $this->login()
            ->assertStatus(202)
            ->assertJsonPath('data.platform', 'authenticator')
            ->assertJsonMissingPath('data.token');

        $this->assertNoTokens();
        Notification::assertNothingSent();

        $this->verify($response->json('data.challenge'), app('pragmarx.google2fa')->getCurrentOtp($secret))
            ->assertOk()
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_a_challenge_works_once()
    {
        $secret = $this->useAuthenticator();
        $challenge = $this->login()->json('data.challenge');
        $code = app('pragmarx.google2fa')->getCurrentOtp($secret);

        $this->verify($challenge, $code)->assertOk();
        $this->verify($challenge, $code)->assertUnprocessable()->assertJsonValidationErrors('challenge');

        $this->assertSame(1, $this->user->tokens()->count());
    }

    public function test_a_challenge_expires()
    {
        $secret = $this->useAuthenticator();
        $challenge = $this->login()->json('data.challenge');

        $this->travel(11)->minutes();

        $this->verify($challenge, app('pragmarx.google2fa')->getCurrentOtp($secret))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('challenge');
    }

    public function test_a_password_change_cancels_the_challenge()
    {
        $secret = $this->useAuthenticator();
        $challenge = $this->login()->json('data.challenge');

        $this->user->update(['password' => Hash::make('something else')]);

        $this->verify($challenge, app('pragmarx.google2fa')->getCurrentOtp($secret))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('challenge');

        $this->assertNoTokens();
    }

    public function test_a_user_disabled_after_the_password_step_gets_no_token()
    {
        $secret = $this->useAuthenticator();
        $challenge = $this->login()->json('data.challenge');

        $this->user->forceFill(['disabled_at' => now()])->save();

        $this->verify($challenge, app('pragmarx.google2fa')->getCurrentOtp($secret))->assertUnprocessable();

        $this->assertNoTokens();
    }

    public function test_wrong_codes_lock_the_user_out()
    {
        $secret = $this->useAuthenticator();
        $challenge = $this->login()->json('data.challenge');

        foreach (range(1, TwoFactorService::MAX_ATTEMPTS) as $attempt) {
            $this->verify($challenge, 'abcdef')
                ->assertUnprocessable()
                ->assertJsonValidationErrors('one_time_password');
        }

        $this->verify($challenge, app('pragmarx.google2fa')->getCurrentOtp($secret))->assertStatus(429);

        $this->assertNoTokens();
    }

    public function test_password_guesses_are_rate_limited()
    {
        foreach (range(1, 5) as $attempt) {
            $this->login('nope')->assertUnprocessable();
        }

        $this->login()->assertStatus(429);
    }
}
