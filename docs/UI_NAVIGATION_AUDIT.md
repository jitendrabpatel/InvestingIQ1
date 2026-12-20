# Navigation, scrolling and responsive layout: audit and test report (2026-12-20)

## Audit

| Area | Problem found | Root cause | Change |
|---|---|---|---|
| Main navigation | Related pages were apart (Breakout Scanner away from the stock screens; fund pages mixed with tools) | Order in `config/modules.php` | Regrouped: Market, Mutual Funds, My Investments, Tools, Account, then four Admin groups |
| Mobile navigation | Bottom bar scrolled sideways and cut off labels | Five long labels with a fixed minimum width | Four short entries plus **More**, which opens the full menu |
| Sidebar | 25 tall entries with two-letter codes; scroll position lost on each page | No grouping control, nothing saved | Icons, collapsible groups, "Find a page" box, position and open groups remembered |
| Tablet | No sidebar; the header logo text was cut off | Sidebar only from 1024 px; too much in the header | Icon rail from 768 px; lighter header |
| Header | About 140 px tall on phones | Second row for the search box | One 58 px row with a search button |
| Page transitions | Changing a filter jumped to the top | Full page reload, nothing saved | Position kept when a filter changes on the same page |
| Vertical scrolling | MF Trends on a phone was a box inside the page holding about 120,000 px of rows | `max-h-[78vh]` applied to phones too | One page scroll; phone lists show 30 rows at a time with **Show more** |
| Horizontal scrolling | Date Matrix and the three Breakout Scanner pages were 53 to 70 px wider than a 360 px phone | Rows of tabs and buttons that could not shrink or wrap | They scroll or wrap inside their own row |
| Sticky parts | The bottom bar could cover the footer | Space was reserved on the main area, not below the footer | Space reserved at the end of the page, including the phone's safe area |
| Tables | Closed phone cards hid the price | Only the first column was shown | The next two figures are shown as well |
| Charts | One chart was wider than a 320 px screen | Fixed canvas width | Limited to the available width |
| Dialogs | Opening one shifted the page by 35 px on a computer | The scrollbar disappeared and text re-wrapped | Scrollbar space is always reserved; older dialogs now lock the page behind them |
| Scroll restoration, Back button | Position inside tables and opened phone rows were lost | The browser only restores the page itself | Page, table position, opened rows and number of rows shown are restored on Back, Forward and Refresh |

Calculations, queries, permissions and data columns were not changed.

On tablets and computers long tables still scroll inside their own frame. That is deliberate: it keeps the column headings and the stock name in view.

## Tests

Run in Chrome (headless) as an administrator, against a temporary copy of the database.

**Every page:** 35 pages at 320, 360, 375, 390, 414, 430, 768, 1024, 1366 and 1440 px (350 loads). No page was wider than the screen and there were no script errors.

Pages: Momentum Dashboard, Volume Gainers, Date Matrix, Re-Emergence, Breakout Scanner (candidates, patterns, avoid), MF Trends, Fund Flow Tracker, Simulation Lab, Risk Calculator, Watchlists, Portfolio, Brokers, Trade Journal, Profile, Display settings, Pricing, Contact (form and my requests), Credits, Search, stock 360 report, research report, Terms, and all ten admin pages.

**Journeys:** 31 of 31 checks passed.

| Scenario in the brief | Result |
|---|---|
| 1. Open every module, desktop | Passed, 25 of 25 |
| 2. Open every module, mobile | All 25 are in the phone menu; one was opened by tapping, and each page was loaded at phone width |
| 3 to 5. Sidebar, drawer, menu groups | Passed |
| 6, 7. Back, Forward, Refresh | Passed |
| 8, 13. Long list, return from a stock report | Passed, including the 50th row on a phone |
| 9. Sideways table scroll | Passed (Date Matrix) |
| 10. Sticky headings during scroll | Not checked by a script |
| 11. Bottom bar does not cover content | Passed |
| 12. Dialog on a long page | Passed |
| 14. Return from a fund scheme view | Not tested separately; it uses the same code as 13 |
| 15. Filters and reporting months | Passed (trade date, sort, months) |
| 16. Empty and large data | Passed (no results; MF Trends) |
| 17. All search, filter and paging controls | Partly: dashboard, Date Matrix and MF Trends controls only |
| 18. No module lost | Passed, same 25 entries as before |

**Automated suite:** 490 of 491 pass. The failure, `FundFlowSignalsTest::test_the_page_validates_choices_and_needs_a_sign_in`, was there before this work.

**Not tested:** a real phone, Safari or Firefox, guest and subscriber accounts in a browser (menu permissions are covered by automated tests), and the live server.

## Files

New: `app/Support/Navigation.php`, `resources/js/navigation.js`, `ui/icon.blade.php`, `ui/section-navigation.blade.php`.
Changed: `config/modules.php`, `resources/css/app.css`, `resources/js/app.js`, `layouts/app.blade.php`, `ui/module-navigation.blade.php`, `ui/filter-drawer.blade.php`, small layout fixes in the dashboard, Volume Gainers, Date Matrix, Fund Flow Tracker, Breakout Scanner, Admin Panel and Data Imports views, `AppShellTest`, `public/build`.

To add a menu entry, add it to `config/modules.php`: `section` sets the group, `icon` is a name from `ui/icon.blade.php`, and `mobile` puts it in the bottom bar.
