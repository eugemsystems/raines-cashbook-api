<?php

return [

    // The report types a user can ask for (docs §9.1).
    'types' => ['all_entries', 'day_wise', 'contact_wise', 'category_wise', 'payment_mode_wise'],

    // A report larger than this is refused: narrow the filters. (Larger ones will run on the queue in a later phase.)
    'max_rows' => (int) env('REPORTS_MAX_ROWS', 20000),

    // Generated files are deleted this many days after creation; a download link lives 15 minutes.
    'retention_days' => (int) env('REPORTS_RETENTION_DAYS', 7),
    'link_minutes' => 15,

    // Which plan feature gates which format. CSV is always allowed.

    // Imports (docs §9.2)
    'import' => [
        'max_bytes' => (int) env('IMPORT_MAX_BYTES', 10 * 1024 * 1024),
        'default_max_rows' => (int) env('IMPORT_MAX_ROWS', 100000),
        'chunk' => 500,
    ],
];
