# API and External Data Inventory

Static inventory from service classes, configuration, and command names inspected on 2026-12-04. No external requests were made. Authentication, rate limits, licensing, current availability, and production use were not verified in this stage.

| Integration | Code/config evidence | Purpose indicated by code |
| --- | --- | --- |
| NSE | `NseScraperService`, `DownloadDailyDataCommand`, `SyncDailyNseCommand`, stock-directory and announcement/deal importers | Exchange data, daily data, stock directory, announcements, bulk/block deals |
| BSE | `AnnouncementFeedImporter`, `DocumentReader` | Company announcements and document retrieval |
| Nifty Indices | `NiftyIndexConstituentService`, `config/stock_sectors.php`, `SyncNiftyIndexConstituents` | Index constituents and sector lists |
| Yahoo Finance | `Research/PriceHistory`, `Insights/NewsImporter` | Historical chart observations and finance RSS headlines |
| Google News RSS | `Insights/NewsImporter` | Stock and sector headlines |
| Screener.in | `Research/ScreenerFundamentals` | Scraped company fundamentals for research/screening |
| Broker APIs | `Brokers` adapters and `config/brokers.php` | Zerodha Kite, Upstox, Fyers, Angel One, and Dhan login/portfolio integration |
| Google OAuth | `GoogleAuthController`, `laravel/socialite`, `config/services.php` | Sign-in |
| LLM APIs | `Llm/GeminiClient`, `Llm/GroqClient`, `LlmRouter`, `config/services.php` | Research narratives and sentiment/analysis workflows |
| Razorpay | `Payments/RazorpayGateway`, `config/billing.php`, payment webhook route | Orders, payment verification, and webhook processing |
| SMS | `Sms/TwilioSmsGateway`, `Sms/LogSmsGateway`, `config/sms.php` | Optional SMS delivery; log driver is also implemented |
| Email | Laravel mail configuration and application mail classes | OTP, support, payment receipt, and subscription messages; active provider not confirmed |

## Local application endpoints

`routes/web.php` provides 156 registered routes, including a path under `/api/instrument-suggestions`. There is no separate `routes/api.php` file in the checkout. Route registration was confirmed with `php artisan route:list` using the project-local PHP toolchain.

## Data-quality review status

The static provider/data review is recorded in `DATA_QUALITY_AUDIT.md`. Provider references in source code do not prove that credentials are configured, endpoints are currently available, or responses are current. No external calls were made, so quotas, terms, current endpoint behavior, and live availability remain unverified.

## Remaining verification

- Verify current quotas, licensing, market-data entitlement, and endpoint status with the relevant account owners before production use.
- Confirm observed timestamps and delay from actual authorized responses before using “live” or “real-time” in product copy.
- Capture provider latency, status, parse failures, and last successful import in system health.
