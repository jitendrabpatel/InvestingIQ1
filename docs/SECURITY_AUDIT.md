# Stage 2 Security Audit

Initial static review: 2026-12-04. Routes were inspected with Artisan after installing a project-local PHP toolchain. No production endpoint or external provider was accessed. The finding below was remediated in local code and schema; the local database was backed up before its ownership migration was applied on 2026-12-05. Production was not accessed. This is not a penetration test.

## High

### Trade Journal records are shared across authenticated users

- **Files and locations:** `routes/web.php:252-256`; `app/Http/Controllers/TradeJournalController.php:21-68, 89-181`; `app/Models/TradeJournal.php:13-36`; `database/migrations/2026_09_18_000010_create_trade_journal_table.php:14-32`; `config/features.php:132-137`.
- **Verified behavior:** Journal routes are inside the authenticated route group and the `trade_journal` feature is available by default to Starter. The index query starts from `TradeJournal::with(...)` and does not scope by the current user. Counts, win rate, P&L, and profit factor likewise aggregate the whole table. Store checks a global row count and creates a row without an owner. Update and delete load records by numeric ID alone. The model and creating migration have no `user_id` column or ownership relationship.
- **Impact:** Any signed-in user with the default journal feature can see other users' trade prices, quantities, status, and realized/unrealized performance. Knowing or enumerating a row ID also allows changing or deleting another user's journal entry. The global 50-entry limit and headline metrics are shared as well.
- **Recommendation:** Make the journal explicitly user-owned: add an ownership key through a data-preserving migration, scope every list/stat/count/create/update/delete to the authenticated user, and decide how existing unowned rows are assigned before migration. Add cross-user authorization regression coverage.
- **Change risk:** Schema and data migration; existing journal rows have no owner, so ownership assignment must be decided before implementation. Do not delete or silently reassign existing entries.
- **Status:** Remediated in the local code checkout and imported local MariaDB schema. The additive ownership migration is applied; there were zero journal rows to assign or alter. New records are scoped to their owner, and unowned legacy rows remain admin-only. Production was not accessed.
- **Verification:** `TradeJournalControllerTest` passed after the change: 5 tests, 25 assertions. Tests used the PHPUnit in-memory SQLite database.

## Verified controls observed

- Admin route group uses `auth` and `check.tier:admin` (`routes/web.php:168` onward).
- Login applies a five-attempt per-email/IP limiter in `AuthController::login`; OTP, registration, reset, and other sensitive routes also show throttles.
- The Laravel `web` middleware group protects state-changing routes with CSRF validation. The only configured CSRF exception is `payment/webhook`; that controller validates Razorpay's raw-body HMAC signature before processing events.
- Payment checkout derives price server-side; settlement checks gateway payment/order/amount/currency and locks rows in a transaction. Webhook events are deduplicated.
- Portfolio and watchlist controllers scope mutations to the authenticated user's relationships; broker connection methods check owner IDs; payment receipts check user ownership or admin status.
- Archive imports are admin-only, validate file size/extensions and dates, store pending previews with the requesting user ID, and verify that owner again before import.
- SQL raw expressions found during scans use fixed expressions and/or bound parameters; no user-controlled SQL interpolation was confirmed in the reviewed usages.
- Reviewed Blade raw-output helpers escape dynamic text/attributes before emitting markup. The JavaScript scan found no `innerHTML`, `insertAdjacentHTML`, `document.write`, or `eval` use in `resources/js`.

## Potential / not yet verified

- Static source inspection cannot establish effective production configuration, deployed middleware, reverse-proxy behavior, secrets handling on the host, or provider-side controls.
- No dynamic security tests, authorization tests, upload fuzzing, or dependency vulnerability scan were run.
- Financial data accuracy and calculation correctness are deferred to Stage 3; API data sourcing and reliability to Stage 4.

## Recommended order

1. Before deployment, confirm production's migration ledger and rehearse any required migrations only against a confirmed non-production target. The three previously pending migrations are applied locally.
2. Keep existing journal rows unassigned unless their owner is explicitly established; the code exposes those rows only to admins.
3. Continue remaining technical, financial, API, and performance audits in their staged order.
