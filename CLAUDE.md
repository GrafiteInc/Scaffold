# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## About

Grafite Scaffold is an opinionated Laravel 13 boilerplate meant to be forked and heavily
altered per-project (it's a starting point, not a maintained library consumers depend on).
It bundles first-party Grafite packages (`grafite/auth`, `grafite/forms`, `grafite/charts`,
`grafite/database`, `grafite/support`, `grafite/blacksmith`, `grafite/maintenance`,
`grafite/mission-control-laravel`) that define most of the app's conventions — read a
package's source in `vendor/grafite/*` when its behavior isn't obvious from usage alone.

## Commands

### PHP / backend
```bash
composer test              # PHPUnit (Unit + Feature) with coverage, enforces 50% min via coverage-checker.php
composer test-debug         # same, but emits HTML coverage report to test-html/
vendor/bin/phpunit --filter TestClassName          # run a single test class
vendor/bin/phpunit --filter testMethodName          # run a single test method
vendor/bin/phpunit tests/Feature/Controllers/TeamsControllerTest.php   # run one file

composer check-style        # Pint, dry-run
composer fix-style          # Pint, auto-fix
composer analyse            # Larastan/PHPStan (level 5, see phpstan.neon.dist)
composer insights           # phpinsights
composer erd                # model diagram from the migrations and relations, viewed at /laravel-erd (admin, dev only)
```
There is no Pest — tests are plain PHPUnit `TestCase` classes. `tests/Architecture/` exists
but is currently empty. Dusk browser tests live in `tests/Browser/` and use `.env.dusk.local`.

### JS / frontend
```bash
npm run dev          # Vite dev server
npm run build         # Vite production build (runs purgecss + gzip/brotli compression, see vite.config.js)
npm run check-style   # ESLint (resources/js, .js/.vue)
npm run fix-style     # ESLint --fix
```

### Environment
`sail up` (`compose.yaml`: MySQL, Valkey, Mailpit) is the documented way to run the app
locally (README). CI (`.github/workflows/`) runs on PHP 8.4 against `.env.example`, so keep
that file's keys in sync with any new config.

### Deployment (Docker → DigitalOcean App Platform)
- **One image for everything.** The `Dockerfile` (`serversideup/php` fpm-nginx, port 8080,
  non-root) builds the `production` target. App Platform runs it as:
  - the `web` service
  - the `queue` and `scheduler` workers, via `run_command`
  - the PRE_DEPLOY `migrate` job
- **Startup and migrations.** At boot the web container caches config, routes, views and
  events (`AUTORUN_*`). It never migrates: the `migrate` job does that. Anything that breaks
  `php artisan optimize`, such as an uncacheable route, breaks the deploy.
- **Temporary filesystem.**
  - Uploads must go through the default disk, which is Spaces (`FILESYSTEM_DISK=s3`).
  - Logs go to stderr.
  - Passport keys come from `PASSPORT_PRIVATE_KEY` / `PASSPORT_PUBLIC_KEY`.
  - Cache, sessions and queue use Valkey.
  - `docker/entrypoint.d/20-mysql-ca.sh` writes the managed MySQL CA from `DB_CA_CERT`.
- **The deploy pipeline.** `.github/workflows/deploy.yml` runs after Tests pass on `main`. It
  builds and pushes to DOCR, then deploys `.do/app.yaml` with `digitalocean/app_action`,
  which substitutes `${VARS}` from the workflow env. `docker.yml` builds and smoke-tests the
  image on PRs.
- **Adding a setting.** Put it in `.do/app.yaml` and in the deploy step's `env:` in
  `deploy.yml`, then add the GitHub secret or variable and the `.env.example` key. A deploy
  overwrites anything set only in the DO dashboard.
- **`VITE_*` values** are compiled into the JS, so they are Docker build args, not runtime env.
- **Upload limit: 10MB per file.** `general.max_upload_size` (KB) drives the avatar and ajax
  upload rules. The Dockerfile sets `PHP_UPLOAD_MAX_FILE_SIZE=10M`, and 25M for
  `PHP_POST_MAX_SIZE` and `NGINX_CLIENT_MAX_BODY_SIZE`, because Dropzone sends two files per
  request. `config/livewire.php` repeats the 10MB in its temporary upload rule. Change all of
  them together, and add a `max:` rule to any new upload field.
- **User uploads are private.** `UploadService::store()` keeps them under `uploads/` (never
  `public/`) with an `uploads` row, and `UploadsController` serves them to their owner only. Only
  the raster images in `Upload::INLINE_TYPES` display; everything else downloads. Accepted types and
  counts are in `general.uploads`. List files from the table, never by listing the disk.
- `compose.production.yaml` runs the production image locally for a smoke test.
- **Disposable email list.** The Docker build runs `erag:sync-disposable-email-list` so the
  image ships the full list in `storage/app/blacklist_file/` (gitignored). It is not scheduled,
  because a runtime sync would only update one container's temporary filesystem.

## Architecture

### Application bootstrap (Laravel 13 skeleton)
There is no HTTP/Console Kernel, exception Handler, or Route/Auth/Event service provider.
- `bootstrap/app.php` holds routing (`public_facing.php` + `web.php` share the `web` group;
  `scripts.php` loads with no middleware so the service worker gets no session cookie),
  global middleware, group additions, aliases (`admin`, `roles`, `permissions`,
  `two-factor`, `activity`), CSRF exceptions, and exception rendering. `api/*` and `ajax/*`
  errors always render as JSON.
- The schedule lives in `routes/console.php`.
- Gates are defined in `AppServiceProvider::defineGates()`.
- Listeners in `app/Listeners` are auto-discovered, so don't also register them by hand.
- CSRF middleware is `PreventRequestForgery` (L13's name; `VerifyCsrfToken` is deprecated).
- The base `Controller` is an empty abstract class. Controllers that need their own middleware
  implement `HasMiddleware` with a static `middleware()` method (see `Auth/LoginController`),
  not `$this->middleware()` in the constructor.

### Request flow: thin controllers, fat services
Controllers under `app/Http/Controllers/**` (organized by `Admin/`, `Api/`, `Ajax/`, `Auth/`,
`User/`) inject a single `App\Services\*Service` in the constructor and delegate all
create/update/destroy logic to it (see `TeamsController` + `TeamService`). One-off pieces of
business logic that don't warrant a full service live in `app/Actions/` as invokable classes
(e.g. `UpdateUserAvatar`, `ProcessUserTwoFactorSettings`). Controllers wrap service calls in
try/catch and use `abort_unless`/`Gate::allows` for authorization, not FormRequest-embedded
authorization — request validation lives in `app/Http/Requests/`.

### Registration restrictions
`App\Rules\RegistrableEmail` guards every path where users choose their own email: register,
invite register, web settings, the API, and the MCP `UpdateProfileTool`.
- It applies the allow/block lists in `config/general.php` (`REGISTRATION_ALLOWED_DOMAINS`,
  `REGISTRATION_BLOCKED_DOMAINS`), then `erag/laravel-disposable-email`
  (`config/disposable-email.php`).
- Pass `current:` on email changes, so an unchanged address always passes.
- Invite registration passes `domainLists: false`.
- Admin edits are unrestricted.
- Add the rule to any new email-entry path.

### Bot protection (Cloudflare Turnstile)
On login, register, invite register, forgot password and the waitlist. Off until both
`TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY` are set (`services.turnstile.enabled`).
- The `turnstile` middleware checks the token and refuses the form if Cloudflare can't be reached.
- `TurnstileField` adds the widget to a form class; plain Blade forms use `<x-turnstile />`.
- To protect another public form, add both. Its page must use `layouts/guest`, which loads the script.
- Password logins through the API have no widget; they rely on their rate limits.

### Archives
`grafite/archive` exports old rows to encrypted files (`php artisan archive:run --before=...`). It
never deletes the rows, and nothing schedules it.
- `ArchiveService` reads and restores them, for Admin > Archives (`permissions:archives.*`).
- Only models in `archive.models` are shown or restored. To add one: the `Archiveable` trait, an
  index on `(created_at, id)`, and the config entry.
- Restoring is queued (`RestoreArchive`). It only adds missing rows, never changes existing ones,
  and fires no model events.
- Archives leave out a model's `$hidden` fields, so a model with hidden columns can be viewed but
  not restored.

### Waitlist (early access)
A landing page with an email signup, for collecting interest while registration is closed.
- `WAITLIST=true` (`general.waitlist_enabled`) makes `/` render `pages.waitlist`. It is always at `/waitlist`.
- `WaitlistService` holds the logic. `join()` is idempotent: a repeat email is a silent
  no-op, with no `unique` error, so the list can't be probed. Only a new signup gets the
  queued `WaitlistConfirmation`. Referrer, landing path and UTM params go in `meta`.
- Admin > Waitlist (`permissions:waitlist.*`) lists, searches, exports CSV and invites.
  Invites go through `InviteService::inviteToApp()`, the same path as Admin > Users > Invite,
  so they work while `REGISTRATION=false`.
- `RegisterController::create()` sets `registered_at`, covering both standard and invite
  registration.

### Teams and invites
- Gates: `team-admin` (the owner), `team-manager` (owner or manager role), `team-member`, and
  `manage-invite` (resend/revoke: team managers for team invites, `users.invite` for app invites).
  `TeamMembersController` checks them and `TeamService` checks again. Roles are `Team::ROLES`.
- Users only accept or reject an invite when `Invite::isFor($user)`: it matches their *verified*
  email. Only relationships in `Invite::RELATIONSHIPS` are attached.
- When users change their own email, call `UserService::reverifyChangedEmail()`. It clears
  `email_verified_at` and sends a new verification link. Admin edits don't.

### User disabling
An account-level switch, built natively rather than with a prohibitions package.
- `users.disabled_at` / `disabled_until` / `disabled_reason` / `disabled_by`, read through
  the `CanBeDisabled` concern. `isDisabled()` treats a passed `disabled_until` as active, so
  timed disables lift themselves without a job. The columns are not fillable.
- Only `UserService::disable()` / `enable()` change it. `disable()` also rotates
  `remember_token`, deletes Sanctum tokens, and revokes Passport tokens by query.
  They dispatch `UserDisabled` / `UserEnabled`.
- `EnsureUserIsActive` (alias `active`) is in the `web` and `api` groups and is sorted
  after `auth:*`. It logs out the session and redirects, or returns a 403 for JSON. The MCP
  route has no group, so `routes/ai.php` lists `active` itself. Add it to any new
  group-less authenticated route.
- Login (`attemptWhen`) and device login refuse disabled users. Admin "Login as" refuses them too.
- Admin > Users > Edit has Disable (with reason and optional end time) and Enable, behind
  `permissions:users.disable`.
- `App\Http\Middleware\ThrottleRequests` replaces the `throttle` alias and dispatches
  `RateLimitExceeded` on every 429. Login lockouts are re-dispatched with `user: null`.
- `DisableUserOnRepeatedRateLimiting` is opt-in (`general.auto_disable`, `AUTO_DISABLE_*`).
  It counts one strike per throttle episode and exempts admins. Login lockouts never count,
  because they're keyed by a typed email and would let anyone disable a victim.

### Forced password change
`users.needs_password_reset` makes a user change their password before using the web app.
- Read through the `RequiresPasswordReset` concern (`needsPasswordReset()`). The column is not
  fillable; only `UserService::requirePasswordReset()` / `clearPasswordReset()` set it, from
  Admin > Users > Edit behind `permissions:users.password-reset`.
- `EnsurePasswordIsChanged` (alias `password.change`) sits on the `verified`/`two-factor` route
  group, so it runs after 2FA. It redirects to `user.security` (with the intended URL kept) or
  returns a 403 for JSON. It exempts the Security page, `user.logout` and impersonation
  (`original_user`). Add it to any new authenticated web route group.
- Web only: Sanctum API and MCP tokens are not blocked.
- The `ClearPasswordResetRequirement` listener clears the flag on `PasswordReset`, which both the
  Security page and the forgot-password flow fire.

### One-time passwords (step-up and email 2FA)
Emailed codes, built natively and modelled on `salehhashemi/laravel-otp-manager`.
- `OneTimePasswordService` handles issue, verify and confirm; settings are in `config/otp.php`.
- Every code has an `App\Enums\OneTimePasswordPurpose` and only verifies for that purpose.
- Rows live in `one_time_passwords` and are pruned daily by `model:prune`.
- Only an HMAC of the code is stored, keyed with a challenge token held in the issuing session.
  A code from another session never verifies.
- A new code expires the previous one. The resend cooldown only counts unused codes.
  `otp.max_attempts` wrong guesses expire the code and dispatch `OneTimePasswordLocked`.
- **Step-up:** the route middleware `otp:{purpose}` sends the user to `otp.challenge`.
  - The challenge sends them back to the intended URL. For PUT/DELETE that's the previous
    page, so they resubmit.
  - Confirmation lasts `otp.confirm_timeout` seconds per purpose.
  - `otp:{purpose},{field}` only challenges when the request changes `$user->{field}`
    (email, 2FA platform).
  - JSON gets a 403 with `otp_required`. It's refused while impersonating.
  - Web only: Sanctum and MCP tokens are not challenged.
  - To guard a new sensitive route, add a purpose to the enum and the middleware to the route.
- **Email 2FA** uses the `Login` purpose. `TwoFactorController::showForm` sends the code, not
  the `two-factor` middleware. See Login two factor.
- `TestCase` disables `RequireOneTimePassword`. `StepUpOneTimePasswordTest` re-enables it with
  `$this->app->forgetInstance(...)`.
- Tests read the code from the faked `OneTimePasswordNotification` (`$notification->code`).

### Login two factor
`TwoFactorService` owns it, for emailed codes and authenticator (TOTP) apps.
- Verification lives in the session, bound to the user id, and expires after
  `auth.two_factor_valid_hours`. After `Auth::login()` as someone else (admin switch), call
  `markVerified()`.
- `TWO_FACTOR_IDLE_MINUTES` (off by default) also ends it after that long without activity.
  Livewire `wire:poll` requests don't count as activity. The middleware is a Livewire persistent
  middleware, so component updates are checked too.
- 5 wrong codes lock verification for that user for 15 minutes (429), whatever the IP.
- Only the saved `two_factor_platform` is enforced. Choosing an authenticator stages it in the
  session (`PENDING_PLATFORM_KEY`) until `TwoFactorSettingsController::confirm` sees a valid code.
- The `two-factor` middleware redirects and remembers the page, or returns a 403 with
  `two_factor_required` for JSON.
- **API device login** has no session, so `DeviceLoginService` answers a 2FA user's
  `POST api/device-login` with a 202 and a one-use `challenge`, and `device-login/verify` trades it
  and the code for the Sanctum token.
- Any new way to issue a token or sign in must check `TwoFactorService::isRequiredFor()`.
- `two_factor_code` holds only the TOTP secret. Recovery codes turn 2FA off; they don't log in.

### Passkeys
Log in with a passkey instead of a password, on `spatie/laravel-passkeys`.
- `PasskeyService` wraps the package's actions. Its own routes, controllers and Livewire component
  aren't used, because they skip the step-up and the disabled check.
- `Auth\PasskeyLoginController` refuses disabled users and records the login. Two factor still
  applies afterwards.
- User > Security > Passkeys is behind the `passkey-change` step-up.
- The device must verify the user (biometrics or PIN), set in `App\Actions\Passkeys\*`.
- Passkeys belong to the host in `APP_URL`. Changing that domain invalidates every passkey.
- The browser side is `script-components/passkeys.js`.

### Models: capability via `Concerns` traits, not inheritance
`app/Models/Concerns/*` holds single-purpose traits (`HasRoles`, `HasPermissions`, `HasTeams`,
`HasSubscription`, `HasTwoFactor`, `HasActivity`, `HasAvatar`, `HasDevices`,
`HasCachedValues`, `DatabaseSearchable`, `Invitable`). `User` is the composition root and pulls
in most of them plus Grafite/Cashier/Sanctum traits — look there first to see what a model
"has." `DatabaseSearchable::search()` does a naive `LIKE` scan across every column returned by
`Schema::getColumnListing()`; it is intentionally schema-driven rather than an explicit
searchable-attributes list.

### Forms are declarative classes, not Blade forms
`app/View/Forms/*Form.php` extends Grafite `ModelForm`/`WizardForm` and defines fields via a
`fields()` method using `Grafite\Forms\Fields\*` (`Text::make(...)`, `Email::make(...)`, etc.),
plus config properties (`$columns`, `$orientation`, `$buttons`, `$withJsValidation`). A model
opts into a form by setting `public $form = SomeForm::class;` and using `HasForm`. Never
hand-roll a `<form>` in Blade for model CRUD — check `app/View/Forms/` and the Grafite Forms
docs/fields list first.

### Theme: Tailwind-style Bootstrap ("crisp")
Bootstrap 5.3 with Tailwind tokens (zinc grays, indigo-600 primary, Inter, soft shadows and
subtle-shade alerts/badges), ported from Grafene. `resources/sass/app.scss` sets the load order.
- `crisp/_variables.scss` holds the tokens. It loads before Bootstrap, so only plain Sass works
  there (`mix()`, not `tint-color()`).
- `crisp/_overrides.scss` holds component rules. It loads after Bootstrap and bmx, so it can
  use their functions and beat their rules.
- Colours that flip with light/dark are `--app-*` vars in `scheme.scss`. Use those, or `--bs-*`,
  instead of hex values in partials.
- Prefer soft variants: `badge bg-*` (tinted), `alert-*`, `bg-*-subtle text-*-emphasis`.
  Keep `text-bg-*` for solid emphasis.
- Toasts take `app-toast-*`. Linked section strips use `.status-tile .status-tile-{color}`.
- Charts set `borderColor` in PHP, so match it to `$primary` when the primary changes.

### Charts are declarative classes too
`app/View/Charts/*` extends the shared `CanChart` base and produces `grafite/charts` chart
config; paired Blade-facing wrappers live in `app/View/Components/Charts/`.

### Vue components are mounted one by one
Add the component to `components` in `resources/js/vue-components.js`, then use it in Blade with
`<div data-vue="CopyButton" data-vue-props="{{ json_encode([...]) }}">Label</div>`. The element's text
becomes the default slot.
- Never mount Vue on `#app` or on anything holding server-rendered content. It compiles that HTML as
  a template, so `{{ }}` in a user's name runs as code. Blade's escaping doesn't stop it.
- The bundle uses Vue's runtime-only build, which can't compile templates. Don't alias `vue` to a
  full build. `tests/Unit/VueMountTest.php` guards both rules.

### Livewire is used sparingly
Livewire 4. Only `app/Livewire/` (`Cart`, `NotificationBadge`, `ThreadChat`, `UserSettings`):
most interactivity goes through Grafite view components instead of full Livewire components.
Check there before reaching for Livewire on a new feature. Assets are included manually
(`inject_assets` is off; `@livewireScripts` is in `layouts/main.blade.php`) and are served
from a hashed `/livewire-{hash}/` prefix, which the service worker's cache rule expects.

### Code generation via Artisan — prefer these over hand-writing boilerplate
Beyond stock Laravel generators, this app ships extra `make:*` commands (mostly from
`grafite/blacksmith`/`grafite/support`) that produce project-convention-correct stubs:
`make:model-form`, `make:wizard-form`, `make:modal-form`, `make:base-form`, `make:field`,
`make:chart`, `make:livewire-form`, `make:global-component`, `make:regex-class` (for
`yorcreative/laravel-scrubber` log scrubbing). **Run `php artisan list` / `php artisan help
make:X` before authoring a new Form, Chart, Field, or global component by hand** — the
generator stub already matches this repo's conventions and is cheaper than reconstructing the
pattern from scratch by reading multiple example files.

### Autoloaded helper functions
`app/Helpers/ActivityHelper.php` and `app/Helpers/NotificationHelper.php` are loaded globally
via Composer's `autoload.files` (see `composer.json`), not namespaced classes — they're global
functions available everywhere without a `use` statement.

### Config is split finely, one file per concern
`config/` has one file per package/feature (`billing.php`, `google2fa.php`, `honeypot.php`,
`mission-control.php`, `scramble.php`, `secure-headers.php`, `insights.php`, ...) rather than
grouping settings into `app.php`. `config/general.php` is the catch-all for app-specific
(non-package) settings. When looking for where a package's behavior is tuned, check
`config/<package-name>.php` before searching `.env`.

### MCP server (Claude Desktop / claude.ai connectors)
`laravel/mcp` exposes `App\Mcp\Servers\UsersServer` at `POST /mcp/users` (registered in
`routes/ai.php`, which the package loads itself — it is not in `bootstrap/app.php`). Tools
live in `app/Mcp/Tools/**`, are generated with `make:mcp-tool`, and share business logic with
the REST API through services (`App\Services\UserService`) rather than duplicating it. Admin-only
tools implement `shouldRegister()` (hidden from `tools/list`) **and** re-check in `handle()`.
Auth is OAuth 2.1 via Laravel Passport: `Mcp::oauthRoutes()` publishes discovery + dynamic client
registration, the `api` guard in `config/auth.php` is Passport-backed and used **only** by MCP,
and the REST API keeps using Sanctum (`auth:sanctum`). `User` deliberately uses Sanctum's
`HasApiTokens` only — Passport's guard does not need its trait, and the two traits conflict.
Passport's own routes are off (`Passport::ignoreRoutes()`); `routes/ai.php` declares the OAuth
ones so that approving a client requires `two-factor`. The device code grant has no routes.
The OAuth consent page is `resources/views/mcp/authorize.blade.php`. Allowed OAuth redirect
domains are in `config/mcp.php`. Deploys need `php artisan passport:keys` once (keys are
gitignored). Test tools with `UsersServer::actingAs($user)->tool(SomeTool::class, [...])`, and
the full HTTP flow with `Passport::actingAs($user)` (see `tests/Feature/Mcp/`).

### AI chat (threads + agent tools, via `laravel/ai`)
A chat with threads users can return to, at `/chat` (`ThreadsController` + the
`App\Livewire\ThreadChat` component) and `POST /api/chat` (`Api\ChatController`, Sanctum).
Both go through `App\Services\ConversationService`:
- `receive()` files the message into a thread via `Services\Conversation\ThreadResolver`.
  - The web chat is explicit: it continues the thread on screen or asks for a new one.
  - A message with no thread (API without `thread_id`) is placed automatically: idle
    timeout, rapid/short replies, reset words ("new: ..."), then a fast-model
    `ThreadRelevance` check.
  - One thread per user is open at a time; continuing an old one reopens it.
- `respond()` runs `App\Ai\Agents\Assistant` on everything unanswered and records the
  reply, with tool calls, provider and usage in `meta`.
  - History is the last `conversation.context_messages` turns plus the thread summary.
  - Summaries come from `ThreadSummarizer` (via the `SummarizeThread` job).
  - A provider failure becomes an apology reply, not an exception.
- The web chat replies from the queue: `send` records the message and dispatches
  `App\Jobs\RespondToThread`, so no web worker waits on a provider (Octane readiness).
  - While a reply is pending, the view polls `checkForReply` every 2s and refuses new messages.
    Never put "await" in a method name used in a `wire:` attribute: Livewire then doesn't call it.
  - The job is unique per thread, so each poll also re-queues a lost job safely.
  - If the job times out or crashes, `failed()` records the apology through
    `ConversationService::fail()`.
  - Its timeout is `2 × conversation.timeout + 30` (210s). `retry_after` in `config/queue.php`
    must stay above it.
  - With `QUEUE_CONNECTION=sync` (the `.env.example` default and phpunit), `send` blocks until
    the reply exists.
  - `POST /api/chat` answers in the request by default. With `async: true` it returns a 202 and
    queues the same job (409 while a reply is pending); clients poll
    `GET /api/chat/threads/{thread}/messages` until `awaiting_reply` is false.

Settings are in `config/conversation.php` (provider→model failover for the `agent` and `fast`
tiers, thread boundaries, tools). Provider keys are in `config/ai.php`.

**Adding a tool:** extend `App\Ai\Tools\AppTool`, put the logic in a service and call it from
`run()`, then add the class to `conversation.tools`. Tools are resolved from the container with
`user` and `thread`. `AppTool` turns validation errors and exceptions into text the model can
act on. `Tools/Users/*` are the examples; they reuse `UserService`/`UserResource` like the MCP
tools do.

**RAG goes in as a tool too.** `RecallThreads` (a keyword search over thread summaries) is the
current retrieval. Add an embeddings or vector-store tool (`laravel/ai` `Embeddings`/`Stores`)
to `conversation.tools`; no vector infrastructure ships yet (MySQL, SQLite in tests).

**Tests** fake the agents and never call a provider:
- `Assistant::fake([...])->preventStrayPrompts()`
- `Assistant::fake([new ToolCall('id', 'ToolName', [...]), 'text'])` actually runs the tool
- `ThreadRelevance::fake([['related' => false, 'reason' => '...']])` and `ThreadSummarizer::fake(...)`

### API docs are generated, not hand-maintained
`dedoc/scramble` auto-generates OpenAPI docs from `app/Http/Controllers/Api/*` and
`app/Http/Resources/*` — don't write API doc comments/annotations by hand; ensure request/
response types (FormRequests, API Resources) are correct instead.

### Observability
`grafite/mission-control-laravel` (config: `mission-control.php`) centrally logs errors, slow
queries/pages, and queue activity to an external Mission Control instance — check this config
before assuming Sentry/Bugsnag-style tooling is in play.
