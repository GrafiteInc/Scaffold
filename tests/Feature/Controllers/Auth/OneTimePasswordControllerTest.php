<?php

namespace Tests\Feature\Controllers\Auth;

use App\Notifications\OneTimePasswordNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OneTimePasswordControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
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

    public function test_challenge_page_sends_a_code()
    {
        $this->get(route('otp.challenge', 'account-deletion'))
            ->assertOk()
            ->assertSee('delete your account');

        Notification::assertSentToTimes($this->user, OneTimePasswordNotification::class, 1);
    }

    public function test_verify_returns_to_the_intended_url()
    {
        $this->withSession(['url.intended' => route('user.settings'), 'otp.resubmit' => true])
            ->get(route('otp.challenge', 'account-deletion'));

        $this->post(route('otp.verify', 'account-deletion'), ['one_time_password' => $this->sentCode()])
            ->assertRedirect(route('user.settings'))
            ->assertSessionHas('message', 'Code confirmed. Submit your change again to finish.');

        $this->assertNotNull(session('auth.otp_confirmed.account-deletion'));
    }

    public function test_bad_code_is_rejected()
    {
        $this->get(route('otp.challenge', 'account-deletion'));
        $wrong = $this->sentCode() === '000000' ? '111111' : '000000';

        $this->from(route('otp.challenge', 'account-deletion'))
            ->post(route('otp.verify', 'account-deletion'), ['one_time_password' => $wrong])
            ->assertRedirect(route('otp.challenge', 'account-deletion'))
            ->assertSessionHasErrors('one_time_password');

        $this->assertNull(session('auth.otp_confirmed.account-deletion'));
    }

    public function test_resend_respects_cooldown()
    {
        $this->get(route('otp.challenge', 'api-token-creation'));

        $this->post(route('otp.resend', 'api-token-creation'))->assertSessionHasErrors('one_time_password');

        $this->travel(61)->seconds();

        $this->post(route('otp.resend', 'api-token-creation'))->assertSessionHasNoErrors();

        Notification::assertSentToTimes($this->user, OneTimePasswordNotification::class, 2);
    }

    public function test_login_and_unknown_purposes_are_not_found()
    {
        $this->get(route('otp.challenge', 'login'))->assertNotFound();
        $this->get('otp/nonsense')->assertNotFound();

        Notification::assertNothingSent();
    }
}
