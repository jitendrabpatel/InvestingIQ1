@extends('layouts.app')

@section('title', 'User Guide - InvestingIQ')

@php
    // Glossary rows: [term, short definition]. Kept here so the list stays easy to extend.
    $glossary = [
        ['pp (percentage points)', 'The plain difference between two percentages. If a fund held 0% of a stock last month and 2.41% this month, that is a change of <strong>+2.41 pp</strong> — not "241%". Used everywhere a weight or share changes.'],
        ['LTP', 'Last Traded Price — the most recent price of the stock in that snapshot.'],
        ['% Change', 'The move in price versus the previous close, in percent.'],
        ['52-week high', 'A price at or above the stock\'s highest level in the past year. The 52-week-high list is every stock that touched a new one-year high that day.'],
        ['New vs Continuing', 'On the 52-week-high list, <strong>New</strong> means the stock was not on yesterday\'s list; <strong>Continuing</strong> means it was.'],
        ['Consecutive streak (days)', 'How many trading days in a row the stock has stayed on the 52-week-high list. A longer streak signals sustained momentum.'],
        ['30-day appearances', 'How many of the last 30 trading days the stock appeared on the 52-week-high list (shown as x/30).'],
        ['Volume gainer', 'A stock trading far more shares than usual — a sign of unusual interest. The list is wider than NSE\'s own 25-stock widget.'],
        ['1W / 2W spurt (×)', 'How many times the current volume is versus the rolling 5-day (1W) and 10-day (2W) average. "3.0×" means three times the normal volume.'],
        ['Confidence ★ / ★★ / ★★★', 'How many scans during the day confirmed the volume spurt. More stars = seen more often = more reliable.'],
        ['Turnover', 'The rupee value traded (price × shares). Often shown in lakh (L) or crore (Cr).'],
        ['Confluence', 'When two signals line up on the same stock the same day — for example a fresh 52-week high <em>and</em> a volume spurt. Usually the strongest setups.'],
        ['Re-emergence / base', 'A stock that dropped off the 52-week-high list, went quiet (built a "base"), and then returned after a gap. The gap length is shown.'],
        ['Breakout candidate', 'A stock the Breakout Scanner flags as near a technical breakout, with a ready-made entry, stop-loss and target.'],
        ['Stop-loss (SL)', 'The price at which you would exit to cap a loss. The tools derive it from a recent swing low or an ATR (volatility) band.'],
        ['2R target', 'A target set at twice the risk. If your risk (entry minus stop) is ₹10, the 2R target is ₹20 above entry.'],
        ['Scheme', 'A single mutual-fund product, e.g. "Motilal Oswal Midcap Fund-Reg(G)".'],
        ['AMC / fund house', 'The company that runs the schemes, e.g. "Motilal Oswal Mutual Fund". One fund house runs many schemes.'],
        ['Scheme category', 'The type of a scheme, e.g. "Midcap", "Flexi Cap", "Value / Contra". Filtering by category narrows every mutual-fund view, including the Fund house activity pop-up.'],
        ['Market category / Main Board', 'How the stock itself is classified on the exchange (Main Board, SME, etc.). "Main Board" is the default view.'],
        ['Portfolio weight %', 'How large a stock is inside one scheme\'s portfolio. A 2.41% weight means the stock is 2.41% of that scheme\'s money.'],
        ['Net weight change (pp)', 'Across every scheme shown, the sum of each scheme\'s weight change in the stock. Positive = funds added weight overall; negative = they trimmed it.'],
        ['New entry / Exit', 'A scheme that started holding the stock this month (entry) or stopped holding it (exit).'],
        ['Units', 'The actual number of shares a scheme holds. "Units +1,71,658" means it added 171,658 shares — a real purchase, separate from the weight change.'],
        ['Value (Cr)', 'The rupee value of a holding, in crore (1 crore = 10 million).'],
        ['Buying / Selling (fund flows)', 'A scheme counts as buying or selling by whether its weight in the stock rose or fell between the two months — exactly as the table shows.'],
    ];
@endphp

