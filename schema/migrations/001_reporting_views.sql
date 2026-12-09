CREATE SQL SECURITY INVOKER VIEW v_class_roster AS
SELECT sc.student_class_id, sc.class_id, s.student_id, s.student_number,
       s.first_name, s.middle_name, s.last_name, s.yr_section
FROM student_classes sc
JOIN students s ON s.student_id = sc.student_id;

CREATE SQL SECURITY INVOKER VIEW v_class_enrollment_summary AS
SELECT c.class_id, c.instructor_id, s.subject_code, s.subject_name,
       c.school_year, c.school_semester,
       (SELECT COUNT(*) FROM student_classes sc WHERE sc.class_id = c.class_id) AS student_count,
       (SELECT COUNT(*) FROM class_sessions cs WHERE cs.class_id = c.class_id) AS session_count
FROM classes c
JOIN subjects s ON s.subject_id = c.subject_id;

CREATE SQL SECURITY INVOKER VIEW v_faculty_teaching_workload AS
SELECT i.instructor_id, COUNT(DISTINCT c.class_id) AS total_classes,
       COUNT(DISTINCT sc.student_id) AS total_students_taught,
       GROUP_CONCAT(DISTINCT s.subject_code ORDER BY s.subject_code SEPARATOR ', ') AS subjects_taught
FROM instructors i
LEFT JOIN classes c ON c.instructor_id = i.instructor_id
LEFT JOIN subjects s ON s.subject_id = c.subject_id
LEFT JOIN student_classes sc ON sc.class_id = c.class_id
GROUP BY i.instructor_id;

CREATE SQL SECURITY INVOKER VIEW v_student_attendance_summary AS
SELECT sc.class_id, sc.student_class_id,
       SUM(CASE WHEN cs.session_id IS NOT NULL AND a.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
       SUM(CASE WHEN cs.session_id IS NOT NULL AND a.status = 'Late' THEN 1 ELSE 0 END) AS late_count,
       SUM(CASE WHEN cs.session_id IS NOT NULL AND a.status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
       SUM(CASE WHEN cs.session_id IS NOT NULL AND a.status = 'Excused' THEN 1 ELSE 0 END) AS excused_count,
       COUNT(cs.session_id) AS recorded_sessions
FROM student_classes sc
LEFT JOIN attendance a ON a.student_class_id = sc.student_class_id
LEFT JOIN class_sessions cs ON cs.session_id = a.session_id AND cs.class_id = sc.class_id
GROUP BY sc.class_id, sc.student_class_id;

CREATE SQL SECURITY INVOKER VIEW v_student_final_grade_summary AS
SELECT sc.class_id, sc.student_class_id,
       fg.final_grade, fg.status AS final_status, fg.finalized_at, fg.finalized_by
FROM student_classes sc
LEFT JOIN final_grades fg ON fg.student_class_id = sc.student_class_id;

CREATE SQL SECURITY INVOKER VIEW v_class_academic_performance AS
SELECT c.class_id, c.school_year, c.school_semester,
       COUNT(sc.student_class_id) AS enrolled_count,
       SUM(CASE WHEN fg.status = 'Pass' THEN 1 ELSE 0 END) AS passed_count,
       SUM(CASE WHEN fg.status = 'Fail' THEN 1 ELSE 0 END) AS failed_count,
       SUM(CASE WHEN fg.status = 'Pending' THEN 1 ELSE 0 END) AS pending_count,
       COUNT(sc.student_class_id) - COUNT(fg.student_class_id) AS missing_count,
       AVG(CASE WHEN fg.status IN ('Pass', 'Fail') THEN fg.final_grade END) AS average_final_grade,
       MIN(CASE WHEN fg.status IN ('Pass', 'Fail') THEN fg.final_grade END) AS minimum_final_grade,
       MAX(CASE WHEN fg.status IN ('Pass', 'Fail') THEN fg.final_grade END) AS maximum_final_grade
FROM classes c
LEFT JOIN student_classes sc ON sc.class_id = c.class_id
LEFT JOIN final_grades fg ON fg.student_class_id = sc.student_class_id
GROUP BY c.class_id, c.school_year, c.school_semester;
