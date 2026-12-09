# ADS SQL and API validation

The delivery covers IS-0001 and all nine IS-0002 categories. Verification used MariaDB 10.4.32, PHP 8.2, a separate local FastAPI process, and Newman 6.2.3. The working branch is `rhaiza/api-sql-validation`. See the [endpoint results](api-validation.md) and [SQL inventory](sql-inventory.md) for request- and query-level references.

## Deployment and CSV contracts

The migration [001_reporting_views.sql](../schema/migrations/001_reporting_views.sql) must be applied to the target schema before deploying the PHP consumers. A fresh deployment imports the schema, then the view migration, then any approved fixture seed. An existing deployment applies only the view migration during an approved rollout. The migration creates views with the same 13 base tables and does not change their columns or rows. The operational schema and account were outside the implementation runs. The subsequent authorized local deployment is recorded in [local migration evidence](local-migration.md).

CSV files retain UTF-8 BOM and course/term metadata. The roster header is `#, Student Number, Last Name, First Name, Middle Name, Year & Section, Email`. Email comes from the linked user. The former `Enrolled Date` column was removed because the existing enrollment table has no timestamp. Repository references lead to direct CSV downloads.

Grade export maps scores through enrollment and checks that components belong to the same class. Component maximums come from `maximum_score`. Attendance export computes `(Present + 0.5 × Late + Excused) / recorded sessions` and displays `N/A` at zero. The session dashboard retains its present-plus-late metric, scoped to recorded statuses. Unrecorded attendance does not contribute to Absent.

The Dean dashboard retains the institution-wide student count independently of class enrollments. Its finalized passing rate uses total Pass divided by total Pass plus Fail across classes. Pending and missing are separate counts. The display shows `N/A` at zero finalized grades.

## Nine-category compliance matrix

SQL text lives at the linked source. The examples here identify the statement or clause to demonstrate and the assertion made by the fixture.

