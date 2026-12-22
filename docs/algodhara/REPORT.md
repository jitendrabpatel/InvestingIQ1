# AlgoDhara mobile interface review

**22 December 2026 · Local branch `ui/algodhara-mobile` · Development only**

At 390 × 844 the 52-week dashboard shows five results before scrolling. The previous layout showed the summary and controls with the first stock below the fold. Both captures use the same local sample data. Prices, counts and import records in this report are illustrative.

| Before | After |
| --- | --- |
| ![Dashboard before the changes](before-stocks.png) | ![Dashboard with five results visible](after-stocks.png) |

## Audit and design decisions

The pre-change review covered the route list, module inventory, navigation configuration and access checks, shared Blade layout, styles, scripts, filters, tables, chart containers, dialogs and import progress views. Desktop already had a searchable sidebar, efficient full-width forms, dense tables and charts. The old phone layout repeated navigation across a header menu, section links and five fixed shortcuts. Wrapped shortcuts, large introductory blocks and full-sized cards then displaced the first result. Several modules implemented filters separately. Wide tables, stacked rows and fixed controls competed for space.

The application uses Laravel 13, Blade, Tailwind CSS 4, Vite 8, plain JavaScript and existing chart assets. The work extends the current interface. It adds no package, service, route, database migration or standalone Blade component. This phase leaves controllers, calculations, querying, exports, authentication, access rules, scrapers, jobs and workers intact. Earlier scanner and data work shares this working tree.

### Shared components

- **Navigation.** The app layout, module navigation, icon library, `config/modules.php`, `App\Support\Navigation` and existing feature permissions supply the menu. The 58 px phone bar reserves safe-area space. Its left-to-right order is **Admin · MF · Stocks · Menu**. Subscriber navigation omits Admin and distributes the remaining permitted tabs evenly. Stocks and MF open compact selections. Menu opens the searchable portal navigation and account actions. Admin uses the existing administrative groups. Combined confluence and 52W Pullbacks link to the available analysis views.
- **Filters.** The existing filter drawer now supplies a compact title, period or market context, count of active criteria, optional metrics and search. The sheet reuses the module's own form. Fields scroll between the heading and Apply and Reset actions. Closing cancels draft edits. Desktop forms remain visible. An active count saves space when many criteria are selected.
- **Research context.** The last stock and fund locations are remembered per user in the browser tab. Resume, reload and history navigation restore applicable scroll positions, visible row batches, expanded rows and client-side sorts on shared tables. State is tied to the URL. A new unrelated page opens at the top.
- **Tables and scrolling.** The document handles vertical browsing. Wide data stays in dedicated scroll regions. The shared financial table retains its sticky headings and identifiers where applicable. Compact previews expand using the plus control, and authorized exports sit behind a phone action. The existing row batching and lazy chart loading remain. Bottom spacing clears the fixed bar. Sheets lock background scrolling and support dismissal and focus return.
- **Responsive layout.** Phones below 768 px use the compact layout. Short landscape screens up to 1023 px wide and 500 px high keep the bottom navigation. Tablets ordinarily use an icon rail and larger desktop screens keep the sidebar. The phone header uses AlgoDhara. Desktop, page titles and legal copy retain the project's existing InvestingIQ branding.

## Module audit

Each row identifies the existing desktop task, the mobile obstacle and the implementation. For modules with a well-functioning desktop workflow and no individual template changes, the improvements come from the shared layout, menu or table.

