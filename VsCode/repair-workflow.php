<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mobile-api-auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function repairJsonResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}

if (!isset($_SESSION['user_id']) && mobileApiBearerToken() === null) {
    repairJsonResponse(401, ['error' => 'authentication_required']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    repairJsonResponse(405, ['error' => 'method_not_allowed']);
}

$bearerToken = mobileApiBearerToken();
if ($bearerToken === null) {
    $submittedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        repairJsonResponse(403, ['error' => 'request_verification_failed']);
    }
}

$input = mobileApiReadJsonObject();

$action = $input['action'] ?? '';
$requestId = filter_var($input['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$freezerId = filter_var($input['freezer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$technicianId = filter_var($input['technician_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$description = isset($input['description']) && is_string($input['description']) ? trim($input['description']) : '';
$resolutionNotes = isset($input['resolution_notes']) && is_string($input['resolution_notes'])
    ? trim($input['resolution_notes'])
    : '';

if (!is_string($action) || !in_array($action, ['report', 'assign', 'start', 'complete', 'mark_read'], true)) {
    repairJsonResponse(400, ['error' => 'invalid_action']);
}
if (
    ($action === 'report' && ($freezerId === false || $description === '' || strlen($description) > 5000)) ||
    ($action === 'assign' && ($requestId === false || $technicianId === false)) ||
    ($action === 'start' && $requestId === false) ||
    ($action === 'complete' && ($requestId === false || $resolutionNotes === '' || strlen($resolutionNotes) > 5000))
) {
    repairJsonResponse(422, ['error' => 'invalid_repair_details']);
}

try {
    $pdo = database();
    $actorId = (int) ($_SESSION['user_id'] ?? 0);
    if ($bearerToken !== null) {
        $mobileActor = mobileApiAuthenticate($pdo, $bearerToken);
        if ($mobileActor === null) {
            repairJsonResponse(401, ['error' => 'authentication_required']);
        }
        if ($mobileActor['role'] === 'super_admin') {
            repairJsonResponse(403, ['error' => 'web_dashboard_required']);
        }
        $actorId = (int) $mobileActor['id'];
    }
    $pdo->beginTransaction();

    $actorQuery = $pdo->prepare('SELECT id, role, is_active FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
    $actorQuery->execute(['id' => $actorId]);
    $actor = $actorQuery->fetch();
    if (!$actor || !(int) $actor['is_active']) {
        $pdo->rollBack();
        repairJsonResponse(401, ['error' => 'authentication_required']);
    }

    $actorId = (int) $actor['id'];
    $actorRole = $actor['role'];

    if ($action === 'mark_read') {
        $markRead = $pdo->prepare(
            'UPDATE user_notifications SET read_at = CURRENT_TIMESTAMP
             WHERE recipient_id = :recipient_id AND read_at IS NULL'
        );
        $markRead->execute(['recipient_id' => $actorId]);
        $pdo->commit();
        repairJsonResponse(200, ['status' => 'notifications_read']);
    }

    if ($action === 'report') {
        if ($actorRole !== 'outlet_manager') {
            $pdo->rollBack();
            repairJsonResponse(403, ['error' => 'outlet_owner_required']);
        }

        $freezerQuery = $pdo->prepare('SELECT id, name, serial_number, status FROM freezers WHERE id = :id LIMIT 1 FOR UPDATE');
        $freezerQuery->execute(['id' => $freezerId]);
        $freezer = $freezerQuery->fetch();
        if (!$freezer) {
            $pdo->rollBack();
            repairJsonResponse(404, ['error' => 'freezer_not_found']);
        }
        if ($freezer['status'] !== 'deployed') {
            $pdo->rollBack();
            repairJsonResponse(409, ['error' => 'freezer_unavailable']);
        }

        $openRequest = $pdo->prepare(
            "SELECT id FROM repair_requests
             WHERE freezer_id = :freezer_id AND status IN ('open', 'under_repair')
             LIMIT 1 FOR UPDATE"
        );
        $openRequest->execute(['freezer_id' => $freezerId]);
        if ($openRequest->fetchColumn() !== false) {
            $pdo->rollBack();
            repairJsonResponse(409, ['error' => 'fault_report_already_open']);
        }

        $admins = $pdo->query("SELECT id FROM users WHERE role = 'super_admin' AND is_active = 1")->fetchAll();
        if ($admins === []) {
            $pdo->rollBack();
            repairJsonResponse(503, ['error' => 'administrator_unavailable']);
        }

        $insert = $pdo->prepare(
            "INSERT INTO repair_requests (freezer_id, reported_by, description, status)
             VALUES (:freezer_id, :reported_by, :description, 'open')"
        );
        $insert->execute([
            'freezer_id' => $freezerId,
            'reported_by' => $actorId,
            'description' => $description,
        ]);
        $newRequestId = (int) $pdo->lastInsertId();
        $message = 'New fault report for ' . $freezer['name'] . ' (' . $freezer['serial_number'] . ').';
        $notify = $pdo->prepare(
            'INSERT INTO user_notifications (recipient_id, repair_request_id, message)
             VALUES (:recipient_id, :repair_request_id, :message)'
        );
        foreach ($admins as $admin) {
            $notify->execute([
                'recipient_id' => (int) $admin['id'],
                'repair_request_id' => $newRequestId,
                'message' => $message,
            ]);
        }

        $pdo->commit();
        repairJsonResponse(201, ['id' => $newRequestId, 'status' => 'open']);
    }

    if ($action === 'assign') {
        if ($actorRole !== 'super_admin') {
            $pdo->rollBack();
            repairJsonResponse(403, ['error' => 'administrator_required']);
        }

        $technicianQuery = $pdo->prepare("SELECT id FROM users WHERE id = :id AND role = 'technician' AND is_active = 1 LIMIT 1");
        $technicianQuery->execute(['id' => $technicianId]);
        if ($technicianQuery->fetchColumn() === false) {
            $pdo->rollBack();
            repairJsonResponse(404, ['error' => 'technician_not_found']);
        }

        $requestQuery = $pdo->prepare(
            'SELECT rr.id, rr.status, rr.reported_by, f.id AS freezer_id, f.name AS freezer_name,
                    f.serial_number, f.status AS freezer_status
             FROM repair_requests rr
             JOIN freezers f ON f.id = rr.freezer_id
             WHERE rr.id = :id
             LIMIT 1 FOR UPDATE'
        );
        $requestQuery->execute(['id' => $requestId]);
        $request = $requestQuery->fetch();
        if (!$request) {
            $pdo->rollBack();
            repairJsonResponse(404, ['error' => 'request_not_found']);
        }
        if ($request['status'] !== 'open' || $request['freezer_status'] !== 'deployed') {
            $pdo->rollBack();
            repairJsonResponse(409, ['error' => 'request_not_assignable']);
        }

        $updateRequest = $pdo->prepare(
            "UPDATE repair_requests
             SET assigned_technician_id = :technician_id, assigned_by = :assigned_by,
                 assigned_at = CURRENT_TIMESTAMP
             WHERE id = :id"
        );
        $updateRequest->execute([
            'technician_id' => $technicianId,
            'assigned_by' => $actorId,
            'id' => $requestId,
        ]);
        $message = 'Repair assigned: ' . $request['freezer_name'] . ' (' . $request['serial_number'] . ') is open and ready for you.';
        $notify = $pdo->prepare(
            'INSERT INTO user_notifications (recipient_id, repair_request_id, message)
             VALUES (:recipient_id, :repair_request_id, :message)'
        );
        $notify->execute([
            'recipient_id' => $technicianId,
            'repair_request_id' => $requestId,
            'message' => $message,
        ]);
        if ($request['reported_by'] !== null) {
            $notify->execute([
                'recipient_id' => (int) $request['reported_by'],
                'repair_request_id' => $requestId,
                'message' => 'Your fault report for ' . $request['freezer_name'] . ' has been assigned to a technician.',
            ]);
        }

        $pdo->commit();
        repairJsonResponse(200, ['id' => (int) $requestId, 'status' => 'open']);
    }

    if (!in_array($action, ['start', 'complete'], true) || $actorRole !== 'technician') {
        $pdo->rollBack();
        repairJsonResponse(403, ['error' => 'technician_required']);
    }

    $requestQuery = $pdo->prepare(
        'SELECT rr.id, rr.status, rr.reported_by, f.id AS freezer_id, f.name AS freezer_name,
                f.serial_number, f.status AS freezer_status
         FROM repair_requests rr
         JOIN freezers f ON f.id = rr.freezer_id
         WHERE rr.id = :id AND rr.assigned_technician_id = :technician_id
         LIMIT 1 FOR UPDATE'
    );
    $requestQuery->execute(['id' => $requestId, 'technician_id' => $actorId]);
    $request = $requestQuery->fetch();
    if (!$request) {
        $pdo->rollBack();
        repairJsonResponse(404, ['error' => 'assigned_request_not_found']);
    }
    if ($action === 'start') {
        if ($request['status'] !== 'open' || $request['freezer_status'] !== 'deployed') {
            $pdo->rollBack();
            repairJsonResponse(409, ['error' => 'request_not_startable']);
        }

        $pdo->prepare(
            "UPDATE repair_requests SET status = 'under_repair' WHERE id = :id"
        )->execute(['id' => $requestId]);
        $pdo->prepare("UPDATE freezers SET status = 'under_repair' WHERE id = :id")
            ->execute(['id' => (int) $request['freezer_id']]);
        if ($request['reported_by'] !== null) {
            $pdo->prepare(
                'INSERT INTO user_notifications (recipient_id, repair_request_id, message)
                 VALUES (:recipient_id, :repair_request_id, :message)'
            )->execute([
                'recipient_id' => (int) $request['reported_by'],
                'repair_request_id' => $requestId,
                'message' => 'A technician has started work on ' . $request['freezer_name'] . '.',
            ]);
        }
        $pdo->commit();
        repairJsonResponse(200, ['id' => (int) $requestId, 'status' => 'under_repair']);
    }

    if ($request['status'] !== 'under_repair') {
        $pdo->rollBack();
        repairJsonResponse(409, ['error' => 'request_not_completable']);
    }

    $admins = $pdo->query("SELECT id FROM users WHERE role = 'super_admin' AND is_active = 1")->fetchAll();
    $pdo->prepare(
        "UPDATE repair_requests
         SET status = 'deployed', resolution_notes = :resolution_notes, completed_at = CURRENT_TIMESTAMP
         WHERE id = :id"
    )->execute(['resolution_notes' => $resolutionNotes, 'id' => $requestId]);
    $pdo->prepare("UPDATE freezers SET status = 'deployed' WHERE id = :id")
        ->execute(['id' => (int) $request['freezer_id']]);

    $notify = $pdo->prepare(
        'INSERT INTO user_notifications (recipient_id, repair_request_id, message)
         VALUES (:recipient_id, :repair_request_id, :message)'
    );
    $completedMessage = 'Repair complete: ' . $request['freezer_name'] . ' (' . $request['serial_number'] . ') is deployed again.';
    if ($request['reported_by'] !== null) {
        $notify->execute([
            'recipient_id' => (int) $request['reported_by'],
            'repair_request_id' => $requestId,
            'message' => $completedMessage,
        ]);
    }
    foreach ($admins as $admin) {
        $notify->execute([
            'recipient_id' => (int) $admin['id'],
            'repair_request_id' => $requestId,
            'message' => $completedMessage,
        ]);
    }

    $pdo->commit();
    repairJsonResponse(200, ['id' => (int) $requestId, 'status' => 'deployed']);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Coldspace repair workflow failed: ' . $exception->getMessage());
    repairJsonResponse(500, ['error' => 'service_unavailable']);
}
