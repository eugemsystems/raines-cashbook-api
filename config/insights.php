<?php

return [
    // Email the owner and admins when a warning or critical alert is raised.
    'notify' => true,

    // Forecast: trailing history used for the unscheduled projection, and the minimum before it is trusted.
    'history_days' => 180,
    'min_history_days' => 28,
    'min_entries' => 10,

    // Anomaly detectors.
    'anomalies' => [
        'lookback_days' => 2,          // entries created in this window are examined by the nightly scan
        'duplicate_window_days' => 3,  // same amount (and contact) within this many days
        'spend_min_history' => 8,      // entries in the category before "unusual spend" is judged
        'spend_z' => 3.0,
        'large_cashout_share' => 0.5,  // a cash-out this share of the account balance (or more)
        'large_cashout_min_minor' => 10000,
        'bulk_entries' => 5,           // an employee adding this many entries after hours or on a weekend in a day
        'after_hours' => [22, 6],      // from 22:00 to 06:00 (business time) counts as after hours
        'fx_deviation' => 0.2,
        'overdue_recurring_days' => 3,
        'round_unit_minor' => 100000,   // an exact multiple of this (1 000.00 in a 2-decimal currency)...
        'round_min_minor' => 100000,
        'round_count' => 3,             // ...three or more times within a month
    ],
];
