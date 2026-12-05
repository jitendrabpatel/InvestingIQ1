# Production Readiness Review

Review date: 2026-12-05. This is a repository and local-development review only. Production hosts, secrets, databases, traffic, backups, monitoring systems, and deployment procedures were not accessed. This report does not certify the live service.

## Readiness summary

**Status: Not ready to certify from the evidence available.** Several deployment gates are unresolved, including the production schema's migration state, backup/restore evidence, monitoring and rollback procedures, PHP runtime alignment, and deployment CA configuration. No production operation was performed.

## Checks

| Area | Evidence in this review | Status / action |
| --- | --- | --- |
| Application and PHP runtime | Local checkout is Laravel; project instructions require PHP 8.5.13. System/XAMPP PHP is 8.2.12; local Composer platform requirements require PHP >=8.4.1. A project-local PHP 8.5.13 executable is available. | **Open:** confirm CLI, web/FPM, scheduler, and worker runtimes match supported requirements in deployment. |
| Environment and secrets | Local `.env` reports `APP_ENV=local` and a loopback MariaDB host. Production environment values were not read. `.env` was not modified or included in audit output. | **Unverified:** inspect production configuration through the authorized secret-management/deployment process; do not copy local values. |
| Database and migrations | The three pending local migrations were reviewed, a user-only local backup was created, and all three were applied. Schema, foreign keys, and migration ledger were verified; 15 user rows remain and the journal was empty. Production's schema and ledger were not accessed. | **Local verified; production unknown:** confirm the production migration ledger and rehearse against staging before planning any rollout. |
| Backups and disaster recovery | A protected pre-migration local SQL dump was created at `D:\AlgoDhara\backups\InvestingIQ1\investingiq-before-migrations-20261205.sql` (SHA-256 `DA25116D983BF2B8D00F1425B38B2848BF2AB3CE49A8ABE575DAD4CB64AEE9ED`). No recurring backup job, retention policy, restore drill, or recovery-time objective was verified. | **Partially verified:** the local migration has a backup; production backup ownership, retention, encryption, restore testing, and recovery objectives remain unverified. |
| Security configuration | `NseScraperService` now validates TLS certificates. Project-local PHP and Herd PHP use curl.se's Mozilla CA bundle; verification-enabled HEAD requests completed TLS and NSE returned HTTP 403. The running Herd server started after its `php.ini` update. Local auth, CSRF, ownership, payment verification, upload, and escaping controls were inspected statically. | **Partially verified:** configure/validate the PHP CA store or `NSE_CA_BUNDLE` in deployment. Static inspection is not a penetration test. |
| Logging and error monitoring | Application logging/error-monitoring configuration was not validated against a production host or monitoring account. | **Unverified:** confirm actionable exception reporting, retention, redaction, and alert ownership without logging credentials or personal data unnecessarily. |
| External API monitoring | Provider paths and cadences were reviewed statically; no external calls, credentials, quotas, commercial terms, or uptime checks were tested. | **Unverified:** validate entitlement, licensing, timeout/retry behavior, freshness labels, and provider failure alerts. |
| Queue and scheduler | Local configuration uses database-backed cache and queue. Scheduler definitions were inspected, but no production worker or scheduler was observed. | **Unverified:** confirm worker supervision, retry/dead-letter handling, scheduler single-run locking, and queue age alerts in the deployed environment. |
| Performance and capacity | Local MF Trends warm-up timing and focused SQLite tests are recorded in `PERFORMANCE_AUDIT.md`. No production-like MariaDB `EXPLAIN`, concurrency/load, or capacity test was performed. | **Open:** run representative non-production query plans and load tests before sizing or changing infrastructure. |
| Deployment and rollback | No verified deployment runbook, release artifact, migration ordering, or tested rollback procedure was available in the reviewed evidence. | **Unverified:** prepare a release/rollback runbook and rehearse it against staging with backups and migration compatibility checks. |
| User-facing data disclosure | Financial and data-quality audits document raw-price, end-of-day, cached, and monthly MF Trends limitations. | **Follow-up:** confirm disclosures appear at the affected production surfaces and match actual provider entitlements/freshness. |

## Required gates before a production release

1. Test the exact release and migrations on a recent, sanitized staging copy; preserve a verified pre-release backup and test restoration.
2. Resolve the PHP runtime mismatch and confirm web, CLI, scheduler, and queue workers all run a supported PHP version.
3. Confirm trusted CA configuration (PHP system store or `NSE_CA_BUNDLE`) in all deployment environments; TLS validation is enabled in code.
4. Confirm production's migration ledger; review lock time, data handling, compatibility, and rollback limits before scheduling any production migration.
5. Confirm provider licensing, quotas, freshness semantics, health monitoring, log redaction, queue supervision, and operational alerts.
6. Record staging query plans, representative load results, deployment steps, rollback triggers, and named operational owners.

## Limits

- The live application was not accessed and no production database or server was queried.
- No credentials, payment accounts, provider accounts, backups, or monitoring dashboards were inspected.
- Items marked unverified require deployment/operator evidence; they cannot be established from the repository alone.
