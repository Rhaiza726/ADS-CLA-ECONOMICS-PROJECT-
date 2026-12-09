# Pre-submission verification

The branch is `rhaiza/api-sql-validation` and HEAD is `0eec0cec7ee6165e433631c27ed814652137091a`. The submission contains **23 modified files and 24 new files**. The [file list](validation.md#workspace-changes) identifies each path.

## Review and evidence

- The review covered DAO queries, API input handling, CSV output, role and ownership checks, views, migration and fixture SQL, the test runner, the Postman files, and the documentation. Changes are scoped to IS-0001 and IS-0002. Existing schema and seed files, OCR service implementation, and unrelated teammate files remain unchanged.
- The final pass checked `git diff --check`, PHP syntax, JavaScript syntax, Postman JSON structure and fixture references, and ignore rules. The repository has no tracked operational `.env`, virtual environment, local database dump, or private fixture credentials. The Postman environment's secret values are blank. The versioned assets under `postman/fixtures/` are synthetic inputs used in the recorded tests.
- Prior executed evidence includes **96 Newman requests, 185 assertions, 31 SQL fixture checks, and 13 post-request database checks**, all passing. Separate HTTP tests verified an oversized OCR rejection and concurrent attendance retry. Transaction checks cover grade, attendance, import, and finalization rollback. All three CSV exports passed established checks. [API evidence](api-validation.md)
- The authorized local XAMPP rollout created all six views. Database restore verification, the 13 before-and-after table checksums, all 73 original records, and authenticated HTTP checks are documented. The local `.env` and account privileges remained unchanged. The pre-submission review did not rerun the operational migration. [Migration record](local-migration.md)
- The maintainer confirmed a successful Postman Desktop run on `ADS isolated fixture`. One iteration passed all 185 tests, with zero failures, skips, and errors. The run took 18.539 seconds with a 97 ms average response time. [Desktop Runner evidence](api-validation.md#postman-desktop-runner-results)
- Manual browser UI execution remains unchecked. Deployment to any other teammate database requires the migration first. [Manual checklist](manual-verification.md)

## Staging and commit review

The submission includes the explicit [workspace file list](validation.md#workspace-changes), including the synthetic upload fixtures. Inspect `git diff --cached --name-status` and `git diff --cached --check` before approving the commit. Keep `.env`, fixture credentials and session files, private backups and restore logs, raw runner outputs, `.venv/`, dependencies, caches, and validation scratch directories outside the commit.

Commit message

```text
Complete IS-0001 and IS-0002 validation and reporting views
```

## Pull request draft

**Title**

Complete IS-0001 and IS-0002 API and SQL verification

**Description**

### Summary

- Adds six invoker-security reporting views and integrates them into Dean and Instructor reporting and exports.
- Fixes the roster, grade, and attendance CSV exports and validates attendance class membership on writes.
- Tightens write API validation and verifies transaction rollback, least-privilege reporting, and the nine required SQL categories.
- Adds an isolated fixture runner, importable Postman artifacts, synthetic files, and submission and defense documentation.

### Verification

- Newman 6.2.3 ran 96 requests and passed 185 assertions with an isolated fixture and restricted application account.
- The maintainer confirmed 185/185 tests (100%) in one Postman Desktop iteration with `ADS isolated fixture`. Failures, skips, and errors were zero. Duration was 18.539 seconds and average response time was 97 ms.
- PDO verification passed 31 SQL fixture checks and 13 persisted-state checks. Supplemental HTTP checks verified the upload size limit and concurrent attendance retry.
- The local XAMPP migration was applied after backup restore verification. All six views executed, all 13 table counts and checksums matched, and the 73 original records were preserved. Authenticated checks passed for the Dean dashboard, affected PHP reports, and all three exports.
- Final checks covered PHP and JavaScript syntax, diff whitespace, Postman JSON and fixture paths, and Git exclusions.

### Teammate setup and rollout

Set up the PHP, MariaDB, and OCR dependencies using the [README](../README.md). Confirm the local database target, take and verify a restorable backup, then apply [001_reporting_views.sql](../schema/migrations/001_reporting_views.sql) once before serving the updated PHP consumers. On an existing database use only the view migration. Verify the six definitions and recheck table counts. The [rollout and recovery guide](local-migration.md) explains partial migrations and restore verification.

Run API and manual write demonstrations only against a fresh isolated fixture. See the [SQL compliance matrix and defense guide](validation.md), [SQL inventory](sql-inventory.md), [API evidence](api-validation.md), and [Desktop instructions](manual-verification.md). The restricted test-account grants apply only to the fixture accounts.

### Remaining verification

Manual browser UI walkthroughs remain open. The checked-in setup data includes synthetic demo defaults. Keep operational secrets and private artifacts external. The branch remains uncommitted pending approval.
