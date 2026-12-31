# Change Log - Grafite Scaffold
All notable changes to this project will be documented in this file.
This project adheres to [Semantic Versioning](http://semver.org/).
----

## [v3.4.0] - 2026-12-31

### Build
- update composer lockfile
- bump grafite/charts to 3.2.0

### Fix
- open the support page to guests and drop dead sidebar calls
- apply role changes at once and repair user admin
- show replies without a page refresh
- stop Vue compiling user text as templates
- store user uploads privately with an allowlist
- require two factor for device login and OAuth approval
- authorize member and invite actions
- reset disabled flag per login attempt

### Docs
- generate model diagrams with laravel-erd
- document upload and queued reply constraints

### Feature
- view and restore grafite/archive files
- add passkey login and management
- add optional Cloudflare Turnstile to the public forms
- add opt-in async replies to the chat API
- add optional two factor idle timeout
- harden login two factor
- queue thread replies and poll for completion
- enforce 10MB upload limit via form requests

### Performance
- index team and invite lookups
- eager load member previews and paginate the team lists
- paginate failed jobs and retry all from the queue
- count in SQL and paginate the notifications page
- deliver announcements from the queue in batches
- list the user's latest images from the database

## [v3.3.0] - 2026-12-08

### Build
- bump grafite forms, html, and maintenance

## [v3.2.0] - 2026-12-01

### Docs
- document one-time password architecture

### Test
- cover one-time password and 2FA flows

### Fix
- delete account after logout

### Feature
- add step-up OTP and migrate email 2FA to one-time passwords
- add one-time password infrastructure

### Build
- add predis/predis ^3.7

## [v3.1.0] - 2026-11-16

### Feat(admin)
- add offcanvas activity log with redaction
- add admin password reset controls
- add user disable and enable controls
- add waitlist management screens and routes

### Chore(build)
- stop tracking the Vite manifest

### Docs(password-reset)
- document forced password reset behavior

### Test(password-reset)
- cover forced password reset flows

### Feat(users)
- enforce forced password changes
- add needs_password_reset model and service
- add account disabling and throttle events
- enforce registrable email on self-service email paths

### Docs
- document user disabling and auto-disable behavior

### Style(ui)
- remove fixed alert positioning

### Feat(ratelimiting)
- auto-disable users after repeated throttle episodes

### Refactor(views)
- adopt crisp theme classes

### Refactor(theme)
- migrate app styles to crisp tokens

### Feat(theme)
- replace Bootswatch with crisp theme

### Fix(forms)
- switch role fields to core HasOne selectors

### Test(waitlist)
- cover public, admin, and registration flows

### Feat(waitlist)
- add early-access signup and landing page

### Chore(waitlist)
- configure WAITLIST env and document feature

### Refactor(invites)
- extract app invite flow into InviteService

### Chore(deps)
- update package lockfile

### Feat(deploy)
- sync disposable email list and pass registration env vars

### Test(registration)
- cover RegistrableEmail validation paths

### Feat(validation)
- add RegistrableEmail rule and config

### Refactor(subscription)
- rename gate ability to 'subscribed'

## [v3.0.0] - 2026-11-02

### Feat(deploy)
- deploy to DigitalOcean App Platform with Docker

### Refactor(routes)
- replace debug dd() with explanatory comment

### Refactor(auth)
- declare controller middleware with HasMiddleware

### Fix(chat)
- wrap long thread titles and summaries in the sidebar

### Docs
- describe the Laravel 13 bootstrap layout and Livewire 4 in CLAUDE.md

### Chore(deps)
- upgrade Livewire to 4
- upgrade Cashier to 16
- upgrade Intervention Image to 4
- upgrade sqs-fifo-queue to 3, Ziggy to 2, symfony/http-client to 8
- upgrade browser-detect to 5
- upgrade secure-headers to 9
- upgrade bacon-qr-code to 3 and google2fa-laravel to 3
- upgrade PHPUnit to 13
- update packages within existing constraints

### Chore(config)
- sync config files with Laravel 13 defaults

### Refactor
- move to the Laravel 13 application skeleton

### Feat(http)
- enable stale database read prevention

### Test(notifications)
- set app name in web push payload test

### Fix(register)
- remove parentheses from DisposableEmailRule instantiation

### Feature
- AI chat thread
- web push & caching
- MCP integration system
- adding a claude file

## [v2.23.0] - 2026-07-28

### Refactor
- remove anything more than last 5 devices

### Feature
- vite compression
- disposable email blocker
- purgecss added
- simple queue managment
- enhancements of static code

### Fix
- improved setup for next prod app
- code styles
- uuid rather than id

### Chore
- code improvements
- docblock updates
- update build spec

## [v2.22.0] - 2026-01-15

### Chore
- version bump
- fix style js
- style fixes
- npm package updates
- shift to Laravel 12
- dependency updates

### Fix
- small repairs to team member form
- breaks tests for some reason

### Feature
- added core elements of socialite

### Refactor
- moved public outside of core web routes
- minor cleanup and fixes

## [v2.21.0] - 2025-02-19

### Fixed
- A few small issues

## [v2.20.2] - 2024-09-12

### Added
- Enhancement for response times

## [v2.20.1] - 2024-08-27

### Fixed
- Styling and CI testing

## [v2.20.0] - 2024-08-20

### Changed
- Migrated to Vite

## [v2.19.2] - 2024-05-14

### Fixed
- Fixed honeypot issues for logins/registrations

## [v2.19.1] - 2024-04-24

### Changed
- General updates and CICD fixes

## [v2.19.0] - 2024-04-24

### Added
- Laravel 11 support

### Changed
- Some minor ajax stuff
- Improved security headers
- Started dockerizing

## [v2.18.0] - 2024-01-08

### Changed
- Billing system is more streamlined

### Fixed
- Some code styles

## [v2.17.2] - 2023-10-26

### Changed
- Small improvements to billing

## [v2.17.1] - 2023-09-27

### Fixed
- Minor fixes for styles and tests

## [v2.17.0] - 2023-09-27

### Changed
- Minor redesign for better workflow
- Improved two-factor

## [v2.16.3] - 2023-08-27

### Added
- Livewire 3 support

## [v2.16.2] - 2023-08-22

### Fixed
- Silly mistake with vue

## [v2.16.1] - 2023-08-06

### Fixed
- Small issue with caching

## [v2.16.0] - 2023-08-06

### Changed
- New Stripe and Cashier system

### Fixed
- Some minor style issues

## [v2.15.2] - 2023-07-31

### Changed
- Switched to Laravel Pint

## [v2.15.1] - 2023-07-31

### Added
- Vue components
- CSP support

### Changed
- General improvements

## [v2.15.0] - 2023-05-25

### Added
- Recovery codes
- session listing
- UI improvements
- Dependency pruning
- New HTML components
- Admin announcements

### Fixed
- Many issues with MFA
- Laravel 10
- Minor UI issues

## [v2.14.1] - 2022-02-21

### Changed
- Better phpunit printing

## [v2.14.0] - 2022-02-14

### Added
- New alternative layout
- New offset component
- Laravel 9 and other updates

## [v2.13.0] - 2022-01-25

### Changed
- Moved forms and charts to view components
- Now uses system color scheme
- Various UI improvements

## [v2.12.1] - 2021-07-31

### Changed
- Improved permission controls

## [v2.12.0] - 2021-07-30

### Changed
- General UI improvementss
- Switched to latest Cashier
- Latest Forms package.

## [v2.11.0] - 2021-04-13

### Added
- JS style automation

### Changed
- UX improvements for mobile

## [v2.10.1] - 2021-03-19

### Changed
- Better fontawesome integration
- App wide events
- Better ajax form submissions
- And purgeCSS

## [v2.10.0] - 2021-03-09

### Changed
- Removed utilities.scss
- Integrated Bootstrap utilities package

## [v2.9.0] - 2021-02-05

### Added
- New modal forms
- Two factor auth
- Logout other devices

### Changed
- Quality improvements
- PWA improvements

## [v2.8.0] - 2021-01-22

### Added
- PWA version controls

### Changed
- Laravel Mix 6
- Activity details
- UI overhaul
- Security updates

## [v2.7.0] - 2020-12-19

### Changed
- Improved code quality
- Better pattern use

### Fixed
- Issue with team avatars
- Github Action configs
- mobile UI issues

## [v2.6.1] - 2020-11-16

### Added
- More billing controls

### Changed
- General improvements

### Fixed
- Code styles

## [v2.6.0] - 2020-11-10

### Added
- PWA support

### Changed
- Factories and seeders

### Fixed
- various UI/UX issues

## [v2.5.1] - 2020-10-10

### Added
- Example with LivewireForm

## [v2.5.0] - 2020-10-08

### Added
- Livewire integration example

### Changed
- Better notification defaults

## [v2.4.0] - 2020-09-27

### Added
- Laravel 8 support

### Changed
- Switched to Laravel Sanctum
- Switched to LaravelCollective Auth

### Fixed
- Minor UI issues

## [v2.3.0] - 2020-08-19

### Changed
- Switched to new Forms package
- Broad improvements in UI

## [v2.2.0] - 2020-08-16

### Added
- Honeypot

### Changed
- Various UI improvements

## [v2.1.6] - 2020-07-17

### Fixed
- Issue with hidden files in dashboard
- Broken test from get based search

## [v2.1.5] - 2020-07-06

### Fixed
- Issues with the sidebar in small screens

## [v2.1.4] - 2020-07-04

### Changed
- Various package updates along with minor improvements

## [v2.1.3] - 2020-06-27

### Changed
- General code cleanup

## [v2.1.2] - 2020-06-24

### Changed
- Updated form maker with new features

## [v2.1.1] - 2020-06-19

### Fixed
- Depenencies
- Minor styling issues

## [v2.1.0] - 2020-06-18

### Changed
- Chart package dependency

## [v2.0.0] - 2020-06-17

### Added
- More indexes

### Changed
- Moved to PHP 7.4
- General updates

### Fixed
- Login screen issue

## [v1.5.1] - 2020-06-03

### Fixed
- Issue with search
- Issue with routing

## [v1.5.0] - 2020-06-03

### Changed
- Style changes
- Applied Laravel Shifts
- Updated dependencies
- General Improvements

## [v1.4.0] - 2020-05-15

### Changed
- Moved to less custom css more utilities

## [v1.3.0] - 2020-05-14

### Changed
- New FormMaker with better options

## [v1.2.0] - 2020-05-11

### Added
- Github actions config for webhooks

### Changed
- Upgraded FormMaker for better forms
- Improved UI for mobile

## [v1.1.0] - 2020-05-02

### Changed
- Improved workflows
- Code style updates

### Fixed
- Various small issues

## [v1.0.1] - 2020-04-16

### Fixed
- Issue with missing s

## [v1.0.0] - 2020-04-15

### Added
- Version 1.0
