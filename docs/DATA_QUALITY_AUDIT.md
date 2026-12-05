# Data Quality and Provider Audit

Audit date: 2026-12-05. This is primarily a source-code review. A verification-enabled HEAD request to `www.nseindia.com` completed TLS validation from the project-local PHP runtime and received HTTP 403; no market data was fetched. Credentials, quotas, service terms, and live endpoint availability were not tested.

## Verified integration behavior

| Source | Code path | Observed cadence / handling | Data quality notes |
| --- | --- | --- | --- |
| NSE 52-week highs | `NseScraperService::fetch52WeekHighs` | Attempts several NSE endpoints; retries each candidate twice after a cookie warm-up. Daily snapshot rows are stored with a trade date. | Endpoint schema and current availability were not verified. A non-empty `data` array is accepted without a required-field or completeness check. TLS certificate verification is enabled; configure the runtime CA store or `NSE_CA_BUNDLE`. |
| NSE volume gainers | `NseScraperService::fetchLiveVolumeGainers` | Calls the live-analysis endpoint up to three times and now rejects missing, malformed, or empty row lists. The scheduled/administrative pipeline stores intraday snapshots and may add market-wide daily gainers from bhavcopy bars. | Live endpoint behavior and delay were not verified. |
| NSE bhavcopy | `NseScraperService::fetchBhavcopy`, `DailyAnalysisService` | Downloads the dated daily CSV and ingests daily OHLCV. | This is an end-of-day archive path, not an intraday quote feed. The importer checks for a `SYMBOL` header; the parser performs additional row-level conversion. |
| Nifty Indices | `NiftyIndexConstituentService` | Scrapes official index directories and constituent files; pages are fetched concurrently with bounded concurrency and validated before replacement. | No network validation was performed. A failed directory/page aborts the sync rather than silently publishing an incomplete set. |
| Screener.in | `Research/ScreenerFundamentals` | Stores parsed fundamentals for seven days; prefers consolidated figures and falls back to standalone only when consolidated data is unavailable or insufficient. The payload records the chosen basis. | Code comments identify restrictions on automated/commercial use. A licensed source should be evaluated before commercial scale. Scrape layout changes can invalidate parsing. |
| Yahoo Finance chart endpoint | `Research/PriceHistory` | Requests two years of daily bars; caches each ticker for 12 hours; tries NSE then BSE ticker symbols. | This is not represented in code as a guaranteed real-time feed. It reads unadjusted `quote.close`, not `adjclose`; split/bonus discontinuities remain possible and are disclosed in the financial audit. Provider availability and terms were not checked. |
| Google News / Yahoo RSS | `Insights/NewsImporter` | Concurrently polls feeds in batches, keeps recent headlines, deduplicates by subject/day/headline, and stores publisher links rather than article text. | One feed failure is counted without preventing other sources. Headline coverage, publisher identity, and sentiment classification are not guaranteed. |
| Broker APIs | `app/Services/Brokers/*` | Provider adapters cover portfolio/auth flows for Zerodha, Upstox, Fyers, Angel One, and Dhan. | No account was connected and no API was called. Per-provider quotas, entitlements, and current endpoint compatibility remain unverified. |
| Gemini / Groq | `app/Services/Llm/*` | Configurable LLM clients support research/sentiment workflows and timeouts. | Generated text is not a primary financial-data source; provider availability and output quality were not tested. |
| Razorpay, OAuth, SMS, mail | `Payments`, Socialite, `Sms`, Laravel mail | Payment verification/webhooks, identity, messaging, and mail integrations are implemented. | These are operational integrations, not market-data sources. No payment, OAuth, SMS, or mail requests were sent. |

## Prioritized findings

### High

1. **NSE TLS verification is enabled.** Both the project-local PHP runtime and Herd PHP used by the local app now point to curl's published Mozilla CA bundle. Verification-enabled HEAD requests completed TLS validation (NSE returned HTTP 403 to HEAD). The scraper accepts an optional `NSE_CA_BUNDLE` path for deployments whose PHP runtime lacks a system CA store. The current Herd server started after its `php.ini` update; deployment CA configuration and NSE GET/API access still need to be checked by the operator.
2. **Fundamental scraping has licensing and source-stability constraints.** The service itself warns that Screener.in automated use is restricted. Confirm a suitable license or replace this source before commercial use; also monitor parse completeness after provider page changes.

### Medium

3. **NSE response validation is shallow.** A non-empty `data` array is not proof that fields, symbols, units, or row coverage are correct. Add provider-specific schema/semantic validation and compare counts to recent history before making a snapshot authoritative.
4. **Market snapshot provenance is limited.** The daily 52-week-high and volume-gainer tables record a trade date but not a provider, retrieval time, or freshness status. Archive rows retain raw payloads in a separate workflow, but row-level provenance is not uniform.
5. **Yahoo history uses raw closes and a 12-hour cache.** It should remain identified as historical context and be kept separate from adjusted return calculations. Corporate-action adjustment support is still absent from the current OHLCV model.
6. **Real-time status is not guaranteed by source names.** Some code calls endpoints labelled “live,” while archived tables and most UI disclosures are end-of-day or may be delayed. No API latency/freshness check was performed, so the application must not claim a real-time feed based on endpoint naming alone.

## Recommendations

- Keep explicit source, retrieval timestamp, trade date, adjustment basis, and freshness labels with imported observations.
- Validate required fields, plausible numeric ranges, symbol mappings, and non-empty/expected row counts before replacing or marking a snapshot complete.
- Preserve last-known-good data on provider errors and clearly show its age; do not substitute another provider without unit and adjustment checks.
- Track per-provider request count, latency, HTTP status, parse failures, and last successful synchronization in system health.
- Verify provider terms, quotas, and entitlements before production use; those facts are not established by this source review.

## Verification limits

- No market-data API response was retrieved; the HEAD probe only established TLS validation and received HTTP 403.
- No provider credentials or account connections were inspected or printed.
- Update cadence, current endpoint validity, rate limits, and licensing remain unverified except where the code itself documents a restriction or schedule.
- MF Trends uses monthly holdings snapshots and cannot represent intraday fund-manager buying or selling.
