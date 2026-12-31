<?php

use App\Http\Controllers\Ajax\CookiePolicyController;
use App\Http\Controllers\Auth;
use App\Http\Controllers\Auth\RecoveryController;
use App\Http\Controllers\Auth\SocialiteController;
use App\Http\Controllers\PagesController;
use App\Http\Controllers\WaitlistController;
use Grafite\Auth\Facades\GrafiteAuth;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;
use Spatie\Honeypot\ProtectAgainstSpam;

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
| Public Pages
|--------------------------------------------------------------------------
*/
Route::get('/', [PagesController::class, 'home'])->name('home');
Route::get('support', [PagesController::class, 'getSupport'])->name('support');
Route::get('terms-of-service', [PagesController::class, 'termsOfService'])->name('terms-of-service');
Route::get('privacy-policy', [PagesController::class, 'privacyPolicy'])->name('privacy-policy');

Route::post('accept-cookie-policy', [CookiePolicyController::class, 'accept'])->name('ajax.accept-cookie-policy');

/*
|--------------------------------------------------------------------------
| Waitlist (early access) - `/` shows it too when WAITLIST=true
|--------------------------------------------------------------------------
*/
Route::get('waitlist', [PagesController::class, 'waitlist'])->name('waitlist');
Route::post('waitlist', [WaitlistController::class, 'store'])
    ->middleware([ProtectAgainstSpam::class, 'throttle:5,1', 'turnstile'])
    ->name('waitlist.store');

/*
|--------------------------------------------------------------------------
| Standard Auth
|--------------------------------------------------------------------------
*/

Route::get('register/invite', [Auth\RegisterController::class, 'showRegistrationInviteForm'])
    ->name('register.with-invite');
Route::post('register/invite', [Auth\RegisterController::class, 'registerViaInvite'])
    ->name('register.invite');

Route::middleware([ProtectAgainstSpam::class])->group(function () {
    GrafiteAuth::routes([
        'login' => true,
        'logout' => true,
        'register' => config('general.registration_available', false),
        'reset' => true,
        'confirm' => true,
        'verify' => true,
    ], [
        'throttle:5,1',
    ]);

    Route::get('recovery', [RecoveryController::class, 'show'])
        ->name('recovery');
    Route::post('recovery', [RecoveryController::class, 'verify'])
        ->middleware('throttle:5,1')
        ->name('recovery.verify');
});

/*
|--------------------------------------------------------------------------
| Passkey Auth
|--------------------------------------------------------------------------
*/

Route::middleware(['guest', 'throttle:10,1'])->prefix('passkeys')->group(function () {
    Route::post('options', [Auth\PasskeyLoginController::class, 'options'])->name('passkeys.options');
    Route::post('login', [Auth\PasskeyLoginController::class, 'store'])->name('passkeys.login');
});

/*
|--------------------------------------------------------------------------
| Socialite Auth
|--------------------------------------------------------------------------
*/

Route::get('/auth/{provider}/redirect', function ($provider) {
    return Socialite::driver($provider)->redirect();
})->name('auth.social.redirect');

Route::get('/auth/{provider}/callback', SocialiteController::class)->name('auth.social.callback');
