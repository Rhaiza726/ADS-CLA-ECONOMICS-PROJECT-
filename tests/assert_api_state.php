<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    fwrite(STDERR, "Usage: php tests/assert_api_state.php <private fixture.json>\n");
    exit(1);
}

$fixture = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
if (!preg_match('/^ads_qa_[a-f0-9]{10}$/D', $fixture['DB_NAME'] ?? '')
    || !preg_match('/^ads_app_[a-f0-9]{10}$/D', $fixture['DB_USER'] ?? '')) {
    throw new RuntimeException('Expected an isolated fixture schema and account.');
}
foreach ($fixture as $key => $value) {
    if (str_starts_with($key, 'DB_')) {
        putenv("$key=$value");
    }
}
require dirname(__DIR__) . '/config/database.php';
$pdo = db_connect();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $fixture['DB_NAME']) {
    throw new RuntimeException('Unexpected fixture schema.');
}

$checks = [
    ['grade matrix rollback', 'SELECT score FROM grades WHERE student_class_id = 1 AND component_id = 1', 90],
    ['finalization saved completed grade', "SELECT COUNT(*) FROM final_grades WHERE student_class_id = 1 AND status = 'Pass'", 1],
    ['finalization rollback after audit failure', 'SELECT COUNT(*) FROM final_grades fg JOIN student_classes sc USING (student_class_id) WHERE sc.class_id = 2', 0],
    ['bulk attendance rollback after second insert', 'SELECT COUNT(*) FROM attendance WHERE session_id = 4', 0],
    ['no cross-class attendance record', 'SELECT COUNT(*) FROM attendance a JOIN student_classes sc USING (student_class_id) JOIN class_sessions cs USING (session_id) WHERE sc.class_id <> cs.class_id', 0],
    ['notification for recorded absence', 'SELECT COUNT(*) FROM notifications n JOIN attendance a USING (attendance_id) WHERE a.session_id = 3 AND a.student_class_id = 1', 1],
    ['unenrollment persisted', 'SELECT COUNT(*) FROM student_classes WHERE student_class_id = 7', 0],
    ['manual enrollment persisted', "SELECT COUNT(*) FROM v_class_roster WHERE class_id = 1 AND student_number = '2099-8002'", 1],
    ['import persisted once', "SELECT COUNT(*) FROM v_class_roster WHERE class_id = 1 AND student_number = '2099-8001'", 1],
    ['import rollback removed new student profile', "SELECT COUNT(*) FROM students WHERE student_number = '2099-8003'", 0],
    ['import rollback removed new account', "SELECT COUNT(*) FROM users WHERE username = 's_20998003'", 0],
    ['foreign component unchanged', 'SELECT weight_percentage FROM grading_components WHERE component_id = 5', 30],
    ['recorded session protected', 'SELECT COUNT(*) FROM class_sessions WHERE session_id = 1', 1],
];
$failures = 0;
foreach ($checks as [$name, $query, $expected]) {
    $actual = (int)$pdo->query($query)->fetchColumn();
    $passed = $actual === $expected;
    $failures += (int)!$passed;
    printf("%s %s (expected %d, actual %d)\n", $passed ? 'PASS' : 'FAIL', $name, $expected, $actual);
}
exit($failures > 0 ? 1 : 0);
