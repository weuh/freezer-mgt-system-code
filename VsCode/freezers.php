<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mobile-api-auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function freezerJsonResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    freezerJsonResponse(401, ['error' => 'authentication_required']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    freezerJsonResponse(405, ['error' => 'method_not_allowed']);
}

$submittedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
    freezerJsonResponse(403, ['error' => 'request_verification_failed']);
}

$input = mobileApiReadJsonObject();

try {
    $pdo = database();
    $actorQuery = $pdo->prepare('SELECT role, is_active FROM users WHERE id = :id LIMIT 1');
    $actorQuery->execute(['id' => (int) $_SESSION['user_id']]);
    $actor = $actorQuery->fetch();
    if (!$actor || !(int) $actor['is_active']) {
        freezerJsonResponse(401, ['error' => 'authentication_required']);
    }
    if ($actor['role'] !== 'field_officer') {
        freezerJsonResponse(403, ['error' => 'field_officer_required']);
    }

    $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
    $serialNumber = isset($input['serial_number']) && is_string($input['serial_number'])
        ? strtoupper(trim($input['serial_number']))
        : '';
    $location = isset($input['location']) && is_string($input['location']) ? trim($input['location']) : '';
    $modelInput = $input['model'] ?? '';
    if (!is_string($modelInput)) {
        freezerJsonResponse(422, ['error' => 'invalid_freezer_details']);
    }
    $model = trim($modelInput);

    if (
        $name === '' || strlen($name) > 100 ||
        $serialNumber === '' || strlen($serialNumber) > 80 ||
        !preg_match('/\A[A-Z0-9][A-Z0-9._\/-]*\z/', $serialNumber) ||
        $location === '' || strlen($location) > 160 ||
        strlen($model) > 100
    ) {
        freezerJsonResponse(422, ['error' => 'invalid_freezer_details']);
    }

    $insert = $pdo->prepare(
        'INSERT INTO freezers (name, serial_number, location, model, created_by)
         VALUES (:name, :serial_number, :location, :model, :created_by)'
    );
    try {
        $insert->execute([
            'name' => $name,
            'serial_number' => $serialNumber,
            'location' => $location,
            'model' => $model === '' ? null : $model,
            'created_by' => (int) $_SESSION['user_id'],
        ]);
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
            freezerJsonResponse(409, ['error' => 'duplicate_serial_number']);
        }
        throw $exception;
    }

    freezerJsonResponse(201, [
        'id' => (int) $pdo->lastInsertId(),
        'name' => $name,
        'serial_number' => $serialNumber,
        'location' => $location,
        'model' => $model,
    ]);
} catch (PDOException $exception) {
    error_log('Coldspace freezer registration failed: ' . $exception->getMessage());
    freezerJsonResponse(500, ['error' => 'service_unavailable']);
}
