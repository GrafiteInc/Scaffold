<?php

namespace Tests\Feature\Controllers\Auth;

use App\Services\TwoFactorService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecoveryControllerTest extends TestCase
{
    protected function enrollAuthenticator(): array
    {
        $this->user->update([
            'two_factor_platform' => 'authenticator',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->user->setTwoFactorForAuthenticator();
        // Codes not sent
        Notification::assertCount(0);

        $this->user->setAndSendTwoFactorRecoveryCodes();
        // Means codes were sent
        Notification::assertCount(1);

        return Str::of($this->user->two_factor_recovery_codes)->explode(',')->all();
    }

    public function test_get_recovery_page()
    {
        $this->get(route('recovery'))->assertOk();
    }

    public function test_verify_recovery()
    {
        Notification::fake();

        $codes = $this->enrollAuthenticator();

        $response = $this->post(route('recovery.verify'), [
            'email' => $this->user->email,
            'recovery_code' => $codes[4],
        ]);

        $user = $this->user->fresh();

        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertNull($user->two_factor_platform);
        $this->assertNull($user->two_factor_code);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull(session(TwoFactorService::SESSION_KEY));

        $response->assertRedirect(route('dashboard'));
    }

    public function test_wrong_code_or_email_is_rejected()
    {
        Notification::fake();

        $codes = $this->enrollAuthenticator();

        $this->post(route('recovery.verify'), [
            'email' => $this->user->email,
            'recovery_code' => 'not-a-code',
        ])->assertRedirect(route('recovery'))->assertSessionHasErrors('recovery_code');

        $this->post(route('recovery.verify'), [
            'email' => 'someone-else@example.com',
            'recovery_code' => $codes[0],
        ])->assertRedirect(route('recovery'))->assertSessionHasErrors('recovery_code');

        $this->assertSame('authenticator', $this->user->fresh()->two_factor_platform);
    }

    public function test_users_without_recovery_codes_cannot_be_reset()
    {
        $this->user->update(['two_factor_platform' => 'email']);

        $this->post(route('recovery.verify'), [
            'email' => $this->user->email,
            'recovery_code' => '',
        ])->assertSessionHasErrors('recovery_code');

        $this->assertSame('email', $this->user->fresh()->two_factor_platform);
    }

    public function test_recovery_attempts_are_rate_limited()
    {
        foreach (range(1, 5) as $attempt) {
            $this->post(route('recovery.verify'), ['email' => $this->user->email, 'recovery_code' => 'nope'])
                ->assertRedirect();
        }

        $this->post(route('recovery.verify'), ['email' => $this->user->email, 'recovery_code' => 'nope'])
            ->assertStatus(429);
    }
}
