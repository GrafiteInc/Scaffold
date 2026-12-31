<?php

use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\ArchivesController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\QueueController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WaitlistController as AdminWaitlistController;
use App\Http\Controllers\Ajax\FileUploadController;
use App\Http\Controllers\Auth\OneTimePasswordController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ResendInviteController;
use App\Http\Controllers\RevokeInviteController;
use App\Http\Controllers\TeamMembersController;
use App\Http\Controllers\TeamsController;
use App\Http\Controllers\ThreadsController;
use App\Http\Controllers\UploadsController;
use App\Http\Controllers\User\ApiTokenController;
use App\Http\Controllers\User\BillingController;
use App\Http\Controllers\User\DestroyController;
use App\Http\Controllers\User\InvitesController;
use App\Http\Controllers\User\LogoutSessionsController;
use App\Http\Controllers\User\NotificationsController;
use App\Http\Controllers\User\PasskeysController;
use App\Http\Controllers\User\PushSubscriptionController;
use App\Http\Controllers\User\SecurityController;
use App\Http\Controllers\User\SettingsController;
use App\Http\Controllers\User\TwoFactorSettingsController;
use App\Services\ArchiveService;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of the routes that are handled
| by your application. Just tell Laravel the URIs it should respond
| to using a given Closure or controller and enjoy the fresh air.
|
*/

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::middleware('throttle:two-factor')->group(function () {
        Route::get('verify/two-factor', [TwoFactorController::class, 'showForm'])
            ->name('verification.two-factor.code');
        Route::post('verify/two-factor', [TwoFactorController::class, 'verify'])
            ->name('verification.two-factor');
        Route::post('verify/two-factor/resend', [TwoFactorController::class, 'resend'])
            ->middleware('throttle:two-factor-resend')
            ->name('verification.two-factor.resend');
    });

    Route::post('users/return-switch', [UserController::class, 'switchBack'])->name('users.return-switch');

    Route::middleware(['verified', 'two-factor', 'password.change'])->group(function () {
        Route::get('subscribed', function () {
            // This route can be used to check if the user is subscribed to a service.
        });

        /*
        |--------------------------------------------------------------------------
        | Dashboard
        |--------------------------------------------------------------------------
        */

        Route::get('dashboard', [DashboardController::class, 'get'])->name('dashboard');

        /*
        |--------------------------------------------------------------------------
        | One-time password (step-up) challenge, see the `otp` middleware
        |--------------------------------------------------------------------------
        */

        Route::prefix('otp')->group(function () {
            Route::get('{purpose}', [OneTimePasswordController::class, 'show'])->name('otp.challenge');
            Route::post('{purpose}', [OneTimePasswordController::class, 'verify'])
                ->middleware('throttle:5,1')
                ->name('otp.verify');
            Route::post('{purpose}/resend', [OneTimePasswordController::class, 'resend'])
                ->middleware('throttle:3,1')
                ->name('otp.resend');
        });

        /*
        |--------------------------------------------------------------------------
        | User
        |--------------------------------------------------------------------------
        */

        Route::prefix('user')->group(function () {
            Route::get('settings', [SettingsController::class, 'index'])->name('user.settings');
            Route::get('security/two-factor', [TwoFactorSettingsController::class, 'setup'])->name('user.security.two-factor');
            Route::put('security/two-factor', [TwoFactorSettingsController::class, 'update'])
                ->middleware('otp:two-factor-change,two_factor_platform')
                ->name('user.two-factor.update');
            Route::post('security/two-factor/confirm', [TwoFactorSettingsController::class, 'confirm'])->name('user.security.two-factor.confirm');

            Route::post('logout', LogoutSessionsController::class)->name('user.logout');

            Route::delete('destroy', [DestroyController::class, 'destroy'])
                ->middleware('otp:account-deletion')
                ->name('user.destroy');
            Route::put('settings', [SettingsController::class, 'update'])
                ->middleware('otp:email-change,email')
                ->name('user.update');
            Route::delete('avatar', [SettingsController::class, 'destroyAvatar'])->name('user.destroy.avatar');

            Route::get('security', [SecurityController::class, 'index'])
                ->name('user.security');
            Route::put('security', [SecurityController::class, 'update'])
                ->name('user.security.update');

            Route::prefix('security/passkeys')->middleware('otp:passkey-change')->group(function () {
                Route::get('/', [PasskeysController::class, 'index'])->name('user.security.passkeys');
                Route::post('options', [PasskeysController::class, 'options'])->name('user.security.passkeys.options');
                Route::post('/', [PasskeysController::class, 'store'])->name('user.security.passkeys.store');
                Route::delete('{passkey}', [PasskeysController::class, 'destroy'])->whereNumber('passkey')->name('user.security.passkeys.destroy');
            });

            Route::get('api-tokens', [ApiTokenController::class, 'index'])->name('user.api-tokens');
            Route::delete('token/{token}/destroy', [ApiTokenController::class, 'destroy'])->name('user.destroy-token');
            Route::post('token', [ApiTokenController::class, 'create'])
                ->middleware('otp:api-token-creation')
                ->name('user.create-token');

            Route::prefix('push-subscriptions')->group(function () {
                Route::post('/', [PushSubscriptionController::class, 'store'])->name('user.push-subscriptions.store');
                Route::delete('/', [PushSubscriptionController::class, 'destroy'])->name('user.push-subscriptions.destroy');
                Route::post('test', [PushSubscriptionController::class, 'test'])
                    ->middleware('throttle:6,1')
                    ->name('user.push-subscriptions.test');
            });

            Route::prefix('notifications')->group(function () {
                Route::get('/', [NotificationsController::class, 'index'])->name('user.notifications');
                Route::post('{uuid}/read', [NotificationsController::class, 'read'])->name('user.notifications.read');
                Route::delete('{uuid}/delete', [NotificationsController::class, 'delete'])->name('user.notifications.destroy');
                Route::delete('clear', [NotificationsController::class, 'deleteAll'])->name('user.notifications.clear');
            });

            Route::prefix('invites')->group(function () {
                Route::get('/', [InvitesController::class, 'index'])->name('user.invites');
                Route::post('{invite}/accept', [InvitesController::class, 'accept'])->name('user.invites.accept');
                Route::post('{invite}/reject', [InvitesController::class, 'reject'])->name('user.invites.reject');
            });

            Route::prefix('billing')->group(function () {
                Route::get('', [BillingController::class, 'index'])->name('user.billing');
                Route::post('subscribe', [BillingController::class, 'subscribe'])->name('user.billing.subscribe');
                Route::get('subscribe/success', [BillingController::class, 'success'])->name('user.billing.subscribe.success');
                Route::get('subscribe/cancelled', [BillingController::class, 'cancelled'])->name('user.billing.subscribe.cancelled');
            });
        });

        Route::post('invites/{invite}/resend', ResendInviteController::class)->name('invite.resend');
        Route::post('invites/{invite}/revoke', RevokeInviteController::class)->name('invite.revoke');

        Route::prefix('teams')->group(function () {
            Route::get('/', [TeamsController::class, 'index'])->name('teams');
            Route::post('/', [TeamsController::class, 'store'])->name('teams.store');
            Route::get('create', [TeamsController::class, 'create'])->name('teams.create');
            Route::get('{team}/edit', [TeamsController::class, 'edit'])->name('teams.edit');
            Route::get('{team}/members', [TeamsController::class, 'members'])->name('teams.members');
            Route::delete('{team}/delete', [TeamsController::class, 'destroy'])->name('teams.destroy');
            Route::put('{team}/update', [TeamsController::class, 'update'])->name('teams.update');
            Route::delete('avatar', [TeamsController::class, 'destroyAvatar'])->name('team.destroy.avatar');

            Route::get('{team}', [TeamMembersController::class, 'show'])->name('teams.show');
            Route::post('{team}/leave', [TeamMembersController::class, 'leave'])->name('teams.leave');
            Route::post('{team}/invite', [TeamMembersController::class, 'inviteMember'])->name('teams.members.invite');
            Route::delete('{team}/remove/{member}', [TeamMembersController::class, 'removeMember'])->name('teams.members.remove');
            Route::get('{team}/edit/{member}', [TeamMembersController::class, 'editMember'])->name('teams.members.edit');
            Route::put('{team}/update/{member}', [TeamMembersController::class, 'updateMember'])->name('teams.members.update');
        });

        Route::prefix('chat')->group(function () {
            Route::get('/', [ThreadsController::class, 'index'])->name('chat');
            Route::get('{thread}', [ThreadsController::class, 'show'])->whereNumber('thread')->name('chat.show');
            Route::delete('{thread}', [ThreadsController::class, 'destroy'])->whereNumber('thread')->name('chat.destroy');
        });

        /*
        |--------------------------------------------------------------------------
        | Ajax calls (using normal auth)
        |--------------------------------------------------------------------------
        */

        Route::get('uploads/{upload}', [UploadsController::class, 'show'])->name('uploads.show');

        Route::prefix('ajax')->group(function () {
            Route::post('file-upload', [FileUploadController::class, 'upload'])->name('ajax.files-upload');
            Route::post('image-upload', [FileUploadController::class, 'uploadImage'])->name('ajax.image-upload');
        });

        /*
        |--------------------------------------------------------------------------
        | Admin
        |--------------------------------------------------------------------------
        */

        Route::prefix('admin')->middleware(['roles:admin', 'password.confirm'])->group(function () {
            Route::get('dashboard', AdminDashboardController::class)->name('admin.dashboard');

            Route::prefix('queue')->name('admin.queue.')->group(function () {
                Route::get('/', [QueueController::class, 'index'])->name('index');
                Route::delete('queued/destroy-all', [QueueController::class, 'destroyAllQueued'])->name('queued.destroy-all');
                Route::delete('queued/{queuedJob}/destroy', [QueueController::class, 'destroyQueued'])->name('queued.destroy');
                Route::post('retry-all', [QueueController::class, 'retryAll'])->name('retry-all');
                Route::get('failed/{failedJob}', [QueueController::class, 'show'])->whereNumber('failedJob')->name('show');
                Route::delete('destroy-all', [QueueController::class, 'destroyAll'])->name('destroy-all');
                Route::post('{failedJobUuid}/retry', [QueueController::class, 'retry'])->name('retry');
                Route::delete('{failedJob}/destroy', [QueueController::class, 'destroy'])->name('destroy');
            });

            /*
            |--------------------------------------------------------------------------
            | Users
            |--------------------------------------------------------------------------
            */
            Route::get('users/search', [UserController::class, 'search'])
                ->middleware(['permissions:users'])
                ->name('admin.users.search');

            Route::get('users/invite', [UserController::class, 'getInvite'])
                ->middleware(['permissions:users.invite'])
                ->name('admin.users.invite');

            Route::post('users/invite', [UserController::class, 'postInvite'])
                ->middleware(['permissions:users.invite'])
                ->name('admin.users.send-invite');

            Route::post('users/switch/{user}', [UserController::class, 'switchToUser'])
                ->middleware(['permissions:users', 'otp:admin-switch'])
                ->name('admin.users.switch');

            Route::post('users/{user}/disable', [UserController::class, 'disable'])
                ->middleware(['permissions:users.disable'])
                ->name('admin.users.disable');

            Route::post('users/{user}/enable', [UserController::class, 'enable'])
                ->middleware(['permissions:users.disable'])
                ->name('admin.users.enable');

            Route::post('users/{user}/require-password-reset', [UserController::class, 'requirePasswordReset'])
                ->middleware(['permissions:users.password-reset'])
                ->name('admin.users.require-password-reset');

            Route::post('users/{user}/clear-password-reset', [UserController::class, 'clearPasswordReset'])
                ->middleware(['permissions:users.password-reset'])
                ->name('admin.users.clear-password-reset');

            /*
            |--------------------------------------------------------------------------
            | Waitlist
            |--------------------------------------------------------------------------
            */
            Route::prefix('waitlist')->name('admin.waitlist.')->group(function () {
                Route::get('/', [AdminWaitlistController::class, 'index'])
                    ->middleware(['permissions:waitlist'])
                    ->name('index');
                Route::get('export', [AdminWaitlistController::class, 'export'])
                    ->middleware(['permissions:waitlist.export'])
                    ->name('export');
                Route::post('{signup}/invite', [AdminWaitlistController::class, 'invite'])
                    ->middleware(['permissions:waitlist.invite'])
                    ->name('invite');
                Route::delete('{signup}', [AdminWaitlistController::class, 'destroy'])
                    ->middleware(['permissions:waitlist.delete'])
                    ->name('destroy');
            });

            /*
            |--------------------------------------------------------------------------
            | Archives (grafite/archive)
            |--------------------------------------------------------------------------
            */
            Route::prefix('archives')->name('admin.archives.')->where(['archive' => ArchiveService::FILE_PATTERN])->group(function () {
                Route::get('/', [ArchivesController::class, 'index'])
                    ->middleware(['permissions:archives.view'])
                    ->name('index');
                Route::get('{archive}', [ArchivesController::class, 'show'])
                    ->middleware(['permissions:archives.view'])
                    ->name('show');
                Route::post('{archive}/restore', [ArchivesController::class, 'restore'])
                    ->middleware(['permissions:archives.restore'])
                    ->name('restore');
            });

            Route::resource('users', UserController::class, ['as' => 'admin', 'middleware' => ['permissions:users']])->except(['create', 'show']);
            Route::resource('roles', RoleController::class, ['as' => 'admin', 'middleware' => ['permissions:roles']])->except(['show']);
            Route::resource('announcements', AnnouncementController::class, ['as' => 'admin', 'middleware' => ['permissions:announcements']])->only(['create', 'store']);
        });
    });
});
