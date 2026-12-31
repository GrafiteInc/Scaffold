<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequireOneTimePassword;
use App\Models\User;
use App\Services\UserService;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Models\Passkey;
use Tests\TestCase;

class PasskeysTest extends TestCase
{
    /**
     * Skip the cryptography, which the package tests: the given passkey answers every challenge.
     */
    protected function acceptPasskey(?Passkey $passkey): void
    {
        AcceptingFindPasskeyAction::$passkey = $passkey;
        config(['passkeys.actions.find_passkey' => AcceptingFindPasskeyAction::class]);
    }

    protected function login(array $input = [])
    {
        $this->post(route('passkeys.options'))->assertOk();

        return $this->from(route('login'))->post(route('passkeys.login'), $input + ['passkey' => '{}']);
    }

    public function test_the_login_page_offers_passkeys()
    {
        auth()->logout();

        $this->get(route('login'))->assertOk()->assertSee('data-passkey-login', false);
    }

    public function test_login_options_require_the_device_to_verify_the_user()
    {
        auth()->logout();

        $first = $this->post(route('passkeys.options'))->assertOk()->json();
        $second = $this->post(route('passkeys.options'))->json();

        $this->assertSame('required', $first['userVerification']);
        $this->assertNotSame($first['challenge'], $second['challenge']);
    }

    public function test_login_with_a_passkey()
    {
        auth()->logout();
        $passkey = Passkey::factory()->create();
        $this->acceptPasskey($passkey);

        $this->login()->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($passkey->authenticatable);
        $this->assertDatabaseHas('devices', ['user_id' => $passkey->authenticatable_id]);
    }

    public function test_an_answer_without_a_challenge_is_refused()
    {
        auth()->logout();
        $this->acceptPasskey(Passkey::factory()->create());

        // Never asked for one.
        $this->post(route('passkeys.login'), ['passkey' => '{}'])->assertSessionHasErrors('passkey');
        $this->assertGuest();

        // Or used it already.
        $this->login();
        auth()->logout();
        $this->post(route('passkeys.login'), ['passkey' => '{}'])->assertSessionHasErrors('passkey');
        $this->assertGuest();
    }

    public function test_an_unknown_or_malformed_passkey_is_refused()
    {
        auth()->logout();

        $this->login()->assertRedirect(route('login'))->assertSessionHasErrors('passkey');
        $this->login(['passkey' => 'not json'])->assertSessionHasErrors('passkey');
        $this->acceptPasskey(null);
        $this->login()->assertSessionHasErrors('passkey');

        $this->assertGuest();
    }

    public function test_a_disabled_user_cannot_log_in()
    {
        $passkey = Passkey::factory()->create();
        app(UserService::class)->disable($passkey->authenticatable);
        auth()->logout();
        $this->acceptPasskey($passkey->fresh());

        $this->login()->assertSessionHasErrors(['passkey' => EnsureUserIsActive::MESSAGE]);

        $this->assertGuest();
    }

    public function test_two_factor_still_applies()
    {
        auth()->logout();
        $user = User::factory()->create(['two_factor_platform' => 'email']);
        $this->acceptPasskey(Passkey::factory()->create(['authenticatable_id' => $user->id]));

        $this->login();

        $this->get(route('dashboard'))->assertRedirect(route('verification.two-factor'));
    }

    public function test_managing_passkeys_needs_the_step_up()
    {
        $this->app->forgetInstance(RequireOneTimePassword::class);
        $passkey = Passkey::factory()->create(['authenticatable_id' => $this->user->id]);
        $challenge = route('otp.challenge', 'passkey-change');

        $this->get(route('user.security.passkeys'))->assertRedirect($challenge);
        $this->delete(route('user.security.passkeys.destroy', $passkey->id))->assertRedirect($challenge);
        $this->postJson(route('user.security.passkeys.options'))->assertForbidden()->assertJsonPath('otp_required', true);
        $this->postJson(route('user.security.passkeys.store'), ['name' => 'x', 'passkey' => '{}'])->assertForbidden();

        $this->assertModelExists($passkey);
    }

    public function test_users_only_see_and_delete_their_own_passkeys()
    {
        $mine = Passkey::factory()->create(['authenticatable_id' => $this->user->id, 'name' => 'My laptop']);
        $theirs = Passkey::factory()->create(['name' => 'Their phone']);

        $this->get(route('user.security.passkeys'))
            ->assertOk()
            ->assertSee('My laptop')
            ->assertDontSee('Their phone');

        $this->delete(route('user.security.passkeys.destroy', $theirs->id))->assertNotFound();
        $this->assertModelExists($theirs);

        $this->delete(route('user.security.passkeys.destroy', $mine->id))
            ->assertRedirect(route('user.security.passkeys'));
        $this->assertModelMissing($mine);
    }

    public function test_an_invalid_new_passkey_is_not_stored()
    {
        $options = $this->postJson(route('user.security.passkeys.options'))->assertOk()->json();
        $this->assertSame('required', $options['authenticatorSelection']['userVerification']);

        $this->postJson(route('user.security.passkeys.store'), ['name' => 'Laptop', 'passkey' => '{}'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('passkey');

        $this->assertSame(0, Passkey::count());
    }
}

class AcceptingFindPasskeyAction extends FindPasskeyToAuthenticateAction
{
    public static ?Passkey $passkey = null;

    public function execute(string $publicKeyCredentialJson, string $passkeyOptionsJson): ?Passkey
    {
        return self::$passkey;
    }
}
