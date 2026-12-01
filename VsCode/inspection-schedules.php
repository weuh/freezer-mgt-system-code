<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mobile-api-auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function inspectionScheduleResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    inspectionScheduleResponse(401, ['error' => 'authentication_required']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    inspectionScheduleResponse(405, ['error' => 'method_not_allowed']);
}

$submittedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
    inspectionScheduleResponse(403, ['error' => 'request_verification_failed']);
}

$input = mobileApiReadJsonObject();
$freezerId = filter_var($input['freezer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$assignedToInput = $input['assigned_to'] ?? null;
$assignedTo = $assignedToInput === null || $assignedToInput === ''
    ? null
    : filter_var($assignedToInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$nextDueDate = $input['next_due_date'] ?? '';

if (
    $freezerId === false ||
    ($assignedTo === false && $assignedTo !== null) ||
    !is_string($nextDueDate) ||
    !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $nextDueDate)
) {
    inspectionScheduleResponse(422, ['error' => 'invalid_schedule_details']);
}

$parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $nextDueDate);
$dateErrors = DateTimeImmutable::getLastErrors();
if (
    $parsedDate === false ||
    ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
    $parsedDate < new DateTimeImmutable('today')
) {
    inspectionScheduleResponse(422, ['error' => 'invalid_schedule_date']);
}

try {
    $pdo = database();
    $actorQuery = $pdo->prepare('SELECT role, is_active FROM users WHERE id = :id LIMIT 1');
    $actorQuery->execute(['id' => (int) $_SESSION['user_id']]);
    $actor = $actorQuery->fetch();
    if (!$actor || $actor['role'] !== 'super_admin' || !(int) $actor['is_active']) {
        inspectionScheduleResponse(403, ['error' => 'super_admin_required']);
    }

    $freezerQuery = $pdo->prepare('SELECT id, name, serial_number FROM freezers WHERE id = :id LIMIT 1');
    $freezerQuery->execute(['id' => (int) $freezerId]);
    $freezer = $freezerQuery->fetch();
    if (!$freezer) {
        inspectionScheduleResponse(404, ['error' => 'freezer_not_found']);
    }

    if ($assignedTo !== null) {
        $assigneeQuery = $pdo->prepare(
            "SELECT id FROM users WHERE id = :id AND role = 'field_officer' AND is_active = 1 LIMIT 1"
        );
        $assigneeQuery->execute(['id' => (int) $assignedTo]);
        if (!$assigneeQuery->fetch()) {
            inspectionScheduleResponse(422, ['error' => 'invalid_assignee']);
        }
    }

    $insert = $pdo->prepare(
        'INSERT INTO freezer_inspection_schedules
            (freezer_id, assigned_to, frequency_months, next_due_date, created_by)
         VALUES (:freezer_id, :assigned_to, 1, :next_due_date, :created_by)'
    );
    try {
        $insert->execute([
            'freezer_id' => (int) $freezerId,
            'assigned_to' => $assignedTo === null ? null : (int) $assignedTo,
            'next_due_date' => $nextDueDate,
            'created_by' => (int) $_SESSION['user_id'],
        ]);
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
            inspectionScheduleResponse(409, ['error' => 'schedule_already_exists']);
        }
        throw $exception;
    }

    inspectionScheduleResponse(201, [
        'id' => (int) $pdo->lastInsertId(),
        'freezer_name' => $freezer['name'],
        'serial_number' => $freezer['serial_number'],
        'next_due_date' => $nextDueDate,
        'frequency_months' => 1,
    ]);
} catch (PDOException $exception) {
    error_log('Coldspace inspection schedule creation failed: ' . $exception->getMessage());
    inspectionScheduleResponse(500, ['error' => 'service_unavailable']);
}
