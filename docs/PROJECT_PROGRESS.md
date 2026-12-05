# Project Progress

Last updated: 2026-12-05

## Status

| Stage | Status | Notes |
| --- | --- | --- |
| Stage 1: Codebase discovery | Completed | Discovery completed and documented. |
| Stage 2: Technical code audit | Completed (local code and schema) | High-priority Trade Journal isolation issue was corrected in code and the ownership migration is now applied to the local MariaDB after a protected backup. Production was not accessed. Findings and verification are in `SECURITY_AUDIT.md`. |
| Stage 3: Financial accuracy audit | Completed | Static formula review and prioritized findings are documented in `FINANCIAL_FORMULAS.md`. |
| Stage 4: API/data quality audit | Completed (source scope) | Provider request/fallback paths, cadence claims, provenance, and data limitations reviewed in `DATA_QUALITY_AUDIT.md`. Empty NSE Volume Gainers responses now fail instead of reporting success. NSE TLS validation is enabled; project PHP and Herd PHP each validated an HTTPS HEAD handshake using a trusted CA bundle. The running Herd server started after its `php.ini` update. Market data, credentials, quotas, deployment CA setup, and live endpoint behavior remain unverified. |
| Stage 5: Database/performance audit | Completed (local/source scope) | Date Matrix batching, latest quote lookup, and payment export streaming implemented and covered by focused tests. All three pending schema migrations were reviewed, backed up, applied locally, and verified; 22 relevant feature tests passed. MF Trends cold/warm command timings recorded. No production query plans or load test. Details in `PERFORMANCE_AUDIT.md`. |
| Stage 6: Module corrections | Completed for financial-audit scope | Research periods/ratios, technical windows, fund-flow median, simulator exits, and metric disclosures corrected. Corporate-action adjustments and transaction-cost modeling are disclosed as unsupported by current data/models. |
| Stage 7: UI/UX audit | In Progress | Removed the redundant generic sort control from the narrow server-sorted Dashboard. The supplied screenshot exposed a stale `public/hot` file pointing to an inactive Vite server, leaving the whole page unstyled; the marker was removed and `npm run build` now clears stale markers. Added expandable stock cards with plus/minus controls on narrow stock-list views. A 400px first-visit screenshot exposed a clipped terms dialog, and a viewport-based width rule was added. The follow-up screenshot did not reliably reflect the rebuilt view, so visual confirmation and remaining routes/viewports are still open. |
| Stage 8: Advanced features | Completed (proposal only) | Prioritized, methodology-aware proposals are in `ADVANCED_FEATURES.md`. No feature was implemented; the audit brief requires selecting proposals before implementation. |
| Stage 9: Testing | Completed (local suite) | Full PHPUnit run completed with 464 tests and 2,598 assertions in 905.7 seconds. After enabling NSE TLS verification, the focused service suite passed (6 tests, 13 assertions). |
| Stage 10: Production readiness | Completed (local/static review) | Release gates and unverified operational evidence are recorded in `PRODUCTION_READINESS.md`. Production was not accessed and the project is not certified ready to release. |

## Discovery actions

