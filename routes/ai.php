<?php

use App\Mcp\Servers\UsersServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;

// Passport's own routes are off (AppServiceProvider): their approval pages only check
// that someone is logged in, so a password alone could issue a token to a client. The
// device code pages are left out, since nothing here uses that grant.
Route::prefix('oauth')->name('passport.')->group(function () {
    Route::post('token', [AccessTokenController::class, 'issueToken'])
        ->middleware('throttle:60,1')
        ->name('token');

    Route::middleware(['web', 'auth', 'two-factor'])->group(function () {
        Route::get('authorize', [AuthorizationController::class, 'authorize'])
            ->name('authorizations.authorize');
        Route::post('authorize', [ApproveAuthorizationController::class, 'approve'])
            ->name('authorizations.approve');
        Route::delete('authorize', [DenyAuthorizationController::class, 'deny'])
            ->name('authorizations.deny');
    });
});

// OAuth 2.1 discovery + dynamic client registration so MCP clients (Claude Desktop,
// claude.ai connectors) can authorize against Passport without manual client setup.
// Registration is unauthenticated by design (RFC 7591); redirect URIs are limited to
// the domains in config/mcp.php, and the group is throttled.
Route::middleware('throttle:30,1')->group(fn () => Mcp::oauthRoutes());

Mcp::web('/mcp/users', UsersServer::class)
    ->middleware(['auth:api', 'active', 'throttle:120,1']);
