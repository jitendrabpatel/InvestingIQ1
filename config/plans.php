<?php

use App\Services\Insights\DailyStockReports;

/**
 * Subscription packages: the one place prices, report allowances and the feature comparison live. The
 * pricing page, the home page, checkout and the admin dashboard all read from here. Prices are in
 * rupees and exclude GST.
 *
 * SEBI: every plan sells data, analytics, tools and education. None sells recommendations, tips,
 * trade setups or target prices (that needs Research Analyst registration; see config/compliance.php),
 * and none includes raw data downloads.
 */
return [
    'trial_days' => 7,

    'gst_rate' => 0.18,

    // Company analysis reports a user may open in a calendar month. Re-opening one already opened that
    // month is free; the count resets on the 1st.
    'company_reports' => [
        'trial' => 3,
        'STARTER' => 5,
        'PRO' => 10,
        'ELITE' => 30,
    ],

    // Retain historical prices for active subscriptions and reporting only.
    'legacy' => [
        'STARTER' => ['name' => 'Starter (legacy)', 'monthly' => 500, 'annual' => 4999],
        'PRO' => ['annual' => 9999],
        'ELITE' => ['annual' => 19999],
    ],

    'plans' => [
        'PRO' => [
            'name' => 'Stocks',
            'tagline' => 'Track stock momentum, screen breakouts and manage your portfolio.',
            'monthly' => 1000,
            'popular' => false,
            'highlights' => [
                '52-week highs, volume gainers and breakout scanners',
                '60-day Date Matrix and 5, 10 and 15-session Re-Emergence',
                'Watchlists, portfolio tools and trade journal',
                '10 company analysis reports a month',
            ],
        ],
        'ELITE' => [
            'name' => 'Stocks + Mutual Funds',
            'tagline' => 'All stock tools plus mutual fund holdings and trading trends.',
            'monthly' => 2000,
            'popular' => true,
            'highlights' => [
                'All Stocks features',
                'MF Trends with up to 12 months of holdings and all filters',
                'Full Fund Flow Tracker and fund activity on watchlists',
                '30 company analysis reports a month',
            ],
        ],
    ],

    // Comparison columns follow the order of the two available plans.
    'features' => [
        ['Daily 52-week high list (Momentum Dashboard)', true, true],
        ['Volume Gainers', true, true],
        ['Date Matrix', '60 days', '60 days'],
        ['Re-Emergence', '5 / 10 / 15 sessions', '5 / 10 / 15 sessions'],
        ['MF Trends: 12 months of fund holding changes with every filter', false, true],
        ['Fund Flow Tracker: unusual activity, new entries & exits, sector shifts', false, true],
        ['Fund Flow Tracker: fund-house baskets, accumulation streaks, ownership breadth, sector drill-downs', false, true],
        ['Mutual-fund activity on your watchlists', false, true],
        ['Breakout Scanner (trend, volume & liquidity data)', true, true],
        ['Company analysis reports (financials, forensic checks, annual reports and calls)', '10 a month', '30 a month'],
        ['Portfolio manager, watchlists and 360° reports for '.DailyStockReports::LIMIT.' stocks a day', true, true],
        ['Risk & position-size calculator', true, true],
        ['Trade journal', 'unlimited', 'unlimited'],
        ['Priority support', false, true],
    ],
];
