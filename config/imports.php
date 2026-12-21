<?php

return [

    // Upload piece size. Automatically lowered to fit PHP's upload_max_filesize / post_max_size.
    'chunk_bytes' => (int) env('IMPORT_CHUNK_BYTES', 5 * 1024 * 1024),

    'max_file_bytes' => (int) env('IMPORT_MAX_FILE_BYTES', 1024 * 1024 * 1024),

    // Rows written per queued job (one transaction each).
    'batch_rows' => (int) env('IMPORT_BATCH_ROWS', 1000),

    // A file with a larger share of unreadable rows than this is rejected before anything is written.
    'max_error_ratio' => (float) env('IMPORT_MAX_ERROR_RATIO', 0.2),

    // Unreadable rows kept for the error report.
    'max_stored_errors' => 10000,

    // Seconds without activity before a queued step is queued again.
    'stale_seconds' => 300,

    // Abandoned uploads are cancelled after this many hours; files of failed imports are kept for this many days.
    'upload_expiry_hours' => 24,
    'failed_retention_days' => 7,

    'mf_sync' => [
        // Seconds one queued job spends downloading before handing over to the next job.
        'job_seconds' => (int) env('MF_SYNC_JOB_SECONDS', 40),
        'request_delay_ms' => (int) env('MF_SYNC_DELAY_MS', 250),
        'max_attempts' => (int) env('MF_SYNC_MAX_ATTEMPTS', 4),
        'backoff_seconds' => (int) env('MF_SYNC_BACKOFF_SECONDS', 30),
        'raw_retention_days' => 30,
        // Run automatically on the 12th and 18th of each month, after funds disclose their portfolios.
        'schedule' => (bool) env('MF_SYNC_SCHEDULE', true),
    ],

    'nse_intraday' => [
        // Auto-refresh 52-week highs and volume gainers three times during each trading day (11:30,
        // 14:00 and 15:45 IST). Needs the server cron to be running, and the server to reach NSE.
        // Set NSE_INTRADAY_SCHEDULE=false to turn the automatic runs off; the manual admin button and
        // the `nse:intraday-update` command still work either way.
        'schedule' => (bool) env('NSE_INTRADAY_SCHEDULE', true),
    ],

];
