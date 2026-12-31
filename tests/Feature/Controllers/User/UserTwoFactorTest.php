<?php

namespace Tests\Feature\Controllers\User;

use App\Notifications\TwoFactorRecoveryNotification;
use App\Services\TwoFactorService;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserTwoFactorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    /**
     * Choose the authenticator platform and return the staged secret.
     */
    protected function startAuthenticatorSetup(): string
    {
        $this->put(route('user.two-factor.update'), ['two_factor_platform' => 'authenticator'])
            ->assertRedirect(route('user.security.two-factor'));

        $secret = $this->user->fresh()->two_factor_code;
        $this->assertNotNull($secret);

        return $secret;
    }

    protected function confirmWith(string $code)
    {
        return $this->post(route('user.security.two-factor.confirm'), ['one_time_password' => $code]);
    }

    public function test_security_page_loads(): void
    {
        $this->get(route('user.security'))
            ->assertOk()
            ->assertSee('Multifactor Authentication')
            ->assertSee('Change Password');
    }

    public function test_two_factor_email(): void
    {
        $this->put(route('user.two-factor.update'), ['two_factor_platform' => 'email'])
            ->assertRedirect(route('user.security'));

        $user = $this->user->fresh();
        $this->assertSame('email', $user->two_factor_platform);
        // These stay null since email codes are issued per login.
        $this->assertNull($user->two_factor_code);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertNull($user->two_factor_recovery_codes);
        // Only this session is verified.
        $this->assertSame($user->id, session(TwoFactorService::SESSION_KEY)['user_id']);

        $this->get(route('user.settings'))->assertOk();
        Notification::assertNothingSent();
    }

    public function test_authenticator_two_factor_is_staged_until_confirmed(): void
    {
        $this->startAuthenticatorSetup();

        $user = $this->user->fresh();
        $this->assertNull($user->two_factor_platform);
        $this->assertNull($user->two_factor_confirmed_at);
        // We have not set this cause the code is not confirmed
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertSame('authenticator', session(TwoFactorService::PENDING_PLATFORM_KEY));

        $this->get(route('user.security.two-factor'))
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee('one_time_password', false);

        // Abandoning setup leaves a fresh session unchallenged.
        $this->flushSession();
        $this->get(route('user.settings'))->assertOk();

        // We do not send emails until the code is confirmed
        Notification::assertNothingSent();
    }

    public function test_resaving_during_setup_keeps_the_scanned_secret(): void
    {
        $secret = $this->startAuthenticatorSetup();

        $this->startAuthenticatorSetup();

        $this->assertSame($secret, $this->user->fresh()->two_factor_code);
    }

    public function test_confirming_enables_the_authenticator_and_sends_recovery_codes(): void
    {
        $secret = $this->startAuthenticatorSetup();

        $this->confirmWith(app('pragmarx.google2fa')->getCurrentOtp($secret))
            ->assertRedirect(route('user.security'));

        $user = $this->user->fresh();
        $this->assertSame('authenticator', $user->two_factor_platform);
        $this->assertSame($secret, $user->two_factor_code);
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertNotNull($user->two_factor_recovery_codes);
        $this->assertNull(session(TwoFactorService::PENDING_PLATFORM_KEY));
        $this->assertSame($user->id, session(TwoFactorService::SESSION_KEY)['user_id']);
        Notification::assertSentTo($user, TwoFactorRecoveryNotification::class);

        // Confirmed: the page shows recovery codes instead of the secret.
        $codes = explode(',', $user->two_factor_recovery_codes);
        $this->get(route('user.security.two-factor'))
            ->assertOk()
            ->assertSee('Recovery Codes')
            ->assertSee($codes[0])
            ->assertDontSee($secret);

        // Saving the same platform again must not rotate the secret.
        $this->put(route('user.two-factor.update'), ['two_factor_platform' => 'authenticator'])
            ->assertRedirect(route('user.security'));
        $this->assertSame($secret, $this->user->fresh()->two_factor_code);
    }

    public function test_wrong_confirmation_code_does_not_enable_the_authenticator(): void
    {
        $secret = $this->startAuthenticatorSetup();
        $wrong = app('pragmarx.google2fa')->getCurrentOtp($secret) === '000000' ? '111111' : '000000';

        $this->confirmWith($wrong)
            ->assertRedirect(route('user.security.two-factor'))
            ->assertSessionHasErrors('one_time_password');

        $this->assertNull($this->user->fresh()->two_factor_platform);
        $this->assertSame('authenticator', session(TwoFactorService::PENDING_PLATFORM_KEY));
    }

    public function test_confirming_without_setup_is_rejected(): void
    {
        $this->confirmWith('123456')
            ->assertRedirect(route('user.security'))
            ->assertSessionHasErrors();

        $this->assertNull($this->user->fresh()->two_factor_platform);
    }

    public function test_setup_page_without_authenticator_redirects(): void
    {
        $this->get(route('user.security.two-factor'))->assertRedirect(route('user.security'));
    }

    public function test_switching_back_to_email_mid_setup_drops_the_pending_authenticator(): void
    {
        $this->put(route('user.two-factor.update'), ['two_factor_platform' => 'email']);
        $this->startAuthenticatorSetup();

        $this->put(route('user.two-factor.update'), ['two_factor_platform' => 'email'])
            ->assertRedirect(route('user.security'));

        $user = $this->user->fresh();
        $this->assertSame('email', $user->two_factor_platform);
        $this->assertNull($user->two_factor_code);
        $this->assertNull(session(TwoFactorService::PENDING_PLATFORM_KEY));
        $this->assertFalse($user->usesTwoFactor('authenticator'));
    }

    public function test_invalid_platform_is_rejected(): void
    {
        $this->put(route('user.two-factor.update'), ['two_factor_platform' => 'sms'])
            ->assertSessionHasErrors('two_factor_platform');

        $this->assertNull($this->user->fresh()->two_factor_platform);
    }

    public function test_disabling_two_factor_clears_state(): void
    {
        $secret = $this->startAuthenticatorSetup();
        $this->confirmWith(app('pragmarx.google2fa')->getCurrentOtp($secret));

        $this->put(route('user.two-factor.update'), ['two_factor_platform' => null])
            ->assertRedirect(route('user.security'));

        $user = $this->user->fresh();
        $this->assertNull($user->two_factor_platform);
        $this->assertNull($user->two_factor_code);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull(session(TwoFactorService::SESSION_KEY));
    }

    public function test_settings_form_no_longer_changes_two_factor(): void
    {
        $this->put(route('user.update'), [
            'name' => $this->user->name,
            'email' => $this->user->email,
            'two_factor_platform' => 'email',
        ])->assertRedirect(route('user.settings'));

        $this->assertNull($this->user->fresh()->two_factor_platform);
    }
}
