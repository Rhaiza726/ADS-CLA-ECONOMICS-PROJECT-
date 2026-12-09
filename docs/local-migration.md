# Reporting-view migration

On 2026-12-09, the authorized local XAMPP migration targeted `academic_management_db` on MariaDB `10.4.32-MariaDB`, port `3306`. Before deployment the schema contained 13 InnoDB base tables and zero views. The reviewed migration executed exactly six `CREATE SQL SECURITY INVOKER VIEW` statements.

## Backup and verification

The private backup is at `%TEMP%\ADS-local-backup-20261209-212213\academic_management_db.sql` on the migration workstation. The directory also contains `verification.json`. The dump is 19,437 bytes with SHA-256 `b6a803508518ea2197fc1e38a57995b96b4e87cbddefb29ce272004a19fcb6dc`. It was restored into the separate schema `ads_backup_verify_91d7dfb6dd` before the operational migration. The restored row counts and extended checksums matched each original table. The verification schema was retained outside the operational database.

| Base table | Before | After |
|---|---:|---:|
| attendance | 8 | 8 |
| audit_logs | 2 | 2 |
| classes | 3 | 3 |
| class_sessions | 11 | 11 |
| final_grades | 4 | 4 |
| grades | 4 | 4 |
| grading_components | 12 | 12 |
| instructors | 2 | 2 |
| notifications | 1 | 1 |
| students | 5 | 5 |
| student_classes | 10 | 10 |
| subjects | 3 | 3 |
| users | 8 | 8 |
| **Total across 13 tables** | **73** | **73** |

All 13 live table checksums matched after migration. The operational `.env` and existing account privileges remained unchanged.

| View | Queried rows | Security |
|---|---:|---|
| `v_class_roster` | 10 | INVOKER |
| `v_class_enrollment_summary` | 3 | INVOKER |
| `v_faculty_teaching_workload` | 2 | INVOKER |
| `v_student_attendance_summary` | 10 | INVOKER |
| `v_student_final_grade_summary` | 10 | INVOKER |
| `v_class_academic_performance` | 3 | INVOKER |

Authenticated HTTP checks returned 200 for the Dean dashboard, faculty directory, grade report, Instructor classes and roster, and all three CSV exports. The dashboard response contained its Executive Dashboard heading, class listing, and grade outcome metrics. These checks used normal login over HTTP and inspected response content. Browser interaction is tracked in the [manual checklist](manual-verification.md).

## Teammate rollout and recovery

1. Set up PHP, MariaDB, and the local OCR environment using the [README](../README.md). Confirm the PHP-configured database host, target schema, and account. Inspect `information_schema.VIEWS` for existing names and identify the 13 base tables.
2. Back up the chosen database to a private directory outside the web root and repository. Record per-table counts and extended checksums. Restore the dump to a separate schema and compare its counts and checksums before touching the target. Stop if the restore or comparison fails.
3. **Apply [001_reporting_views.sql](../schema/migrations/001_reporting_views.sql) before serving the updated PHP consumers.** In phpMyAdmin select the verified target database, choose **Import**, then import only that migration file. On a fresh database, create the base schema first. On an existing database, preserve the existing schema and records.
4. Verify all six views report `INVOKER` in `information_schema.VIEWS` and query each with the application account. Compare base-table counts and extended checksums, then log in as each role and load the view-backed pages and downloads.
5. MariaDB view DDL can leave a partially applied migration. If an import fails, record the error and measure which definitions exist with `SHOW CREATE VIEW`. Compare existing definitions with the migration and review the cause before applying any confirmed missing statements. The file uses plain `CREATE VIEW`, so a second full import can fail on objects already created.
6. If the PHP rollout must be reversed, restore the previous application files first to remove dependency on the views. To recover data, first restore the verified backup into a separate database, validate it, and agree on the cutover with the database owner. Avoid overwriting an active database during diagnosis.

The local XAMPP migration is already complete. These steps apply to other installation targets or a separately authorized recovery.
