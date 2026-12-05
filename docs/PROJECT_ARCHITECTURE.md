# Project Architecture

Discovery snapshot: 2026-12-04. This document records code and local-environment facts inspected for Stage 1. It is not a production-readiness assessment.

## Application shape

- Laravel web application using the `routes/web.php` route file and `routes/console.php` command/scheduler file. `bootstrap/app.php` configures web middleware, aliases, exception rendering, and the `/up` health route.
- Server-rendered Blade UI under `resources/views`, with a small Vite frontend in `resources/js` and `resources/css`. There is no separate SPA framework in `package.json`.
- Application behavior is split among HTTP controllers, Eloquent models, domain services, console commands, middleware, and one queued job.
- `app/Services` contains domain areas including broker adapters, research, insights, archive parsing, portfolio, fund flows, simulations, payments, SMS, and LLM clients.
- Scheduled jobs are declared in `routes/console.php`; several market-data and account-maintenance tasks use `Asia/Kolkata` schedules. A queue worker is launched by the scheduler when queued work exists.
- Authentication is session/web based, with password, email/phone verification, OTP, Google OAuth, passkeys, and single-device middleware represented in the codebase.

## Technology stack

| Area | Observed |
| --- | --- |
| Framework | Laravel `v13.44.1` in `composer.lock`; root constraint `^13.17` |
| PHP | Root constraint `^8.3`; project-local toolchain PHP `8.5.13`; generated Composer platform check requires `>=8.4.1`; system/XAMPP PHP remains `8.2.12` |
| Database server | Local MariaDB `10.4.32` |
| Frontend | Blade, Vite, Tailwind CSS 4, Chart.js 4, Laravel Passkeys JS package |
| Node | `v24.4.1` |
| Tests | PHPUnit; 56 feature test files and 4 unit test files; `phpunit.xml` configures SQLite `:memory:` |
| Repo state | Branch `main` tracking `origin/main`; `package-lock.json` was already modified before this discovery. It was left untouched. |

The checked-in `AGENTS.md` says the application runs on PHP 8.5, while `composer.json` requires PHP `^8.3` and the generated Composer platform check requires PHP `>=8.4.1`. The system/XAMPP PHP remains 8.2.12. A verified PHP 8.5.13 x64 NTS toolchain is now available at `D:\AlgoDhara\tools\php-8.5.13`; use that executable explicitly (or put it first on the process PATH) for this checkout. The system PATH and XAMPP's PHP were not changed.

## Entry points and structure

- `routes/web.php`: 156 registered routes, covering public pages, authentication, user workspace, admin, payments, and data tools. Confirmed with `route:list` using the project-local PHP toolchain.
- `routes/console.php`: Artisan command and scheduler declarations.
- `app/Http/Controllers`: 46 controller files.
- `app/Models`: 35 model files.
- `app/Services`: 86 service files.
- `app/Console/Commands`: 20 command files.
- `app/Http/Middleware`: 6 middleware files.
- `app/Jobs`: 1 queued job.
- `database/migrations`: 54 migration files; `database/seeders`: 2 files.
- `resources/views`: 84 Blade files; `tests`: PHPUnit feature and unit suites.

## Runtime boundaries

The local `.env` identifies `APP_ENV=local` and a MySQL connection at `127.0.0.1` to database `investingiq`. The local MariaDB database was inspected with read-only metadata queries. No production host was accessed. No application code or database records were changed during discovery. Composer 2.11.3 was installed under `D:\AlgoDhara\tools`; `composer install` found no missing or changed locked packages and completed optimized autoload generation and Laravel package discovery.

## Stage 1 limits

Financial formulas, authorization correctness, API behavior/reliability, query performance, and production configuration have not yet been audited. Static integration references below establish only that code exists, not that providers are currently configured or working.
