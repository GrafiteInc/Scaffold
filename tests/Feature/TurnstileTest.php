<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WaitlistSignup;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use RyanChandler\LaravelCloudflareTurnstile\Facades\Turnstile;
use Tests\TestCase;

class TurnstileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        Notification::fake();
        Http::preventStrayRequests();
        config(['services.turnstile' => ['key' => 'site-key', 'secret' => 'secret-key', 'enabled' => true]]);
    }

    public static function forms(): array
    {
        return [
            'login' => ['login', 'login'],
            'register' => ['register', 'register'],
            'invite register' => ['register.with-invite', 'register.invite'],
            'forgot password' => ['password.request', 'password.email'],
            'waitlist' => ['waitlist', 'waitlist.store'],
        ];
    }

    #[DataProvider('forms')]
    public function test_the_form_shows_the_widget_and_needs_a_token(string $page, string $action)
    {
        $this->get(route($page))
            ->assertOk()
            ->assertSee('data-sitekey="site-key"', false)
            ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js')
            ->assertDontSee('secret-key');

        $this->post(route($action), ['email' => 'someone@example.com'])
            ->assertSessionHasErrors('cf-turnstile-response');

        Turnstile::fake()->fail();
        $this->post(route($action), ['email' => 'someone@example.com', 'cf-turnstile-response' => 'bad'])
            ->assertSessionHasErrors('cf-turnstile-response');
    }

    #[DataProvider('forms')]
    public function test_the_form_works_as_before_while_turnstile_is_off(string $page, string $action)
    {
        config(['services.turnstile.enabled' => false]);

        $this->get(route($page))
            ->assertOk()
            ->assertDontSee('cf-turnstile')
            ->assertDontSee('challenges.cloudflare.com/turnstile');

        $this->post(route($action), ['email' => 'someone@example.com'])
            ->assertSessionDoesntHaveErrors('cf-turnstile-response');
    }

    public function test_a_valid_token_lets_the_login_through()
    {
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
        $user = User::factory()->create(['password' => bcrypt('correct-horse')]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'correct-horse',
            'cf-turnstile-response' => 'good',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        Http::assertSent(fn ($request) => $request['secret'] === 'secret-key' && $request['response'] === 'good');
    }

    public function test_the_form_is_refused_when_cloudflare_cannot_be_reached()
    {
        Http::fake(fn () => throw new ConnectionException('down'));

        $this->post(route('waitlist.store'), ['email' => 'someone@gmail.com', 'cf-turnstile-response' => 'good'])
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertSame(0, WaitlistSignup::count());
    }

    public function test_the_content_security_policy_allows_the_script()
    {
        $this->assertStringContainsString(
            'challenges.cloudflare.com',
            $this->get(route('login'))->headers->get('content-security-policy')
        );
    }
}
