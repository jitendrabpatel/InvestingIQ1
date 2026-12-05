# Performance Audit

Audit date: 2026-12-04. Scope: static review of the database access, caching, batch jobs, and frontend bundles, plus local targeted timing/regression checks. No production traffic or production database was accessed.

## Implemented optimizations

| Area | Change | Verification |
| --- | --- | --- |
| Date Matrix | Loads records for the selected date range in a fixed number of queries and groups them by date, replacing per-date reads. The selected range is bounded to 7 dates for ordinary access and 60 for extended access. | `MarketCategoryScreensTest`: 6 tests, 56 assertions passed. Includes a query-count ceiling for seven dates. The 60-date production dataset was not benchmarked. |
| Journal and risk-calculator quotes | Uses a grouped maximum-date join to fetch only the latest positive quote per stock from each archive source, instead of loading all historical prices and finding the latest row in PHP. OHLCV retains precedence when its date matches an archive date. | `TradeJournalControllerTest`: 6 tests, 28 assertions passed, including latest-positive fallback and same-day OHLCV precedence. |
| Admin payment CSV | Uses a joined database cursor and writes rows as they are read, rather than hydrating every payment and related user before returning the CSV. | `AdminPaymentExportTest`: 1 test, 4 assertions passed, including headers, user fields, and newest-first ordering. |
| MF Trends | The existing warm-up command uses versioned result caching. Local first run took 13.7 seconds; the immediate warm run took 0.4 seconds. The cache uses the configured database store locally. | Warm-up command run twice in the local checkout. This is a local cache timing, not a production request/load benchmark. |

## Other verified observations

- Dashboard and volume-gainer lists paginate at 40 rows; journal lists paginate at 20 rows.
- Daily 52-week high and volume tables have trade-date indexes and unique stock/date keys. OHLCV has a unique stock/date key and an index on date.
- Several high-traffic query paths use `whereDate` over date columns. This may inhibit index range access depending on SQL generation and engine; confirm with `EXPLAIN` against representative data before changing semantics.
- Read-only `EXPLAIN` on the imported local MariaDB 10.4.32 dataset confirmed the effect for `daily_volume_gainers`: `DATE(trade_date) = ?` produced a full table scan (estimated 1,644 rows), while the semantically equivalent half-open date-range predicate used `daily_volume_gainers_trade_date_index` with range access (estimated 100 rows). The selected column is declared SQL `DATE`. The dashboard's 52-week-high date range also used its trade-date index. Estimates are specific to this local dataset and optimizer statistics.
- Replaced the `whereDate` wrappers on high-traffic Dashboard and Volume Gainers date filters with half-open day ranges, which remain sargable in MariaDB and also match SQLite fixtures that serialize a DATE-cast Eloquent value with a midnight time. The focused Dashboard, Volume Gainers, and Research Documents suites passed after this fix: 15 tests, 112 assertions.
- Date Matrix still materializes the selected range in memory because the interface builds a cross-date matrix. Query count is bounded after batching, but the maximum-range memory footprint should be measured on production-like data.
- Chart.js is dynamically imported only on pages containing a chart canvas. Latest local build assets were approximately 22.6 KB raw / 7.6 KB gzip for app JS, 185.9 KB / 64.8 KB gzip for Chart.js, and 189.5 KB / 24.6 KB gzip for CSS. Chart weight is deferred from pages without charts.
- `npm run build` completed successfully during this review. Vite noted the optional `fontaine` package can optimize font fallbacks; it is not required for a successful build and was not added.
- Cache and queue stores are configured as database stores locally. Redis may lower contention at higher traffic, but there is not yet benchmark evidence to justify introducing it.

## Prioritized remaining work

### High

1. Run expanded `EXPLAIN` checks for joined/filter-heavy dashboard, volume-gainer, and simulation queries on a representative staging dataset. The simple local plans are recorded above; production plans remain unverified. The MariaDB application account cannot read `performance_schema.session_status`, so Laravel `db:show --counts` could not collect server statistics. This permission was not widened.
2. Keep the Dashboard and Volume Gainers date range predicates covered by the current SQLite regression tests; repeat local and staging `EXPLAIN` checks after representative data growth.

### Medium

3. Measure the 60-date Date Matrix at production-like row counts and record response time and peak memory.
4. Consider caching aggregate/admin KPIs only if request traces show repeated expensive aggregates; ensure invalidation on payment/subscription changes.
5. Measure queue wait time and provider-call duration before changing worker or cache infrastructure.
6. Retain the lazy chart import; measure any additional frontend splitting only if real user timing indicates it is needed.

## Limits

- The test runner uses in-memory SQLite, which verifies behavior but does not provide MySQL/MariaDB query plans or production-scale timing.
- No production logs, APM traces, traffic profile, or server capacity metrics were available.
- A full run exposed an undefined calculated-field label in the research report compact-data path; the issue is fixed, and Research Documents plus Dashboard and Volume Gainers suites passed (15 tests, 112 assertions). The post-fix full run remains outstanding: a sequential run stalled for nearly an hour, and Laravel's parallel runner cannot start without the optional ParaTest dependency. No dependency was added for this review. Focused performance regressions passed as recorded above.
