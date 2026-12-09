# Endpoint inventory and verification results

The recorded Newman **6.2.3** run used the importable collection with isolated loopback instances of PHP and FastAPI and a synthetic MariaDB database. It covered **96 requests and 185 passing assertions**, with zero request or assertion failures. The PHP fixture server connected using the restricted application account. PHP syntax and JavaScript parse checks ran separately.

## Postman Desktop Runner results

The maintainer visually confirmed the results below in Postman Desktop. These are separate from the Newman request-level results.

| Metric | Confirmed result |
|---|---:|
| Environment | ADS isolated fixture |
| Iterations | 1 |
| Total tests | 185 |
| Passed | 185 |
| Failed | 0 |
| Skipped | 0 |
| Errors | 0 |
| Execution duration | 18.539 seconds |
| Average response time | 97 ms |
| Pass rate | 100% |

The initial Newman run found a Dean role-denial status issue and MariaDB permission failures on enrollment. The complete rerun after correcting both passed. The fixture database and account grants were created on the local server under unique names. Operational data was outside the test runs.

## Request and authorization contracts

PHP URLs are relative to the fixture base. Protected HTML and CSV routes use the PHP session cookie. JSON write requests use POST with the session and a CSRF token in `X-CSRF-Token`, a form field, or a JSON field. Protected HTML form submissions send `csrf_token`. Redirect following is disabled for the collection's status and location assertions.

