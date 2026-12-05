# Advanced Feature Proposals

Prepared: 2026-12-04. These proposals follow the code and data audit. They are not implementation authorization; each feature should be selected and scoped before work begins. No new provider, API, schema, or user-facing feature was added for this review.

## Recommended order

| Rank | Proposal | User benefit | Complexity |
| --- | --- | --- | --- |
| 1 | Data freshness and source health | Users and operators can tell whether an observation is current, delayed, stale, or unavailable. | Medium |
| 2 | Corporate-action-aware historical performance | Comparisons and backtests can avoid split/bonus price discontinuities when trusted event data is available. | High |
| 3 | Portfolio risk and exposure analysis | Users can inspect concentration, volatility, drawdown, and sector exposure with clear assumptions. | High |
| 4 | Fundamental comparison workspace | Users can compare companies over consistent periods and accounting bases. | Medium |
| 5 | User-configured alerts | Users can receive notifications for selected price, volume, or portfolio conditions. | Medium |

## Proposal details

### 1. Data freshness and source health

- **Benefit:** Make end-of-day, delayed, cached, and currently unavailable data obvious in the UI and operational views.
- **Required data:** Source name, request/ingest timestamp, exchange trade date, freshness threshold, result status, and last-known-good timestamp for each dataset.
- **Method:** Derive age from ingest time and trade date separately; label freshness by source-specific cadence. Never imply intraday availability from an endpoint name.
- **Implementation:** Add provider-health instrumentation and a consistent freshness value in API responses; surface it beside market cards and research values.
- **Dependencies and cost:** No new provider is required. Instrumentation adds modest storage and logging; any monitoring SaaS would have separate usage cost.
- **Risks:** Incorrect thresholds can label valid holiday/weekend data stale. Provider outages must not erase last-known-good snapshots.
- **Complexity:** Medium.

### 2. Corporate-action-aware historical performance

- **Benefit:** Reduce misleading discontinuities in returns and historical simulations around splits, bonuses, and dividends.
- **Required data:** Authoritative event type, ex-date, ratio/cash amount, affected instrument, source, and correction history; adjusted and raw price basis must remain distinguishable.
- **Method:** Apply documented split/bonus factors to comparable historical prices and include dividends only in explicitly labeled total-return calculations. Do not infer events from price gaps.
- **Implementation:** First select a licensed event source; then model events, build an auditable adjustment layer, and compare adjusted outputs against independently verified examples.
- **Dependencies and cost:** A reliable licensed corporate-action feed may carry material recurring cost. No suitable source or cost has been verified.
- **Risks:** Bad event mappings or double adjustments can corrupt returns; historical records and model outputs need a basis/version marker.
- **Complexity:** High.

### 3. Portfolio risk and exposure analysis

- **Benefit:** Explain concentration and historical risk alongside current holdings, without implying a guaranteed future outcome.
- **Required data:** User holdings, dated prices with a stated adjustment basis, instrument-to-sector mapping, and benchmark history where comparisons are shown.
- **Method:** Show concentration weights and historical volatility/drawdown over a stated observation window; disclose missing-price coverage and avoid treating historical measures as forecasts.
- **Implementation:** Extend existing portfolio analytics with a date-aligned calculation service, exportable methodology, and tests for missing, duplicated, and corporate-action-affected observations.
- **Dependencies and cost:** Uses existing holdings and price history initially; trustworthy adjusted price and sector sources may add provider cost.
- **Risks:** Stale prices and incomplete holdings can understate risk. Suitability and investment advice implications require product/legal review.
- **Complexity:** High.

### 4. Fundamental comparison workspace

- **Benefit:** Compare selected companies without mixing standalone and consolidated accounts or mismatched periods.
- **Required data:** Period-tagged fundamentals, units/currency, source, accounting basis, and data retrieval time.
- **Method:** Compare like periods and bases; show missing values as unavailable; label derived ratios and avoid annual-to-TTM substitutions.
- **Implementation:** Reuse the current research analytics, add side-by-side table/chart views, and test period and accounting-basis alignment.
- **Dependencies and cost:** Current data source is Screener.in, whose automated/commercial-use restriction is noted in the audit. Confirm licensing or choose a licensed provider before broad use.
- **Risks:** Source layout changes, restatements, and inconsistent units can make comparisons invalid.
- **Complexity:** Medium.

### 5. User-configured alerts

- **Benefit:** Notify users when explicitly selected market or portfolio conditions occur.
- **Required data:** User rules, evaluation timestamp, eligible source observations, delivery preferences, and delivery/audit status.
- **Method:** Evaluate only when qualifying source data arrives; include observation time, trade date, source, and threshold in each alert. Prevent duplicate notifications for the same event.
- **Implementation:** Queue rule evaluation and delivery, with rate limits, pause controls, and a history page. Start with email/in-app delivery before adding paid channels.
- **Dependencies and cost:** Existing queue and mail integrations may be reused; provider delivery and queue capacity may add operating cost.
- **Risks:** Delayed or stale data, duplicate alerts, and delivery failures. Alerts must not be phrased as investment recommendations.
- **Complexity:** Medium.

## Selection guidance

Start with data freshness and source health: it improves trust across existing modules and supports later features. Do not start corporate-action analytics or market alerts until source cadence, licensing, event correctness, and operational monitoring are verified.
