<?php

namespace Tests\Feature;

use App\Enums\OneTimePasswordPurpose as Purpose;
use App\Events\OneTimePasswordLocked;
use App\Models\OneTimePassword;
use App\Notifications\OneTimePasswordNotification;
use App\Services\OneTimePasswordService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OneTimePasswordServiceTest extends TestCase
{
    protected OneTimePasswordService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->service = app(OneTimePasswordService::class);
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

    protected function wrongCode(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    public function test_issue_stores_a_hash_not_the_code()
    {
        $otp = $this->service->issue($this->user, Purpose::AccountDeletion);
        $code = $this->sentCode();

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertNotSame($code, $otp->code_hash);
        $this->assertStringNotContainsString($code, $otp->fresh()->code_hash);
        $this->assertSame(Purpose::AccountDeletion, $otp->fresh()->purpose);
    }

    public function test_resend_cooldown_throws()
    {
        $this->service->issue($this->user, Purpose::AccountDeletion);

        $this->expectException(ValidationException::class);

        $this->service->issue($this->user, Purpose::AccountDeletion);
    }

    public function test_cooldown_is_per_purpose()
    {
        $this->service->issue($this->user, Purpose::AccountDeletion);
        $this->service->issue($this->user, Purpose::EmailChange);

        Notification::assertSentToTimes($this->user, OneTimePasswordNotification::class, 2);
    }

    public function test_reissue_expires_the_previous_code()
    {
        $first = $this->service->issue($this->user, Purpose::AccountDeletion);

        $this->travel(61)->seconds();
        $second = $this->service->issue($this->user, Purpose::AccountDeletion);

        $this->assertSame(1, $this->user->oneTimePasswords()->active()->count());
        $this->assertTrue($first->fresh()->expires_at->lte(now()));
        $this->assertTrue($second->fresh()->expires_at->isFuture());
    }

    public function test_issue_if_needed_reuses_the_live_challenge()
    {
        $first = $this->service->issueIfNeeded($this->user, Purpose::Login);
        $second = $this->service->issueIfNeeded($this->user, Purpose::Login);

        $this->assertTrue($first->is($second));
        Notification::assertSentToTimes($this->user, OneTimePasswordNotification::class, 1);
    }

    public function test_issue_if_needed_holds_off_during_cooldown()
    {
        $this->service->issue($this->user, Purpose::Login);
        session()->forget('otp.challenge');

        $this->assertNull($this->service->issueIfNeeded($this->user, Purpose::Login));
        $this->assertGreaterThan(0, $this->service->cooldownRemaining($this->user, Purpose::Login));
    }

    public function test_a_verified_code_does_not_hold_up_the_next_one()
    {
        $this->service->issue($this->user, Purpose::Login);
        $this->assertTrue($this->service->verify($this->user, Purpose::Login, $this->sentCode()));

        $this->assertSame(0, $this->service->cooldownRemaining($this->user, Purpose::Login));
    }

    public function test_correct_code_verifies_once()
    {
        $otp = $this->service->issue($this->user, Purpose::AccountDeletion);
        $code = $this->sentCode();

        $this->assertTrue($this->service->verify($this->user, Purpose::AccountDeletion, $code));
        $this->assertNotNull($otp->fresh()->consumed_at);

        $this->assertFalse($this->service->verify($this->user, Purpose::AccountDeletion, $code));
    }

    public function test_code_is_bound_to_the_issuing_session()
    {
        $this->service->issue($this->user, Purpose::AccountDeletion);
        $code = $this->sentCode();

        session()->forget('otp.challenge');

        $this->assertFalse($this->service->verify($this->user, Purpose::AccountDeletion, $code));
    }

    public function test_code_is_bound_to_its_purpose()
    {
        $this->service->issue($this->user, Purpose::AccountDeletion);

        $this->assertFalse($this->service->verify($this->user, Purpose::EmailChange, $this->sentCode()));
    }

    public function test_expired_code_fails()
    {
        $this->service->issue($this->user, Purpose::AccountDeletion);
        $code = $this->sentCode();

        $this->travel(11)->minutes();

        $this->assertFalse($this->service->verify($this->user, Purpose::AccountDeletion, $code));
    }

    public function test_too_many_wrong_guesses_lock_the_code()
    {
        Event::fake([OneTimePasswordLocked::class]);

        $this->service->issue($this->user, Purpose::AccountDeletion);
        $code = $this->sentCode();

        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($this->service->verify($this->user, Purpose::AccountDeletion, $this->wrongCode($code)));
        }

        Event::assertDispatchedTimes(OneTimePasswordLocked::class, 1);
        $this->assertFalse($this->service->verify($this->user, Purpose::AccountDeletion, $code));
    }

    public function test_confirmation_expires()
    {
        $this->assertFalse($this->service->isConfirmed(Purpose::AccountDeletion));

        $this->service->confirm(Purpose::AccountDeletion);

        $this->assertTrue($this->service->isConfirmed(Purpose::AccountDeletion));
        $this->assertFalse($this->service->isConfirmed(Purpose::EmailChange));

        $this->travel(301)->seconds();

        $this->assertFalse($this->service->isConfirmed(Purpose::AccountDeletion));
    }

    public function test_old_codes_are_pruned()
    {
        $this->service->issue($this->user, Purpose::AccountDeletion);

        $this->travel(8)->days();
        $this->service->issue($this->user, Purpose::AccountDeletion);

        $this->artisan('model:prune', ['--model' => [OneTimePassword::class]])->assertSuccessful();

        $this->assertSame(1, OneTimePassword::count());
    }
}
