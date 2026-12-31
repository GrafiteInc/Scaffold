<?php

use App\Http\Controllers\Api\ApiDeviceLoginController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\UsersController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by bootstrap/app.php within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::post('device-login', [ApiDeviceLoginController::class, 'create'])
    ->middleware('throttle:device-login')
    ->name('device.login');
Route::post('device-login/verify', [ApiDeviceLoginController::class, 'verify'])
    ->middleware('throttle:device-login-verify')
    ->name('device.login.verify');

Route::middleware('auth:sanctum')->name('api')->group(function () {
    Route::prefix('users')->group(function () {
        Route::get('me', [UsersController::class, 'me'])->name('.users.me');
        Route::put('update', [UsersController::class, 'update'])->name('.users.update');
        Route::delete('destroy', [UsersController::class, 'destroy'])->name('.users.destroy');
    });

    Route::prefix('chat')->group(function () {
        Route::get('threads', [ChatController::class, 'threads'])->name('.chat.threads');
        Route::get('threads/{thread}/messages', [ChatController::class, 'messages'])->whereNumber('thread')->name('.chat.threads.messages');
        Route::post('/', [ChatController::class, 'converse'])->middleware('throttle:30,1')->name('.chat');
    });
});
