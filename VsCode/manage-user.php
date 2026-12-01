<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

function returnToDashboard(string $result = ''): never
{
    $location = 'index.php#team';
    if ($result === 'updated') {
        $location = 'index.php?updated=1#team';
    } elseif ($result !== '') {
        $location = 'index.php?team_error=' . rawurlencode($result) . '#team';
    }
    header('Location: ' . $location, true, 303);
    exit;
}

$submittedToken = $_POST['csrf_token'] ?? '';
$targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$action = $_POST['action'] ?? '';
$newRole = $_POST['role'] ?? '';
$newStatus = $_POST['is_active'] ?? '';
$confirmedDisabled = $_POST['confirmed_disabled'] ?? '';
$allowedRoles = ['super_admin', 'field_officer', 'outlet_manager', 'technician'];

if (
    !isset($_SESSION['user_id']) ||
    !is_string($submittedToken) ||
    !hash_equals($_SESSION['csrf_token'], $submittedToken) ||
    $targetId === false ||
    !is_string($action) ||
    !in_array($action, ['update_role', 'update_status', 'delete_user'], true) ||
    ($action === 'update_role' && (!is_string($newRole) || !in_array($newRole, $allowedRoles, true))) ||
    ($action === 'update_status' && !in_array($newStatus, ['0', '1'], true)) ||
    ($action === 'delete_user' && $confirmedDisabled !== '1')
) {
    returnToDashboard($action === 'delete_user' && $confirmedDisabled !== '1'
        ? 'deletion_confirmation_required'
        : 'invalid_request');
}

try {
    $pdo = database();
    $pdo->beginTransaction();

    $adminLocks = $pdo->query(
        "SELECT id, is_active FROM users WHERE role = 'super_admin' ORDER BY id FOR UPDATE"
    )->fetchAll();
    $actorQuery = $pdo->prepare('SELECT role, is_active FROM users WHERE id = :id FOR UPDATE');
    $actorQuery->execute(['id' => (int) $_SESSION['user_id']]);
    $actor = $actorQuery->fetch();
    if (!$actor || $actor['role'] !== 'super_admin' || !(int) $actor['is_active']) {
        $pdo->rollBack();
        http_response_code(403);
        exit('Only an enabled super admin can manage user accounts.');
    }

    if ($targetId === (int) $_SESSION['user_id']) {
        $pdo->rollBack();
        returnToDashboard('self_update');
    }

    $targetQuery = $pdo->prepare('SELECT role, is_active FROM users WHERE id = :id FOR UPDATE');
    $targetQuery->execute(['id' => $targetId]);
    $target = $targetQuery->fetch();
    if (!$target) {
        $pdo->rollBack();
        returnToDashboard('user_not_found');
    }

    if (
        $target['role'] === 'super_admin' &&
        in_array($action, ['update_status', 'delete_user'], true)
    ) {
        $pdo->rollBack();
        returnToDashboard('super_admin_protected');
    }

    $activeAdminCount = count(array_filter(
        $adminLocks,
        static fn (array $admin): bool => (bool) $admin['is_active']
    ));

    if ($action === 'update_role') {
        if (!(int) $target['is_active']) {
            $pdo->rollBack();
            returnToDashboard('account_disabled');
        }
        if ($target['role'] === 'super_admin' && $newRole !== 'super_admin' && $activeAdminCount <= 1) {
            $pdo->rollBack();
            returnToDashboard('last_admin');
        }

        $update = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
        $update->execute(['role' => $newRole, 'id' => $targetId]);
    } elseif ($action === 'update_status') {
        $update = $pdo->prepare('UPDATE users SET is_active = :is_active WHERE id = :id');
        $update->execute(['is_active' => (int) $newStatus, 'id' => $targetId]);
        if ($newStatus === '0') {
            $revokeTokens = $pdo->prepare('DELETE FROM mobile_api_tokens WHERE user_id = :user_id');
            $revokeTokens->execute(['user_id' => $targetId]);
        }
    } else {
        if ((int) $target['is_active']) {
            $pdo->rollBack();
            returnToDashboard('user_must_be_disabled');
        }

        $delete = $pdo->prepare('DELETE FROM users WHERE id = :id AND is_active = 0');
        $delete->execute(['id' => $targetId]);
    }

    $pdo->commit();
    returnToDashboard('updated');
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('SubZero user management failed: ' . $exception->getMessage());
    returnToDashboard('service_unavailable');
}
