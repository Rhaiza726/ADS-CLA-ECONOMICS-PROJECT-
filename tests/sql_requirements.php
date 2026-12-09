<?php
declare(strict_types=1);

$root = dirname(__DIR__);
if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_dir($argv[1])) {
    exit("Usage: php tests/sql_requirements.php <existing private scratch directory>\n");
}
require $root . '/config/database.php';

function assertSameValue(mixed $expected, mixed $actual, string $label): void {
    if ($expected !== $actual) {
        throw new RuntimeException("$label did not match the fixture expectation.");
    }
    echo "PASS $label\n";
}

function runSqlFile(PDO $pdo, string $file): array {
    $sql = preg_replace('/^\s*--[^\r\n]*/m', '', file_get_contents($file));
    $results = [];
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') {
            $query = $pdo->query($statement);
            if ($query->columnCount()) {
                $results[] = $query->fetchAll(PDO::FETCH_NUM);
            }
        }
    }
    return $results;
}

function expectDenied(PDO $pdo, string $query, string $label): void {
    try {
        $pdo->query($query);
    } catch (PDOException $e) {
        if (in_array((int)$e->errorInfo[1], [1142, 1143], true)) {
            echo "PASS $label\n";
            return;
        }
        throw $e;
    }
    throw new RuntimeException("$label unexpectedly succeeded.");
}

function fixtureConnection(string $schema, string $user, string $secret): PDO {
    return new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . $schema . ';charset=utf8mb4',
        $user,
        $secret,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
}

