# Data imports and the monthly holdings download

## Moving data from localhost to the live portal

1. On localhost: **Admin > Data Imports > Download CSV**. Pick a month (mutual fund holdings, or any dataset) or a date range (52-week highs, volume gainers, price history).
2. On the live portal: **Admin > Data Imports > Upload a CSV**, choose the same data type and the file.
3. Watch the card until it says COMPLETED. You may close the page once the upload has finished.

Rules:

- Do not open and save the CSV in Excel before uploading.
- Rows are matched on symbol, scheme and date, not on database ids. Uploading a file twice updates the same rows.
- Nothing is deleted by an upload.
- Every row is checked before anything is written. If more than 20% of rows are unreadable (`IMPORT_MAX_ERROR_RATIO`), nothing is written. Otherwise the good rows are written and the others are listed in the error report, which you can correct and upload.
- Only one import runs at a time.

Transferred: mutual fund holdings, 52-week highs, volume gainers, OHLCV price history. Stocks named in a file but missing on the target are created.
MF Trends and Fund Flow Tracker compare a month with the one before, so upload at least two months in a row (the default view compares four). With one month, MF Trends lists that month's holdings. Both pages update by themselves when an import completes; no command is needed.
Rebuilt on the target: fund flows and MF Trends caches (holdings), daily summaries and archive entries (52-week highs, volume gainers).
Not transferred: users, payments, settings, momentum scores, pattern matches, trade setups, archive raw files.

Admin > Data Archives still imports a single NSE day file (JSON, CSV or Excel).

SQL dumps are not accepted by the web page. To restore a full dump on the host, use SSH: `mysql -u USER -p DATABASE < dump.sql`.

## Monthly holdings download

**Run now** on Data Imports, or the button on MF Trends. It also runs on the 12th and 18th at 02:00 IST (`MF_SYNC_SCHEDULE=false` turns that off).

- Each scheme is one checkpoint row (`mf_sync_items`). A stopped run continues with the schemes not yet done.
- A temporary failure is retried after 30, 60 and 120 seconds, 4 attempts in all. A 4xx answer (except 408, 425, 429) is not retried.
- Failed schemes are listed with the reason; **Retry failed schemes** runs only those.
- If the source lists less than half the stocks already stored for a scheme's month, the stored ones are kept and the scheme is marked failed.
- Raw answers are kept compressed in `storage/app/private/mf-sync/raw/` for 30 days.

## Measured (2026-12-20, developer PC, PHP limits 2 MB upload / 128 MB memory, SQLite)

A 165 MB holdings file (923,250 rows): upload 25 s locally in 2 MB pieces; checking and writing about 6 to 8 minutes; final rebuild of 738,600 flow rows about 4 minutes in one process; download of the same data 16 s. It included a dropped upload, a repeated piece and a killed queue worker. All rows reconciled. SQLite reported "database is locked" when a status request and the worker wrote together; the job retried. Speed and limits on Hostinger have not been measured: try one month first.

The same file on a temporary MariaDB 10.4.32 (`max_allowed_packet` 1 MB, 128 MB buffer pool): upload 10 s; checking, writing and final rebuild 282 s; download 26 s. It included the dropped upload, repeated piece and killed worker. 923,250 rows stored, 738,600 flow rows, no failed jobs.

Real source (2026-12-20): three tracked schemes downloaded and parsed (November 2026, 50 to 78 stocks each; the database writes were rolled back), about 2.8 s per scheme. 1,228 schemes are tracked and the catalog lists 1,031 more to check, so expect the first full run to take about 2 hours or more.

## Deploying on Hostinger

1. Back up the database first (hPanel > Databases > Backups, or `mysqldump`).
2. Upload the code, including `public/build` (run `npm run build` first). Do not deploy while queued jobs are running.
3. `php artisan migrate --path=database/migrations/2026_12_20_000001_generalise_data_imports_and_add_mf_sync_runs.php`
   (or `php artisan migrate` to apply every pending migration after reviewing them).
4. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
5. `.env`: `QUEUE_CONNECTION=database`.
6. One cron job, every minute (hPanel > Advanced > Cron Jobs):
   `cd /home/USER/domains/DOMAIN/laravel && php artisan schedule:run >> /dev/null 2>&1`
   It runs the queue worker, the recovery check (`imports:tick`, every 5 minutes) and the monthly download. No permanent worker or Redis is needed.