| Module and desktop task | Mobile finding | Change and reuse |
| --- | --- | --- |
| 52-Week High Stocks — track new highs, continuing streaks, dropped names and leaders | Five cards and status controls filled the opening screen | Three primary counts, date and board, quick search, on-demand dropped names and leader, preview rows with price and change. The drawer retains sector, cap limits, status and streak. |
| Volume Gainers — compare spurts, persistence and confidence | Introduction, turnover metrics and chart delayed the list | Folded guidance and secondary metrics including the full confidence chart. The shared table previews one- and two-week spurts. |
| Date Matrix — compare 52WH, volume and combined results across sessions | Wide columns competed with long controls. Desktop window buttons submitted two day values. | Three modes stay accessible. The filter sheet contains window, market and sort. Matrix Options groups display preferences. Desktop links submit one window. Date columns pan independently with Latest, Next, Previous and Oldest actions. Phone sizing fits roughly two readable dates at 390 px. Each date has its own ranked stocks, so freezing one common symbol would misrepresent adjacent rankings. |
| Re-Emergence — compare high and volume returns after gaps | Intro, actions and threshold controls consumed the opening view | Compact 5+, 10+ and 15+ tabs, four counts, search, filters, export and expandable symbol, gap and price rows. |
| Breakout Scanner — candidates, exclusions, patterns and prior-high pullbacks | Repeated tabs and long criteria pushed matches down | Shared scanner tabs and drawers preserve each workflow, including the pullback duration and percentage range. |
| Scheme Buying & Selling — compare holdings across reporting months | Guidance, authorized sync actions and a long form preceded results | Expandable help and sync actions, month strip, two counts and quick search. The drawer groups fund, stock, capitalization, holding change and pattern criteria. Existing holdings detail links remain. |
| Fund Flow Tracker — compare baskets, changes and new entries | Mode links and long explanations displaced the results | Compact mode rail, reporting context, folded help and filter drawer. Both list and matrix views use the shared shell. |
| Watchlists — monitor saved instruments | Controls occupied the first rows | Existing list and actions with compact filtering and shared navigation. |
| Portfolio — review holdings and broker information | The category form reduced room for open positions | A holdings filter sheet keeps the selected portfolio when applying or resetting. Broker controls remain in place. |
| Trade Journal — review trading records | Filter controls reduced list space | Shared drawer above the journal. Existing trade actions remain. |
| Risk Calculator and Simulation Lab — run calculations and scenarios | Leaving research required navigating through unrelated shortcuts | Searchable Menu keeps both tools accessible. Existing input forms and calculations remain. |
| Search, stock insights and research — find and investigate an instrument | Returning to a long list could lose context | Existing links and search with history and list state restoration. |
| Profile, display preferences and brokers — manage the account | Header and overflow shortcuts fragmented access | Full Menu and account actions retain existing account routes. |
| Pricing, plans and credits — review access and balances | Infrequent destinations competed with daily research | Existing account navigation in Menu. Subscription logic is unchanged. |
| Contact, ticket history and terms — seek help and read disclosures | Secondary destinations needed to remain reachable | Shared shell with existing support links and legal footer. |
| Admin Panel — reach operations and management | Existing shortcuts offered no direct admin group | Authorized Admin sheet and compact user filters. Server-side access checks remain. |
| Data Imports — upload CSVs, track jobs and read logs | Instructions and completed job history obscured active work | Folded instructions, compact upload form, prominent unfinished and failed jobs, expandable completed jobs and existing log view. Upload, rows written, checkpoints and counters use the existing progress data. |
| Data Archives — locate past datasets | Selection controls consumed vertical space | Shared filter drawer and existing archive actions. |
| Create Users, Feature Access and subscriptions — administer access | Several menu levels made management harder to reach | Existing permission-filtered Admin groups. Forms and authorization remain intact. |
| Payments and Compliance — review records and controls | Infrequent administrative pages needed separation from research | Admin navigation and shared responsive shell retain existing views. |
| Support Desk — find and review tickets | Persistent search controls displaced tickets | Existing criteria in the filter drawer. |
| System Settings and System Health — configure and monitor the application | Operational pages were buried among general destinations | Admin groups retain settings and health views. Background tasks are untouched. |

## Screenshot index

The mobile comparison captures use 390 × 844 and the desktop comparison uses 1440 × 970. Each link opens the original PNG.

| View | Before | After |
| --- | --- | --- |
| Stocks | [Original](before-stocks.png) | [Updated](after-stocks.png) |
| Volume Gainers | [Original](before-volume.png) | [Updated](after-volume.png) |
| Date Matrix | [Original](before-matrix.png) | [Updated](after-matrix.png) |
| Re-Emergence | [Original](before-gaps.png) | [Updated](after-gaps.png) |
| Scheme trends | [Original](before-funds.png) | [Updated](after-funds.png) |
| Fund flows | [Original](before-flows.png) | [Updated](after-flows.png) |
| Data imports | [Original](before-imports.png) | [Updated](after-imports.png) |
| Desktop dashboard | [Original](before-desktop.png) | [Updated](after-desktop.png) |

Additional captures cover the [main menu](menu.png), [stock picker and resume action](stock-menu.png), [subscriber navigation](subscriber.png), [filter sheet](filters.png), [stock-list popup](popup.png) and [import logs](logs.png).

## Modified files

The following source and test files changed relative to the local working tree captured immediately before the UI work.

