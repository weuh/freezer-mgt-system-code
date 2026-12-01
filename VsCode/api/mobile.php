<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../mobile-api-auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$action = $_GET['action'] ?? '';
if (!is_string($action)) {
    mobileApiJsonResponse(400, ['error' => 'invalid_action']);
}

try {
    $pdo = database();

    if ($action === 'login') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Allow: POST');
            mobileApiJsonResponse(405, ['error' => 'method_not_allowed']);
        }

        $input = mobileApiReadJsonObject();
        $email = isset($input['email']) && is_string($input['email'])
            ? strtolower(trim($input['email']))
            : '';
        $password = isset($input['password']) && is_string($input['password'])
            ? $input['password']
            : '';

        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false || $password === '' || strlen($password) > 128) {
            mobileApiJsonResponse(401, ['error' => 'invalid_credentials']);
        }

        $query = $pdo->prepare(
            'SELECT id, first_name, last_name, email, organization, role, password_hash, is_active
             FROM users WHERE email = :email LIMIT 1'
        );
        $query->execute(['email' => $email]);
        $user = $query->fetch();

        if (!$user || !(int) $user['is_active'] || !password_verify($password, $user['password_hash'])) {
            mobileApiJsonResponse(401, ['error' => 'invalid_credentials']);
        }
        if ($user['role'] === 'super_admin') {
            mobileApiJsonResponse(403, ['error' => 'web_dashboard_required']);
        }

        $token = bin2hex(random_bytes(32));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + 30 * 24 * 60 * 60);
        $saveToken = $pdo->prepare(
            'INSERT INTO mobile_api_tokens (user_id, token_hash, expires_at)
             VALUES (:user_id, :token_hash, :expires_at)'
        );
        $saveToken->execute([
            'user_id' => (int) $user['id'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => $expiresAt,
        ]);

        mobileApiJsonResponse(200, [
            'token' => $token,
            'expires_at' => gmdate('c', strtotime($expiresAt . ' UTC')),
            'user' => [
                'id' => (int) $user['id'],
                'name' => $user['first_name'] . ' ' . $user['last_name'],
                'email' => $user['email'],
                'organization' => $user['organization'],
                'role' => $user['role'],
            ],
        ]);
    }

    $token = mobileApiBearerToken();
    $user = $token === null ? null : mobileApiAuthenticate($pdo, $token);
    if ($user === null) {
        mobileApiJsonResponse(401, ['error' => 'authentication_required']);
    }
    if ($user['role'] === 'super_admin') {
        mobileApiJsonResponse(403, ['error' => 'web_dashboard_required']);
    }

    if ($action === 'logout') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Allow: POST');
            mobileApiJsonResponse(405, ['error' => 'method_not_allowed']);
        }

        $deleteToken = $pdo->prepare('DELETE FROM mobile_api_tokens WHERE token_hash = :token_hash');
        $deleteToken->execute(['token_hash' => hash('sha256', $token)]);
        mobileApiJsonResponse(200, ['status' => 'signed_out']);
    }

    if ($action !== 'dashboard' || $_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
        mobileApiJsonResponse(404, ['error' => 'not_found']);
    }

    $actorId = (int) $user['id'];
    if ($user['role'] === 'field_officer') {
        $freezerQuery = $pdo->prepare(
            'SELECT id, name, serial_number, location, model, status, created_at
             FROM freezers WHERE created_by = :user_id ORDER BY created_at DESC, id DESC'
        );
        $freezerQuery->execute(['user_id' => $actorId]);
    } elseif ($user['role'] === 'outlet_manager') {
        $freezerQuery = $pdo->query(
            'SELECT id, name, serial_number, location, model, status, created_at
             FROM freezers ORDER BY name, id'
        );
    } elseif ($user['role'] === 'technician') {
        $freezerQuery = $pdo->prepare(
            'SELECT DISTINCT f.id, f.name, f.serial_number, f.location, f.model, f.status, f.created_at
             FROM freezers f
             JOIN repair_requests rr ON rr.freezer_id = f.id
             WHERE rr.assigned_technician_id = :user_id
             ORDER BY f.name, f.id'
        );
        $freezerQuery->execute(['user_id' => $actorId]);
    } else {
        mobileApiJsonResponse(403, ['error' => 'unsupported_role']);
    }

    $freezers = $freezerQuery->fetchAll();
    $repairs = [];
    if ($user['role'] !== 'field_officer') {
        $repairSql = 'SELECT rr.id, rr.description, rr.resolution_notes, rr.status, rr.created_at, rr.completed_at,
                             f.id AS freezer_id, f.name AS freezer_name, f.serial_number, f.location,
                             COALESCE(reporter.first_name, \'Deleted\') AS reporter_first_name,
                             COALESCE(reporter.last_name, \'account\') AS reporter_last_name
                      FROM repair_requests rr
                      JOIN freezers f ON f.id = rr.freezer_id
                      LEFT JOIN users reporter ON reporter.id = rr.reported_by';
        if ($user['role'] === 'outlet_manager') {
            $repairQuery = $pdo->prepare($repairSql . ' WHERE rr.reported_by = :user_id ORDER BY rr.created_at DESC LIMIT 50');
        } else {
            $repairQuery = $pdo->prepare($repairSql . ' WHERE rr.assigned_technician_id = :user_id ORDER BY rr.created_at DESC LIMIT 50');
        }
        $repairQuery->execute(['user_id' => $actorId]);
        $repairs = $repairQuery->fetchAll();
    }

    mobileApiJsonResponse(200, [
        'user' => [
            'id' => $actorId,
            'name' => $user['first_name'] . ' ' . $user['last_name'],
            'email' => $user['email'],
            'organization' => $user['organization'],
            'role' => $user['role'],
        ],
        'freezers' => $freezers,
        'repairs' => $repairs,
        'temperatures_are_demo' => true,
    ]);
} catch (PDOException $exception) {
    error_log('Coldspace mobile API failed: ' . $exception->getMessage());
    mobileApiJsonResponse(500, ['error' => 'service_unavailable']);
}
