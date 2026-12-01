<?php

namespace Tests\Feature\Controllers\Auth;

use App\Notifications\OneTimePasswordNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TwoFactorControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    protected function useEmailTwoFactor(): void
    {
        $this->user->update(['two_factor_platform' => 'email']);
    }

    protected function sentCode(): string
    {
        $code = null;

        Notification::assertSentTo($this->user, OneTimePasswordNotification::class, function ($notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        return (string) $code;
    }

    public function test_get_two_factor_page()
    {
        $response = $this->get(route('verification.two-factor'));

        $response->assertOk();
    }

    public function test_middleware_redirects_email_user_without_sending()
    {
        $this->useEmailTwoFactor();

        $this->get(route('dashboard'))->assertRedirect(route('verification.two-factor.code'));
        $this->get(route('teams'))->assertRedirect(route('verification.two-factor.code'));

        Notification::assertNothingSent();
    }

    public function test_verify_page_sends_one_code_per_session()
    {
        $this->useEmailTwoFactor();

        $this->get(route('verification.two-factor.code'))->assertOk();
        $this->get(route('verification.two-factor.code'))->assertOk();

        Notification::assertSentToTimes($this->user, OneTimePasswordNotification::class, 1);
    }

    public function test_verify_two_factor_email()
    {
        $this->useEmailTwoFactor();

        $this->get(route('verification.two-factor.code'));

        $this->post(route('verification.two-factor'), [
            'one_time_password' => $this->sentCode(),
        ])->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))->assertOk();
        $this->assertNull($this->user->fresh()->two_factor_code);
    }

    public function test_wrong_email_code_is_rejected()
    {
        $this->useEmailTwoFactor();

        $this->get(route('verification.two-factor.code'));
        $wrong = $this->sentCode() === '000000' ? '111111' : '000000';

        $this->from(route('verification.two-factor.code'))
            ->post(route('verification.two-factor'), ['one_time_password' => $wrong])
            ->assertRedirect(route('verification.two-factor.code'))
            ->assertSessionHasErrors('one_time_password');

        $this->get(route('dashboard'))->assertRedirect(route('verification.two-factor.code'));
    }

    public function test_resend_respects_cooldown()
    {
        $this->useEmailTwoFactor();

        $this->get(route('verification.two-factor.code'));

        $this->post(route('verification.two-factor.resend'))->assertSessionHasErrors('one_time_password');

        $this->travel(61)->seconds();

        $this->post(route('verification.two-factor.resend'))->assertSessionHasNoErrors();

        Notification::assertSentToTimes($this->user, OneTimePasswordNotification::class, 2);
    }

    public function test_verify_is_throttled()
    {
        $this->useEmailTwoFactor();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('verification.two-factor'), ['one_time_password' => 'nope']);
        }

        $this->post(route('verification.two-factor'), ['one_time_password' => 'nope'])
            ->assertStatus(429);
    }
}
