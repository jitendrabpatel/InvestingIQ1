# Initial Project Risks

Discovery snapshot: 2026-12-04. These are verified environment/repository mismatches or scoped follow-up items, not a complete security or financial audit.

## High

1. **Default local PHP runtime is incompatible with the installed vendor tree.** System/XAMPP PHP is `8.2.12`; Composer's generated platform check requires `>=8.4.1`. A verified project-local PHP `8.5.13` toolchain is now available and Artisan starts when invoked with it. The root Composer constraint is `^8.3`, and `AGENTS.md` says PHP 8.5. System PATH and XAMPP's web PHP were not changed, so plain `php` commands still select the old runtime.
2. **Imported schema lag (resolved locally).** At discovery, the local migration ledger had 51 entries while the checkout had 54 migration files. After a protected backup on 2026-12-05, the three pending user-column, settings-table, and Trade Journal ownership migrations were applied locally and verified. Production's migration state remains unknown.
3. **Database server metrics are not available to the application account.** The local MySQL/MariaDB account connects to the `investingiq` schema, but `php artisan db:show --counts` fails when Laravel reads `performance_schema.session_status`. No additional global grants were made. Use an authorized DBA/monitoring account for server-level metrics.

## Medium

4. **Working tree has a pre-existing edit.** `package-lock.json` was modified when discovery began. It was not changed by this work and should be preserved during future tasks.
5. **Runtime is split across PHP installations.** Artisan and PHPUnit work with the project-local PHP 8.5.13 toolchain, while the local web server uses Herd PHP 8.5.0 and default `php` still selects XAMPP PHP 8.2.12. The system PATH and XAMPP web PHP have not been changed. The full local PHPUnit suite passed; Laravel parallel mode is unavailable because ParaTest is not installed. See `PROJECT_PROGRESS.md`.
6. **External provider behavior is unverified.** Multiple exchange, broker, news, LLM, payment, OAuth, SMS, and scraping integrations are present in code, but no external requests were made and credentials, quotas, service terms, and live behavior were not verified. The static source review is in `DATA_QUALITY_AUDIT.md`.

## Informational

7. **Financial-data limitations remain.** The implementation now avoids annual-as-TTM substitutions and stale-price exits, but stored OHLCV still has no corporate-action adjustments and simulations have no transaction-cost model. See `FINANCIAL_FORMULAS.md` for implemented corrections and deferred items.
8. **Documentation is mostly framework boilerplate.** `README.md` contains Laravel starter material plus project-specific sections; local setup and operational guidance should be reviewed in a later documentation pass.
9. **Trade Journal ownership migration is applied locally.** The code scopes journal records by user and keeps legacy ownerless rows visible only to admins. After the local backup, the nullable `user_id` migration was applied; the journal had zero rows. Production's migration state remains unknown. See `SECURITY_AUDIT.md` and `DATABASE_OVERVIEW.md`.

10. **Formatting check reported existing style violations.** An earlier `pint --test --format agent` reported style differences in several untouched files. No unrelated files were changed to address those results. The PHP files changed in this task were subsequently formatted with Pint.

## Safety observed

- The inspected `.env` identifies `APP_ENV=local` and MySQL host `127.0.0.1`; the local application account currently connects to the database.
- Discovery inspection read only the migration ledger and metadata. Later local migrations changed only the schema; no existing user or journal records were changed. No production host was accessed.
- No production endpoint was accessed and no database records were changed during the financial correction stage. Application code and documentation were changed in the workspace.