Without cron the app works the queue after page visits, which is much slower for large files.

Limits are set in **Admin > System Settings > Data imports**: upload piece size (5 MB, lowered automatically to PHP's upload limit), largest file (1024 MB) and rows written per step (1000, at most 2000). No `.env` edit is needed. A saved value replaces `IMPORT_CHUNK_BYTES`, `IMPORT_MAX_FILE_BYTES` or `IMPORT_BATCH_ROWS`; an empty field uses `.env` or the default.

## When something goes wrong

| What you see | What to do |
|---|---|
| Upload stopped | Choose the same file and press Upload. |
| FAILED, with a reason | Fix the cause, then **Retry from last checkpoint**. |
| No checkpoint for several minutes | `imports:tick` queues the step again (after 5 minutes; 35 for the final rebuild). Check that cron is running on Admin > System Health. |
| Jobs waiting although cron runs | A killed queue worker can hold the scheduler's overlap lock for up to 35 minutes. `php artisan schedule:clear-cache` releases it. |
| Uploaded file removed | Failed or paused imports keep their file for 7 days; upload again. |

**Cancel** stops an import but does not undo rows already written. To undo an import, restore the backup.
A holdings or daily import is visible to users batch by batch while it runs; cached MF Trends views are rebuilt at the end. There is no staging copy.

## Rollback

`php artisan migrate:rollback --path=database/migrations/2026_12_20_000001_generalise_data_imports_and_add_mf_sync_runs.php` drops only `data_imports`, `data_import_errors`, `mf_sync_runs` and `mf_sync_items`. Then deploy the previous code.

## Left over

The earlier "recovery CSV" uploader on System Health was removed on 2026-12-20; Data Imports replaces it. A database that already ran its migration keeps the unused `mutual_fund_recovery_imports` table.

## Later, on a VPS

Run a permanent `queue:work` under a process manager (the jobs need no change), and consider a staging table per dataset if users must never see a half-loaded month.

## Audit and causes (2026-12-20)

| Feature | Found | Problem | Done |
|---|---|---|---|
| Bulk upload | Daily NSE file import (5 MB cap), CLI CSV commands, an unfinished holdings-only "recovery" uploader | Holdings only, 100 MB cap | New manager for four datasets, reusing the recovery uploader's approach |
| Chunk upload, progress | In the recovery uploader only | 1 MB pieces, no checksum, pause, cancel or retry | Added |
| Background processing | Database queue, scheduler, web fallback | Fine | Reused |
| Monthly scraper | `MutualFundHoldingsSyncService`, job batch of 15 schemes per job | See below | Same fetch and store code, per-scheme checkpoints |
| Retry, resume | 3 immediate HTTP retries | Failed schemes only counted | Backoff, failed list, retry |
| Duplicate prevention | Unique keys on all four tables, upserts | Recovery CSV carried `stock_id`, which differs between servers | Match on symbol |

Why the scraper appeared stuck:

1. Confirmed in the framework code: a batch with one failed job is never marked finished. The page showed "running" and the button returned the same batch for up to a day.
2. Likely, from reading the code: the final rebuild ran inside the last download job; a job of 15 slow schemes could run for many minutes; a job the host killed was not picked up again for about 30 minutes and then failed.

## Files

Created: `config/imports.php`; `app/Services/Imports/`; `app/Services/MutualFundSyncRunner.php`; `DataImportController`, `DataExportController`; jobs `AssembleDataImport`, `ProcessDataImportChunk`, `FinalizeDataImport`, `RunMutualFundSync`, `FinishMutualFundSync`; models `DataImport`, `MfSyncRun`, `MfSyncItem`; commands `imports:tick`, `mutual-funds:sync-holdings`; two exceptions; the `admin/imports` view; migration `2026_12_20_000001`; `tests/Feature/DataImportTest.php`.

Modified: `MutualFundHoldingsSyncService`, `MutualFundSyncController`, the two old sync jobs (now hand over to the new runner), `routes/web.php`, `routes/console.php`, `config/modules.php`, the MF Trends view, `MutualFundHoldingsSyncTest`, `public/build`.

## Not tested

A full download run against the real Rupeevest source (only three schemes and the catalog were tried), clicking through the page in a browser, Hostinger, and Hostinger's MySQL version.
