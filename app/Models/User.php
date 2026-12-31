<?php

namespace App\Models;

use App\Models\Concerns\CanBeDisabled;
use App\Models\Concerns\DatabaseSearchable;
use App\Models\Concerns\HasActivity;
use App\Models\Concerns\HasAvatar;
use App\Models\Concerns\HasCachedValues;
use App\Models\Concerns\HasDevices;
use App\Models\Concerns\HasOneTimePasswords;
use App\Models\Concerns\HasPermissions;
use App\Models\Concerns\HasRoles;
use App\Models\Concerns\HasSubscription;
use App\Models\Concerns\HasTeams;
use App\Models\Concerns\HasThreads;
use App\Models\Concerns\HasTwoFactor;
use App\Models\Concerns\HasUploads;
use App\Models\Concerns\RequiresPasswordReset;
use App\Notifications\ResetPassword;
use App\View\Forms\UserForm;
use Grafite\Forms\Traits\HasForm;
use Grafite\Support\Models\Concerns\CanAccessFeatures;
use Grafite\Support\Models\Concerns\HasJavascriptData;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Cashier\Billable;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Concerns\InteractsWithPasskeys;

class User extends Authenticatable implements HasPasskeys, MustVerifyEmail
{
    use Billable;
    use CanAccessFeatures;
    use CanBeDisabled;
    use DatabaseSearchable;
    use HasActivity;
    use HasApiTokens;
    use HasAvatar;
    use HasCachedValues;
    use HasDevices;
    use HasFactory;
    use HasForm;
    use HasJavascriptData;
    use HasOneTimePasswords;
    use HasPermissions;
    use HasPushSubscriptions;
    use HasRoles;
    use HasSubscription;
    use HasTeams;
    use HasThreads;
    use HasTwoFactor;
    use HasUploads;
    use InteractsWithPasskeys;
    use Notifiable;
    use RequiresPasswordReset;

    public $form = UserForm::class;

    protected $fillable = [
        'name',
        'avatar',
        'email',
        'password',
        'allow_email_based_notifications',
        'allow_push_notifications',
        'email_verified_at',
        'billing_email',
        'stripe_id',
        'pm_type',
        'pm_last_four',
        'trial_ends_at',
        'state',
        'country',
        'two_factor_platform',
        'two_factor_code',
        'two_factor_confirmed_at',
        'two_factor_recovery_codes',
    ];

    /**
     * Mirrors column defaults so freshly created users behave like loaded ones.
     *
     * @var array
     */
    protected $attributes = [
        'allow_push_notifications' => true,
        'needs_password_reset' => false,
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_platform',
        'two_factor_code',
        'two_factor_confirmed_at',
        'two_factor_recovery_codes',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'two_factor_confirmed_at' => 'datetime',
        'allow_push_notifications' => 'boolean',
    ];

    public $appends = [
        'avatar_url',
    ];

    /**
     * User Invites.
     *
     * @return HasMany
     */
    public function invites()
    {
        return $this->hasMany(Invite::class, 'email', 'email')
            ->whereNotNull('model_id');
    }

    /**
     * Get the email address used to create the customer in Stripe.
     *
     * @return string|null
     */
    public function stripeEmail()
    {
        return $this->billing_email;
    }

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    public function notifyPasswordReset($token)
    {
        $this->notify(new ResetPassword($token));
    }
}