- Inspected repository status, project instructions, Composer/npm manifests and lock data, routes, scheduler, application structure, tests, migrations, and static integration references.
- Confirmed local CLI PHP `8.2.12`, MariaDB `10.4.32`, Node `v24.4.1`.
- Queried only local schema metadata and migration ledger; the schema has 56 InnoDB tables, 576 columns, and 50 foreign keys.
- Confirmed the checkout has 54 migrations and the imported local database records 51, with three December 3–4 migrations pending.
- Confirmed the local `.env` identifies `APP_ENV=local` and database host `127.0.0.1`; no production environment was accessed.
- Confirmed the local application database account connects successfully. `php artisan db:show --counts` cannot read `performance_schema.session_status`; no global grant was added.
- Installed official PHP `8.5.13` x64 NTS and Composer `2.11.3` in `D:\AlgoDhara\tools`; verified archive checksums. Kept the system PATH and XAMPP PHP unchanged.
- Ran `composer install --no-interaction --prefer-dist`: Composer found no dependency changes needed, regenerated optimized autoload data, and completed Laravel package discovery.
- Verified Artisan startup and obtained 156 routes with the project-local PHP toolchain.
- Inspected authentication, access-control, file-upload, webhook, SQL interpolation, and Blade output patterns.
- Added nullable Trade Journal ownership, per-user reads/metrics/entry limits and mutations, with admin-only access to legacy ownerless rows.
- Added three focused Trade Journal isolation tests. The focused suite passed twice, including after Pint formatting: 5 tests, 25 assertions. PHPUnit used in-memory SQLite; the imported MariaDB schema was not migrated.
- Preserved the pre-existing `package-lock.json` modification.
- Reviewed portfolio accounting, research ratios/growth/technicals, mutual-fund flow adjustments, and simulation statistics. Identified period-label, stale-exit, corporate-action, derived-ratio, and performance-metric limitations; see `FINANCIAL_FORMULAS.md`.
- Looked up primary references for EPS share denominators and corporate-action adjustments (IFRS IAS 33 and NSE). No production data or external provider was queried.
- Corrected research TTM fallback and derived ratio rules, matched the technical one-year comparison to 251 shared sessions, fixed even-sample corporate-action medians, and changed scheduled exits with missing exact quotes to `NO_DATA`.
- Updated research/simulation copy and README to disclose simplified growth assumptions, gross simulation results, no-data exits, and raw corporate-action price limitations. Updated an existing simulator test expectation; tests were not run.
- Scenario share counts no longer fall back to annual PAT/EPS; they use provider market capitalization divided by current price and are identified as an estimate. Research reports list calculated fields individually.
- Inspected provider request paths statically and recorded freshness, fallback, licensing, TLS, and provenance risks in `DATA_QUALITY_AUDIT.md`. A TLS handshake probe to NSE failed CA validation before market data was fetched.
- Measured the local MF Trends warm-up at 13.7 s cold and 0.4 s warm. Added bounded-query Date Matrix loading, latest-positive quote selection, and cursor-based admin CSV export.
- Focused regression suite passed after performance changes: 6 market-category/date-matrix tests (56 assertions), 6 Trade Journal tests (28 assertions), and 1 payment export test (4 assertions). The full suite remains pending.
- Prepared prioritized advanced-feature proposals without implementing a new feature, and completed a local/static production-readiness review. Production remains unverified and is not certified ready; see `ADVANCED_FEATURES.md` and `PRODUCTION_READINESS.md`.
- Local MariaDB `EXPLAIN` confirmed that wrapping `daily_volume_gainers.trade_date` in `DATE()` caused a full scan, while a half-open day range used the date index. Dashboard and Volume Gainers now use indexed half-open day ranges. Research report compact-data generation now derives its calculated-field labels through the same helper as the full report.
- NSE Volume Gainers now rejects absent, malformed, and empty row arrays as failed attempts; mocked HTTP tests cover all three invalid forms and a non-empty response. The first verification-enabled TLS probe exposed a missing local CA bundle; it was configured and successfully rechecked as recorded below.
- The all-Feature run identified a scheduler status test that assumed web fallback was disabled despite the local environment configuration. The test now sets that state explicitly; its focused file passes all five tests. The full PHPUnit run subsequently passed all 464 tests with 2,598 assertions in 905.7 seconds when run with debug progress output.
- Added narrow-screen stock-card accordions across stock-list tables. Each collapsed card shows stock identity, and an accessible plus/minus control reveals or hides that stock's metrics and actions. The production frontend build and focused market-category page tests passed.
- The sequential full suite is slow (about 15 minutes locally) but completes successfully with `--debug` progress output; ParaTest is not installed and was not added.
- Narrow Dashboard review found duplicate sort controls; the generic per-column sorter was hidden and disabled on the Dashboard's server-sorted table. `DashboardControllerTest` passed after the change (7 tests, 39 assertions). `npm run build` succeeded. The browser automation and native app bridges were unavailable, so the final Chrome render could not be captured.
- User screenshot of `127.0.0.1:8000/dashboard` showed unstyled HTML. `public/hot` pointed to inactive `http://[::1]:5173` while no Vite server was listening. Removed the stale marker, added cleanup to the build command, and verified that `/login` references compiled `/build/assets` files (six references), the CSS and JS return HTTP 200, no dev-server URL is emitted, and `public/hot` stays absent after a build with a simulated stale marker.
- Full PHPUnit suite passed with debug progress: 464 tests, 2,598 assertions, 905.7 seconds. After the TLS-default change, the focused NSE service suite passed: 6 tests, 13 assertions.
- Downloaded curl.se's current Mozilla CA bundle to the project-local PHP tool directory and configured both the project-local PHP and Herd PHP `curl.cainfo`/`openssl.cafile`. Verification-enabled HEAD requests to `www.nseindia.com` completed certificate validation and returned HTTP 403; no market-data response was retrieved. Herd's current server process started after its PHP configuration was updated.
- Changed `NseScraperService` to validate TLS by default and accept an optional `NSE_CA_BUNDLE` path for runtimes without a working system CA store. The local `.env` and database were not changed. Deployment CA configuration and NSE GET/API behavior remain to be verified.
- A 400px screenshot review caught horizontal clipping in the first-visit terms dialog. Added a phone-width constraint to the dialog and rebuilt the frontend. The follow-up headless Chrome screenshot was not reliable enough to verify the visual result; review it in a normal browser.
- Extended the existing phone accordion layout to other stock-row tables: fund-flow stocks, Trade Journal positions, and simulated trades in both simulation modules.
- Backed up the local MariaDB database to `D:\AlgoDhara\backups\InvestingIQ1\investingiq-before-migrations-20261205.sql` (160,301,545 bytes; SHA-256 `DA25116D983BF2B8D00F1425B38B2848BF2AB3CE49A8ABE575DAD4CB64AEE9ED`; backup directory is accessible only to the current Windows user). Applied all three previously pending migrations. The database now has the admin creator/password-change fields, settings tables, and Trade Journal ownership foreign key; it contains 15 users, zero journal rows, and no support address to move from `app_settings`.
- Verified all migrations report `Ran`, the three migration ledger rows exist, the new foreign keys reference `users.id`, and the focused Trade Journal, system settings, and admin user-creation suites pass (22 tests, 123 assertions).

## Changes made

- Added six Stage 1 discovery documents under `docs/`, the Stage 2 `SECURITY_AUDIT.md` report, and the Stage 3 `FINANCIAL_FORMULAS.md` report.
- Updated application code, README, views, tests, and audit documentation. Local schema migrations are applied after backup; `.env` and production were not changed.
- Composer did not download or change PHP packages because the locked dependencies were already present. `node_modules` already contains all required direct packages; the declared `@laravel/multiplex` package is optional and absent. The existing `package-lock.json` modification was preserved.

## Next work

Continue UI review across remaining routes/viewports. Set and validate the PHP CA store or `NSE_CA_BUNDLE` in deployment before relying on NSE imports there. Stage 8 has prioritized proposals but no feature implementation. Stage 10 is a static readiness review only; production evidence must be obtained by the authorized operator. Confirm production's migration ledger before planning a separate reviewed rollout. Revisit corporate-action adjustments and transaction-cost modeling if reliable event data and a cost model are added. Use the project-local PHP executable for Artisan in this checkout.
