-- Run through tests/sql_requirements.php against a fresh isolated fixture.
-- JOIN: preserve every subject, including subjects with no assigned class.
SELECT s.subject_id, COUNT(c.class_id) AS assigned_classes
FROM classes c RIGHT JOIN subjects s ON c.subject_id = s.subject_id
GROUP BY s.subject_id;

-- UNION: unique staff actors with audit or finalization activity.
SELECT user_id AS actor_id FROM audit_logs WHERE user_id IS NOT NULL
UNION
SELECT finalized_by FROM final_grades WHERE finalized_by IS NOT NULL;

-- UNION ALL: retain separate audit events and current final-grade records for reconciliation.
SELECT 'audit' AS source, log_id AS source_id, created_at AS event_time FROM audit_logs
UNION ALL
SELECT 'final_grade', final_grade_id, finalized_at FROM final_grades WHERE finalized_at IS NOT NULL;

-- IN (subquery): students with enrollments.
SELECT student_id FROM students
WHERE student_id IN (SELECT student_id FROM student_classes);

-- NOT IN (subquery): student_classes.student_id is nonnullable.
SELECT student_id FROM students
WHERE student_id NOT IN (SELECT student_id FROM student_classes);

-- EXISTS: sessions with at least one recorded attendance row.
SELECT cs.session_id FROM class_sessions cs
WHERE EXISTS (SELECT 1 FROM attendance a WHERE a.session_id = cs.session_id);

-- NOT EXISTS: classes with no recorded final grades.
SELECT c.class_id FROM classes c
WHERE NOT EXISTS (
    SELECT 1 FROM student_classes sc
    JOIN final_grades fg ON fg.student_class_id = sc.student_class_id
    WHERE sc.class_id = c.class_id AND fg.status IN ('Pass', 'Fail')
);

-- HAVING: compare class score distributions only where at least two grades are available.
SELECT sc.class_id, AVG(fg.final_grade) AS average_grade,
       MIN(fg.final_grade) AS lowest_grade, MAX(fg.final_grade) AS highest_grade
FROM student_classes sc JOIN final_grades fg ON fg.student_class_id = sc.student_class_id
WHERE fg.status IN ('Pass', 'Fail')
GROUP BY sc.class_id HAVING COUNT(fg.final_grade) >= 2;