```text
config/modules.php
resources/css/app.css
resources/js/app.js
resources/js/navigation.js
resources/views/admin/dashboard.blade.php
resources/views/admin/imports/index.blade.php
resources/views/admin/support/index.blade.php
resources/views/archives/index.blade.php
resources/views/components/ui/data-table.blade.php
resources/views/components/ui/filter-drawer.blade.php
resources/views/components/ui/icon.blade.php
resources/views/components/ui/module-navigation.blade.php
resources/views/dashboard/index.blade.php
resources/views/date_matrix/index.blade.php
resources/views/layouts/app.blade.php
resources/views/mutual_funds/index.blade.php
resources/views/mutual_funds/signals.blade.php
resources/views/portfolio/index.blade.php
resources/views/re_emergence/index.blade.php
resources/views/trade_journal/index.blade.php
resources/views/trading_engine/_tabs.blade.php
resources/views/trading_engine/avoid.blade.php
resources/views/trading_engine/candidates.blade.php
resources/views/trading_engine/patterns.blade.php
resources/views/trading_engine/pullbacks.blade.php
resources/views/volume_gainers/index.blade.php
resources/views/watchlists/index.blade.php
tests/Feature/AppShellTest.php
```

Vite updated `public/build/manifest.json` and replaced `assets/app-B5sP1qIG.js` and `assets/app-BB_Ey7dZ.css` under `public/build` with `assets/app-CaqoIai3.js` and `assets/app-BS7YNXEE.css`. The report, 22 screenshots and rollback patch live in `docs/algodhara/`.

## Verification

- **Automated tests** — 521 PHPUnit tests passed with 2,964 assertions. Laravel Pint, JavaScript syntax checks and the Vite production build passed. Vite reported an optional font optimization warning during development. Dependencies were left unchanged.
- **Responsive coverage** — desktop Chrome with touch emulation loaded the 25 configured module destinations and 14 additional views at each of 11 viewport sizes. All 429 page and viewport combinations passed the document width check with a one-pixel tolerance. No uncaught page JavaScript errors were recorded. Additional views included scanner modes, combined 45-session analysis, the fund matrix, stock insights and research, display settings, brokers, credits, search, terms, ticket history and subscriptions.
- **Viewport sizes** — 320 × 568, 360 × 740, 375 × 812, 390 × 844, 414 × 896, 430 × 932, 768 × 1024, 1024 × 768, 1366 × 720, 1440 × 900 and 1920 × 1080 CSS pixels.
- **Journeys 1–5** — opened the rightmost menu, switched between stock and fund pages, opened Admin and reached Data Imports. A Pro subscriber saw three tabs and the server denied direct access to imports.
- **Journeys 6–10** — opened and dismissed sheets, discarded draft edits, applied sector and minimum market capitalization together, checked the count of two, reset and resumed. Filter actions fit at 320 × 568 across 16 forms, including Admin users and a selected portfolio. Searching fund holdings retained the chosen sector. Returning from stock details restored the same expanded volume row, descending sort and scroll offset.
- **Journeys 11–15** — panned the 45-session matrix, scrolled vertically, checked sticky table styles, opened a stock list, dismissed it with Escape and verified that the last visible dashboard row cleared the navigation bar. All eight desktop window links preserved mode, search and sort with one window value. The phone sheet selected 30 sessions in combined mode.
- **Journeys 16–18** — viewed simulated processing, failed and completed import records, opened a checkpoint log and expanded a completed job. Browser back and forward restored the expected filtered and reset pages.
- **Journeys 19–21** — resized to 844 × 390 landscape and checked the bar, sidebar and scroll lock. A reduced 390 × 480 viewport kept filter actions visible. Desktop checks included inline filters, chart rendering, the matrix, pinned cells, CSV and Excel-format downloads. Dashboard CSV exports for desktop and mobile were byte-identical for the same sample data.

### Limits of verification

The browser used local Laravel responses, compiled assets and isolated in-memory SQLite fixtures. Test data was dated 21 December 2026. External requests and queues were simulated. No live import, scraper, payment, subscription change or production deployment was performed. Android Chrome, iOS Safari, physical device safe areas and a real virtual keyboard remain unverified. Resizing only approximates keyboard and rotation behavior. Width checks and targeted screenshots cannot establish that every control, dataset, permission combination or desktop workflow is free of visual or functional defects. The results do not measure performance on low-end hardware or a slow mobile connection.

## Rollback

The branch contains earlier uncommitted work, including the pullback scanner. The [UI rollback patch](rollback.patch) reverses only the source, configuration and test changes from this redesign. It was checked against the final working files and applied in an isolated Git index. The result matched the pre-redesign source snapshot. The patch preserves existing whitespace in that snapshot.

Save any subsequent changes first. From the project root run the check below. Stop if the check fails and reconcile any intervening edits before applying.

```powershell
git apply --check --whitespace=nowarn docs/algodhara/rollback.patch
```

After a successful check run the following commands, stopping on any error.

```powershell
git apply --whitespace=nowarn docs/algodhara/rollback.patch
npm run build
php vendor/bin/phpunit --no-progress
```

Rebuilding regenerates the versioned assets and manifest. The patch leaves screenshots and this report available for comparison. No database rollback is involved.
