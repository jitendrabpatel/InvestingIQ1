# Module Inventory

Inventory derived from controller, model, service, route, command, view, migration, and test filenames inspected on 2026-12-04. It is a code map, not a feature-by-feature functional audit.

| Module | Main code areas | Data / UI areas |
| --- | --- | --- |
| Public site and plans | `HomeController`, `PricingController`, `SearchController`, `TermsController` | Home, pricing, search, terms views |
| Authentication and account security | `AuthController`, registration, password reset/change, OTP, Google OAuth, email/phone verification controllers; passkey services; single-device and password-change middleware | `User`, `LoginCode`, `LoginEvent`; auth views; passkeys JS |
| Dashboard and market archive | `DashboardController`, `ArchiveController`, `ArchiveImportController`, `VolumeGainersController`, `DateMatrixController`, `RiskCalculatorController`, `ReEmergenceController` | 52-week highs, daily summaries, volume gainers, archives, OHLCV, dashboard and market views |
| Stock discovery and insights | `InstrumentSuggestionController`, `PortfolioInsightController`; `Insights` services | Stock directory, stock insights, events, announcements, deals, tracked stocks |
| Mutual funds | `MutualFundController`, `FundFlowSignalController`; `FundFlows` services and cache-warming command | `MutualFundHolding`, `mutual_fund_flows`; fund views |
| Portfolio and brokers | `PortfolioController`, `BrokerConnectionController`, `PortfolioInsightController`; portfolio and broker services | Portfolios, transactions, price overrides, broker connections; portfolio and broker views |
| Watchlists | `WatchlistController` | Watchlists and watchlist-stock relationships |
| Trading and simulations | `TradingEngineController`, `StrategySimulationController`, `SimulationLabController`, `TradeJournalController`; simulator and cost/statistics services | Trade setups, patterns, simulations, backtest runs/trades, journals |
| Research | `ResearchReportController`; `Research` services; `ReadResearchDocuments` job | Research reports, analyses, documents, unlocks; research views |
| Billing and credits | `PaymentController`, `AdminPaymentController`, `CreditController`; billing, payments, credits services | Payments, subscription events, credit transactions, report unlocks |
| Compliance and onboarding | `AdminComplianceController`, `ClientOnboardingController`; compliance service | Consent logs, client agreements, compliance views |
| Support | `ContactController`, `AdminSupportController`; `SupportDesk` and mail classes | Support tickets and messages; contact/support views |
| Administration and configuration | Admin, settings, user, feature-access, display-settings controllers | App/system settings, feature access, admin views |
| Integrations and scheduled operations | 20 Artisan commands, `SystemSyncService`, `BackgroundTasks`, broker/data import services | Console scheduler and sync logs |

## Inventory counts

- Controllers: 46 (including the base controller).
- Models: 35.
- Services: 86.
- Console commands: 20.
- Middleware: 6; queued jobs: 1.
- Migrations: 54; seeders: 2.
- Blade views: 84.
- Tests: 56 feature files and 4 unit files.

## Not confirmed in this stage

- Whether every listed route/module is enabled for every user tier.
- Whether any module is unused or duplicated.
- Whether the financial and trading calculations are correct.
- Whether provider integrations currently succeed against external services.
