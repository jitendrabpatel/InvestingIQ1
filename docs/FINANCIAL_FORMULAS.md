# Financial Formula Audit

Audit date: 2026-12-04  
Scope: review of portfolio accounting, research metrics, technical indicators, mutual-fund flows, and strategy simulations. Provider data values and production outputs were not independently reconciled to source statements or exchange records.

## Executive summary

Corrections now keep missing periods unavailable, avoid stale exit substitutions, and clarify simulation metric definitions. Historical corporate-action price adjustment and transaction-cost modeling remain limited by missing data/model support:

1. TTM fields now require actual provider TTM data. Annual values are no longer mislabeled as TTM.
2. A missing exact quote on a scheduled exit now yields `NO_DATA` and is excluded from primary performance statistics; no stale exit is substituted.
3. Raw historical OHLCV and portfolio prices still lack corporate-action adjustments. UI/README disclosures now state this explicitly.
4. Derived P/E uses true TTM EPS; derived ROE uses matched annual PAT and average equity. Estimated shares, market cap, book value per share, and dividend yield are no longer synthesized from annual PAT/EPS.
5. Simulation results remain gross. UI labels explain the trade-capital return denominator, realized P&L drawdown, no-loss profit-factor cap, and custom optimizer heuristic.

## Formula inventory and findings