@section('content')
<article class="mx-auto max-w-4xl space-y-6">

    <header class="glass-panel rounded-3xl border border-indigo-200 bg-gradient-to-r from-indigo-50/80 via-white to-white p-6 dark:border-indigo-500/30 dark:from-indigo-950/40 dark:via-slate-900 dark:to-slate-900">
        <div class="inline-flex items-center gap-2 rounded-full border border-indigo-500/20 bg-indigo-500/10 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-300">
            <x-ui.icon name="help" class="h-4 w-4" /> User Guide
        </div>
        <h1 class="mt-2 text-2xl font-black tracking-tight text-slate-900 dark:text-white">How to use InvestingIQ</h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600 dark:text-slate-300">
            A plain-language guide to every screen, and a glossary that explains the terms you will see — like
            <strong>pp</strong>, <strong>streak</strong>, <strong>spurt</strong> and <strong>net weight change</strong>.
            Jump to a section below, or scroll through.
        </p>
    </header>

    <div class="rounded-2xl border border-amber-400/50 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" role="note">
        <strong>Please remember:</strong> InvestingIQ is an information and education portal. Its data and AI summaries can be
        incomplete, delayed or wrong, and are <strong>not investment advice</strong>. Always verify important numbers with the
        original exchange or filing before you act. See the <a href="{{ route('terms.show') }}" class="font-semibold underline">full terms</a>.
    </div>

    {{-- Quick navigation --}}
    <nav class="glass-card rounded-2xl p-4" aria-label="Guide contents">
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">On this page</h2>
        <div class="mt-3 grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            @foreach([
                '#start' => 'Getting started & plans',
                '#market' => 'Market screens',
                '#mutual-funds' => 'Mutual fund screens',
                '#investments' => 'Your watchlists, portfolio & journal',
                '#tools' => 'Risk Calculator & Simulation Lab',
                '#account' => 'Account, pricing & support',
                '#glossary' => 'Glossary of terms (pp, etc.)',
            ] as $anchor => $label)
                <a href="{{ $anchor }}" class="flex items-center gap-2 font-semibold text-indigo-700 hover:underline dark:text-indigo-300">
                    <span class="text-slate-400">→</span> {{ $label }}
                </a>
            @endforeach
            @if(auth()->user()?->isAdmin())
                <a href="#admin" class="flex items-center gap-2 font-semibold text-rose-700 hover:underline dark:text-rose-300">
                    <span class="text-slate-400">→</span> Admin tools (data & auto-updates)
                </a>
            @endif
        </div>
    </nav>

    {{-- ========================= GETTING STARTED ========================= --}}
    <section id="start" class="glass-panel scroll-mt-24 space-y-3 rounded-2xl p-5">
        <h2 class="text-lg font-black text-slate-900 dark:text-white">Getting started &amp; plans</h2>
        <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">
            Create an account, or sign in, from the top-right of any page. The first time you visit you accept the terms of
            use once. Some screens are free; others open up as you move to a paid plan.
        </p>
        <ul class="list-disc space-y-1.5 pl-5 text-sm text-slate-700 dark:text-slate-300">
            <li><strong>Free / Guest</strong> — browse the basics and the Risk Calculator.</li>
            <li><strong>Stocks and Stocks + Mutual Funds</strong> are available monthly. A locked screen always shows what it needs and a link to <a href="{{ route('pricing.index') }}" class="font-semibold text-indigo-600 underline dark:text-indigo-300">Pricing &amp; Plans</a>.</li>
            <li>Open the menu (left on desktop, bottom bar on phones) to reach any facility. Use the <strong>search</strong> box to jump straight to a stock or a page.</li>
        </ul>
    </section>

    {{-- ========================= MARKET SCREENS ========================= --}}
    <section id="market" class="scroll-mt-24 space-y-4">
        <h2 class="text-lg font-black text-slate-900 dark:text-white">Market screens</h2>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="trend" class="text-indigo-500" /> Momentum Dashboard</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Your daily overview: how many stocks hit a 52-week high today, which are new versus continuing, the top momentum streaks, and the day'''s leading volume gainers. Start here each day to see the market'''s pulse.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="bars" class="text-indigo-500" /> Volume Gainers</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Stocks trading on unusually high volume. It compares today against rolling <strong>5-day (1W)</strong> and <strong>10-day (2W)</strong> average volumes and lists every spurt, not just the top 25. Columns show the spurt multiple (e.g. 3.0×), turnover and a <strong>confidence</strong> star rating. Sort by spurt to find the day'''s biggest surges.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="grid" class="text-indigo-500" /> Date Matrix</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">A calendar grid: each column is a trading day, and a mark shows every day a stock appeared on the 52-week-high list. Use it to spot stocks appearing again and again, and <strong>confluence</strong> days where a strong streak meets a big volume surge. Click a stock to highlight all its appearances.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="refresh" class="text-indigo-500" /> Re-Emergence</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Finds stocks that dropped off the 52-week-high list, went quiet for a while (building a "base"), and have now returned. It shows the gap between appearances, which can mark a fresh breakout after a rest.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="target" class="text-indigo-500" /> Breakout Scanner</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Technical setups near a breakout, each with a suggested entry, a <strong>stop-loss</strong> and a <strong>2R target</strong>. Pick an earlier date to review how that day'''s setups played out — stopped out, target hit, or still open. These are illustrations for study, not advice.</p>
        </div>
    </section>

    {{-- ========================= MUTUAL FUNDS ========================= --}}
    <section id="mutual-funds" class="scroll-mt-24 space-y-4">
        <h2 class="text-lg font-black text-slate-900 dark:text-white">Mutual fund screens</h2>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="pie" class="text-indigo-500" /> MF Trends</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Shows how mutual funds are shifting their holdings month to month. Each column is a month, and the figure is the average change in portfolio weight versus the month before. <strong>Click any value</strong> to open <em>Fund house activity</em>, which lists the schemes and fund houses that bought or sold that stock.</p>
            <div class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                <strong>Reading "Fund house activity":</strong> <strong>Net weight change</strong> is in <strong>pp</strong> (percentage points of portfolio weight). <strong>Units</strong> is the actual shares added or sold. Any filter you set on the page — <strong>category</strong>, <strong>fund house</strong> or <strong>scheme</strong> — also applies inside the pop-up, so if you see only one fund, check whether a filter is narrowing the view.
            </div>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="flow" class="text-indigo-500" /> Fund Flow Tracker</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">A focused view of what fund managers are actually buying and selling. Choose fund houses and categories to build a basket, then see which stocks that group raised or cut, grouped by scheme category. Useful for following "smart money".</p>
        </div>
    </section>

    {{-- ========================= MY INVESTMENTS ========================= --}}
    <section id="investments" class="scroll-mt-24 space-y-4">
        <h2 class="text-lg font-black text-slate-900 dark:text-white">Your watchlists, portfolio &amp; journal</h2>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="star" class="text-indigo-500" /> Watchlists</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Save the stocks you want to follow into named lists, so the screens and alerts you care about stay one tap away.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="briefcase" class="text-indigo-500" /> Portfolio</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Track your actual holdings and their value. You can add holdings by hand, or connect a supported broker to pull them in. Automatic tracking follows your plan’s holding limit.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="text-base font-extrabold text-slate-900 dark:text-white">360° stock reports</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Use the 360° report link in a watchlist, select a portfolio stock or find a symbol in search. You can open {{ \App\Services\Insights\DailyStockReports::LIMIT }} different stocks per account each day. Reopening or refreshing the same stock uses no extra slot. The count resets at midnight IST. Automatic portfolio updates and monthly company analysis reports have separate limits.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="book" class="text-indigo-500" /> Trade Journal</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Record your trades — entry, exit, reason and outcome — to review what works over time. Higher plans let you export the journal.</p>
        </div>
    </section>

    {{-- ========================= TOOLS ========================= --}}
    <section id="tools" class="scroll-mt-24 space-y-4">
        <h2 class="text-lg font-black text-slate-900 dark:text-white">Tools</h2>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="calculator" class="text-indigo-500" /> Risk Calculator</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Work out position size before a trade. Enter your capital, the risk you will accept (as a %), your entry and your stop-loss, and it tells you how many shares keep the loss within your limit, plus a 2R target. You can load a ready plan from a Breakout Scanner setup.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="flask" class="text-indigo-500" /> Simulation Lab</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Back-test a momentum strategy over past data to see how it would have behaved. Results are model scenarios only — past performance does not guarantee future results.</p>
        </div>
    </section>

    {{-- ========================= ACCOUNT ========================= --}}
    <section id="account" class="scroll-mt-24 space-y-4">
        <h2 class="text-lg font-black text-slate-900 dark:text-white">Account, pricing &amp; support</h2>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="user" class="text-indigo-500" /> My Profile &amp; settings</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Manage your name, email and mobile, password and sign-in security (including passkeys), and your display preferences. For security, your account is limited to one active device at a time.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="tag" class="text-indigo-500" /> Pricing &amp; Plans</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Compare tiers and what each unlocks, and upgrade. Payments are handled securely through the gateway; your receipts are saved to your account.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="mail" class="text-indigo-500" /> Contact Us</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Report a data error, a complaint, a suggestion or feedback. You get a reference number and can track the reply.</p>
        </div>
    </section>

    {{-- ========================= ADMIN (admins only) ========================= --}}
    @if(auth()->user()?->isAdmin())
    <section id="admin" class="scroll-mt-24 space-y-4">
        <div class="flex items-center gap-2">
            <h2 class="text-lg font-black text-slate-900 dark:text-white">Admin tools</h2>
            <span class="rounded-full bg-rose-500/10 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-rose-600 dark:text-rose-300">Admins only</span>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="upload" class="text-rose-500" /> Data Imports</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Upload and download data month- or date-wise: mutual-fund holdings, 52-week highs and volume gainers. Large files upload in resumable chunks so they don'''t time out. When an import finishes, MF Trends and the Fund Flow Tracker refresh by themselves. Import limits are set here too, not in server files.</p>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="archive" class="text-rose-500" /> Data Archives &amp; live refresh</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">Inspect date-wise snapshots and raw NSE feeds. The <strong>Update 52W + Volume</strong> button pulls the current 52-week-high and volume-gainer lists from NSE and updates today on demand (symbols already stored are kept). You can also upload files for a missed day.</p>
            <div class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                <strong>Automatic intraday updates:</strong> the server also refreshes 52-week highs and volume gainers three times each trading day (about <strong>11:30, 14:00 and 15:45 IST</strong>). It needs the server cron running and the server to reach NSE; set <code>NSE_INTRADAY_SCHEDULE=false</code> to turn it off. Check <strong>System Health</strong> to confirm the scheduler is alive.
            </div>
        </div>

        <div class="glass-card space-y-2 rounded-2xl p-5">
            <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900 dark:text-white"><x-ui.icon name="cog" class="text-rose-500" /> Other admin panels</h3>
            <p class="text-sm leading-relaxed text-slate-700 dark:text-slate-300"><strong>Admin Panel</strong> (subscriptions, revenue, users), <strong>Create Users</strong>, <strong>Feature Access</strong> (switch any feature on or off per plan), <strong>Payments</strong>, <strong>Compliance</strong>, <strong>Support Desk</strong>, <strong>System Settings</strong> (email, API keys) and <strong>System Health</strong> (cron, queue and sync status).</p>
        </div>
    </section>
    @endif

    {{-- ========================= GLOSSARY ========================= --}}
    <section id="glossary" class="glass-panel scroll-mt-24 space-y-4 rounded-2xl p-5">
        <h2 class="text-lg font-black text-slate-900 dark:text-white">Glossary of terms</h2>
        <p class="text-sm text-slate-600 dark:text-slate-300">The words and shorthand you will meet across the screens.</p>
        <dl class="divide-y divide-slate-200 dark:divide-slate-800">
            @foreach($glossary as [$term, $definition])
                <div class="grid grid-cols-1 gap-1 py-3 sm:grid-cols-[13rem_1fr] sm:gap-4">
                    <dt class="text-sm font-bold text-slate-900 dark:text-white">{{ $term }}</dt>
                    <dd class="text-sm leading-relaxed text-slate-700 dark:text-slate-300">{!! $definition !!}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <p class="pb-4 text-center text-xs text-slate-500 dark:text-slate-400">
        Something unclear or missing? <a href="{{ route('contact.create') }}" class="font-semibold text-indigo-600 underline dark:text-indigo-300">Tell us through Contact Us</a> and we'''ll improve this guide.
    </p>

</article>
@endsection
