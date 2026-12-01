<?php

namespace Tests;

use App\Http\Middleware\Admin;
use App\Http\Middleware\Permissions;
use App\Http\Middleware\RequireOneTimePassword;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    public $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventRequestForgery::class,
            EnsureEmailIsVerified::class,
            Admin::class,
            Permissions::class,
            RequirePassword::class,
            // Step-up codes are covered by StepUpOneTimePasswordTest.
            RequireOneTimePassword::class,
        ]);

        $role = Role::factory()->create([
            'name' => 'admin',
            'label' => 'Admin',
        ]);

        $this->user = User::factory()->create();
        $this->user->roles()->attach($role->id);

        $this->be($this->user);
    }

    public function withSubscription()
    {
        return $this->user->subscriptions()->firstOrCreate([
            'type' => config('billing.subscription_name'),
            'stripe_id' => 'foo-bar-test-subscription-id',
            'stripe_status' => 'active',
            'stripe_price' => 'foo-bar',
            'quantity' => 1,
        ]);
    }
}
