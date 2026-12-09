<?php

/**
 * Read a write API payload while preserving form and JSON CSRF support.
 */
function write_api_input(): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        write_api_error(405, 'Use POST for this endpoint.');
    }

    verify_csrf();
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($type === 'application/json') {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload) || array_is_list($payload)) {
            write_api_error(400, 'Expected a JSON object.');
        }
        return $payload;
    }

    return $_POST;
}

function write_api_error(int $status, string $message): never {
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

function write_api_id(mixed $value): ?int {
    if (!is_int($value) && !is_string($value)) {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function write_api_number(mixed $value): ?float {
    if (!is_numeric($value)) {
        return null;
    }
    $number = (float)$value;
    return is_finite($number) ? $number : null;
}
