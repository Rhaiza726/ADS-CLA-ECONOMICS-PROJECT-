<?php
/**
 * API: Export Class Attendance Sheet to Excel / CSV
 * 
 * Securely streams student attendance records and percentage summaries as a spreadsheet.
 */

require_once __DIR__ . '/../includes/permissions.php';
require_role(['instructor', 'dean']);

$pdo = db_connect();
$class_id = (int)($_GET['class_id'] ?? 0);

if ($class_id <= 0) {
    http_response_code(400);
    die('Invalid class ID specified.');
}

if (current_user()['role'] === 'instructor' && !instructor_owns_class($pdo, $class_id)) {
    http_response_code(403);
    die('Access denied.');
}

// Fetch class info
$c_stmt = $pdo->prepare(
    'SELECT c.class_id, s.subject_code, s.subject_name, c.school_year, c.school_semester
     FROM classes c
     JOIN subjects s ON c.subject_id = s.subject_id
     WHERE c.class_id = ?'
);
$c_stmt->execute([$class_id]);
$class = $c_stmt->fetch();

if (!$class) {
    http_response_code(404);
    die('Class not found.');
}

// Read counts for the authorized class.
$stmt = $pdo->prepare(
    'SELECT r.student_number, r.last_name, r.first_name, r.middle_name, r.yr_section,
            a.present_count, a.late_count, a.absent_count, a.excused_count, a.recorded_sessions
     FROM v_class_roster r
     JOIN v_student_attendance_summary a ON a.student_class_id = r.student_class_id AND a.class_id = r.class_id
     WHERE r.class_id = ?
     ORDER BY r.last_name, r.first_name, r.student_class_id'
);
$stmt->execute([$class_id]);
$students = $stmt->fetchAll();

$safeSubject = preg_replace('/[^A-Za-z0-9_\-]/', '_', $class['subject_code']);
$filename = "Attendance_{$safeSubject}_Class{$class_id}_" . date('Ymd') . ".csv";

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo "\xEF\xBB\xBF"; // UTF-8 BOM

$out = fopen('php://output', 'w');

fputcsv($out, ['Course / Subject:', $class['subject_code'] . ' - ' . $class['subject_name']]);
fputcsv($out, ['School Year / Term:', $class['school_year'] . ' (' . $class['school_semester'] . ')']);
fputcsv($out, ['Export Date:', date('Y-m-d H:i:s')]);
fputcsv($out, []); // Blank line

fputcsv($out, ['#', 'Student Number', 'Student Name', 'Year & Section', 'Present', 'Late', 'Absent', 'Excused', 'Total Sessions', 'Attendance Rate (%)']);

foreach ($students as $idx => $st) {
    $fullName = $st['last_name'] . ', ' . $st['first_name'] . ($st['middle_name'] ? ' ' . $st['middle_name'] : '');
    
    $present = (int)($st['present_count'] ?? 0);
    $late    = (int)($st['late_count'] ?? 0);
    $absent  = (int)($st['absent_count'] ?? 0);
    $excused = (int)($st['excused_count'] ?? 0);
    $total   = (int)($st['recorded_sessions'] ?? 0);

    // Rate: (Present + 0.5 * Late + Excused) / Total
    $rate = ($total > 0) ? round((($present + ($late * 0.5) + $excused) / $total) * 100, 1) : null;

    fputcsv($out, [
        $idx + 1,
        $st['student_number'],
        $fullName,
        $st['yr_section'],
        $present,
        $late,
        $absent,
        $excused,
        $total,
        $rate === null ? 'N/A' : $rate . '%'
    ]);
}

fclose($out);
exit;
