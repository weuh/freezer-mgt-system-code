<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Method not allowed.');
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Sign in to export reports.');
}

$type = $_GET['type'] ?? '';
if (!is_string($type) || !in_array($type, ['freezers', 'repairs'], true)) {
    http_response_code(400);
    exit('Choose a valid report type.');
}

try {
    $pdo = database();
    $userQuery = $pdo->prepare('SELECT role, is_active FROM users WHERE id = :id LIMIT 1');
    $userQuery->execute(['id' => (int) $_SESSION['user_id']]);
    $user = $userQuery->fetch();

    if (!$user || !(int) $user['is_active']) {
        http_response_code(401);
        exit('Sign in to export reports.');
    }

    if ($type === 'freezers') {
        $sql = 'SELECT f.id, f.name, f.serial_number, f.location, f.model, f.status, f.created_at,
                       COALESCE(CONCAT(u.first_name, \' \', u.last_name), \'Deleted account\') AS registered_by
                FROM freezers f
                LEFT JOIN users u ON u.id = f.created_by';

        if ($user['role'] === 'field_officer') {
            $sql .= ' WHERE f.created_by = :user_id';
            $query = $pdo->prepare($sql . ' ORDER BY f.created_at DESC, f.id DESC');
            $query->execute(['user_id' => (int) $_SESSION['user_id']]);
        } elseif ($user['role'] === 'technician') {
            $sql .= ' WHERE EXISTS (
                          SELECT 1 FROM repair_requests rr
                          WHERE rr.freezer_id = f.id AND rr.assigned_technician_id = :user_id
                      )';
            $query = $pdo->prepare($sql . ' ORDER BY f.created_at DESC, f.id DESC');
            $query->execute(['user_id' => (int) $_SESSION['user_id']]);
        } elseif (in_array($user['role'], ['super_admin', 'outlet_manager'], true)) {
            $query = $pdo->query($sql . ' ORDER BY f.created_at DESC, f.id DESC');
        } else {
            http_response_code(403);
            exit('You cannot export freezer reports.');
        }

        $headers = ['Freezer ID', 'Name', 'Serial number', 'Location', 'Model', 'Status', 'Registered at', 'Registered by'];
    } else {
        if (!in_array($user['role'], ['super_admin', 'outlet_manager', 'technician'], true)) {
            http_response_code(403);
            exit('You cannot export repair reports.');
        }

        $sql = 'SELECT rr.id, f.name AS freezer_name, f.serial_number, rr.description, rr.status,
                       COALESCE(CONCAT(reporter.first_name, \' \', reporter.last_name), \'Deleted account\') AS reported_by,
                       COALESCE(CONCAT(technician.first_name, \' \', technician.last_name), \'\') AS technician,
                       rr.created_at, rr.assigned_at, rr.completed_at, rr.resolution_notes
                FROM repair_requests rr
                JOIN freezers f ON f.id = rr.freezer_id
                LEFT JOIN users reporter ON reporter.id = rr.reported_by
                LEFT JOIN users technician ON technician.id = rr.assigned_technician_id';

        if ($user['role'] === 'outlet_manager') {
            $sql .= ' WHERE rr.reported_by = :user_id';
            $query = $pdo->prepare($sql . ' ORDER BY rr.created_at DESC, rr.id DESC');
            $query->execute(['user_id' => (int) $_SESSION['user_id']]);
        } elseif ($user['role'] === 'technician') {
            $sql .= ' WHERE rr.assigned_technician_id = :user_id';
            $query = $pdo->prepare($sql . ' ORDER BY rr.created_at DESC, rr.id DESC');
            $query->execute(['user_id' => (int) $_SESSION['user_id']]);
        } else {
            $query = $pdo->query($sql . ' ORDER BY rr.created_at DESC, rr.id DESC');
        }

        $headers = ['Request ID', 'Freezer', 'Serial number', 'Description', 'Status', 'Reported by', 'Assigned technician', 'Reported at', 'Assigned at', 'Completed at', 'Resolution notes'];
    }

    $rows = $query->fetchAll(PDO::FETCH_NUM);
} catch (PDOException $exception) {
    error_log('Coldspace report export failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('The report could not be generated.');
}

function safeCsvValue(mixed $value): string
{
    $value = $value === null ? '' : (string) $value;

    if (preg_match('/\A[\x00-\x20]*[=+\-@]/', $value) === 1) {
        return '\'' . $value;
    }

    return $value;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . ($type === 'freezers' ? 'freezer-report.csv' : 'repair-report.csv') . '"');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$output = fopen('php://output', 'wb');
if ($output === false) {
    http_response_code(500);
    exit('The report could not be generated.');
}

fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, $headers, ',', '"', '');
foreach ($rows as $row) {
    fputcsv($output, array_map('safeCsvValue', $row), ',', '"', '');
}
fclose($output);
