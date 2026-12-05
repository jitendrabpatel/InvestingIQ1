# Project Change Log

## 2026-12-05

- Changed NSE Volume Gainers parsing to reject malformed or empty data lists instead of reporting an empty response as a successful fetch.
- Added mocked HTTP regression coverage for empty and non-empty NSE Volume Gainers responses.
- Made the system-health scheduler test independent of local web-fallback environment settings.
- Added expandable mobile stock cards: phone users see each stock identity and can reveal its metrics and actions with a plus button.
- Passed the complete PHPUnit suite: 464 tests and 2,598 assertions.
- Enabled NSE TLS certificate validation by default and added optional `NSE_CA_BUNDLE` configuration. Project PHP and Herd PHP passed NSE HTTPS HEAD handshakes with the curl.se Mozilla CA bundle; no market data was retrieved.
- Added a narrow-screen width constraint to the first-visit terms dialog after a 400px screenshot showed horizontal clipping; normal-browser visual confirmation remains pending.
- Applied expandable phone cards to additional stock-row tables in fund flows, Trade Journal, and simulated-trade views.
- Backed up the local MariaDB database and applied its three reviewed pending migrations. Verified the migration ledger, new columns/tables/foreign keys, and 22 relevant feature tests (123 assertions).

## 2026-12-04

- Improved the narrow-screen dashboard header and accessible compact profile control.
- Corrected mobile filter-drawer viewport behavior and overlay interaction.
- Applied the previously documented financial calculation and disclosure corrections; see `FINANCIAL_FORMULAS.md` and `PROJECT_PROGRESS.md`.
- Batched Date Matrix data reads across selected dates.
- Changed latest quote lookup to select the latest positive row per source and stock.
- Changed admin payment export to stream from a database cursor.
- Replaced date-function filters on Dashboard and Volume Gainers with index-friendly half-open day ranges.
- Fixed calculated-field labels in the compact research report payload.
- Removed the redundant generic table sorter from the server-sorted mobile Dashboard view.
- Fixed unstyled local pages caused by a stale Vite hot marker; `npm run build` now clears it before generating compiled assets.
- Added regression coverage for Date Matrix query scaling, latest quote precedence, and streamed payment export.
- Added data-quality and performance audit reports.
- Added prioritized, methodology-aware advanced-feature proposals and a local/static production-readiness review.
- Verified the frontend production build; Chart.js remains a separate lazy-loaded bundle. Vite reports only that optional `fontaine` can improve optimized font fallbacks; the build succeeds without it.
