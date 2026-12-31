<?php

namespace App\Providers;

use App\Http\Middleware\TwoFactor;
use App\Models\Team;
use App\Models\User;
use Dedoc\Scramble\Scramble;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use Laravel\Passport\Passport;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Declared in routes/ai.php instead, where approving a client needs two factor.
        Passport::ignoreRoutes();

        Cashier::calculateTaxes();
        Cashier::keepPastDueSubscriptionsActive();
        Cashier::useCustomerModel(User::class);

        Password::defaults(fn () => Password::min(8)
            ->mixedCase()
            ->letters()
            ->numbers()
            ->symbols()
            ->uncompromised());
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Paginator::useBootstrap();

        // grafite/archive 1.1 registers a views folder it doesn't ship, which
        // makes `view:cache`, and so `optimize` in every deploy, fail.
        View::replaceNamespace('archive', []);

        Schedule::alwaysOnOneServer();

        $this->defineGates();
        $this->defineRateLimiters();

        // Livewire updates skip the page's own middleware unless it is listed, so
        // an expired two factor session could keep using a page left open.
        Livewire::addPersistentMiddleware([TwoFactor::class]);

        Scramble::routes(function (Route $route) {
            return Str::startsWith($route->uri, 'api/');
        });

        // Passport only backs the OAuth flow for MCP clients (see routes/ai.php).
        Passport::authorizationView(fn ($parameters) => view('mcp.authorize', $parameters));
        Passport::tokensExpireIn(now()->addDays(30));
        Passport::refreshTokensExpireIn(now()->addDays(90));

        // Gate::define('viewApiDocs', function (User $user) {
        //     return in_array($user->email, ['admin@app.com']);
        // });

        Blade::if('permission', function ($value) {
            return request()->user()->hasPermission($value);
        });

        Blade::directive('nonce', function () {
            return '';
        });

        if (! app()->environment('testing')) {
            URL::forceScheme('https');
        }
    }

    /**
     * Named limiters, used as `throttle:{name}` on routes.
     */
    protected function defineRateLimiters(): void
    {
        // Showing and submitting the two factor page, per user and IP. Wrong codes
        // are also capped per user in TwoFactorService, whatever the IP.
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(10)
            ->by('two-factor:'.$request->user()?->id.'|'.$request->ip()));

        RateLimiter::for('two-factor-resend', fn (Request $request) => [
            Limit::perMinute(3)->by('two-factor-resend:'.$request->user()?->id.'|'.$request->ip()),
            Limit::perHour(10)->by('two-factor-resend-hourly:'.$request->user()?->id),
        ]);

        // API device login: password guesses per account and IP, and per IP overall.
        RateLimiter::for('device-login', fn (Request $request) => [
            Limit::perMinute(5)->by('device-login:'.Str::lower(trim((string) $request->str('email'))).'|'.$request->ip()),
            Limit::perMinute(20)->by('device-login-ip:'.$request->ip()),
        ]);

        // Wrong codes are also capped per user in TwoFactorService, whatever the IP.
        RateLimiter::for('device-login-verify', fn (Request $request) => Limit::perMinute(10)
            ->by('device-login-verify:'.$request->ip()));
    }

    /**
     * Register the application's authorization gates.
     */
    protected function defineGates(): void
    {
        // Gateway for determining if user is admin
        Gate::define('admin', function ($user) {
            return $user->hasRole('admin');
        });

        // Gateway for determining if user has permissions
        Gate::define('has-permissions', function ($user, $requestPermissionCollection) {
            $requestPermissions = explode(',', $requestPermissionCollection);

            foreach ($requestPermissions as $accessPermission) {
                if (in_array($accessPermission, $user->permissions->toArray())) {
                    return true;
                }
            }

            return false;
        });

        // Gateway for determining team admin
        Gate::define('team-admin', function ($user, $team) {
            return (int) $user->id === (int) $team->user_id;
        });

        // Gateway for determining team manager
        Gate::define('team-manager', function ($user, $team) {
            if ((int) $user->id === (int) $team->user_id) {
                return true;
            }

            $member = $team->members->find($user->id);

            // Membership levels; someone who isn't on the team has none.
            return in_array($member?->membership->team_role, [
                'manager',
            ], true);
        });

        // Gateway for resending or revoking an invite: team invites belong to the
        // team's managers, app invites (no model) to whoever may invite users.
        Gate::define('manage-invite', function ($user, $invite) {
            if (is_null($invite->model_id)) {
                return $user->hasRole('admin') || $user->hasPermission('users.invite');
            }

            if ($invite->relationship !== 'memberships') {
                return false;
            }

            $team = Team::find($invite->model_id);

            return $team && Gate::forUser($user)->allows('team-manager', $team);
        });

        // Gateway for determining team members
        Gate::define('team-member', function ($user, $team) {
            if ((int) $user->id === (int) $team->user_id) {
                return true;
            }

            return $team->members->contains($user->id);
        });

        // Gateway for determining subscribers
        Gate::define('subscribed', function ($user) {
            return $user->hasActiveSubscription() || $user->onTrial() || $user->hasRole('admin');
        });

        // Gateway for determining not cancelled subscribers
        Gate::define('subscription-not-canceled', function ($user) {
            return ! $user->hasCanceledSubscription();
        });

        // Gateway for determining not cancelled subscribers
        Gate::define('subscription-canceled', function ($user) {
            return $user->hasCanceledSubscription();
        });
    }
}