| Endpoint | Method, input, and role | Response and SQL module |
|---|---|---|
| [`/` and `/index.php`](../index.php) | GET, optional session | Redirects to the appropriate dashboard or login. |
| [`/auth/login.php`](../auth/login.php#L22) | GET or URL-encoded POST with username and password | HTML or redirect with a regenerated session cookie. User and Instructor lookups. |
| [`/auth/logout.php`](../auth/logout.php) | GET via session UI | Redirect to login and invalidates the session. No business SQL. |
| [`/dean/dashboard.php`](../dean/dashboard.php) | GET, Dean | HTML with institution counts, grade outcomes, and class summary views. |
| [`/dean/instructors.php`](../dean/instructors.php) | GET, Dean. `search`, `department` | HTML faculty directory and workload view. |
| [`/dean/subjects.php`](../dean/subjects.php) | GET, Dean. `search` | HTML subject list and class/enrollment aggregates. |
| [`/dean/classes.php`](../dean/classes.php) | GET, Dean. `school_year`, `school_semester` | HTML class list and counts. |
| [`/dean/students.php`](../dean/students.php) | GET, Dean. `search`, `section` | HTML student directory and enrollment counts. |
| [`/dean/attendance.php`](../dean/attendance.php) | GET, Dean. `class_id`, `status`, `date` | HTML attendance records and aggregate KPIs. |
| [`/dean/grades.php`](../dean/grades.php) | GET, Dean. `class_id`, `status`, `search` | HTML grade report using roster and final-grade views and a component score lookup. |
| [`/instructor/dashboard.php`](../instructor/dashboard.php) and [`/instructor/classes.php`](../instructor/classes.php) | GET, Instructor | Scoped HTML metrics and class list. |
| [`/instructor/sessions.php`](../instructor/sessions.php) | GET or form POST, owning Instructor. `class_id`, actions `add` with date and times or `delete` with `session_id` | HTML and workflow redirects. Session CRUD and attendance dependency check. |
| [`/instructor/grading-components.php`](../instructor/grading-components.php) | GET or form POST, owning Instructor. `class_id`, `action`, component ID, name, weight, and maximum as appropriate | HTML and workflow redirects. Component CRUD. |
| [`/instructor/students.php`](../instructor/students.php) | GET or POST, owning Instructor. `class_id`, `tab`. Actions `manual_enroll`, `unenroll`, `process_ocr`, `reparse_text`, `confirm_import` | Roster HTML, preview/results and redirects. Multipart document, form text or nested candidates. Roster view, enrichment, account, student, enrollment, and audit queries. |
| [`/instructor/attendance.php`](../instructor/attendance.php) | GET or form POST, owning Instructor. `class_id`, `session_id`, `status[student_class_id]` | Attendance matrix and workflow redirect, with 403 for mismatched enrollment or session. Attendance, notifications, and audit queries. |
| [`/instructor/grades.php`](../instructor/grades.php) | GET or form POST, owning Instructor. `class_id`, `scores[enrollment][component]` | Grade matrix HTML or redirect. Component, roster, score, and audit queries. |
| [`/instructor/finalize-grades.php`](../instructor/finalize-grades.php) | GET or form POST, owning Instructor. `class_id` | Preview HTML or redirect. Gradebook reads, final-grade upserts, and audit query. |
| [`/api/save_attendance.php`](../api/save_attendance.php) | POST JSON or form, owning Instructor. `single` or `mark_all_present`, `session_id`, and enrollment/status for a single save | JSON counts and rate, or validation/authorization/error status. Attendance and notification writes. |
| [`/api/save_grade.php`](../api/save_grade.php) | POST JSON or form, owning Instructor. `student_class_id`, `component_id`, `score` | JSON with grade summary or error. Scores set by upsert and cleared explicitly. |
| [`/api/save_component.php`](../api/save_component.php) | POST JSON or form, owning Instructor. `class_id`, `action` and component fields, ID or weights as appropriate | JSON with components or error. Component management and restriction on recorded grades. |
| [`/api/download_template.php`](../api/download_template.php) | GET, Dean or Instructor | CSV attachment without business SQL. |
| [`/api/export_roster.php`](../api/export_roster.php), [grades](../api/export_grades.php), and [attendance](../api/export_attendance.php) | GET `class_id`, Dean or owning Instructor | CSV attachments. Invalid IDs return 400, foreign Instructor class returns 403, and missing class for Dean returns 404. |
| [`/health` and framework docs](../ocr_service/app.py#L40) | GET, public | Health/OpenAPI JSON and documentation HTML. |
| [`/ocr`](../ocr_service/app.py#L136) | POST multipart `file`, optional `psm`, `oem`, `lang`, `profile` and `X-OCR-API-KEY` | JSON OCR result, 401 unauthorized, 413 size, 422 validation, or 500 extraction error. No academic SQL. |

## Newman request results

### Guest and Dean

| Case | Request | HTTP | Assertions passed |
|---|---|---:|---:|
| Root redirects guest | `GET /` | 302 | 2 |
| Index redirects guest | `GET /index.php` | 302 | 2 |
| Login form | `GET /auth/login.php` | 200 | 2 |
| Anonymous export redirects | `GET /api/export_roster.php?class_id=1` | 302 | 2 |
| Anonymous write denied | `POST /api/save_grade.php` | 403 | 2 |
| Invalid login | `POST /auth/login.php` | 200 | 2 |
| Dean login | `POST /auth/login.php` | 302 | 3 |
| Dean dashboard with no finalized grades | `GET /dean/dashboard.php` | 200 | 4 |
| Dean instructors | `GET /dean/instructors.php?department=Computer%20Science` | 200 | 2 |
| Dean subjects | `GET /dean/subjects.php?search=CS101` | 200 | 2 |
| Dean classes | `GET /dean/classes.php?school_year=2025-2026&school_semester=1st` | 200 | 2 |
| Dean students | `GET /dean/students.php?section=3-A` | 200 | 2 |
| Dean attendance | `GET /dean/attendance.php?class_id=1&status=Late&date=2025-09-03` | 200 | 2 |
| Dean grades | `GET /dean/grades.php?class_id=1&status=Pending&search=Alice` | 200 | 2 |
| Dean CSV template | `GET /api/download_template.php` | 200 | 3 |
| Dean roster CSV | `GET /api/export_roster.php?class_id=1` | 200 | 4 |
| Dean grade CSV | `GET /api/export_grades.php?class_id=1` | 200 | 4 |
| Dean attendance CSV | `GET /api/export_attendance.php?class_id=1` | 200 | 3 |
| Attendance CSV without records | `GET /api/export_attendance.php?class_id=2` | 200 | 3 |
| Invalid export identifier | `GET /api/export_roster.php?class_id=0` | 400 | 1 |
| Unknown class export | `GET /api/export_grades.php?class_id=99999` | 404 | 1 |
| Dean cannot open Instructor grade entry | `GET /instructor/grades.php?class_id=1` | 403 | 1 |
| Logout | `GET /auth/logout.php` | 302 | 2 |
| Logout cleared access | `GET /dean/dashboard.php` | 302 | 2 |

### Instructor pages and authorization

| Case | Request | HTTP | Assertions passed |
|---|---|---:|---:|
| Instructor login | `POST /auth/login.php` | 302 | 3 |
| Instructor dashboard and CSRF | `GET /instructor/dashboard.php` | 200 | 3 |
| Instructor classes | `GET /instructor/classes.php` | 200 | 2 |
| Instructor sessions | `GET /instructor/sessions.php?class_id=1` | 200 | 2 |
| Instructor grading-components | `GET /instructor/grading-components.php?class_id=1` | 200 | 2 |
| Instructor students | `GET /instructor/students.php?class_id=1` | 200 | 2 |
| Instructor attendance | `GET /instructor/attendance.php?class_id=1&session_id=1` | 200 | 2 |
| Instructor grades | `GET /instructor/grades.php?class_id=1` | 200 | 2 |
| Instructor finalize-grades | `GET /instructor/finalize-grades.php?class_id=1` | 200 | 2 |
| Instructor denied Dean dashboard | `GET /dean/dashboard.php` | 403 | 1 |
| Instructor denied foreign CSV | `GET /api/export_roster.php?class_id=3` | 403 | 1 |
| Instructor can export own roster | `GET /api/export_roster.php?class_id=1` | 200 | 3 |
| Write route rejects GET | `GET /api/save_grade.php` | 405 | 1 |
| Missing CSRF denied | `POST /api/save_grade.php` | 403 | 2 |

### Instructor writes and rollback

| Case | Request | HTTP | Assertions passed |
|---|---|---:|---:|
| Save grade | `POST /api/save_grade.php` | 200 | 2 |
| Omitted score cannot clear | `POST /api/save_grade.php` | 400 | 2 |
| Nonnumeric grade rejected | `POST /api/save_grade.php` | 422 | 2 |
| Out of range grade rejected | `POST /api/save_grade.php` | 422 | 2 |
| Wrong grade component class denied | `POST /api/save_grade.php` | 403 | 2 |
| Grade persists in CSV | `GET /api/export_grades.php?class_id=1` | 200 | 3 |
| Explicit clear grade | `POST /api/save_grade.php` | 200 | 2 |
| Grade matrix save | `POST /instructor/grades.php?class_id=1` | 302 | 1 |
| Grade matrix failed batch | `POST /instructor/grades.php?class_id=1` | 200 | 2 |
| Grade rollback preserved original score | `GET /api/export_grades.php?class_id=1` | 200 | 3 |
| Finalize gradebook | `POST /instructor/finalize-grades.php?class_id=1` | 302 | 1 |
| Finalization rolls back on audit failure | `POST /instructor/finalize-grades.php?class_id=2` | 200 | 2 |
| Attendance rolls back on second write failure | `POST /api/save_attendance.php` | 500 | 2 |
| Attendance single save | `POST /api/save_attendance.php` | 200 | 2 |
| Attendance bulk save | `POST /api/save_attendance.php` | 200 | 2 |
| Attendance rejects invalid status | `POST /api/save_attendance.php` | 400 | 2 |
| Attendance denies enrollment outside session class | `POST /api/save_attendance.php` | 403 | 2 |
| Attendance form rejects mismatched session | `POST /instructor/attendance.php?class_id=1&session_id=6` | 403 | 1 |
| Attendance form rejects mismatched enrollment | `POST /instructor/attendance.php?class_id=1&session_id=3` | 403 | 1 |
| Attendance form saves own enrollment | `POST /instructor/attendance.php?class_id=1&session_id=3` | 302 | 1 |
| Add grading component | `POST /api/save_component.php` | 200 | 3 |
| Update component weight | `POST /api/save_component.php` | 200 | 2 |
| Weight batch rejects foreign component | `POST /api/save_component.php` | 422 | 2 |
| Update component via form | `POST /instructor/grading-components.php?class_id=1` | 302 | 1 |
| Cannot delete component with scores | `POST /api/save_component.php` | 409 | 2 |
| Delete disposable component | `POST /api/save_component.php` | 200 | 2 |
| Add component via form | `POST /instructor/grading-components.php?class_id=1` | 302 | 1 |
| Add session via form | `POST /instructor/sessions.php?class_id=1` | 302 | 1 |
| Delete unrecorded fixture session | `POST /instructor/sessions.php?class_id=1` | 302 | 1 |
| Attempt to delete recorded session | `POST /instructor/sessions.php?class_id=1` | 302 | 1 |
| Enroll synthetic student | `POST /instructor/students.php?class_id=1` | 302 | 1 |
| Enrollment persisted | `GET /api/export_roster.php?class_id=1` | 200 | 3 |
| Remove unused seeded enrollment | `POST /instructor/students.php?class_id=2` | 302 | 1 |

### Document ingestion and OCR

| Case | Request | HTTP | Assertions passed |
|---|---|---:|---:|
| CSV preview | `POST /instructor/students.php?class_id=1&tab=ocr` | 200 | 2 |
| XLSX preview | `POST /instructor/students.php?class_id=1&tab=ocr` | 200 | 2 |
| Digital PDF preview | `POST /instructor/students.php?class_id=1&tab=ocr` | 200 | 2 |
| Scanned image preview | `POST /instructor/students.php?class_id=1&tab=ocr` | 200 | 2 |
| Unsupported document shows validation | `POST /instructor/students.php?class_id=1&tab=ocr` | 200 | 2 |
| Reparse roster text | `POST /instructor/students.php?class_id=1&tab=ocr` | 200 | 2 |
| Import rolls back on audit failure | `POST /instructor/students.php?class_id=2` | 302 | 1 |
| Import rollback feedback | `GET /instructor/students.php?class_id=2` | 200 | 2 |
| Confirm synthetic import | `POST /instructor/students.php?class_id=1` | 302 | 1 |
| Retry import without duplicate | `POST /instructor/students.php?class_id=1` | 302 | 1 |
| Imported student appears once | `GET /api/export_roster.php?class_id=1` | 200 | 4 |
| Import without selection | `POST /instructor/students.php?class_id=1` | 302 | 1 |
| Logout | `GET /auth/logout.php` | 302 | 2 |

### FastAPI

| Case | Request | HTTP | Assertions passed |
|---|---|---:|---:|
| OCR health | `GET /health` | 200 | 2 |
| OpenAPI | `GET /openapi.json` | 200 | 2 |
| Swagger UI | `GET /docs` | 200 | 2 |
| ReDoc | `GET /redoc` | 200 | 2 |
| Swagger OAuth redirect | `GET /docs/oauth2-redirect` | 200 | 2 |
| OCR missing API key | `POST /ocr` | 401 | 1 |
| OCR wrong API key | `POST /ocr` | 401 | 1 |
| OCR missing file | `POST /ocr` | 422 | 1 |
| OCR unsupported format | `POST /ocr` | 422 | 1 |
| OCR synthetic PNG | `POST /ocr` | 200 | 2 |
| OCR synthetic digital PDF | `POST /ocr` | 200 | 2 |
| OCR synthetic scanned PDF | `POST /ocr` | 200 | 2 |

## Database results

The same run passed **31 SQL fixture checks** and **13 post-request persistence checks**. Those assertions were executed directly through PHP/PDO.

### SQL fixture checks

- isolated database selected
- six INVOKER views
- 13 InnoDB tables
- roster membership
- independent class enrollment and session counts
- distinct faculty workload
- attendance status totals
- unrecorded attendance remains zero
- pending and missing grades are separate
- class performance counts without finalized grades
- attendance view excludes a mismatched legacy record
- finalized outcomes and grade distribution
- RIGHT JOIN keeps the unassigned subject
- UNION combines and deduplicates actors
- UNION distinct row count
- UNION ALL keeps three source records
- IN, NOT IN, EXISTS, NOT EXISTS and HAVING results
- AVG, MIN and MAX
- institution rate weights counts across unequal classes
- DDL, view lifecycle, commit, rollback and savepoint
- demo objects removed
- reporter can query class aggregates
- reporter denied base table
- reporter denied student view
- reporter denied aggregate base table classes
- reporter denied aggregate base table student_classes
- reporter denied aggregate base table final_grades
- reporter denied individual grade view
- REVOKE removes report access
- least-privilege app view read
- least-privilege app denied DDL

### Post-request persistence checks

- grade matrix rollback (expected 90, actual 90)
- finalization saved completed grade (expected 1, actual 1)
- finalization rollback after audit failure (expected 0, actual 0)
- bulk attendance rollback after second insert (expected 0, actual 0)
- no cross-class attendance record (expected 0, actual 0)
- notification for recorded absence (expected 1, actual 1)
- unenrollment persisted (expected 0, actual 0)
- manual enrollment persisted (expected 1, actual 1)
- import persisted once (expected 1, actual 1)
- import rollback removed new student profile (expected 0, actual 0)
- import rollback removed new account (expected 0, actual 0)
- foreign component unchanged (expected 30, actual 30)
- recorded session protected (expected 1, actual 1)

The isolated runner induced late attendance and audit failures. The resulting HTTP failures are expected test outcomes. The collection checks auth, authorization, and representative validation paths. Browser UI interaction was outside this run.

## Supplemental HTTP checks

These checks ran separately with Python HTTP clients and do not count toward Newman totals.

- Two concurrent requests on separate fixture PHP processes marked the same enrollment Absent. Both returned HTTP 200, and a PDO read confirmed exactly one attendance row and one notification.
- A multipart upload one byte above 10 MiB returned HTTP 413 from a separate loopback OCR process.