try {
    $admin = db_connect();
    $suffix = bin2hex(random_bytes(5));
    $schema = 'ads_qa_' . $suffix;
    $admin->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $admin->exec("USE `$schema`");
    assertSameValue($schema, $admin->query('SELECT DATABASE()')->fetchColumn(), 'isolated database selected');
    foreach (['schema.sql', 'seed.sql'] as $file) {
        $source = file_get_contents("$root/schema/$file");
        $sql = preg_replace('/^CREATE DATABASE[^;]+;|^USE [^;]+;/mi', '', $source);
        $admin->exec($sql);
    }
    $secret = bin2hex(random_bytes(18));
    $admin->prepare('UPDATE users SET password_hash = ?')->execute([password_hash($secret, PASSWORD_DEFAULT)]);
    runSqlFile($admin, "$root/schema/migrations/001_reporting_views.sql");

    assertSameValue(6, (int)$admin->query("SELECT COUNT(*) FROM information_schema.VIEWS
        WHERE TABLE_SCHEMA = DATABASE() AND SECURITY_TYPE = 'INVOKER'")->fetchColumn(), 'six INVOKER views');
    assertSameValue(13, (int)$admin->query("SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'")->fetchColumn(), '13 InnoDB tables');
    assertSameValue([1, 2, 3, 5], $admin->query('SELECT student_id FROM v_class_roster WHERE class_id = 1 ORDER BY student_id')->fetchAll(PDO::FETCH_COLUMN), 'roster membership');
    assertSameValue([4, 5], $admin->query('SELECT student_count, session_count FROM v_class_enrollment_summary WHERE class_id = 1')->fetch(PDO::FETCH_NUM), 'independent class enrollment and session counts');
    assertSameValue([2, 5, 'CS101, CS102'], $admin->query('SELECT total_classes, total_students_taught, subjects_taught FROM v_faculty_teaching_workload WHERE instructor_id = 1')->fetch(PDO::FETCH_NUM), 'distinct faculty workload');
    assertSameValue([1, 1, 0, 0, 2], array_map('intval', $admin->query('SELECT present_count, late_count, absent_count, excused_count, recorded_sessions FROM v_student_attendance_summary WHERE student_class_id = 2')->fetch(PDO::FETCH_NUM)), 'attendance status totals');
    assertSameValue(0, (int)$admin->query('SELECT recorded_sessions FROM v_student_attendance_summary WHERE student_class_id = 5')->fetchColumn(), 'unrecorded attendance remains zero');
    assertSameValue(['Pending', null], $admin->query('SELECT final_status FROM v_student_final_grade_summary WHERE student_class_id IN (1, 5) ORDER BY student_class_id')->fetchAll(PDO::FETCH_COLUMN), 'pending and missing grades are separate');
    assertSameValue([4, 0, 0, 4, 0], array_map('intval', $admin->query('SELECT enrolled_count, passed_count, failed_count, pending_count, missing_count FROM v_class_academic_performance WHERE class_id = 1')->fetch(PDO::FETCH_NUM)), 'class performance counts without finalized grades');

    $admin->beginTransaction();
    $admin->exec("INSERT INTO subjects (subject_code, subject_name) VALUES ('QA101', 'Unassigned fixture')");
    $admin->exec("INSERT INTO users (username, password_hash, role, account_status)
        VALUES ('qa_no_enrollment', 'fixture-disabled', 'student', 'inactive')");
    $admin->prepare('INSERT INTO students (user_id, student_number, first_name, last_name, yr_section)
        VALUES (?, ?, ?, ?, ?)')->execute([$admin->lastInsertId(), '2099-9999', 'Unused', 'Fixture', '1-A']);
    $admin->exec("INSERT INTO attendance (student_class_id, session_id, status) VALUES (5, 1, 'Absent')");
    assertSameValue(0, (int)$admin->query('SELECT recorded_sessions FROM v_student_attendance_summary WHERE student_class_id = 5')->fetchColumn(), 'attendance view excludes a mismatched legacy record');
    $admin->exec("UPDATE final_grades SET status = 'Pass', final_grade = 90, finalized_by = 1, finalized_at = NOW() WHERE student_class_id = 1");
    $admin->exec("UPDATE final_grades SET status = 'Fail', final_grade = 60, finalized_by = 2, finalized_at = NOW() WHERE student_class_id = 2");
    assertSameValue([1, 1, 2, 0, 75, 60, 90], array_map('intval', $admin->query('SELECT passed_count, failed_count, pending_count, missing_count, average_final_grade, minimum_final_grade, maximum_final_grade FROM v_class_academic_performance WHERE class_id = 1')->fetch(PDO::FETCH_NUM)), 'finalized outcomes and grade distribution');
    $rows = runSqlFile($admin, "$root/schema/admin/reporting_examples.sql");
    assertSameValue([4, 0], $rows[0][3], 'RIGHT JOIN keeps the unassigned subject');
    assertSameValue([], array_diff([1, 2], array_column($rows[1], 0)), 'UNION combines and deduplicates actors');
    assertSameValue(2, count($rows[1]), 'UNION distinct row count');
    assertSameValue(3, count($rows[2]), 'UNION ALL keeps three source records');
    assertSameValue([5, 1, 2, 2, 1], array_map('count', array_slice($rows, 3)), 'IN, NOT IN, EXISTS, NOT EXISTS and HAVING results');
    assertSameValue([1, 75, 60, 90], array_map('intval', $rows[7][0]), 'AVG, MIN and MAX');
    $admin->exec("INSERT INTO final_grades (student_class_id, final_grade, status)
        VALUES (5, 90, 'Pass'), (6, 80, 'Pass'), (8, 60, 'Fail')");
    $rate = $admin->query('SELECT 100 * SUM(passed_count) /
        NULLIF(SUM(passed_count) + SUM(failed_count), 0) FROM v_class_academic_performance')->fetchColumn();
    assertSameValue(60.0, (float)$rate, 'institution rate weights counts across unequal classes');
    $admin->rollBack();

    assertSameValue([[[1]], [['fixture']], [[0]]], runSqlFile($admin, "$root/schema/admin/fixture_lifecycle.sql"),
        'DDL, view lifecycle, commit, rollback and savepoint');
    assertSameValue(0, (int)$admin->query("SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'ads_demo_lifecycle%'")->fetchColumn(), 'demo objects removed');

    $accounts = [];
    foreach (['app', 'definer', 'report'] as $role) {
        $name = 'ads_' . $role . '_' . $suffix;
        $password = bin2hex(random_bytes(20));
        $account = "'$name'@'localhost'";
        $admin->exec("CREATE USER $account IDENTIFIED BY " . $admin->quote($password));
        $accounts[$role] = [$account, $name, $password];
    }
    [$app, $appName, $appSecret] = $accounts['app'];
    [$definer] = $accounts['definer'];
    [$report, $reportName, $reportSecret] = $accounts['report'];

    $schemaRights = [
        'users' => 'SELECT, INSERT', 'students' => 'SELECT, INSERT',
        'instructors' => 'SELECT', 'subjects' => 'SELECT', 'classes' => 'SELECT',
        'student_classes' => 'SELECT, INSERT, DELETE',
        'class_sessions' => 'SELECT, INSERT, DELETE', 'attendance' => 'SELECT, INSERT, UPDATE',
        'grading_components' => 'SELECT, INSERT, UPDATE, DELETE',
        'grades' => 'SELECT, INSERT, UPDATE, DELETE', 'final_grades' => 'SELECT, INSERT, UPDATE',
        'notifications' => 'SELECT, INSERT', 'audit_logs' => 'SELECT, INSERT',
    ];
    foreach ($schemaRights as $table => $rights) {
        $admin->exec("GRANT $rights ON `$schema`.`$table` TO $app");
    }
    foreach ($admin->query("SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_COLUMN) as $view) {
        $admin->exec("GRANT SELECT ON `$schema`.`$view` TO $app");
    }
    $admin->exec("GRANT SELECT (class_id, school_year, school_semester) ON `$schema`.classes TO $definer");
    $admin->exec("GRANT SELECT (class_id, student_class_id) ON `$schema`.student_classes TO $definer");
    $admin->exec("GRANT SELECT (student_class_id, status, final_grade) ON `$schema`.final_grades TO $definer");
    $admin->exec("GRANT SELECT ON `$schema`.v_class_academic_performance TO $definer");
    $admin->exec("CREATE DEFINER = $definer SQL SECURITY DEFINER VIEW v_restricted_class_performance AS
        SELECT class_id, school_year, school_semester, enrolled_count, passed_count, failed_count,
               pending_count, missing_count, average_final_grade, minimum_final_grade, maximum_final_grade
        FROM v_class_academic_performance");
    $admin->exec("GRANT SELECT ON `$schema`.v_restricted_class_performance TO $report");

    $reportConnection = fixtureConnection($schema, $reportName, $reportSecret);
    assertSameValue(3, (int)$reportConnection->query('SELECT COUNT(*) FROM v_restricted_class_performance')->fetchColumn(), 'reporter can query class aggregates');
    expectDenied($reportConnection, 'SELECT * FROM students', 'reporter denied base table');
    expectDenied($reportConnection, 'SELECT * FROM v_class_roster', 'reporter denied student view');
    foreach (['classes', 'student_classes', 'final_grades'] as $table) {
        expectDenied($reportConnection, "SELECT * FROM $table", "reporter denied aggregate base table $table");
    }
    expectDenied($reportConnection, 'SELECT * FROM v_student_final_grade_summary', 'reporter denied individual grade view');
    $admin->exec("REVOKE SELECT ON `$schema`.v_restricted_class_performance FROM $report");
    $reportConnection = fixtureConnection('', $reportName, $reportSecret);
    expectDenied($reportConnection, "SELECT * FROM `$schema`.v_restricted_class_performance", 'REVOKE removes report access');
    $admin->exec("GRANT SELECT ON `$schema`.v_restricted_class_performance TO $report");
    $appConnection = fixtureConnection($schema, $appName, $appSecret);
    assertSameValue(4, (int)$appConnection->query('SELECT COUNT(*) FROM v_class_roster WHERE class_id = 1')->fetchColumn(), 'least-privilege app view read');
    expectDenied($appConnection, 'CREATE TABLE denied_ddl (id INT)', 'least-privilege app denied DDL');

    // Force late failures after earlier statements have succeeded.
    $admin->exec("CREATE TRIGGER qa_fail_attendance BEFORE INSERT ON attendance FOR EACH ROW
        BEGIN
            IF NEW.session_id = 4 AND NEW.student_class_id = 2 THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic attendance failure';
            END IF;
        END");
    $admin->exec("CREATE TRIGGER qa_fail_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN
            IF (NEW.action = 'FINALIZE_GRADES' AND NEW.details LIKE 'Finalized grades for class #2 (%')
               OR (NEW.action = 'STUDENTS_IMPORTED_OCR' AND NEW.details LIKE '% into class_id 2 (%') THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic audit failure';
            END IF;
        END");

    $fixture = [
        'DB_HOST' => DB_HOST, 'DB_PORT' => DB_PORT, 'DB_NAME' => $schema,
        'DB_USER' => $appName, 'DB_PASS' => $appSecret, 'APP_BASE_PATH' => '/',
        'APP_DEBUG' => 'false', 'APP_SECURE_COOKIES' => 'false',
        'STORAGE_PATH' => $argv[1] . DIRECTORY_SEPARATOR . 'storage',
        'OCR_SERVER_URL' => 'http://127.0.0.1:8092/ocr',
        'OCR_API_KEY' => bin2hex(random_bytes(20)), 'fixture_password' => $secret,
    ];
    $path = $argv[1] . DIRECTORY_SEPARATOR . 'fixture.json';
    if (file_exists($path) || file_put_contents($path, json_encode($fixture, JSON_THROW_ON_ERROR)) === false) {
        throw new RuntimeException('Use a new private scratch directory for each run.');
    }
    echo "Fixture ready in schema $schema. Database and accounts retained for API verification.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Fixture verification stopped: " . ($e instanceof PDOException ? 'SQLSTATE ' . $e->getCode() . '. See the failing statement in the stack trace locally.' : $e->getMessage()) . "\n");
    exit(1);
}
