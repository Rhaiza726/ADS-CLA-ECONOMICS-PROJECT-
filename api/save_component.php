<?php
/**
 * AJAX API: Save/Update/Delete Grading Component
 * 
 * Configures component weights and maximum scores dynamically,
 * recalculates total class weights, and returns updated components in JSON.
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/write_api.php';

if (!is_logged_in() || current_user()['role'] !== 'instructor') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$input_data = write_api_input();

$pdo = db_connect();
$instructor = get_current_instructor($pdo);
if (!$instructor) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Instructor profile not found.']);
    exit;
}

$action = $input_data['action'] ?? '';
$class_id = (write_api_id($input_data['class_id'] ?? null) ?? 0);

if ($class_id <= 0 || !instructor_owns_class($pdo, $class_id)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Permission denied: class not assigned to you.']);
    exit;
}

try {
    if ($action === 'add') {
        $name   = is_string($input_data['component_name'] ?? null) ? trim($input_data['component_name']) : '';
        $weight = write_api_number($input_data['weight_percentage'] ?? null);
        $max    = write_api_number($input_data['maximum_score'] ?? null);

        if ($name === '' || $weight === null || $weight <= 0 || $weight > 100 || $max === null || $max <= 0 || $max > 99999999.99) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'All fields are required. Weight and Max Score must be positive.']);
            exit;
        }

        $stmt = $pdo->prepare('INSERT INTO grading_components (class_id, component_name, weight_percentage, maximum_score) VALUES (?, ?, ?, ?)');
        $stmt->execute([$class_id, $name, $weight, $max]);
        $new_id = $pdo->lastInsertId();

    } elseif ($action === 'delete') {
        $component_id = (write_api_id($input_data['component_id'] ?? null) ?? 0);

        $stmt = $pdo->prepare(
            'DELETE FROM grading_components
             WHERE component_id = ? AND class_id = ?
               AND NOT EXISTS (SELECT 1 FROM grades WHERE grades.component_id = grading_components.component_id)'
        );
        $stmt->execute([$component_id, $class_id]);
        if ($stmt->rowCount() === 0) {
            $stmt = $pdo->prepare('SELECT component_id FROM grading_components WHERE component_id = ? AND class_id = ?');
            $stmt->execute([$component_id, $class_id]);
            if (!$stmt->fetchColumn()) {
                write_api_error(404, 'Component is not in this class.');
            }
            write_api_error(409, 'Cannot delete a component with recorded grades.');
        }
    } elseif ($action === 'update_weights') {
        $weights = $input_data['weights'] ?? null;
        if (!is_array($weights) || $weights === []) {
            write_api_error(422, 'Provide component weights keyed by component ID.');
        }
        $pdo->beginTransaction();
        $scope = $pdo->prepare('SELECT component_id FROM grading_components WHERE class_id = ? FOR UPDATE');
        $scope->execute([$class_id]);
        $valid = array_flip($scope->fetchAll(PDO::FETCH_COLUMN));
        $stmt = $pdo->prepare('UPDATE grading_components SET weight_percentage = ? WHERE component_id = ? AND class_id = ?');
        foreach ($weights as $cid => $wt) {
            $weight = write_api_number($wt);
            if (!isset($valid[$cid]) || $weight === null || $weight <= 0 || $weight > 100) {
                $pdo->rollBack();
                write_api_error(422, 'Each component must belong to this class and have a weight from 0 to 100, excluding zero.');
            }
            $stmt->execute([$weight, $cid, $class_id]);
        }
        $pdo->commit();
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
        exit;
    }

    // Return refreshed components list and total weight
    $stmt = $pdo->prepare('SELECT * FROM grading_components WHERE class_id = ? ORDER BY component_id ASC');
    $stmt->execute([$class_id]);
    $components = $stmt->fetchAll();

    $total_weight = 0.0;
    foreach ($components as $c) {
        $total_weight += (float)$c['weight_percentage'];
    }

    echo json_encode([
        'success'      => true,
        'message'      => 'Grading components updated.',
        'total_weight' => round($total_weight, 2),
        'is_valid'     => (abs($total_weight - 100.0) < 0.01),
        'components'   => $components
    ]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    error_log($e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Unable to save changes.']);
}
