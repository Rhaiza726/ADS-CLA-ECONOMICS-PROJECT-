# Browser and Postman Desktop verification

The browser checklist below is for manual execution. The [recorded evidence](api-validation.md) covers Newman, supplemental HTTP checks, and the maintainer-confirmed Postman Desktop Runner result.

## Start a fresh isolated environment

Use a dedicated PowerShell window in the repository root. Confirm MariaDB is running and ports 8091 and 8092 are free. The PHP fixture setup uses the configured administrative connection to create a randomly named disposable schema and accounts. It generates new credentials and starts from synthetic data. The service processes use that new schema and restricted account.

```powershell
$php = 'C:\xampp1\php\php.exe'
$scratch = Join-Path $env:TEMP ('ads-fixture-' + [guid]::NewGuid().ToString('N'))
$sessions = Join-Path $scratch 'sessions'
New-Item -ItemType Directory -Path $sessions -Force | Out-Null
& $php tests/sql_requirements.php $scratch
if ($LASTEXITCODE -ne 0) { throw 'Fixture creation failed' }

$fixture = Get-Content (Join-Path $scratch 'fixture.json') -Raw | ConvertFrom-Json
if ($fixture.DB_NAME -cnotmatch '^ads_qa_[a-f0-9]{10}$' -or
    $fixture.DB_USER -cnotmatch '^ads_app_[a-f0-9]{10}$') {
    throw 'Expected an isolated fixture database and application account'
}
foreach ($setting in $fixture.PSObject.Properties) {
    if ($setting.Name -cne 'fixture_password') {
        [Environment]::SetEnvironmentVariable($setting.Name, [string]$setting.Value, 'Process')
    }
}
$phpServer = Start-Process -FilePath $php -ArgumentList @(
    '-d', ('session.save_path="' + $sessions + '"'), '-S', '127.0.0.1:8091', 'tests/fixture_router.php'
) -PassThru -WindowStyle Hidden -RedirectStandardError (Join-Path $scratch 'php.log')
$ocrServer = Start-Process -FilePath (Resolve-Path '.venv\Scripts\python.exe') -ArgumentList @(
    '-m', 'uvicorn', 'ocr_service.app:app', '--host', '127.0.0.1', '--port', '8092'
) -PassThru -WindowStyle Hidden -RedirectStandardError (Join-Path $scratch 'ocr.log')
Write-Output "Private fixture directory: $scratch"
```

Open `http://127.0.0.1:8091/auth/login.php` and check `http://127.0.0.1:8092/health`. Wait for both loopback services to respond before testing. Open the private scratch `fixture.json` locally when copying variables. The browser logins are `dean` and `prof_smith` with the generated `fixture_password`.

To stop the test servers, run `taskkill.exe /PID $phpServer.Id /T /F` and `taskkill.exe /PID $ocrServer.Id /T /F` in that dedicated PowerShell window. Close the window to discard its environment variables. For a fresh run, repeat setup from a clean terminal and update the locally stored secrets. Use a fresh fixture after manual writes or a full collection run because the requests deliberately change seeded state. Clear the cookie jar for `127.0.0.1` and let the login steps obtain new cookies and CSRF state. Use these loopback fixture URLs for every write in this guide.

## Browser checklist

Start with Dean reads. Move to the Instructor tests in class 1 before opening the Dean grade reports again. Use a new browser profile or sign out between roles.