| Area | Implemented calculation | Audit observation |
| --- | --- | --- |
| Portfolio buys | Quantity adds; cost basis adds quantity × unit price + fees | Weighted-average cost is maintained. It is not tax-lot accounting, consistent with the project disclosure. |
| Portfolio sells | Average cost = cost basis ÷ quantity; realized P&L = sold quantity × (sale price − average cost) − sale fees | Arithmetic is coherent for the app's average-cost model. No corporate-action share adjustment, return-of-capital handling, or tax-lot allocation is applied. |
| Portfolio market value | Quantity × current price | Price is a manual override, else latest local OHLCV close, else latest archive LTP. This is an as-of archive valuation, not a live quote. |
| Portfolio unrealized P&L | Market value − remaining cost basis | Only meaningful where a price exists; unpriced holdings are excluded from market-value allocation and exposure ratios. |
| Portfolio P&L summary | Realized P&L + unrealized P&L + dividends; fees also reported separately | Fees are already incorporated in buy basis and deducted from sell/dividend amounts. Users should avoid subtracting the reported fees a second time from this P&L. |
| Annual CAGR | `(last / first)^(1 / years) − 1`, × 100 | Correct for positive endpoints and equally spaced periods. The fallback uses annual statement rows; it cannot compute CAGR across nonpositive endpoints. |
| P/E and P/B | Provider headline where present; otherwise price ÷ true TTM EPS, or price ÷ provider book value per share | Corrected: annual EPS is not substituted for missing TTM EPS. P/B is not derived from an estimated share count. |
| Derived shares and market cap | Provider market cap retained; estimated shares/market cap fallback from annual PAT/EPS removed | Corrected: scenario share count, when needed, is estimated only as provider market capitalization ÷ current price and identified as an estimate. It is unavailable without both inputs and is not a published share register. See [IAS 33](https://www.ifrs.org/issued-standards/list-of-standards/ias-33-earnings-per-share.html) for the weighted-average-share basis and treatment of share changes. |
| Derived ROE | Annual PAT ÷ average of beginning and ending equity for the same fiscal-year columns | Corrected: fallback now uses matched annual periods and average equity; it remains unavailable when that pair cannot be built. |
| TTM sales, operating profit, PAT, EPS | Provider TTM field only | Corrected: annual values no longer populate fields named TTM. TTM multiples and scenario values are unavailable if the source has no TTM amount. |
| Enterprise value | Market capitalization + latest borrowings | **Medium.** Cash is not deducted and minority/preferred claims are not included. The report discloses that cash is not deducted; label as a simplified EV proxy. |
| EV/EBITDA | Simplified EV ÷ provider TTM operating/financing profit | **Medium.** Annual fallback was removed. The denominator is sourced from `Operating Profit` or `Financing Profit`; confirm that the provider definition is comparable to EBITDA before comparing it with other sources. |
| Interest coverage | (PBT + interest) ÷ interest | This reconstructs an EBIT-like numerator if PBT is before interest and is positive. It is unavailable for nonpositive/missing interest. Validate the source table's exact definitions before presenting it as standardized coverage. |
| PEG | P/E ÷ 3-year (or 5-year fallback) PAT CAGR in percentage points | Arithmetic matches the conventional numeric convention when growth is expressed as percent, e.g. 20% as 20. It is undefined for nonpositive growth and inherits the growth series' annual-data limitations. |
| Implied growth | `(cost_of_equity × P/E − 1) ÷ (P/E + 1)` | The report and analyst prompt now identify this as an illustration under `P/E = (1 + growth) ÷ (cost of equity − growth)`, using a 12% cost of equity. It is explicitly not a forecast or general-purpose implied-growth estimate. |
| Technical 1-year stock return | Latest close ÷ close 250 shared sessions earlier − 1 | Corrected: stock and Nifty use the same 251 shared dates (250 intervals). 52-week ranges require a full 251-bar history. |
| Volatility and drawdown | Sample standard deviation of daily simple close-to-close returns, annualized by √250; peak-to-trough close drawdown over up to 250 bars | Standard arithmetic for the selected raw-price series, but corporate actions can make raw close returns discontinuous. Labels should identify the lookback window and price adjustment basis. |
| Mutual-fund flows | Share change after a stock-wide corporate-action factor; flow value = share change × month-end price | Corrected: even samples now average the two middle values. Corporate-action detection (60% agreement within 1%, supported ratios only) remains heuristic. |
| Simulation trade P&L | (exit price − entry price) × quantity; trade return = price change ÷ entry price | Gross results exclude brokerage, taxes, spread, slippage, and corporate-action adjustments. The `SimulationCostCalculator` estimates app credit charges only, not trading costs. The UI and README now disclose gross treatment. |
| Missing simulation exit quote | Exact quote on scheduled exit session required | Corrected: without a same-session price, status is `NO_DATA`, excluded from performance metrics. README and simulator UI were updated. |
| Simulation ROI | Sum of closed-trade P&L ÷ sum of each closed trade's entry investment | This is displayed as gross trade return. It is a pooled trade-capital ratio, not portfolio CAGR, time-weighted return, or capital-constrained strategy return. Reused capital and overlapping positions can inflate the interpretation. |
| Simulation profit factor | Gross winning P&L ÷ absolute gross losing P&L; zero-loss profit is capped at 99.9 | API now adds `profit_factor_capped`; UI prefixes capped values with `≥` and explains the display cap. |
| Simulation drawdown | Peak-to-trough of cumulative realized P&L in exit-date order | UI identifies this as an absolute realized-P&L drawdown in rupees, not a portfolio-equity percentage. Open trades and interim mark-to-market changes remain excluded. |
| Composite reward score | Gross trade return × max(0.1, profit factor) × (win rate / 50) | UI calls this a custom heuristic, not a risk-adjusted return metric. Parameter sweeps can still overfit the tested sample. |

## Remaining limitations

1. Historical corporate-action adjusted prices remain open. The stored OHLCV model has no corporate-action event/factor data; README and simulator disclosures state that adjustments are absent rather than inventing factors.
2. Simulations remain gross because the app has no brokerage, tax, spread, or slippage model. No cost sensitivity model has been added.

## Source references

- [IFRS IAS 33: Earnings per Share](https://www.ifrs.org/issued-standards/list-of-standards/ias-33-earnings-per-share.html) describes the weighted-average number of ordinary shares used in EPS and notes adjustments for share issues, bonus issues, splits, and other share changes.
- [NSE: Adjustments in case of Corporate Actions](https://betanseapi.nseindia.com/static/products-services/equity-derivatives-corporate-actions-adjustments) describes adjustment treatment around corporate actions. It supports the need to treat affected prices/quantities consistently; this app's backtest price history was not found to apply such adjustments.

## Verification limits

- No provider statements, exchange transaction records, or production calculations were reconciled.
- The existing simulator test was updated for exact-date exit handling. Tests have not been run in this implementation turn.
- Historical corporate-action adjustment remains deferred pending a trustworthy event source and storage design. No database migration or local database operation was performed.