- **Runtime application SQL** is listed with its executable statements and exact call sites in the [SQL inventory](sql-inventory.md#application-pdo-calls). The PHP pages consume the six reporting views and use PDO transactions for the guarded writes.
- **Schema and migration SQL** creates the base tables and the six application views. The local rollout and backup verification are recorded in the [migration evidence](local-migration.md).
- **Administrative SQL** in the [fixture setup](../tests/sql_requirements.php#L113) provisions disposable accounts and verifies `GRANT` and `REVOKE`. The normal application does not administer grants.
- **Isolated demonstration SQL** runs `RIGHT JOIN`, the union reports, the membership subquery examples, grouped grade distributions, and the disposable object and transaction lifecycle. Those examples execute through the fixture runner. The PHP application's `NOT EXISTS` component guard and scalar class summary subqueries have their own runtime call sites.

| Category | Executed SQL and application or demo | Demonstration and expected result |
|---|---|---|
| 1. JOINs | [Roster view](../schema/migrations/001_reporting_views.sql#L1) joins enrollment to student. [Attendance view](../schema/migrations/001_reporting_views.sql#L25) left-joins attendance and sessions. [Subject demo](../schema/admin/reporting_examples.sql#L3) uses `RIGHT JOIN subjects`. | Roster class 1 has student IDs 1, 2, 3, 5. An unrecorded enrollment has zero rows counted. The unassigned subject appears with count zero. |
| 2. UNIONs | [Actor query](../schema/admin/reporting_examples.sql#L8) uses `SELECT user_id … UNION SELECT finalized_by …`. The [event reconciliation query](../schema/admin/reporting_examples.sql#L13) uses `UNION ALL` with source type and source record ID. | Repeated actor 1 appears once and actor 2 appears once. The reconciliation returns one audit record and two final-grade records. These are administrative reports. |
| 3. Subqueries | [Class summary](../schema/migrations/001_reporting_views.sql#L7) uses scalar correlated `COUNT` subqueries. [Reporting examples](../schema/admin/reporting_examples.sql#L18) use `IN (SELECT …)`, `NOT IN (SELECT …)`, `EXISTS`, and `NOT EXISTS`. [Component deletion](../api/save_component.php) also uses `NOT EXISTS`. | Class 1 has four enrollments and five sessions. The reporting queries classify five enrolled students, one unassigned student, two recorded sessions, and two classes without finalized results. A component with scores is protected. |
| 4. DQL | [Dean dashboard](../dean/dashboard.php) uses `SELECT`, `COUNT`, `SUM`, ordering, and `LIMIT`. [Faculty workload](../schema/migrations/001_reporting_views.sql#L15) uses `COUNT(DISTINCT …)` and `GROUP BY`. [Grade distribution](../schema/admin/reporting_examples.sql#L38) uses `HAVING COUNT(fg.final_grade) >= 2` and `AVG`, `MIN`, `MAX`. [Dean attendance](../dean/attendance.php) binds class, date, and status filters and uses `CASE`. | Two finalized results of 60 and 90 give average 75, minimum 60, maximum 90. The qualifying group appears once. Newman checks filtered directory and report results. |
| 5. DDL | [Base schema](../schema/schema.sql) defines InnoDB tables, primary and foreign keys, indexes, and uniqueness. [Disposable lifecycle](../schema/admin/fixture_lifecycle.sql#L2) executes `CREATE TABLE`, `ALTER TABLE … ADD COLUMN`, `TRUNCATE TABLE`, and `DROP TABLE`. | The fresh fixture contains 13 InnoDB tables. The added column returns `fixture`, truncate yields zero rows, and metadata confirms demo objects are gone. |
| 6. DML | [Enrollment](../instructor/students.php), [attendance writer](../api/save_attendance.php), [grade writer](../api/save_grade.php), and [component writer](../api/save_component.php) execute bound `INSERT`, `UPDATE`, upsert, and `DELETE` statements. | The persisted state confirms a manual enrollment, one imported enrollment after retry, a deleted enrollment, a recorded notification, and the expected grade and component values. |
| 7. DCL | [Disposable account setup](../tests/sql_requirements.php#L119) executes per-table `GRANT`. The reporting grant is [GRANT SELECT on the restricted view](../tests/sql_requirements.php#L146) and the matching [REVOKE SELECT](../tests/sql_requirements.php#L156). | The app account runs workflows and is denied DDL. The aggregate reporter reads three class rows and is denied its underlying tables and the student-level views. Revoking access denies the aggregate read. |
| 8. TCL | [Lifecycle script](../schema/admin/fixture_lifecycle.sql#L5) executes `START TRANSACTION`, `SAVEPOINT`, `ROLLBACK TO SAVEPOINT`, `COMMIT`, and `ROLLBACK`. PHP workflows use PDO transactions. | During lifecycle testing only row 1 survives commit and rollback. The HTTP fixture induces a late attendance insert failure and late audit failures during import and finalization. Post-run queries confirm state rolled back. Grade matrix validation also rolls back the earlier score change. |
| 9. VIEWS | [Migration](../schema/migrations/001_reporting_views.sql#L1) creates six application views. [Lifecycle script](../schema/admin/fixture_lifecycle.sql#L4) runs `CREATE VIEW`, `CREATE OR REPLACE VIEW`, `ALTER VIEW`, `SELECT`, and `DROP VIEW`. [Restricted reporting](../tests/sql_requirements.php#L133) uses a disposable definer. | SQL checks verify the six invoker definitions and their results. Newman exercises each view's application consumer. The lifecycle view first returns ID 1, then the label `fixture`, and is removed. |

## Application view inventory

The six application views use `SQL SECURITY INVOKER`. Student and instructor identifiers are scoped by the consuming request. Existing PHP role checks and ownership checks apply. Application writes continue to use the base tables. The fixture-only `v_restricted_class_performance` uses a separate restricted definer with access to the aggregate view and only the required underlying columns.

| View and definition | Base tables and granularity | Columns, consumer, and verified fixture |
|---|---|---|
| [v_class_roster](../schema/migrations/001_reporting_views.sql#L1) | `student_classes`, `students`. One row per enrollment. | `student_class_id`, `class_id`, `student_id`, `student_number`, `first_name`, `middle_name`, `last_name`, `yr_section`. Instructor roster, Dean grades, roster CSV, and attendance CSV. SQL verified class 1 membership. Newman verified roster output, permitted email, and scope denial. |
| [v_class_enrollment_summary](../schema/migrations/001_reporting_views.sql#L7) | `classes`, `subjects`, `student_classes`, `class_sessions`. One row per class. | `class_id`, `instructor_id`, `subject_code`, `subject_name`, `school_year`, `school_semester`, `student_count`, `session_count`. Dean dashboard and Instructor classes. SQL verified independent 4 and 5 counts. Newman rendered both pages. |
| [v_faculty_teaching_workload](../schema/migrations/001_reporting_views.sql#L15) | `instructors`, `classes`, `subjects`, `student_classes`. One row per Instructor. | `instructor_id`, `total_classes`, `total_students_taught`, `subjects_taught`. Dean faculty directory. SQL verified two classes, five distinct students, and the expected subject list. Newman verified the department-filtered directory. |
| [v_student_attendance_summary](../schema/migrations/001_reporting_views.sql#L25) | `student_classes`, `attendance`, `class_sessions`. One row per enrollment. | `class_id`, `student_class_id`, `present_count`, `late_count`, `absent_count`, `excused_count`, `recorded_sessions`. Attendance CSV. SQL verified totals, zero history, and exclusion of a legacy mismatched session. Newman verified 75% and `N/A` exports. |
| [v_student_final_grade_summary](../schema/migrations/001_reporting_views.sql#L37) | `student_classes`, `final_grades`. One row per enrollment. | `class_id`, `student_class_id`, `final_grade`, `final_status`, `finalized_at`, `finalized_by`. Dean grade report. SQL distinguished stored Pending from a missing grade row and Newman verified the Pending filter. |
| [v_class_academic_performance](../schema/migrations/001_reporting_views.sql#L43) | `classes`, `student_classes`, `final_grades`. One row per class. | `class_id`, `school_year`, `school_semester`, `enrolled_count`, `passed_count`, `failed_count`, `pending_count`, `missing_count`, `average_final_grade`, `minimum_final_grade`, `maximum_final_grade`. Dean dashboard and the fixture-only restricted reporter. SQL verified counts and grade ranges. Newman verified `N/A` with four pending and six missing results. |

## Run the defense demonstration

From the repository root, point the runner at a local installation of the Newman package. The runner uses the configured admin connection to create a new randomly named fixture schema and three new accounts, then launches two loopback services with the restricted application account. It uses synthetic seed data and random credentials. Keep the generated scratch `fixture.json` private.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/run_validation.ps1 -NewmanModule <path-to-newman-package>
```

1. Show the SQL assertion output for the distinct and all-row union queries, the correlated counts, the transaction lifecycle, and each view. The runner applies the SQL files and asserts fixture results.
2. Show the reporting-account checks. The runner grants class-aggregate access, verifies the allowed and denied reads, revokes access to demonstrate denial, then restores the fixture grant.
3. Show the Newman request and assertion totals and the database persistence output. For the CSV demonstrations, open the roster, grade, and attendance attachments with fixture values only.
4. For an interactive defense, follow the [isolated browser and Postman Desktop guide](manual-verification.md).

The harness stops the services it starts. Generated schemas and accounts are retained for verification. The temporary SQL lifecycle removes only objects it creates in the fixture. Teammates should apply the [migration procedure](local-migration.md) to each target before serving the updated PHP. The restricted test-account configuration was verified in fixtures. The authorized local rollout kept the existing application account and privileges.

## Workspace changes

### Modified

- [.gitignore](../.gitignore)
- [README.md](../README.md)
- [api/export_attendance.php](../api/export_attendance.php)
- [api/export_grades.php](../api/export_grades.php)
- [api/export_roster.php](../api/export_roster.php)
- [api/save_attendance.php](../api/save_attendance.php)
- [api/save_component.php](../api/save_component.php)
- [api/save_grade.php](../api/save_grade.php)
- [assets/js/script.js](../assets/js/script.js)
- [config/env.php](../config/env.php)
- [dean/attendance.php](../dean/attendance.php)
- [dean/classes.php](../dean/classes.php)
- [dean/dashboard.php](../dean/dashboard.php)
- [dean/grades.php](../dean/grades.php)
- [dean/instructors.php](../dean/instructors.php)
- [dean/students.php](../dean/students.php)
- [dean/subjects.php](../dean/subjects.php)
- [includes/permissions.php](../includes/permissions.php)
- [instructor/attendance.php](../instructor/attendance.php)
- [instructor/classes.php](../instructor/classes.php)
- [instructor/finalize-grades.php](../instructor/finalize-grades.php)
- [instructor/grades.php](../instructor/grades.php)
- [instructor/students.php](../instructor/students.php)

### Added

- [.gitattributes](../.gitattributes)
- [docs/local-migration.md](local-migration.md)
- [docs/manual-verification.md](manual-verification.md)
- [docs/submission.md](submission.md)
- [docs/api-validation.md](../docs/api-validation.md)
- [docs/sql-inventory.md](../docs/sql-inventory.md)
- [docs/validation.md](../docs/validation.md)
- [includes/write_api.php](../includes/write_api.php)
- [postman/ADS.postman_collection.json](../postman/ADS.postman_collection.json)
- [postman/ADS.postman_environment.json](../postman/ADS.postman_environment.json)
- [postman/fixtures/digital-roster.pdf](../postman/fixtures/digital-roster.pdf)
- [postman/fixtures/roster.csv](../postman/fixtures/roster.csv)
- [postman/fixtures/roster.png](../postman/fixtures/roster.png)
- [postman/fixtures/roster.xlsx](../postman/fixtures/roster.xlsx)
- [postman/fixtures/scanned-roster.pdf](../postman/fixtures/scanned-roster.pdf)
- [postman/fixtures/unsupported.txt](../postman/fixtures/unsupported.txt)
- [schema/admin/fixture_lifecycle.sql](../schema/admin/fixture_lifecycle.sql)
- [schema/admin/reporting_examples.sql](../schema/admin/reporting_examples.sql)
- [schema/migrations/001_reporting_views.sql](../schema/migrations/001_reporting_views.sql)
- [tests/assert_api_state.php](../tests/assert_api_state.php)
- [tests/fixture_router.php](../tests/fixture_router.php)
- [tests/run_newman.cjs](../tests/run_newman.cjs)
- [tests/run_validation.ps1](../tests/run_validation.ps1)
- [tests/sql_requirements.php](../tests/sql_requirements.php)

The working tree contains the reviewed changes as uncommitted files on the feature branch.