| Role | Navigation | Steps | Expected visible result | SQL requirement | Pass/fail |
|---|---|---|---|---|---|
| Dean | Login → Executive Dashboard | Enter the Dean fixture username and password | Dashboard opens and shows class, student, faculty, and grade metrics | DQL, VIEWS | ___ |
| Dean | Faculty directory | Search for Smith and open the directory results | Workload, subject, and student counts show for the matching instructor | JOINs, DQL, VIEWS | ___ |
| Dean | Subject directory | Search for CS101 | Subject and class summary appear | JOINs, DQL | ___ |
| Dean | Class summaries | Filter by the seeded school year and term | The matching classes and counts appear | JOINs, DQL | ___ |
| Dean | Student directory | Filter by a seeded student or section | The list reflects the filter | JOINs, DQL | ___ |
| Dean | Attendance report | Select CS101 and a recorded session date | The filtered rows and status totals display | JOINs, DQL | ___ |
| Dean | Grades and dashboard | Check CS101 on a fresh fixture, then revisit after Instructor finalization | Pending and missing remain distinct. Initial campus pass rate is `N/A`. A finalized fixture outcome updates reporting | DQL, VIEWS | ___ |
| Dean | Sign out | Sign out, then revisit the Dean dashboard URL | Login page appears | DQL via authentication | ___ |
| Instructor | Login → My Classes | Sign in as the fixture Instructor and open CS101 | Assigned classes and enrollment/session counts appear | JOINs, subqueries, VIEWS | ___ |
| Instructor | Students / roster | Open class 1 and view its roster | Enrolled synthetic students appear | JOINs, VIEWS | ___ |
| Instructor | Attendance | Open a class 1 session, change a synthetic student's status, save and reload | The saved status and counts appear for that class | DML, TCL | ___ |
| Instructor | Grading Weights | Add a temporary component, check its weight, then remove it before grade tests | The row and total update. Removal succeeds for an unused component | DML, subqueries | ___ |
| Instructor | Grades | Enter scores within the fixture component maximums, save, reload | Scores persist. An above-maximum entry is rejected | DML, TCL | ___ |
| Instructor | Finalize & Lock | Enter all component scores for one student, then finalize the class | The completed student receives an outcome and incomplete rows remain pending | DML, TCL, VIEWS | ___ |
| Instructor | Student roster → download | Export the class 1 roster and open the CSV locally | Student and email columns appear. The header ends at Email | JOINs, VIEWS | ___ |
| Instructor | Grades → download | Export the class 1 grade CSV | Component maximums, scores, and weighted results appear | JOINs, DQL | ___ |
| Instructor | Attendance → download | Export a class with recorded attendance and a class with no entries | Status counts appear. The unrecorded rate reads `N/A` | JOINs, DQL, VIEWS | ___ |
| Instructor | Students → OCR ingestion | Upload `postman/fixtures/scanned-roster.pdf`, inspect and correct the preview if needed, then confirm the synthetic import | Preview is populated, and confirmed synthetic enrollment appears once | DML, TCL, JOINs | ___ |
| Instructor | Class and role restrictions | Try the class 3 roster/export and the Dean dashboard on port 8091 | The foreign class is rejected and Dean pages deny Instructor access | DQL via scoped authorization | ___ |
| Instructor | Sign out | Sign out and reopen a protected page | Login page appears | DQL via authentication | ___ |

## Postman Desktop

1. Open Postman Desktop. Select **Import**, choose **Files**, and import [ADS.postman_collection.json](../postman/ADS.postman_collection.json) and [ADS.postman_environment.json](../postman/ADS.postman_environment.json). In **Settings → Working directory**, choose the repository root so `postman/fixtures/…` resolves locally. If an upload row has no selected file, reselect the corresponding file in that directory. [Import documentation](https://learning.postman.com/docs/getting-started/importing-and-exporting/importing-data) · [Working directory documentation](https://learning.postman.com/latest-v-12/docs/getting-started/installation/settings/working-directory)
2. Select **ADS isolated fixture** in the environment picker. Verify `base_url=http://127.0.0.1:8091`, `ocr_url=http://127.0.0.1:8092`, `dean_username=dean`, and `instructor_username=prof_smith`. Set the local `fixture_password` from the scratch file's `fixture_password` and local `ocr_api_key` from its `OCR_API_KEY`. Keep both values local. [Postman variable documentation](https://learning.postman.com/docs/use/send-requests/variables/variables/)
3. For a single Dean request, send **Dean login** and verify the redirect and session `Set-Cookie`. Postman keeps `PHPSESSID` in its cookie jar and sends it on matching PHP requests. Send **Dean dashboard with no finalized grades** on a fresh fixture, then **Logout** before switching role.
4. Send **Instructor login**, then **Instructor dashboard and CSRF**. The dashboard assertion reads the session token from the HTML `csrf-token` meta tag and stores `csrf_token` as a collection variable. Write requests send it in an `X-CSRF-Token` header or the form body. Refresh it after a new login. Send **Instructor can export own roster** and **Instructor denied foreign CSV** for 200 and 403 examples. Send **Missing CSRF denied** to demonstrate a rejected write.
5. Under **FastAPI**, send **OCR synthetic PNG** with the included local fixture. Its multipart request sends the key via `X-OCR-API-KEY`. Send **OCR wrong API key** to show the 401 result. PHP session cookies are separate from OCR key authentication.
6. For the full run, use a fresh fixture, clear old cookies, select the collection, and choose **Run → Functional → Local**. Select the fixture environment, use one iteration in collection order, and start the run. Capture the request and assertion totals, representative success and rejection results, and the revision under test. Store the report privately and redact cookies, auth headers, local secrets, and sensitive response data before sharing evidence. [Collection Runner documentation](https://learning.postman.com/docs/tests-and-scripts/running-collections/intro-to-collection-runs/configure-collection-run/)
