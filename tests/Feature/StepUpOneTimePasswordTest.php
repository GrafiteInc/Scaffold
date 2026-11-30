<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireOneTimePassword;
use App\Models\User;
use App\Notifications\OneTimePasswordNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StepUpOneTimePasswordTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // TestCase turns the step-up off for every other test.
        $this->app->forgetInstance(RequireOneTimePassword::class);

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

    public function test_guarded_routes_redirect_to_the_challenge()
    {
        $other = User::factory()->create();

        $this->from(route('user.settings'))->delete(route('user.destroy'))
            ->assertRedirect(route('otp.challenge', 'account-deletion'));
        $this->assertSame(route('user.settings'), session('url.intended'));

        $this->from(route('user.api-tokens'))->post(route('user.create-token'), ['name' => 'ci'])
            ->assertRedirect(route('otp.challenge', 'api-token-creation'));

        $this->post(route('admin.users.switch', $other))
            ->assertRedirect(route('otp.challenge', 'admin-switch'));

        $this->put(route('user.two-factor.update'), ['two_factor_platform' => 'email'])
            ->assertRedirect(route('otp.challenge', 'two-factor-change'));

        $this->assertModelExists($this->user);
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_json_requests_get_a_403()
    {
        $this->deleteJson(route('user.destroy'))
            ->assertForbidden()
            ->assertJson([
                'message' => RequireOneTimePassword::MESSAGE,
                'otp_required' => true,
                'purpose' => 'account-deletion',
            ]);
    }

    public function test_unchanged_email_is_not_challenged()
    {
        $this->put(route('user.update'), [
            'name' => 'New Name',
            'email' => $this->user->email,
        ])->assertRedirect(route('user.settings'));

        $this->assertSame('New Name', $this->user->fresh()->name);
        Notification::assertNothingSent();
    }

    public function test_changed_email_is_challenged()
    {
        $this->from(route('user.settings'))->put(route('user.update'), [
            'name' => $this->user->name,
            'email' => 'somewhere-else@example.com',
        ])->assertRedirect(route('otp.challenge', 'email-change'));

        $this->assertNotSame('somewhere-else@example.com', $this->user->fresh()->email);
    }

    public function test_unchanged_two_factor_platform_is_not_challenged()
    {
        $this->put(route('user.two-factor.update'), ['two_factor_platform' => ''])
            ->assertRedirect()
            ->assertSessionMissing('url.intended');
    }

    public function test_full_flow_deletes_the_account()
    {
        $this->from(route('user.settings'))->delete(route('user.destroy'))
            ->assertRedirect(route('otp.challenge', 'account-deletion'));

        $this->get(route('otp.challenge', 'account-deletion'))->assertOk();

        $this->post(route('otp.verify', 'account-deletion'), ['one_time_password' => $this->sentCode()])
            ->assertRedirect(route('user.settings'));

        $this->delete(route('user.destroy'))->assertRedirect(route('home'));

        $this->assertModelMissing($this->user);
    }

    public function test_confirmation_is_per_purpose_and_expires()
    {
        $this->withSession(['auth.otp_confirmed.api-token-creation' => now()->getTimestamp()]);

        $this->deleteJson(route('user.destroy'))->assertForbidden();

        $this->post(route('user.create-token'), ['name' => 'ci'])->assertSessionHas('token');

        $this->travel(301)->seconds();

        $this->post(route('user.create-token'), ['name' => 'ci-2'])
            ->assertRedirect(route('otp.challenge', 'api-token-creation'));
    }

    public function test_impersonating_is_refused()
    {
        $this->withSession([
            'original_user' => $this->user->id,
            'auth.otp_confirmed.account-deletion' => now()->getTimestamp(),
        ]);

        $this->deleteJson(route('user.destroy'))
            ->assertForbidden()
            ->assertJson(['message' => RequireOneTimePassword::IMPERSONATING_MESSAGE]);

        $this->assertModelExists($this->user);
    }
}
