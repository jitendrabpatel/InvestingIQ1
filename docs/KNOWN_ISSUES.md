# Known Issues and Open Risks

Updated: 2026-12-05.

## High priority

- The Trade Journal ownership and two related migrations are applied to local MariaDB after a protected backup. Production's migration state remains unknown; confirm it and use a reviewed deployment plan before changing production.
- Screener.in scraping is documented in source as restricted for commercial automated use. Confirm appropriate licensing or plan a licensed provider.

## Medium priority

- The local checkout database is MariaDB 10.4.32 and the PHP unit suite uses SQLite. Query plans and behavior on a production database version remain unverified.
- `php artisan db:show --counts` cannot read MariaDB `performance_schema.session_status` with the application account. No global privileges were added. Use an authorized DBA/monitoring account for server metrics.
- API endpoint uptime, quotas, licensing, data freshness, and live-price entitlements remain unverified; no market-data API responses were fetched.
- NSE TLS verification is enabled. Project PHP and Herd PHP each use curl.se's Mozilla CA bundle and passed verification-enabled HEAD handshakes (NSE returned HTTP 403). The current Herd server started after its `php.ini` update; deployment CA configuration and actual API GET access remain unverified.
- Corporate-action-adjusted historical OHLCV and transaction-cost/slippage modeling are not supported by current models; see `FINANCIAL_FORMULAS.md`.
- The full project UI has not been manually reviewed at every route and viewport. Narrow Dashboard, global search, and mobile filter sheet were reviewed previously. The supplied screenshot's unstyled page was traced to a stale Vite hot file and fixed; the current browser automation bridge is unavailable for post-fix visual verification. Refresh with Ctrl+F5 to load the compiled CSS and JavaScript assets.
- A 400px first-visit screenshot showed the terms consent dialog clipped horizontally. A viewport-based width rule was added and the assets rebuilt, but a fresh headless screenshot did not reliably confirm the fix; verify in a normal browser before considering this closed.

## Environment notes

- Use `D:\AlgoDhara\tools\php-8.5.13\php.exe` for this checkout; the system/XAMPP PHP is older than Composer's generated platform requirement.
- Local MF Trends views should be warmed with `php artisan mutual-funds:warm-cache` after imports or when cache state is cold. Production scheduling must be configured separately.
