<?php

/**
 * How many portfolio stocks are kept up to date (daily scan, Refresh 360° and
 * other portfolio updates) for each plan. Individual 360° reports have
 * a separate daily allowance shared across all entry points.
 *
 * Keys are the Feature Access user categories.
 */
return [
    'tracked_stock_limits' => [
        'free' => 20,
        'trial' => 40,
        'starter' => 40,
        'pro' => 60,
        'elite' => 80,
    ],

    /*
    | Admins are never limited by plan; this only bounds how much one scan does.
    */
    'admin_tracked_stock_limit' => 200,

    /*
    | The plan to suggest when a user hits their limit.
    */
    'upgrade_path' => [
        'free' => 'PRO',
        'trial' => 'PRO',
        'starter' => 'PRO',
        'pro' => 'ELITE',
    ],
];
