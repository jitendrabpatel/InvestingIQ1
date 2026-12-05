# Database Overview

Discovery snapshot: 2026-12-04. The 2026-12-05 update below records reviewed local schema changes after a protected pre-migration backup. No production database was accessed.

## Local database

- Server: MariaDB `10.4.32` on `127.0.0.1`.
- Schema: `investingiq`, imported locally from the supplied SQL dump before this discovery.
- Current observed schema: 58 InnoDB tables, 593 columns, and 54 declared foreign-key relationships. Discovery observed 56 tables before the two settings tables were added.
- The checkout `.env` selects the local application database account `investingiq`; Artisan successfully connects to the schema. The account cannot read `performance_schema.session_status`, so `php artisan db:show --counts` cannot retrieve server metrics. No additional global privileges were granted.
- The environment reports `APP_ENV=local`. No production database was accessed.

## Tables by domain

- Framework/auth: `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `login_codes`, `login_events`, `passkeys`.
- Stock and market data: `stocks`, `stock_fundamentals`, `daily_52w_highs`, `daily_volume_gainers`, `daily_summaries`, `ohlcv_bars`, `market_indices`, `index_stock`, `stock_events`, `stock_insights`, `data_archives`.
- Analysis and trading: `momentum_scores`, `pattern_matches`, `trade_setups`, `alerts`, `trade_journal`, `backtest_runs`, `backtest_trades`, `simulation_runs`, `recommendation_logs`.
- Funds and portfolio: `mutual_fund_holdings`, `mutual_fund_flows`, `portfolios`, `portfolio_transactions`, `portfolio_asset_prices`, `watchlists`, `watchlist_stocks`, `tracked_stocks`.
- Research: `research_reports`, `research_analyses`, `research_documents`, `report_unlocks`.
- Accounts, billing, and support: `broker_connections`, `payments`, `subscription_events`, `credit_transactions`, `feature_access`, `client_agreements`, `consent_logs`, `support_tickets`, `support_ticket_messages`, `webhook_events`.
- Settings and operations: `app_settings`, `setting_groups`, `settings`, `system_sync_logs`, `migrations`.

## Migration alignment

The checkout contains 54 migration files. At discovery, the imported database migration ledger contained 51 entries and ended at `2026_12_02_170619_add_razorpay_billing_tables`. The three previously pending migrations were:

1. `2026_12_03_024114_add_admin_created_columns_to_users_table`
2. `2026_12_03_150344_create_setting_groups_and_settings_tables`
3. `2026_12_04_074852_add_user_id_to_trade_journal_table`

On 2026-12-05, a protected pre-migration SQL backup was created at `D:\AlgoDhara\backups\InvestingIQ1\investingiq-before-migrations-20261205.sql` (160,301,545 bytes; SHA-256 `DA25116D983BF2B8D00F1425B38B2848BF2AB3CE49A8ABE575DAD4CB64AEE9ED`). All three migrations were then applied to local MariaDB. `setting_groups`, `settings`, both admin-created-user columns, and nullable `trade_journal.user_id` now exist. All 54 migrations are recorded. The database contained 15 users and zero Trade Journal rows before the change; no existing row data required reassignment. No saved `support.notification_emails` value was present to move. The focused Trade Journal, system settings, and admin user-creation test suites passed 22 tests and 123 assertions. Production was not accessed.

## Schema design not yet audited

Column suitability, complete index coverage, cascade behavior, large-table sizes, production query plans, duplicate data, and historical market-data integrity remain unverified. This inventory does not assess individual records or financial values. Performance findings and limitations are in `PERFORMANCE_AUDIT.md`.
