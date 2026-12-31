<?php

namespace Tests\Feature\Controllers\Auth;

use App\Models\User;
use App\Notifications\OneTimePasswordNotification;
use App\Services\TwoFactorService;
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

    protected function sentCode(): string
    {
        $code = null;

        Notification::assertSentTo($this->user, OneTimePasswordNotification::class, function ($notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        return (string) $code;
    }

    /**
     * Load the verification page (which emails a code) and return the code.
     */
    protected function requestCode(): string
    {
        $this->get(route('verification.two-factor.code'))->assertOk();

        return $this->sentCode();
    }

    protected function wrongCode(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    protected function assertCodeRejected(string $code): void
    {
        $this->post(route('verification.two-factor'), ['one_time_password' => $code])
            ->assertRedirect(route('verification.two-factor.code'))
            ->assertSessionHasErrors('one_time_password');
    }

    public function test_users_without_two_factor_are_not_challenged(): void
    {
        $this->get(route('user.settings'))->assertOk();

        Notification::assertNothingSent();
    }

    public function test_middleware_redirects_email_user_without_sending(): void
    {
        $this->useEmailTwoFactor();

        $this->get(route('dashboard'))->assertRedirect(route('verification.two-factor.code'));
        $this->get(route('user.settings'))->assertRedirect(route('verification.two-factor.code'));

        Notification::assertNothingSent();
    }

    public function test_verify_page_sends_one_code_per_session(): void
    {
        $this->useEmailTwoFactor();

        $this->get(route('verification.two-factor.code'))->assertOk();
        $this->get(route('verification.two-factor.code'))->assertOk();

        Notification::assertSentToTimes($this->user, OneTimePasswordNotification::class, 1);
    }

    public function test_correct_code_verifies_only_this_session_and_is_single_use(): void
    {
        $this->useEmailTwoFactor();
        $code = $this->requestCode();

        $this->post(route('verification.two-factor'), ['one_time_password' => " {$code} "])
            ->assertRedirect(route('dashboard'));

        $this->assertSame($this->user->id, session(TwoFactorService::SESSION_KEY)['user_id']);
        $this->assertNull($this->user->fresh()->two_factor_code);
        $this->get(route('user.settings'))->assertOk();

        // The used code cannot be replayed.
        $this->assertCodeRejected($code);
    }

    public function test_verifying_in_one_session_does_not_authorize_another_session(): void
    {
        $this->useEmailTwoFactor();
        $code = $this->requestCode();
        $this->post(route('verification.two-factor'), ['one_time_password' => $code])
            ->assertRedirect(route('dashboard'));

        // Same user, password already accepted, but a different (fresh) session.
        $this->flushSession();
        $this->be($this->user->fresh());

        $this->get(route('user.settings'))->assertRedirect(route('verification.two-factor.code'));
    }

    public function test_session_marker_for_another_user_does_not_authorize(): void
    {
        $this->useEmailTwoFactor();

        $this->withSession([TwoFactorService::SESSION_KEY => [
            'user_id' => $this->user->id + 1000,
            'verified_at' => now()->getTimestamp(),
        ]]);

        $this->get(route('user.settings'))->assertRedirect(route('verification.two-factor.code'));
    }

    public function test_session_verification_expires(): void
    {
        $this->useEmailTwoFactor();

        $this->withSession([TwoFactorService::SESSION_KEY => [
            'user_id' => $this->user->id,
            'verified_at' => now()->subHours(25)->getTimestamp(),
        ]]);

        $this->get(route('user.settings'))->assertRedirect(route('verification.two-factor.code'));
    }

    public function test_wrong_and_expired_codes_are_rejected(): void
    {
        $this->useEmailTwoFactor();
        $code = $this->requestCode();

        $this->assertCodeRejected($this->wrongCode($code));
        $this->get(route('dashboard'))->assertRedirect(route('verification.two-factor.code'));

        $this->travel(11)->minutes();

        $this->assertCodeRejected($code);
        $this->assertNull(session(TwoFactorService::SESSION_KEY));
    }

    public function test_malformed_codes_are_rejected(): void
    {
        $this->useEmailTwoFactor();
        $this->requestCode();

        $this->post(route('verification.two-factor'), ['one_time_password' => ''])->assertSessionHasErrors('one_time_password');
        $this->assertCodeRejected('12345');
        $this->assertCodeRejected('abcdef');
    }

    public function test_attempts_are_limited_per_user_and_the_code_is_thrown_away(): void
    {
        $this->useEmailTwoFactor();
        $code = $this->requestCode();

        foreach (range(1, TwoFactorService::MAX_ATTEMPTS) as $attempt) {
            $this->assertCodeRejected($this->wrongCode($code));
        }

        $this->post(route('verification.two-factor'), ['one_time_password' => $code])->assertStatus(429);

        // Even after the lockout window, the guessed-at code stays dead.
        $this->travel(TwoFactorService::ATTEMPT_DECAY_SECONDS + 1)->seconds();
        $this->assertCodeRejected($code);
    }

    public function test_resend_respects_cooldown(): void
    {
        $this->useEmailTwoFactor();
        $this->requestCode();

        $this->post(route('verification.two-factor.resend'))->assertSessionHasErrors('one_time_password');

        $this->travel(61)->seconds();

        $this->post(route('verification.two-factor.resend'))
            ->assertRedirect(route('verification.two-factor.code'))
            ->assertSessionHasNoErrors();

        Notification::assertSentToTimes($this->user, OneTimePasswordNotification::class, 2);
    }

    public function test_resend_is_not_available_for_authenticator_users(): void
    {
        $this->useAuthenticator();

        $this->post(route('verification.two-factor.resend'))->assertNotFound();
    }

    public function test_authenticator_code_verifies_the_session(): void
    {
        $secret = $this->useAuthenticator();

        $this->get(route('user.settings'))->assertRedirect(route('verification.two-factor.code'));
        $this->get(route('verification.two-factor.code'))->assertOk()->assertSee(route('recovery'));
        Notification::assertNothingSent();

        $this->post(route('verification.two-factor'), ['one_time_password' => app('pragmarx.google2fa')->getCurrentOtp($secret)])
            ->assertRedirect(route('user.settings'));

        $this->get(route('user.settings'))->assertOk();
        $this->assertSame($secret, $this->user->fresh()->two_factor_code);
    }

    public function test_wrong_authenticator_code_is_a_form_error(): void
    {
        $secret = $this->useAuthenticator();

        $this->assertCodeRejected($this->wrongCode(app('pragmarx.google2fa')->getCurrentOtp($secret)));
    }

    public function test_an_authenticator_still_being_set_up_is_not_enforced(): void
    {
        $this->user->update(['two_factor_code' => app('pragmarx.google2fa')->generateSecretKey()]);
        $this->withSession([TwoFactorService::PENDING_PLATFORM_KEY => 'authenticator']);

        $this->get(route('user.settings'))->assertOk();
    }

    public function test_admin_switching_users_keeps_the_session_usable(): void
    {
        $target = User::factory()->create(['two_factor_platform' => 'email']);

        $this->post(route('admin.users.switch', $target))->assertRedirect(route('home'));

        $this->assertSame($target->id, session(TwoFactorService::SESSION_KEY)['user_id']);
        Notification::assertNothingSent();
    }

    public function test_switching_back_to_a_deleted_user_is_refused(): void
    {
        $this->withSession(['original_user' => $this->user->id + 1000]);

        $this->post(route('users.return-switch'))->assertStatus(401);
        $this->assertNull(session('original_user'));
    }

    public function test_two_factor_routes_are_rate_limited(): void
    {
        $this->useEmailTwoFactor();

        foreach (range(1, 10) as $attempt) {
            $this->assertNotSame(429, $this->get(route('verification.two-factor.code'))->status());
        }

        $this->get(route('verification.two-factor.code'))->assertStatus(429);
    }

    public function test_verifying_returns_to_the_page_that_was_asked_for(): void
    {
        $this->useEmailTwoFactor();

        $this->get(route('teams'))->assertRedirect(route('verification.two-factor.code'));

        $this->post(route('verification.two-factor'), ['one_time_password' => $this->requestCode()])
            ->assertRedirect(route('teams'));
    }

    public function test_ajax_requests_get_json_instead_of_a_redirect(): void
    {
        $this->useEmailTwoFactor();

        $this->post(route('ajax.files-upload'))
            ->assertForbidden()
            ->assertJson(['two_factor_required' => true]);
    }

    /**
     * Verified for the email platform, last active the given minutes ago.
     */
    protected function verifiedAndIdleFor(int $minutes): void
    {
        $this->useEmailTwoFactor();

        $this->withSession([TwoFactorService::SESSION_KEY => [
            'user_id' => $this->user->id,
            'verified_at' => now()->subHours(2)->getTimestamp(),
            'active_at' => now()->subMinutes($minutes)->getTimestamp(),
        ]]);
    }

    /**
     * Post to Livewire's real update endpoint, as the browser does for a component on the page.
     */
    protected function livewireUpdate(string $html, array $call)
    {
        preg_match('/wire:snapshot="([^"]+)"/', $html, $matches);

        // Each browser request is a new PHP request; drop what Livewire kept from the last one.
        app('livewire')->flushState();

        // As fetch() sends it: a JSON body, but no Accept header asking for JSON back.
        return $this->call('POST', app('livewire')->getUpdateUri(), server: [
            'HTTP_X_LIVEWIRE' => '1',
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            'components' => [[
                'snapshot' => htmlspecialchars_decode($matches[1], ENT_QUOTES),
                'updates' => [],
                'calls' => [$call + ['params' => []]],
            ]],
        ]));
    }

    public function test_idle_sessions_are_not_challenged_by_default(): void
    {
        $this->verifiedAndIdleFor(90);

        $this->get(route('user.settings'))->assertOk();
    }

    public function test_an_idle_session_is_challenged_when_enabled(): void
    {
        config(['auth.two_factor_idle_minutes' => 15]);
        $this->verifiedAndIdleFor(16);

        $this->get(route('user.settings'))->assertRedirect(route('verification.two-factor.code'));
    }

    public function test_activity_holds_off_the_idle_challenge(): void
    {
        config(['auth.two_factor_idle_minutes' => 15]);
        $this->verifiedAndIdleFor(10);

        foreach (range(1, 3) as $visit) {
            $this->get(route('user.settings'))->assertOk();
            $this->travel(10)->minutes();
        }
    }

    public function test_polling_does_not_count_as_activity_and_stops_once_idle(): void
    {
        config(['auth.two_factor_idle_minutes' => 15]);
        $this->verifiedAndIdleFor(0);

        $html = $this->get(route('user.settings'))->assertOk()->getContent();
        $poll = ['method' => 'refresh', 'metadata' => ['type' => 'poll']];

        $this->travel(10)->minutes();
        $this->livewireUpdate($html, $poll)->assertOk();

        $this->travel(6)->minutes();
        $this->livewireUpdate($html, $poll)->assertRedirect(route('verification.two-factor.code'));
    }

    public function test_using_a_component_counts_as_activity(): void
    {
        config(['auth.two_factor_idle_minutes' => 15]);
        $this->verifiedAndIdleFor(0);

        $html = $this->get(route('user.settings'))->assertOk()->getContent();

        $this->travel(10)->minutes();
        $this->livewireUpdate($html, ['method' => 'refresh', 'metadata' => []])->assertOk();

        $this->travel(10)->minutes();
        $this->get(route('user.settings'))->assertOk();
    }
}
