<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.html', true, 303);
    exit;
}

header('Cache-Control: no-store, private');
$userQuery = database()->prepare('SELECT id, first_name, last_name, email, organization, role, is_active FROM users WHERE id = :id LIMIT 1');
$userQuery->execute(['id' => (int) $_SESSION['user_id']]);
$currentUser = $userQuery->fetch();
if (!$currentUser || !(int) $currentUser['is_active']) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.html', true, 303);
    exit;
}

$roleLabels = [
    'super_admin' => 'Super admin',
    'field_officer' => 'Field officer',
    'outlet_manager' => 'Outlet owner / manager',
    'technician' => 'Technician',
];
$role = $currentUser['role'];
if (!isset($roleLabels[$role])) {
    http_response_code(403);
    exit('This account has no valid dashboard role.');
}
$dashboardConfigs = [
    'super_admin' => [
        'title' => 'Organization overview',
        'subtitle' => 'Monitor facility health and manage Coldspace access across your organization.',
        'focus' => 'Organization-wide operations',
        'inventory' => true,
        'add_stock' => true,
        'activity' => true,
        'sensors' => true,
        'users' => true,
    ],
    'field_officer' => [
        'title' => 'Field operations',
        'subtitle' => 'Review freezer conditions and the latest facility activity for your field work.',
        'focus' => 'Inspections & facility alerts',
        'inventory' => false,
        'add_stock' => false,
        'activity' => true,
        'sensors' => false,
        'users' => false,
    ],
    'outlet_manager' => [
        'title' => 'Outlet overview',
        'subtitle' => 'Keep an eye on freezer conditions and manage your outlet stock.',
        'focus' => 'Outlet stock & freezer health',
        'inventory' => true,
        'add_stock' => true,
        'activity' => true,
        'sensors' => false,
        'users' => false,
    ],
    'technician' => [
        'title' => 'Equipment operations',
        'subtitle' => 'Review freezer temperatures, sensor health, and recent maintenance activity.',
        'focus' => 'Equipment health & maintenance',
        'inventory' => false,
        'add_stock' => false,
        'activity' => true,
        'sensors' => true,
        'users' => false,
    ],
];
$dashboard = $dashboardConfigs[$role];
$pdo = database();
$fieldFreezers = [];
$dashboardFieldFreezers = [];
$fieldFreezerCount = 0;
$showSampleFreezers = false;
if ($role === 'field_officer') {
    $freezerQuery = $pdo->prepare(
        'SELECT id, name, serial_number, location, model, status, created_at
         FROM freezers
         WHERE created_by = :created_by
         ORDER BY created_at DESC, id DESC'
    );
    $freezerQuery->execute(['created_by' => (int) $currentUser['id']]);
    $fieldFreezers = $freezerQuery->fetchAll();
    $fieldFreezerCount = count($fieldFreezers);
    $showSampleFreezers = $fieldFreezers === [];
    $dashboardFieldFreezers = $fieldFreezers;

    if ($showSampleFreezers) {
        $dashboardFieldFreezers = [
            [
                'id' => 'DEMO-01',
                'name' => 'Walk-in Freezer A',
                'serial_number' => 'DEMO-SZ-1001',
                'location' => 'North Storage Room',
                'model' => 'PolarCool PC-400',
                'status' => 'deployed',
                'created_at' => null,
            ],
            [
                'id' => 'DEMO-02',
                'name' => 'Chest Freezer B',
                'serial_number' => 'DEMO-SZ-1002',
                'location' => 'Receiving Area',
                'model' => 'ArcticStore AS-250',
                'status' => 'under_repair',
                'created_at' => null,
            ],
            [
                'id' => 'DEMO-03',
                'name' => 'Upright Freezer C',
                'serial_number' => 'DEMO-SZ-1003',
                'location' => 'Main Kitchen',
                'model' => 'FrostLine FL-320',
                'status' => 'deployed',
                'created_at' => null,
            ],
        ];
    }
}
$repairRequests = [];
$repairFreezers = [];
$dashboardFreezers = [];
$repairTechnicians = [];
$inspectionSchedules = [];
$inspectionFreezers = [];
$inspectionOfficers = [];
if (in_array($role, ['super_admin', 'outlet_manager', 'technician'], true)) {
    $repairSql = 'SELECT rr.id, rr.description, rr.resolution_notes, rr.status, rr.assigned_technician_id, rr.created_at, rr.completed_at,
                         f.name AS freezer_name, f.serial_number, f.location,
                         COALESCE(reporter.first_name, \'Deleted\') AS reporter_first_name,
                         COALESCE(reporter.last_name, \'account\') AS reporter_last_name,
                         technician.first_name AS technician_first_name, technician.last_name AS technician_last_name
                  FROM repair_requests rr
                  JOIN freezers f ON f.id = rr.freezer_id
                  LEFT JOIN users reporter ON reporter.id = rr.reported_by
                  LEFT JOIN users technician ON technician.id = rr.assigned_technician_id';
    if ($role === 'outlet_manager') {
        $repairQuery = $pdo->prepare($repairSql . ' WHERE rr.reported_by = :user_id ORDER BY rr.created_at DESC LIMIT 50');
        $repairQuery->execute(['user_id' => (int) $currentUser['id']]);
    } elseif ($role === 'technician') {
        $repairQuery = $pdo->prepare($repairSql . ' WHERE rr.assigned_technician_id = :user_id ORDER BY rr.created_at DESC LIMIT 50');
        $repairQuery->execute(['user_id' => (int) $currentUser['id']]);
    } else {
        $repairQuery = $pdo->query($repairSql . ' ORDER BY rr.created_at DESC LIMIT 50');
    }
    $repairRequests = $repairQuery->fetchAll();
}
if ($role === 'outlet_manager') {
    $dashboardFreezers = $pdo->query(
        'SELECT id, name, serial_number, location, status FROM freezers ORDER BY name'
    )->fetchAll();
    $repairFreezers = array_values(array_filter(
        $dashboardFreezers,
        static fn (array $freezer): bool => $freezer['status'] === 'deployed'
    ));
}
if ($role === 'super_admin') {
    $repairTechnicians = $pdo->query(
        "SELECT id, first_name, last_name FROM users WHERE role = 'technician' AND is_active = 1 ORDER BY first_name, last_name"
    )->fetchAll();
    $inspectionFreezers = $pdo->query(
        'SELECT id, name, serial_number FROM freezers ORDER BY name, serial_number'
    )->fetchAll();
    $inspectionOfficers = $pdo->query(
        "SELECT id, first_name, last_name FROM users WHERE role = 'field_officer' AND is_active = 1 ORDER BY first_name, last_name"
    )->fetchAll();
    $inspectionSchedules = $pdo->query(
        'SELECT s.id, s.next_due_date, f.name AS freezer_name, f.serial_number,
                u.first_name AS officer_first_name, u.last_name AS officer_last_name
         FROM freezer_inspection_schedules s
         JOIN freezers f ON f.id = s.freezer_id
         LEFT JOIN users u ON u.id = s.assigned_to
         WHERE s.is_active = 1
         ORDER BY s.next_due_date ASC, f.name ASC'
    )->fetchAll();
}
$notificationQuery = $pdo->prepare(
    'SELECT message, created_at, read_at FROM user_notifications
     WHERE recipient_id = :recipient_id ORDER BY created_at DESC LIMIT 8'
);
$notificationQuery->execute(['recipient_id' => (int) $currentUser['id']]);
$notifications = $notificationQuery->fetchAll();
$unreadNotifications = $pdo->prepare(
    'SELECT COUNT(*) FROM user_notifications WHERE recipient_id = :recipient_id AND read_at IS NULL'
);
$unreadNotifications->execute(['recipient_id' => (int) $currentUser['id']]);
$unreadNotificationCount = (int) $unreadNotifications->fetchColumn();
$displayName = htmlspecialchars($currentUser['first_name'] . ' ' . $currentUser['last_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$workspaceName = trim((string) $currentUser['organization']);
if ($workspaceName === '') {
    $workspaceName = 'Sub Zero';
}
$organization = htmlspecialchars($workspaceName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$initials = htmlspecialchars(strtoupper(substr($currentUser['first_name'], 0, 1) . substr($currentUser['last_name'], 0, 1)), ENT_QUOTES, 'UTF-8');
$roleLabel = $roleLabels[$role];

$adminUsers = [];
if ($dashboard['users']) {
    $adminUsers = $pdo->query('SELECT id, first_name, last_name, email, organization, role, is_active FROM users ORDER BY created_at DESC')->fetchAll();
}
$teamErrorMessages = [
    'invalid_request' => 'The role update request was invalid. Refresh and try again.',
    'self_update' => 'You cannot change your own role.',
    'user_not_found' => 'That user could not be found.',
    'last_admin' => 'At least one enabled super admin must remain.',
    'account_disabled' => 'Enable the account before changing its role.',
    'super_admin_protected' => 'Super-admin accounts cannot be disabled or deleted.',
    'user_must_be_disabled' => 'Disable the account before deleting it.',
    'deletion_confirmation_required' => 'Confirm that the disabled account should be deleted.',
    'service_unavailable' => 'The role could not be updated. Please try again.',
];
$teamError = $_GET['team_error'] ?? '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= htmlspecialchars($dashboard['subtitle'], ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?> dashboard | SubZero</title>
    <style>
        :root {
            color-scheme: light;
            --ink: #172a3a;
            --muted: #778896;
            --line: #e8eef1;
            --canvas: #f5f8fa;
            --white: #fff;
            --teal: #168c87;
            --teal-soft: #e8f6f4;
            --blue: #4889c8;
            --red: #d9675b;
            --amber: #d29a3a;
            --nav: #142b3b;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        * { box-sizing: border-box; }
        body { min-width: 320px; min-height: 100vh; margin: 0; color: var(--ink); background: var(--canvas); }
        button, input, select { font: inherit; }
        button, a { -webkit-tap-highlight-color: transparent; }
        a { color: inherit; text-decoration: none; }
        button { cursor: pointer; }
        .app { min-height: 100vh; }
        .sidebar {
            position: fixed; inset: 0 auto 0 0; z-index: 5; display: flex; width: 246px;
            flex-direction: column; padding: 27px 17px 20px; color: #c2d0d8; background: var(--nav);
        }
        .brand { display: flex; align-items: center; gap: 11px; padding: 0 10px; color: #fff; font-size: 19px; font-weight: 750; letter-spacing: -.6px; }
        .brand-mark { display: grid; width: 34px; height: 34px; place-items: center; border-radius: 11px; color: #fff; background: #188f89; }
        .brand-mark svg { width: 19px; height: 19px; }
        .workspace { margin: 8px 10px 31px; color: #8ca0ad; font-size: 11px; }
        .nav-label { margin: 0 10px 10px; color: #718996; font-size: 10px; font-weight: 700; letter-spacing: 1.3px; text-transform: uppercase; }
        .nav-list { display: grid; gap: 5px; margin: 0 0 28px; padding: 0; list-style: none; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 11px 12px; border-radius: 9px; color: #afc0c9; font-size: 13px; transition: background .2s, color .2s; }
        .nav-link:hover, .nav-link.active { color: #fff; background: #203e4e; }
        .nav-link.active { box-shadow: inset 3px 0 #48c4b5; }
        .nav-icon { width: 18px; color: #91a8b4; text-align: center; font-size: 16px; }
        .nav-link.active .nav-icon { color: #62d1c3; }
        .nav-count { margin-left: auto; padding: 2px 7px; border-radius: 20px; color: #ffd4cf; background: #633f42; font-size: 10px; }
        .side-bottom { margin-top: auto; }
        .support-card { padding: 15px; border: 1px solid #294655; border-radius: 11px; background: #1a3545; }
        .support-card strong { display: block; margin-bottom: 5px; color: #edf5f7; font-size: 12px; }
        .support-card span { display: block; color: #9db0ba; font-size: 11px; line-height: 1.5; }
        .support-card a { display: inline-block; margin-top: 10px; color: #77d5ca; font-size: 11px; font-weight: 650; }
        .profile { display: flex; align-items: center; gap: 10px; margin-top: 18px; padding: 15px 5px 0; border-top: 1px solid #29414d; }
        .avatar { display: grid; width: 33px; height: 33px; place-items: center; border-radius: 50%; color: #d8f5ef; background: #30645f; font-size: 11px; font-weight: 700; }
        .profile strong { display: block; color: #edf5f7; font-size: 11px; }
        .profile small { color: #90a5b1; font-size: 10px; }
        .profile-role { display: inline-block; margin-top: 4px; padding: 2px 6px; border-radius: 10px; color: #a8dcd5; background: #284b55; font-size: 9px; }
        .logout-form { margin-left: auto; }
        .logout-button { padding: 6px 8px; border: 1px solid #35515e; border-radius: 7px; color: #c2d0d8; background: transparent; font-size: 10px; }
        .logout-button:hover { color: #fff; background: #203e4e; }
        .main { min-height: 100vh; margin-left: 246px; }
        .topbar { display: flex; height: 72px; align-items: center; justify-content: space-between; padding: 0 36px; border-bottom: 1px solid var(--line); background: var(--white); }
        .breadcrumb { color: var(--muted); font-size: 12px; }
        .breadcrumb strong { color: var(--ink); font-weight: 650; }
        .top-actions { display: flex; align-items: center; gap: 12px; }
        .icon-button { position: relative; display: grid; width: 37px; height: 37px; place-items: center; border: 1px solid var(--line); border-radius: 10px; color: #536875; background: #fff; font-size: 16px; }
        .icon-button:hover { background: #f3f8f8; }
        .notification-dot { position: absolute; top: 8px; right: 8px; width: 7px; height: 7px; border: 1px solid white; border-radius: 50%; background: var(--red); }
        .date-chip { padding: 9px 12px; border: 1px solid var(--line); border-radius: 9px; color: #536875; background: white; font-size: 11px; }
        .content { max-width: 1500px; margin: 0 auto; padding: 29px 36px 42px; }
        .page-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 18px; margin-bottom: 24px; }
        .eyebrow { margin: 0 0 6px; color: var(--teal); font-size: 10px; font-weight: 750; letter-spacing: 1.35px; text-transform: uppercase; }
        h1 { margin: 0; font-size: clamp(24px, 3vw, 30px); font-weight: 720; letter-spacing: -1.1px; }
        .subtitle { margin: 7px 0 0; color: var(--muted); font-size: 12px; }
        .primary-button { display: inline-flex; min-height: 39px; align-items: center; justify-content: center; gap: 8px; padding: 0 14px; border: 0; border-radius: 8px; color: white; background: var(--teal); font-size: 11px; font-weight: 650; transition: background .2s, transform .2s; }
        .primary-button:hover { transform: translateY(-1px); background: #117872; }
        .summary-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 15px; margin-bottom: 17px; }
        .stat-card, .panel { border: 1px solid var(--line); border-radius: 12px; background: var(--white); box-shadow: 0 3px 12px rgba(22, 49, 65, .025); }
        .stat-card { position: relative; min-height: 125px; padding: 17px 18px; }
        .stat-top { display: flex; align-items: center; justify-content: space-between; color: var(--muted); font-size: 11px; }
        .stat-icon { display: grid; width: 30px; height: 30px; place-items: center; border-radius: 9px; color: var(--teal); background: var(--teal-soft); font-size: 14px; }
        .stat-value { margin-top: 13px; font-size: 25px; font-weight: 720; letter-spacing: -.8px; }
        .stat-foot { margin-top: 5px; color: var(--muted); font-size: 10px; }
        .stat-foot .good { color: var(--teal); font-weight: 650; }
        .stat-foot .warning-text { color: var(--amber); font-weight: 650; }
        .dashboard-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(280px, .85fr); gap: 16px; margin-bottom: 16px; }
        .panel { min-width: 0; padding: 19px; }
        .report-actions { display: flex; flex-wrap: wrap; gap: 10px; }
        .panel-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 13px; }
        .panel-header h2 { margin: 0; font-size: 14px; font-weight: 700; letter-spacing: -.2px; }
        .panel-header p { margin: 5px 0 0; color: var(--muted); font-size: 10px; }
        .select-control { padding: 7px 9px; border: 1px solid var(--line); border-radius: 7px; color: #516571; background: white; font-size: 10px; }
        .chart-summary { display: flex; align-items: baseline; gap: 9px; margin: 3px 0 0; }
        .chart-summary strong { font-size: 22px; letter-spacing: -.6px; }
        .chart-summary span { color: var(--teal); font-size: 10px; font-weight: 650; }
        .chart { width: 100%; height: 183px; overflow: visible; margin-top: 5px; }
        .chart text { fill: #94a3ad; font-family: inherit; font-size: 9px; }
        .chart-gridline { stroke: #edf1f3; stroke-width: 1; }
        .chart-line { fill: none; stroke: #168c87; stroke-linecap: round; stroke-linejoin: round; stroke-width: 2.5; }
        .chart-area { fill: url(#areaFill); }
        .chart-dot { fill: white; stroke: #168c87; stroke-width: 2; }
        .chart-legend { display: flex; align-items: center; gap: 7px; color: var(--muted); font-size: 10px; }
        .legend-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--teal); }
        .freezer-list { display: grid; gap: 10px; }
        .freezer-item { display: flex; align-items: center; gap: 11px; padding: 11px; border: 1px solid #edf1f3; border-radius: 9px; }
        .freezer-icon { display: grid; width: 36px; height: 36px; flex: 0 0 auto; place-items: center; border-radius: 10px; color: #4588b5; background: #edf6fb; font-size: 16px; }
        .freezer-info { min-width: 0; flex: 1; }
        .freezer-info strong { display: block; overflow: hidden; color: #304654; font-size: 11px; text-overflow: ellipsis; white-space: nowrap; }
        .freezer-info small { display: block; margin-top: 4px; color: var(--muted); font-size: 9px; }
        .freezer-empty { margin: 0; padding: 18px 12px; border: 1px dashed #dce5e8; border-radius: 9px; color: var(--muted); font-size: 11px; line-height: 1.5; text-align: center; }
        .demo-note { margin: 0; color: #8a6a2c; font-size: 10px; line-height: 1.5; }
        .temperature { text-align: right; white-space: nowrap; }
        .temperature strong { display: block; font-size: 13px; font-weight: 700; }
        .temperature small { display: block; margin-top: 4px; color: var(--teal); font-size: 9px; }
        .temperature small.alert { color: var(--red); }
        .status-dot { display: inline-block; width: 6px; height: 6px; margin-right: 4px; border-radius: 50%; background: #42af87; vertical-align: 1px; }
        .status-dot.alert { background: var(--red); }
        .status-dot.warn { background: var(--amber); }
        .section-row { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(280px, .85fr); gap: 16px; }
        .role-banner { display: flex; align-items: center; gap: 14px; margin: -5px 0 17px; padding: 14px 17px; border: 1px solid #dcece9; border-radius: 11px; background: linear-gradient(105deg, #eef8f6, #fff); }
        .role-banner-icon { display: grid; width: 37px; height: 37px; flex: 0 0 auto; place-items: center; border-radius: 11px; color: var(--teal); background: #dff2ef; font-size: 16px; }
        .role-banner strong { display: block; color: #25444b; font-size: 11px; }
        .role-banner p { margin: 4px 0 0; color: #6f858c; font-size: 10px; line-height: 1.5; }
        .team-table { margin-top: 12px; }
        .team-table select { min-width: 140px; max-width: 190px; padding: 7px; border: 1px solid var(--line); border-radius: 7px; color: #435966; background: white; font-size: 10px; }
        .team-table button { padding: 7px 10px; border: 0; border-radius: 7px; color: white; background: var(--teal); font-size: 10px; }
        .team-table button:disabled { cursor: not-allowed; opacity: .5; }
        .team-note { margin: 12px 0 0; color: var(--muted); font-size: 10px; line-height: 1.5; }
        .schedule-table { margin-top: 12px; }
        .schedule-table button { padding: 7px 10px; border: 0; border-radius: 7px; color: white; background: var(--teal); font-size: 10px; }
        .schedule-table td { vertical-align: middle; }
        .success-banner { margin-bottom: 16px; padding: 11px 14px; border: 1px solid #cce9dd; border-radius: 8px; color: #257251; background: #eff9f4; font-size: 11px; }
        .repair-form { display: grid; gap: 12px; max-width: 760px; margin-bottom: 18px; }
        .repair-form textarea { width: 100%; min-height: 78px; padding: 10px; border: 1px solid var(--line); border-radius: 7px; color: var(--ink); background: white; font: inherit; font-size: 11px; resize: vertical; }
        .repair-form textarea:focus { border-color: #73bcb5; box-shadow: 0 0 0 3px rgba(22, 140, 135, .1); outline: none; }
        .repair-action { display: grid; min-width: 190px; gap: 7px; }
        .repair-action .primary-button { justify-self: start; }
        .repair-description { max-width: 370px; white-space: normal; line-height: 1.5; }
        .badge-reported { color: #946a20; background: #fff5e3; }
        .badge-repair { color: #a74d40; background: #fff0ed; }
        .badge-deployed { color: #258265; background: #e9f6f0; }
        .notification-list { display: grid; gap: 0; }
        .notification-item { padding: 12px 2px; border-bottom: 1px solid #f0f3f5; color: #526672; font-size: 11px; line-height: 1.5; }
        .notification-item:last-child { border-bottom: 0; }
        .notification-item.unread { color: #304654; font-weight: 650; }
        .notification-item time { display: block; margin-top: 4px; color: #98a6ae; font-size: 9px; font-weight: 400; }
        .notification-empty { color: var(--muted); font-size: 11px; }
        .table-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin: 0 0 13px; }
        .search-wrap { position: relative; width: min(240px, 100%); }
        .search-wrap span { position: absolute; top: 8px; left: 10px; color: #82939d; font-size: 13px; }
        .search-input { width: 100%; height: 32px; padding: 0 10px 0 30px; border: 1px solid var(--line); border-radius: 7px; outline: none; color: var(--ink); background: white; font-size: 10px; }
        .search-input:focus, .select-control:focus { border-color: #73bcb5; box-shadow: 0 0 0 3px rgba(22, 140, 135, .1); outline: none; }
        .text-button { padding: 6px 0; border: 0; color: var(--teal); background: transparent; font-size: 10px; font-weight: 650; }
        .table-scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th { padding: 9px 8px; border-bottom: 1px solid var(--line); color: #94a1a9; font-size: 9px; font-weight: 650; letter-spacing: .45px; text-transform: uppercase; white-space: nowrap; }
        td { padding: 11px 8px; border-bottom: 1px solid #f0f3f5; color: #526672; font-size: 10px; white-space: nowrap; }
        tbody tr:last-child td { border-bottom: 0; }
        .product-name { color: #2c414e; font-size: 10px; font-weight: 650; }
        .product-code { display: block; margin-top: 4px; color: #98a6ae; font-size: 9px; }
        .quantity { color: #324855; font-weight: 650; }
        .badge { display: inline-block; padding: 4px 7px; border-radius: 20px; font-size: 9px; font-weight: 650; }
        .badge-good { color: #258265; background: #e9f6f0; }
        .badge-low { color: #a77421; background: #fff5e3; }
        .activity-list { display: grid; }
        .activity-item { position: relative; display: grid; grid-template-columns: 25px 1fr; gap: 9px; padding: 3px 0 15px; }
        .activity-item:not(:last-child)::after { position: absolute; top: 26px; bottom: 0; left: 12px; width: 1px; background: #e8eef0; content: ""; }
        .activity-icon { position: relative; z-index: 1; display: grid; width: 25px; height: 25px; place-items: center; border-radius: 50%; color: var(--teal); background: #e9f6f4; font-size: 10px; }
        .activity-icon.warn { color: #ba8127; background: #fff4e1; }
        .activity-icon.blue { color: #508db4; background: #ecf5fa; }
        .activity-copy { padding-top: 2px; }
        .activity-copy p { margin: 0; color: #405662; font-size: 10px; line-height: 1.5; }
        .activity-copy strong { color: #263d4a; font-weight: 650; }
        .activity-copy time { display: block; margin-top: 4px; color: #9aa7ae; font-size: 9px; }
        .toast { position: fixed; right: 22px; bottom: 22px; z-index: 20; max-width: min(360px, calc(100vw - 32px)); padding: 12px 16px; border-radius: 9px; color: white; background: #193b49; box-shadow: 0 8px 28px #102d3d33; font-size: 12px; opacity: 0; pointer-events: none; transform: translateY(8px); transition: opacity .2s, transform .2s; }
        .toast.show { opacity: 1; transform: translateY(0); }
        dialog { width: min(430px, calc(100% - 32px)); padding: 0; border: 1px solid var(--line); border-radius: 14px; box-shadow: 0 18px 70px #102d3d30; }
        dialog::backdrop { background: #142b3b80; }
        .dialog-inner { padding: 23px; }
        .dialog-heading { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 19px; }
        .dialog-heading h2 { margin: 0; font-size: 18px; }
        .dialog-heading p { margin: 5px 0 0; color: var(--muted); font-size: 11px; }
        .close-button { border: 0; color: var(--muted); background: transparent; font-size: 19px; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 13px; }
        .form-field { display: grid; gap: 6px; }
        .form-field.full { grid-column: 1 / -1; }
        .form-field label { color: #526672; font-size: 10px; font-weight: 650; }
        .form-field input, .form-field select { width: 100%; height: 37px; padding: 0 10px; border: 1px solid var(--line); border-radius: 7px; outline: none; background: #fff; font-size: 11px; }
        .form-field input:focus, .form-field select:focus { border-color: #73bcb5; box-shadow: 0 0 0 3px rgba(22, 140, 135, .1); }
        .dialog-actions { display: flex; justify-content: flex-end; gap: 9px; margin-top: 20px; }
        .secondary-button { min-height: 37px; padding: 0 13px; border: 1px solid var(--line); border-radius: 8px; color: #50636f; background: #fff; font-size: 11px; }
        .empty-row { padding: 22px; color: var(--muted); text-align: center; }
        @media (max-width: 1100px) {
            .sidebar { width: 210px; }
            .main { margin-left: 210px; }
            .content { padding-right: 24px; padding-left: 24px; }
            .topbar { padding: 0 24px; }
            .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .dashboard-grid, .section-row { grid-template-columns: minmax(0, 1.25fr) minmax(260px, .9fr); }
        }
        @media (max-width: 760px) {
            .sidebar { position: static; width: auto; height: auto; padding: 12px 15px; }
            .brand { padding: 0; }
            .workspace, .nav-label, .side-bottom { display: none; }
            .nav-list { display: flex; overflow-x: auto; gap: 5px; margin: 12px 0 0; padding-bottom: 2px; }
            .nav-list li { flex: 0 0 auto; }
            .nav-link { gap: 7px; padding: 8px 10px; font-size: 11px; }
            .nav-link.active { box-shadow: inset 0 -2px #48c4b5; }
            .nav-icon { font-size: 13px; }
            .main { margin-left: 0; }
            .topbar { height: 56px; padding: 0 17px; }
            .date-chip { display: none; }
            .content { padding: 23px 16px 32px; }
            .page-heading { align-items: flex-start; }
            .dashboard-grid, .section-row { grid-template-columns: 1fr; }
        }
        @media (max-width: 470px) {
            .summary-grid { gap: 9px; }
            .stat-card { min-height: 112px; padding: 12px; }
            .stat-top { gap: 5px; font-size: 10px; }
            .stat-icon { width: 26px; height: 26px; }
            .stat-value { font-size: 22px; }
            .page-heading { gap: 10px; }
            .page-heading .primary-button { min-height: 35px; padding: 0 10px; font-size: 10px; white-space: nowrap; }
            .panel { padding: 15px; }
            .chart { height: 155px; }
            .form-grid { grid-template-columns: 1fr; }
            .form-field.full { grid-column: auto; }
        }
    </style>
</head>
<body>
    <div class="app">
        <aside class="sidebar" aria-label="Main navigation">
            <a class="brand" href="#overview">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M4 7l16 10M4 17 20 7M8 4l4 2 4-2M8 20l4-2 4 2M3 10l1 4-2 3M22 7l-1 4 2 3M2 7l3 1 1-3M18 19l1-3 3 1"/></svg>
                </span>
                Subzero
            </a>
            <p class="workspace"><?= $organization ?> · <?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></p>
            <p class="nav-label">Workspace</p>
            <ul class="nav-list">
                <li><a class="nav-link active" href="#overview"><span class="nav-icon" aria-hidden="true">▦</span>Overview</a></li>
                <li><a class="nav-link" href="#freezers"><span class="nav-icon" aria-hidden="true">❄</span>Freezers <span class="nav-count" id="freezerNavCount"><?= $role === 'field_officer' ? $fieldFreezerCount : '1' ?></span></a></li>
                <?php if ($dashboard['inventory']): ?>
                    <li><a class="nav-link" href="#inventory"><span class="nav-icon" aria-hidden="true">▤</span>Inventory</a></li>
                <?php endif; ?>
                <?php if ($dashboard['activity']): ?>
                    <li><a class="nav-link" href="#activity"><span class="nav-icon" aria-hidden="true">◷</span>Activity log</a></li>
                <?php endif; ?>
                <li><a class="nav-link" href="#reports"><span class="nav-icon" aria-hidden="true">▧</span>Reports</a></li>
                <?php if (in_array($role, ['super_admin', 'outlet_manager', 'technician'], true)): ?>
                    <li><a class="nav-link" href="#repairs"><span class="nav-icon" aria-hidden="true">⌁</span><?= $role === 'outlet_manager' ? 'Fault reports' : 'Repair jobs' ?></a></li>
                <?php endif; ?>
            </ul>
            <?php if ($dashboard['sensors'] || $dashboard['users']): ?>
                <p class="nav-label">Management</p>
                <ul class="nav-list">
                    <?php if ($dashboard['sensors']): ?>
                        <li><a class="nav-link" href="#freezers" data-toast="Sensor reports are up to date."><span class="nav-icon" aria-hidden="true">⌁</span>Sensors</a></li>
                    <?php endif; ?>
                    <?php if ($dashboard['users']): ?>
                        <li><a class="nav-link" href="#team"><span class="nav-icon" aria-hidden="true">♙</span>User access</a></li>
                        <li><a class="nav-link" href="#inspections"><span class="nav-icon" aria-hidden="true">◷</span>Inspections</a></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
            <div class="side-bottom">
                <div class="support-card">
                    <strong>Need a hand?</strong>
                    <span>Our cold-chain team is here to help keep things running smoothly.</span>
                    <a href="mailto:support@subzero.example">Contact support →</a>
                </div>
                <div class="profile">
                    <span class="avatar" aria-hidden="true"><?= $initials ?></span>
                    <span><strong><?= $displayName ?></strong><small class="profile-role"><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></small></span>
                    <form class="logout-form" action="logout.php" method="post">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <button class="logout-button" type="submit">Sign out</button>
                    </form>
                </div>
            </div>
        </aside>

        <main class="main" id="overview">
            <header class="topbar">
                <div class="breadcrumb"><?= $organization ?> <span aria-hidden="true">/</span> <strong><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></strong></div>
                <div class="top-actions">
                    <span class="date-chip" id="currentDate"></span>
                    <a class="icon-button" href="#notifications" aria-label="Notifications<?= $unreadNotificationCount > 0 ? ', ' . $unreadNotificationCount . ' unread' : '' ?>" title="<?= $unreadNotificationCount ?> unread notifications">♧<?php if ($unreadNotificationCount > 0): ?><span class="notification-dot" aria-hidden="true"></span><?php endif; ?></a>
                </div>
            </header>
            <div class="content">
                <section class="page-heading" aria-labelledby="pageTitle">
                    <div>
                        <p class="eyebrow"><?= htmlspecialchars(date('l, F j'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></p>
                        <h1 id="pageTitle"><?= htmlspecialchars($dashboard['title'], ENT_QUOTES, 'UTF-8') ?></h1>
                        <p class="subtitle"><?= htmlspecialchars($dashboard['subtitle'], ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                    <?php if ($dashboard['add_stock']): ?>
                        <button class="primary-button" id="openStockDialog" type="button"><span aria-hidden="true">＋</span> Add stock</button>
                    <?php elseif ($role === 'field_officer'): ?>
                        <button class="primary-button" id="openFreezerDialog" type="button"><span aria-hidden="true">＋</span> Register freezer</button>
                    <?php endif; ?>
                </section>

                <section class="role-banner" aria-label="Role dashboard focus">
                    <span class="role-banner-icon" aria-hidden="true"><?= $role === 'technician' ? '⌁' : ($role === 'outlet_manager' ? '▤' : ($role === 'super_admin' ? '♙' : '◷')) ?></span>
                    <span><strong><?= htmlspecialchars($dashboard['focus'], ENT_QUOTES, 'UTF-8') ?></strong><p><?php if ($role === 'field_officer'): ?>Register freezers here; each serial number is checked for duplicates and saved to the database. Other live-operation metrics are sample data.<?php else: ?><?= $role === 'super_admin' ? 'Assign dashboard roles to registered users below.' : 'Your dashboard is tailored to the tools and information for your role.' ?> Metrics and facility records are sample data until connected to live operations.<?php endif; ?></p></span>
                </section>

                <?php if (isset($_GET['updated']) && $_GET['updated'] === '1' && $dashboard['users']): ?>
                    <p class="success-banner" role="status">User account updated successfully.</p>
                <?php endif; ?>
                <?php if ($dashboard['users'] && is_string($teamError) && isset($teamErrorMessages[$teamError])): ?>
                    <p class="success-banner" style="border-color:#f0d6ce;color:#a34c3f;background:#fff5f1" role="alert"><?= htmlspecialchars($teamErrorMessages[$teamError], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>

                <section class="summary-grid" aria-label="Facility summary">
                    <article class="stat-card">
                        <div class="stat-top"><span><?= $role === 'field_officer' ? 'Registered freezers' : 'Active freezers' ?></span><span class="stat-icon" aria-hidden="true">❄</span></div>
                        <div class="stat-value"><?= $role === 'field_officer' ? $fieldFreezerCount : '8 <span style="color:#aab6bc;font-size:15px;font-weight:500">/ 9</span>' ?></div>
                        <div class="stat-foot"><?php if ($role === 'field_officer'): ?>Freezers registered by you<?php else: ?><span class="warning-text">1 needs attention</span> · all others online<?php endif; ?></div>
                    </article>
                    <article class="stat-card">
                        <div class="stat-top"><span>Average temperature</span><span class="stat-icon" aria-hidden="true">⌁</span></div>
                        <div class="stat-value">−18.4°<span style="font-size:13px;font-weight:550">C</span></div>
                        <div class="stat-foot"><span class="good">Within range</span> · target −20° to −16°C</div>
                    </article>
                    <?php if ($dashboard['inventory']): ?>
                        <article class="stat-card">
                            <div class="stat-top"><span>Inventory items</span><span class="stat-icon" aria-hidden="true">▤</span></div>
                            <div class="stat-value" id="inventoryCount">1,284</div>
                            <div class="stat-foot"><span class="good">12 added today</span> · across 8 freezers</div>
                        </article>
                    <?php endif; ?>
                <?php if ($role === 'technician'): ?>
                    <article class="stat-card">
                        <div class="stat-top"><span>Open service tasks</span><span class="stat-icon" aria-hidden="true">⌁</span></div>
                        <div class="stat-value">3</div>
                        <div class="stat-foot"><span class="warning-text">1 urgent</span> · sensor & equipment checks</div>
                    </article>
                    <article class="stat-card">
                        <div class="stat-top"><span>Sensor health</span><span class="stat-icon" aria-hidden="true">◉</span></div>
                        <div class="stat-value">98<span style="font-size:13px;font-weight:550">%</span></div>
                        <div class="stat-foot"><span class="good">All critical sensors online</span></div>
                    </article>
                <?php elseif ($role === 'field_officer'): ?>
                    <article class="stat-card">
                        <div class="stat-top"><span>Inspections due</span><span class="stat-icon" aria-hidden="true">◷</span></div>
                        <div class="stat-value">3</div>
                        <div class="stat-foot"><span class="warning-text">1 overdue</span> · across your facility</div>
                    </article>
                    <article class="stat-card">
                        <div class="stat-top"><span>Temperature alerts</span><span class="stat-icon" aria-hidden="true">!</span></div>
                        <div class="stat-value">1</div>
                        <div class="stat-foot"><span class="warning-text">Freezer 07</span> · check and record findings</div>
                    </article>
                <?php elseif ($role === 'outlet_manager'): ?>
                    <article class="stat-card">
                        <div class="stat-top"><span>Attention required</span><span class="stat-icon" style="color:var(--amber);background:#fff5e6" aria-hidden="true">!</span></div>
                        <div class="stat-value">2</div>
                        <div class="stat-foot">1 temperature alert · 1 low-stock item</div>
                    </article>
                <?php else: ?>
                    <article class="stat-card">
                        <div class="stat-top"><span>Attention required</span><span class="stat-icon" style="color:var(--amber);background:#fff5e6" aria-hidden="true">!</span></div>
                        <div class="stat-value">2</div>
                        <div class="stat-foot">1 temperature alert · 1 low-stock item</div>
                    </article>
                <?php endif; ?>
                </section>

                <div class="dashboard-grid">
                    <section class="panel" aria-labelledby="temperatureTitle">
                        <div class="panel-header">
                            <div>
                                <h2 id="temperatureTitle">Temperature overview</h2>
                                <p>Freezer 04 · Walk-in cold room</p>
                                <div class="chart-summary"><strong>−18.2°C</strong><span>● Stable</span></div>
                            </div>
                            <select class="select-control" aria-label="Temperature chart time range">
                                <option>Last 24 hours</option>
                                <option>Last 7 days</option>
                                <option>Last 30 days</option>
                            </select>
                        </div>
                        <div class="chart-legend"><span class="legend-dot" aria-hidden="true"></span>Temperature <span style="margin-left:10px;color:#a4b1b7">Safe range: −20° to −16°C</span></div>
                        <svg class="chart" viewBox="0 0 640 190" role="img" aria-label="Temperature chart showing stable readings between minus 19 and minus 18 degrees Celsius over the last 24 hours">
                            <defs><linearGradient id="areaFill" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#168c87" stop-opacity=".15"/><stop offset="100%" stop-color="#168c87" stop-opacity="0"/></linearGradient></defs>
                            <rect x="40" y="38" width="580" height="92" rx="4" fill="#f0f9f6"/>
                            <line class="chart-gridline" x1="40" y1="28" x2="620" y2="28"/><line class="chart-gridline" x1="40" y1="77" x2="620" y2="77"/><line class="chart-gridline" x1="40" y1="126" x2="620" y2="126"/><line class="chart-gridline" x1="40" y1="162" x2="620" y2="162"/>
                            <text x="3" y="31">−16°C</text><text x="3" y="80">−18°C</text><text x="3" y="129">−20°C</text>
                            <path class="chart-area" d="M40 86 L88 81 L136 91 L184 75 L232 82 L280 68 L328 77 L376 86 L424 73 L472 78 L520 65 L568 73 L620 68 L620 162 L40 162 Z"/>
                            <path class="chart-line" d="M40 86 L88 81 L136 91 L184 75 L232 82 L280 68 L328 77 L376 86 L424 73 L472 78 L520 65 L568 73 L620 68"/>
                            <circle class="chart-dot" cx="40" cy="86" r="3"/><circle class="chart-dot" cx="184" cy="75" r="3"/><circle class="chart-dot" cx="328" cy="77" r="3"/><circle class="chart-dot" cx="472" cy="78" r="3"/><circle class="chart-dot" cx="620" cy="68" r="4"/>
                            <text x="36" y="181">12 AM</text><text x="178" y="181">6 AM</text><text x="321" y="181">12 PM</text><text x="464" y="181">6 PM</text><text x="597" y="181">Now</text>
                        </svg>
                    </section>

                    <section class="panel" id="freezers" aria-labelledby="freezerTitle">
                        <div class="panel-header">
                            <div><h2 id="freezerTitle"><?= $role === 'field_officer' ? 'Registered freezers' : 'Freezer status' ?></h2><p><?= $role === 'field_officer' ? 'Equipment submitted by you' : 'Live equipment health' ?></p></div>
                            <?php if ($role === 'field_officer'): ?>
                                <span class="chart-legend"><?= $showSampleFreezers ? 'Demo data · not saved' : $fieldFreezerCount . ' registered' ?></span>
                            <?php else: ?>
                                <button class="text-button" type="button" data-toast="Showing all 9 freezers.">View all →</button>
                            <?php endif; ?>
                        </div>
                        <div class="freezer-list">
                            <?php if ($role === 'field_officer'): ?>
                                <?php if ($showSampleFreezers): ?>
                                    <p class="demo-note">These example freezers are for demonstration only. They are not saved and will disappear when you register a real freezer.</p>
                                <?php endif; ?>
                                <?php foreach ($dashboardFieldFreezers as $freezer): ?>
                                        <?php
                                            $freezerName = htmlspecialchars($freezer['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                                            $freezerSerial = htmlspecialchars($freezer['serial_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                                            $freezerLocation = htmlspecialchars($freezer['location'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                                            $freezerModel = trim((string) $freezer['model']);
                                            $freezerCreatedAt = $freezer['created_at'] === null ? false : strtotime($freezer['created_at']);
                                            $freezerIdLabel = $showSampleFreezers ? $freezer['id'] : '#' . (int) $freezer['id'];
                                        ?>
                                        <article class="freezer-item">
                                            <span class="freezer-icon" aria-hidden="true">❄</span>
                                            <span class="freezer-info"><strong><?= $freezerName ?></strong><small>Serial <?= $freezerSerial ?> · <?= $freezerLocation ?><?= $freezerModel !== '' ? ' · ' . htmlspecialchars($freezerModel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '' ?></small></span>
                                            <span class="temperature"><strong><?= htmlspecialchars($freezerIdLabel, ENT_QUOTES, 'UTF-8') ?></strong><small><?= $freezer['status'] === 'under_repair' ? 'Under repair' : 'Deployed' ?><?= $freezerCreatedAt === false ? '' : ' · ' . htmlspecialchars(date('M j, Y', $freezerCreatedAt), ENT_QUOTES, 'UTF-8') ?></small></span>
                                        </article>
                                <?php endforeach; ?>
                            <?php elseif ($role === 'outlet_manager'): ?>
                                <?php if ($dashboardFreezers === []): ?>
                                    <p class="freezer-empty">No freezers have been registered yet.</p>
                                <?php else: ?>
                                    <?php foreach ($dashboardFreezers as $freezer): ?>
                                        <?php
                                            $freezerStatus = $freezer['status'] === 'under_repair' ? 'Under repair' : 'Deployed';
                                            $freezerStatusClass = $freezer['status'] === 'under_repair' ? 'alert' : '';
                                        ?>
                                        <article class="freezer-item">
                                            <span class="freezer-icon" aria-hidden="true">❄</span>
                                            <span class="freezer-info"><strong><?= htmlspecialchars($freezer['name'] . ' · ' . $freezer['serial_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong><small><?= htmlspecialchars($freezer['location'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small></span>
                                            <span class="temperature"><strong class="<?= $freezerStatusClass ?>"><?= htmlspecialchars($freezerStatus, ENT_QUOTES, 'UTF-8') ?></strong><small><?= $freezer['status'] === 'under_repair' ? 'Service in progress' : 'Available' ?></small></span>
                                        </article>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            <?php else: ?>
                            <article class="freezer-item">
                                <span class="freezer-icon" aria-hidden="true">❄</span>
                                <span class="freezer-info"><strong>Freezer 01 · Protein</strong><small><span class="status-dot"></span>Online · Updated 1 min ago</small></span>
                                <span class="temperature"><strong>−19.1°C</strong><small>Normal</small></span>
                            </article>
                            <article class="freezer-item">
                                <span class="freezer-icon" aria-hidden="true">❄</span>
                                <span class="freezer-info"><strong>Freezer 04 · Cold room</strong><small><span class="status-dot"></span>Online · Updated just now</small></span>
                                <span class="temperature"><strong>−18.2°C</strong><small>Normal</small></span>
                            </article>
                            <article class="freezer-item">
                                <span class="freezer-icon" aria-hidden="true">❄</span>
                                <span class="freezer-info"><strong>Freezer 07 · Produce</strong><small><span class="status-dot alert"></span>Temperature alert</small></span>
                                <span class="temperature"><strong>−14.8°C</strong><small class="alert">Check unit</small></span>
                            </article>
                            <article class="freezer-item">
                                <span class="freezer-icon" aria-hidden="true">❄</span>
                                <span class="freezer-info"><strong>Freezer 09 · Overflow</strong><small><span class="status-dot"></span>Online · Updated 3 min ago</small></span>
                                <span class="temperature"><strong>−20.0°C</strong><small>Normal</small></span>
                            </article>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>

                <?php if (in_array($role, ['super_admin', 'outlet_manager', 'technician'], true)): ?>
                    <section class="panel" id="repairs" style="margin-bottom:16px" aria-labelledby="repairsTitle">
                        <div class="panel-header">
                            <div>
                                <h2 id="repairsTitle"><?= $role === 'outlet_manager' ? 'Fault reports' : ($role === 'technician' ? 'My repair jobs' : 'Repair requests') ?></h2>
                                <p><?= $role === 'outlet_manager' ? 'Report freezer faults and track repair progress.' : ($role === 'technician' ? 'Complete assigned repair jobs and record the work performed.' : 'Assign reported faults to technicians and track repairs.') ?></p>
                            </div>
                            <?php if ($role === 'super_admin'): ?>
                                <span class="badge badge-reported"><?= count(array_filter($repairRequests, static fn (array $request): bool => $request['status'] === 'open' && $request['assigned_technician_id'] === null)) ?> awaiting assignment</span>
                            <?php endif; ?>
                        </div>

                        <?php if ($role === 'outlet_manager'): ?>
                            <?php if ($repairFreezers !== []): ?>
                                <form class="repair-form" data-repair-form>
                                    <input type="hidden" name="action" value="report">
                                    <div class="form-grid">
                                        <div class="form-field full">
                                            <label for="reportFreezer">Freezer</label>
                                            <select id="reportFreezer" name="freezer_id" required>
                                                <option value="">Select a deployed freezer</option>
                                                <?php foreach ($repairFreezers as $freezer): ?>
                                                    <option value="<?= (int) $freezer['id'] ?>"><?= htmlspecialchars($freezer['name'] . ' · ' . $freezer['serial_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="form-field full">
                                            <label for="faultDescription">Describe the fault</label>
                                            <textarea id="faultDescription" name="description" required maxlength="5000" placeholder="Describe the issue, when it started, and any error indicators."></textarea>
                                        </div>
                                    </div>
                                    <button class="primary-button" type="submit">Submit fault report</button>
                                </form>
                            <?php else: ?>
                                <p class="notification-empty">There are no deployed freezers available to report. Contact your field officer to register a freezer.</p>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($repairRequests === []): ?>
                            <p class="notification-empty"><?= $role === 'outlet_manager' ? 'No fault reports yet.' : ($role === 'technician' ? 'No repair jobs have been assigned to you.' : 'No repair requests have been submitted.') ?></p>
                        <?php else: ?>
                            <div class="table-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th scope="col">Freezer / request</th>
                                            <?php if ($role !== 'outlet_manager'): ?><th scope="col">Outlet owner</th><?php endif; ?>
                                            <th scope="col">Fault / status</th>
                                            <?php if ($role === 'super_admin'): ?><th scope="col">Assign technician</th><?php elseif ($role === 'technician'): ?><th scope="col">Repair update</th><?php else: ?><th scope="col">Technician / resolution</th><?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($repairRequests as $request): ?>
                                            <?php
                                                $freezerLabel = htmlspecialchars($request['freezer_name'] . ' · ' . $request['serial_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                                                $reporterLabel = htmlspecialchars($request['reporter_first_name'] . ' ' . $request['reporter_last_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                                                $statusLabel = $request['status'] === 'under_repair' ? 'Under repair' : ucfirst($request['status']);
                                                $statusClass = $request['status'] === 'under_repair' ? 'badge-repair' : ($request['status'] === 'deployed' ? 'badge-deployed' : 'badge-reported');
                                            ?>
                                            <tr>
                                                <td><span class="product-name"><?= $freezerLabel ?></span><span class="product-code">Request #<?= (int) $request['id'] ?> · <?= htmlspecialchars(date('M j, Y', strtotime($request['created_at'])), ENT_QUOTES, 'UTF-8') ?></span></td>
                                                <?php if ($role !== 'outlet_manager'): ?><td><?= $reporterLabel ?></td><?php endif; ?>
                                                <td class="repair-description"><?= htmlspecialchars($request['description'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><br><span class="badge <?= $statusClass ?>"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
                                                <?php if ($role === 'super_admin'): ?>
                                                    <td>
                                                        <?php if ($request['status'] === 'open' && $request['assigned_technician_id'] === null && $repairTechnicians !== []): ?>
                                                            <form class="repair-action" data-repair-form>
                                                                <input type="hidden" name="action" value="assign">
                                                                <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                                                <select name="technician_id" class="select-control" aria-label="Technician for request <?= (int) $request['id'] ?>" required>
                                                                    <option value="">Select technician</option>
                                                                    <?php foreach ($repairTechnicians as $technician): ?>
                                                                        <option value="<?= (int) $technician['id'] ?>"><?= htmlspecialchars($technician['first_name'] . ' ' . $technician['last_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button class="primary-button" type="submit">Assign technician</button>
                                                            </form>
                                                        <?php elseif ($request['status'] === 'open' && $request['assigned_technician_id'] === null): ?>
                                                            <span class="notification-empty">Register a technician first.</span>
                                                        <?php elseif ($request['status'] === 'open'): ?>
                                                            <?= htmlspecialchars(trim((string) $request['technician_first_name'] . ' ' . (string) $request['technician_last_name']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><span class="product-code">Assigned · awaiting start</span>
                                                        <?php elseif ($request['status'] === 'under_repair'): ?>
                                                            <?= htmlspecialchars(trim((string) $request['technician_first_name'] . ' ' . (string) $request['technician_last_name']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                                        <?php else: ?>
                                                            <?= htmlspecialchars((string) ($request['resolution_notes'] ?? 'Repair completed'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                                        <?php endif; ?>
                                                    </td>
                                                <?php elseif ($role === 'technician'): ?>
                                                    <td>
                                                        <?php if ($request['status'] === 'open'): ?>
                                                            <form class="repair-action" data-repair-form>
                                                                <input type="hidden" name="action" value="start">
                                                                <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                                                <button class="primary-button" type="submit">Start repair</button>
                                                            </form>
                                                        <?php elseif ($request['status'] === 'under_repair'): ?>
                                                            <form class="repair-action" data-repair-form>
                                                                <input type="hidden" name="action" value="complete">
                                                                <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                                                <textarea name="resolution_notes" required maxlength="5000" aria-label="Repair work completed for request <?= (int) $request['id'] ?>" placeholder="Record the repair carried out." rows="3"></textarea>
                                                                <button class="primary-button" type="submit">Complete repair</button>
                                                            </form>
                                                        <?php else: ?>
                                                            <?= htmlspecialchars((string) ($request['resolution_notes'] ?? 'Completed'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                                        <?php endif; ?>
                                                    </td>
                                                <?php else: ?>
                                                    <td>
                                                        <?php if ($request['technician_first_name'] !== null): ?>
                                                            <?= htmlspecialchars($request['technician_first_name'] . ' ' . $request['technician_last_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                                        <?php else: ?>
                                                            Awaiting assignment
                                                        <?php endif; ?>
                                                        <?php if ($request['resolution_notes'] !== null): ?><span class="product-code"><?= htmlspecialchars($request['resolution_notes'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><?php endif; ?>
                                                    </td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <section class="panel" id="reports" style="margin-bottom:16px" aria-labelledby="reportsTitle">
                    <div class="panel-header">
                        <div><h2 id="reportsTitle">Export reports</h2><p>Download records as CSV files that can be opened in Excel or similar spreadsheet apps.</p></div>
                    </div>
                    <div class="report-actions">
                        <a class="primary-button" href="reports.php?type=freezers" download>Export freezer report</a>
                        <?php if (in_array($role, ['super_admin', 'outlet_manager', 'technician'], true)): ?>
                            <a class="primary-button" href="reports.php?type=repairs" download>Export repair report</a>
                        <?php endif; ?>
                    </div>
                    <?php if ($role === 'field_officer'): ?>
                        <p class="team-note">The repair report is available to administrators, outlet managers, and technicians.</p>
                    <?php endif; ?>
                </section>

                <div class="section-row">
                    <?php if ($dashboard['inventory']): ?>
                    <section class="panel" id="inventory" aria-labelledby="inventoryTitle">
                        <div class="panel-header">
                            <div><h2 id="inventoryTitle">Recent inventory</h2><p>Track stock levels across your facility</p></div>
                            <button class="text-button" type="button" data-toast="Inventory list is up to date.">View inventory →</button>
                        </div>
                        <div class="table-toolbar">
                            <label class="search-wrap"><span aria-hidden="true">⌕</span><input class="search-input" id="inventorySearch" type="search" placeholder="Search inventory..." aria-label="Search inventory"></label>
                            <select class="select-control" id="stockFilter" aria-label="Filter inventory by stock status">
                                <option value="all">All stock</option><option value="low">Low stock</option><option value="in">In stock</option>
                            </select>
                        </div>
                        <div class="table-scroll">
                            <table>
                                <thead><tr><th scope="col">Product</th><th scope="col">Freezer</th><th scope="col">Quantity</th><th scope="col">Status</th><th scope="col">Best before</th></tr></thead>
                                <tbody id="inventoryRows">
                                    <tr data-stock="in"><td><span class="product-name">Atlantic Salmon Fillet</span><span class="product-code">SKU · SEA-2041</span></td><td>Freezer 01</td><td class="quantity">42 kg</td><td><span class="badge badge-good">In stock</span></td><td>Apr 18, 2027</td></tr>
                                    <tr data-stock="low"><td><span class="product-name">Organic Blueberries</span><span class="product-code">SKU · FRU-1083</span></td><td>Freezer 07</td><td class="quantity">8 kg</td><td><span class="badge badge-low">Low stock</span></td><td>Dec 02, 2026</td></tr>
                                    <tr data-stock="in"><td><span class="product-name">Grass-fed Beef, Ground</span><span class="product-code">SKU · MEA-3022</span></td><td>Freezer 02</td><td class="quantity">126 kg</td><td><span class="badge badge-good">In stock</span></td><td>Jun 11, 2027</td></tr>
                                    <tr data-stock="in"><td><span class="product-name">Sweet Corn Kernels</span><span class="product-code">SKU · VEG-0456</span></td><td>Freezer 05</td><td class="quantity">64 kg</td><td><span class="badge badge-good">In stock</span></td><td>Feb 24, 2027</td></tr>
                                </tbody>
                            </table>
                            <p class="empty-row" id="emptyInventory" hidden>No inventory matches your search.</p>
                        </div>
                    </section>
                    <?php endif; ?>

                    <section class="panel" id="activity" aria-labelledby="activityTitle">
                        <div class="panel-header">
                            <div><h2 id="activityTitle">Recent activity</h2><p>Latest updates from your facility</p></div>
                            <button class="text-button" type="button" data-toast="You are viewing the latest facility activity.">See all →</button>
                        </div>
                        <div class="activity-list">
                            <article class="activity-item">
                                <span class="activity-icon warn" aria-hidden="true">!</span>
                                <div class="activity-copy"><p><strong>Temperature alert</strong> on Freezer 07 — reading rose above target.</p><time datetime="2026-10-25T21:24">12 minutes ago</time></div>
                            </article>
                            <article class="activity-item">
                                <span class="activity-icon" aria-hidden="true">＋</span>
                                <div class="activity-copy"><p><strong>12 items added</strong> to Freezer 01 by <?= $displayName ?>.</p><time datetime="2026-10-25T20:47">49 minutes ago</time></div>
                            </article>
                            <article class="activity-item">
                                <span class="activity-icon blue" aria-hidden="true">✓</span>
                                <div class="activity-copy"><p><strong>Daily inspection completed</strong> for Freezer 04.</p><time datetime="2026-10-25T19:32">2 hours ago</time></div>
                            </article>
                            <article class="activity-item">
                                <span class="activity-icon" aria-hidden="true">⌁</span>
                                <div class="activity-copy"><p><strong>Sensor calibration</strong> completed on Freezer 02.</p><time datetime="2026-10-25T17:06">4 hours ago</time></div>
                            </article>
                        </div>
                    </section>
                </div>

                <?php if ($role === 'super_admin'): ?>
                    <section class="panel" id="inspections" style="margin-top:16px" aria-labelledby="inspectionsTitle">
                        <div class="panel-header">
                            <div><h2 id="inspectionsTitle">Freezer inspections</h2><p>Schedule a monthly inspection for each freezer.</p></div>
                            <button class="primary-button" id="openInspectionDialog" type="button"><span aria-hidden="true">＋</span> Schedule inspection</button>
                        </div>
                        <div class="table-scroll">
                            <table class="schedule-table">
                                <thead><tr><th scope="col">Freezer</th><th scope="col">Frequency</th><th scope="col">Next due</th><th scope="col">Assigned officer</th></tr></thead>
                                <tbody>
                                    <?php if ($inspectionSchedules === []): ?>
                                        <tr><td class="empty-row" colspan="4">No inspection schedules yet. Add a monthly schedule to start tracking visits.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($inspectionSchedules as $schedule): ?>
                                            <?php
                                                $officerName = trim((string) $schedule['officer_first_name'] . ' ' . (string) $schedule['officer_last_name']);
                                                $dueTimestamp = strtotime($schedule['next_due_date']);
                                            ?>
                                            <tr>
                                                <td><span class="product-name"><?= htmlspecialchars($schedule['freezer_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><span class="product-code"><?= htmlspecialchars($schedule['serial_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></td>
                                                <td><span class="badge badge-good">Every month</span></td>
                                                <td><?= $dueTimestamp === false ? htmlspecialchars($schedule['next_due_date'], ENT_QUOTES, 'UTF-8') : htmlspecialchars(date('M j, Y', $dueTimestamp), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= $officerName === '' ? '<span class="product-code">Unassigned</span>' : htmlspecialchars($officerName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="team-note">Each freezer can have one active monthly inspection schedule. The due date is the first visit date.</p>
                    </section>
                <?php endif; ?>

                <section class="panel" id="notifications" style="margin-top:16px" aria-labelledby="notificationsTitle">
                    <div class="panel-header">
                        <div><h2 id="notificationsTitle">Notifications</h2><p>Repair updates for your account</p></div>
                        <?php if ($unreadNotificationCount > 0): ?>
                            <button class="text-button" id="markNotificationsRead" type="button">Mark all read (<?= $unreadNotificationCount ?>)</button>
                        <?php endif; ?>
                    </div>
                    <div class="notification-list">
                        <?php if ($notifications === []): ?>
                            <p class="notification-empty">No notifications yet.</p>
                        <?php else: ?>
                            <?php foreach ($notifications as $notification): ?>
                                <?php $notificationTimestamp = strtotime($notification['created_at']); ?>
                                <article class="notification-item<?= $notification['read_at'] === null ? ' unread' : '' ?>">
                                    <?= htmlspecialchars($notification['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                    <time><?= $notificationTimestamp === false ? 'Recently' : htmlspecialchars(date('M j, Y · g:i a', $notificationTimestamp), ENT_QUOTES, 'UTF-8') ?></time>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <?php if ($dashboard['users']): ?>
                    <section class="panel" id="team" style="margin-top:16px" aria-labelledby="teamTitle">
                        <div class="panel-header">
                            <div><h2 id="teamTitle">User access</h2><p>Manage roles and account access for registered users.</p></div>
                            <span class="badge badge-good"><?= count($adminUsers) ?> users</span>
                        </div>
                        <div class="table-scroll">
                            <table class="team-table">
                                <thead><tr><th scope="col">User</th><th scope="col">Workspace</th><th scope="col">Dashboard role</th><th scope="col">Account status</th><th scope="col">Actions</th></tr></thead>
                                <tbody>
                                    <?php foreach ($adminUsers as $adminUser): ?>
                                        <?php
                                            $userId = (int) $adminUser['id'];
                                            $userName = htmlspecialchars($adminUser['first_name'] . ' ' . $adminUser['last_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                                            $userEmail = htmlspecialchars($adminUser['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                                            $userOrganization = trim((string) $adminUser['organization']);
                                            if ($userOrganization === '') {
                                                $userOrganization = 'Sub Zero';
                                            }
                                            $userOrganization = htmlspecialchars($userOrganization, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                                            $isCurrentUser = $userId === (int) $currentUser['id'];
                                            $isActive = (bool) $adminUser['is_active'];
                                            $isSuperAdmin = $adminUser['role'] === 'super_admin';
                                        ?>
                                        <tr>
                                            <td><span class="product-name"><?= $userName ?></span><span class="product-code"><?= $userEmail ?></span></td>
                                            <td><?= $userOrganization ?></td>
                                            <td>
                                                <form id="roleForm<?= $userId ?>" action="manage-user.php" method="post">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="user_id" value="<?= $userId ?>">
                                                    <input type="hidden" name="action" value="update_role">
                                                    <select name="role" aria-label="Dashboard role for <?= $userEmail ?>" <?= $isCurrentUser ? 'disabled' : '' ?>>
                                                        <?php foreach ($roleLabels as $roleValue => $roleText): ?>
                                                            <option value="<?= htmlspecialchars($roleValue, ENT_QUOTES, 'UTF-8') ?>" <?= $adminUser['role'] === $roleValue ? 'selected' : '' ?>><?= htmlspecialchars($roleText, ENT_QUOTES, 'UTF-8') ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </form>
                                            </td>
                                            <td>
                                                <?php if ($isSuperAdmin): ?>
                                                    <span class="product-code">Super-admin accounts are protected</span>
                                                <?php else: ?>
                                                    <form id="statusForm<?= $userId ?>" action="manage-user.php" method="post" onsubmit="return this.elements.is_active.value === '1' || confirm('Disable this user account?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="user_id" value="<?= $userId ?>">
                                                        <input type="hidden" name="action" value="update_status">
                                                        <input type="hidden" name="is_active" value="<?= $isActive ? '0' : '1' ?>">
                                                        <button type="submit" <?= $isCurrentUser ? 'disabled' : '' ?>><?= $isActive ? 'Disable account' : 'Enable account' ?></button>
                                                    </form>
                                                    <span class="product-code"><?= $isActive ? 'Enabled' : 'Disabled' ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <button type="submit" form="roleForm<?= $userId ?>" <?= $isCurrentUser || !$isActive ? 'disabled' : '' ?>>Update role</button>
                                                <?php if (!$isSuperAdmin && !$isActive && !$isCurrentUser): ?>
                                                    <form action="manage-user.php" method="post" onsubmit="return confirm('This account is disabled. Permanently delete this user and keep their freezer and repair history?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="user_id" value="<?= $userId ?>">
                                                        <input type="hidden" name="action" value="delete_user">
                                                        <input type="hidden" name="confirmed_disabled" value="1">
                                                        <button type="submit">Delete disabled user</button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="team-note">Disable an account before deleting it. Deletion keeps freezer and repair history, but removes its user links. Your own account cannot be changed here.</p>
                    </section>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <?php if ($dashboard['add_stock']): ?>
    <dialog id="stockDialog" aria-labelledby="dialogTitle">
        <form class="dialog-inner" id="stockForm">
            <div class="dialog-heading">
                <div><h2 id="dialogTitle">Add inventory stock</h2><p>Record a product in cold storage.</p></div>
                <button class="close-button" id="closeStockDialog" type="button" aria-label="Close dialog">×</button>
            </div>
            <div class="form-grid">
                <div class="form-field full"><label for="productInput">Product name</label><input id="productInput" name="product" required maxlength="70" placeholder="e.g. Frozen strawberries"></div>
                <div class="form-field"><label for="skuInput">SKU</label><input id="skuInput" name="sku" maxlength="24" placeholder="e.g. FRU-1090"></div>
                <div class="form-field"><label for="quantityInput">Quantity (kg)</label><input id="quantityInput" name="quantity" type="number" min="0.01" max="100000" step="0.01" required placeholder="0"></div>
                <div class="form-field"><label for="freezerSelect">Freezer</label><select id="freezerSelect" name="freezer"><option>Freezer 01</option><option>Freezer 02</option><option>Freezer 04</option><option>Freezer 05</option><option>Freezer 07</option><option>Freezer 09</option></select></div>
                <div class="form-field"><label for="bestBeforeInput">Best before</label><input id="bestBeforeInput" name="bestBefore" type="date"></div>
            </div>
            <div class="dialog-actions"><button class="secondary-button" id="cancelStockDialog" type="button">Cancel</button><button class="primary-button" type="submit">Add to inventory</button></div>
        </form>
    </dialog>
    <?php endif; ?>
    <?php if ($role === 'field_officer'): ?>
    <dialog id="freezerDialog" aria-labelledby="freezerDialogTitle">
        <form class="dialog-inner" id="freezerForm">
            <div class="dialog-heading">
                <div><h2 id="freezerDialogTitle">Register a freezer</h2><p>Save equipment details to your field records.</p></div>
                <button class="close-button" id="closeFreezerDialog" type="button" aria-label="Close dialog">×</button>
            </div>
            <input type="hidden" id="freezerCsrfToken" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-grid">
                <div class="form-field full"><label for="freezerNameInput">Freezer name</label><input id="freezerNameInput" name="name" required maxlength="100" placeholder="e.g. Clinic vaccine freezer"></div>
                <div class="form-field full"><label for="freezerSerialInput">Serial number</label><input id="freezerSerialInput" name="serial_number" required maxlength="80" pattern="[A-Za-z0-9][A-Za-z0-9._/-]{0,79}" title="Use letters, numbers, dots, underscores, slashes, or hyphens." placeholder="e.g. CS-2026-001"></div>
                <div class="form-field full"><label for="freezerLocationInput">Location</label><input id="freezerLocationInput" name="location" required maxlength="160" placeholder="e.g. North clinic · vaccine room"></div>
                <div class="form-field full"><label for="freezerModelInput">Model <span style="font-weight:400;color:var(--muted)">(optional)</span></label><input id="freezerModelInput" name="model" maxlength="100" placeholder="e.g. CF-200"></div>
            </div>
            <div class="dialog-actions"><button class="secondary-button" id="cancelFreezerDialog" type="button">Cancel</button><button class="primary-button" id="saveFreezerButton" type="submit">Save freezer</button></div>
        </form>
    </dialog>
    <?php endif; ?>
    <?php if ($role === 'super_admin'): ?>
    <dialog id="inspectionDialog" aria-labelledby="inspectionDialogTitle">
        <form class="dialog-inner" id="inspectionForm">
            <div class="dialog-heading">
                <div><h2 id="inspectionDialogTitle">Schedule an inspection</h2><p>Set the first visit date for a monthly inspection cycle.</p></div>
                <button class="close-button" id="closeInspectionDialog" type="button" aria-label="Close dialog">×</button>
            </div>
            <div class="form-grid">
                <div class="form-field full">
                    <label for="inspectionFreezerInput">Freezer</label>
                    <select id="inspectionFreezerInput" name="freezer_id" required>
                        <option value="">Select a freezer</option>
                        <?php foreach ($inspectionFreezers as $freezer): ?>
                            <option value="<?= (int) $freezer['id'] ?>"><?= htmlspecialchars($freezer['name'] . ' · ' . $freezer['serial_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label for="inspectionDateInput">First inspection date</label>
                    <input id="inspectionDateInput" name="next_due_date" type="date" min="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="form-field">
                    <label for="inspectionOfficerInput">Field officer <span style="font-weight:400;color:var(--muted)">(optional)</span></label>
                    <select id="inspectionOfficerInput" name="assigned_to">
                        <option value="">Leave unassigned</option>
                        <?php foreach ($inspectionOfficers as $officer): ?>
                            <option value="<?= (int) $officer['id'] ?>"><?= htmlspecialchars($officer['first_name'] . ' ' . $officer['last_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="dialog-actions"><button class="secondary-button" id="cancelInspectionDialog" type="button">Cancel</button><button class="primary-button" id="saveInspectionButton" type="submit">Save schedule</button></div>
        </form>
    </dialog>
    <?php endif; ?>
    <div class="toast" id="toast" role="status" aria-live="polite"></div>
    <script>
        const dateFormatter = new Intl.DateTimeFormat("en", { month: "short", day: "numeric", year: "numeric" });
        document.getElementById("currentDate").textContent = dateFormatter.format(new Date());

        const toast = document.getElementById("toast");
        let toastTimer;
        function showToast(message) {
            toast.textContent = message;
            toast.classList.add("show");
            window.clearTimeout(toastTimer);
            toastTimer = window.setTimeout(() => toast.classList.remove("show"), 2800);
        }

        document.querySelectorAll("[data-toast]").forEach((button) => {
            button.addEventListener("click", () => showToast(button.dataset.toast));
        });

        document.querySelectorAll(".nav-link").forEach((link) => {
            link.addEventListener("click", () => {
                document.querySelectorAll(".nav-link").forEach((item) => item.classList.remove("active"));
                link.classList.add("active");
            });
        });

        const repairErrorMessages = {
            authentication_required: "Your session expired. Sign in again.",
            request_verification_failed: "Refresh the dashboard and try again.",
            outlet_owner_required: "Only an outlet owner can submit a fault report.",
            administrator_required: "Only an administrator can assign repair requests.",
            technician_required: "Only the assigned technician can complete this repair.",
            freezer_not_found: "That freezer could not be found.",
            freezer_unavailable: "That freezer is already under repair.",
            fault_report_already_open: "A fault report for that freezer is already open.",
            administrator_unavailable: "No administrator is available to receive the fault report.",
            technician_not_found: "Select a valid technician.",
            request_not_found: "That repair request could not be found.",
            request_not_assignable: "This request has already been assigned or completed.",
            request_not_startable: "This repair job is no longer open or the freezer is not deployed.",
            assigned_request_not_found: "This repair job is not assigned to your account.",
            request_not_completable: "This repair job is no longer active.",
            invalid_repair_details: "Complete the required repair details and try again.",
            service_unavailable: "The repair update could not be saved. Please try again.",
        };
        async function sendRepairAction(payload, button) {
            const originalText = button ? button.textContent : "";
            if (button) {
                button.disabled = true;
                button.textContent = "Saving…";
            }
            try {
                const response = await fetch("faults", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        "X-CSRF-Token": <?= json_encode($_SESSION['csrf_token'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    },
                    body: JSON.stringify(payload),
                });
                const result = await response.json();
                if (!response.ok) {
                    showToast(repairErrorMessages[result.error] || "The repair update could not be saved.");
                    return false;
                }
                showToast(payload.action === "report" ? `Fault ticket #${result.id} opened. Administrator notified.` :
                    payload.action === "assign" ? "Technician assigned and notified. Repair is open." :
                    payload.action === "start" ? "Repair started. Freezer marked under repair." :
                    payload.action === "complete" ? "Repair completed. Outlet owner and administrators notified." :
                    "Notifications marked as read.");
                window.setTimeout(() => window.location.reload(), 700);
                return true;
            } catch (error) {
                showToast("The repair update could not be saved. Check your connection and try again.");
                return false;
            } finally {
                if (button) {
                    button.disabled = false;
                    button.textContent = originalText;
                }
            }
        }

        document.querySelectorAll("[data-repair-form]").forEach((form) => {
            form.addEventListener("submit", (event) => {
                event.preventDefault();
                if (!form.reportValidity()) return;
                const payload = {};
                new FormData(form).forEach((value, key) => {
                    payload[key] = value;
                });
                sendRepairAction(payload, form.querySelector('button[type="submit"]'));
            });
        });

        document.getElementById("markNotificationsRead")?.addEventListener("click", (event) => {
            sendRepairAction({ action: "mark_read" }, event.currentTarget);
        });

        const freezerDialog = document.getElementById("freezerDialog");
        const freezerForm = document.getElementById("freezerForm");
        if (freezerDialog && freezerForm) {
            const freezerList = document.querySelector("#freezers .freezer-list");
            const saveFreezerButton = document.getElementById("saveFreezerButton");
            const freezerCount = document.getElementById("freezerNavCount");

            document.getElementById("openFreezerDialog").addEventListener("click", () => freezerDialog.showModal());
            document.getElementById("closeFreezerDialog").addEventListener("click", () => freezerDialog.close());
            document.getElementById("cancelFreezerDialog").addEventListener("click", () => freezerDialog.close());
            freezerDialog.addEventListener("click", (event) => {
                if (event.target === freezerDialog) freezerDialog.close();
            });

            freezerForm.addEventListener("submit", async (event) => {
                event.preventDefault();
                if (!freezerForm.reportValidity()) return;

                const formData = new FormData(freezerForm);
                const details = {
                    name: formData.get("name").trim(),
                    serial_number: formData.get("serial_number").trim(),
                    location: formData.get("location").trim(),
                    model: formData.get("model").trim(),
                };
                saveFreezerButton.disabled = true;
                saveFreezerButton.textContent = "Saving…";

                try {
                    const response = await fetch("freezers", {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json",
                            "X-CSRF-Token": document.getElementById("freezerCsrfToken").value,
                        },
                        body: JSON.stringify(details),
                    });
                    const result = await response.json();
                    if (!response.ok) {
                        const errors = {
                            duplicate_serial_number: "A freezer with that serial number already exists.",
                            invalid_freezer_details: "Check the freezer details and try again.",
                            authentication_required: "Your session has expired. Sign in again.",
                            request_verification_failed: "Refresh the dashboard and try again.",
                            field_officer_required: "Only field officers can register freezers.",
                            service_unavailable: "The freezer could not be saved. Please try again.",
                        };
                        showToast(errors[result.error] || "The freezer could not be saved. Please try again.");
                        return;
                    }

                    document.getElementById("freezerEmpty")?.remove();
                    const item = document.createElement("article");
                    item.className = "freezer-item";
                    const icon = document.createElement("span");
                    icon.className = "freezer-icon";
                    icon.setAttribute("aria-hidden", "true");
                    icon.textContent = "❄";
                    const info = document.createElement("span");
                    info.className = "freezer-info";
                    const name = document.createElement("strong");
                    name.textContent = result.name;
                    const detailsLine = document.createElement("small");
                    detailsLine.textContent = `Serial ${result.serial_number} · ${result.location}${result.model ? ` · ${result.model}` : ""}`;
                    info.append(name, detailsLine);
                    const registration = document.createElement("span");
                    registration.className = "temperature";
                    const id = document.createElement("strong");
                    id.textContent = `#${result.id}`;
                    const status = document.createElement("small");
                    status.textContent = "Registered";
                    registration.append(id, status);
                    item.append(icon, info, registration);
                    freezerList.prepend(item);

                    const newCount = Number(freezerCount.textContent) + 1;
                    freezerCount.textContent = String(newCount);
                    document.querySelector("#freezers .chart-legend").textContent = `${newCount} registered`;
                    freezerForm.reset();
                    freezerDialog.close();
                    showToast(`Freezer saved successfully. Record ID: ${result.id}.`);
                } catch (error) {
                    showToast("The freezer could not be saved. Check your connection and try again.");
                } finally {
                    saveFreezerButton.disabled = false;
                    saveFreezerButton.textContent = "Save freezer";
                }
            });
        }

        const inspectionDialog = document.getElementById("inspectionDialog");
        const inspectionForm = document.getElementById("inspectionForm");
        if (inspectionDialog && inspectionForm) {
            const saveInspectionButton = document.getElementById("saveInspectionButton");
            document.getElementById("openInspectionDialog").addEventListener("click", () => inspectionDialog.showModal());
            document.getElementById("closeInspectionDialog").addEventListener("click", () => inspectionDialog.close());
            document.getElementById("cancelInspectionDialog").addEventListener("click", () => inspectionDialog.close());
            inspectionDialog.addEventListener("click", (event) => {
                if (event.target === inspectionDialog) inspectionDialog.close();
            });

            inspectionForm.addEventListener("submit", async (event) => {
                event.preventDefault();
                if (!inspectionForm.reportValidity()) return;

                const formData = new FormData(inspectionForm);
                const details = {
                    freezer_id: formData.get("freezer_id"),
                    assigned_to: formData.get("assigned_to"),
                    next_due_date: formData.get("next_due_date"),
                };
                saveInspectionButton.disabled = true;
                saveInspectionButton.textContent = "Saving…";

                try {
                    const response = await fetch("inspection-schedules.php", {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json",
                            "X-CSRF-Token": <?= json_encode($_SESSION['csrf_token'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                        },
                        body: JSON.stringify(details),
                    });
                    const result = await response.json();
                    if (!response.ok) {
                        const errors = {
                            schedule_already_exists: "This freezer already has an active inspection schedule.",
                            invalid_schedule_details: "Select a freezer and complete the schedule details.",
                            invalid_schedule_date: "Choose today or a future date.",
                            invalid_assignee: "Select an active field officer.",
                            freezer_not_found: "That freezer could not be found.",
                            authentication_required: "Your session has expired. Sign in again.",
                            request_verification_failed: "Refresh the dashboard and try again.",
                            super_admin_required: "Only super admins can schedule inspections.",
                            service_unavailable: "The inspection schedule could not be saved. Please try again.",
                        };
                        showToast(errors[result.error] || "The inspection schedule could not be saved.");
                        return;
                    }
                    inspectionDialog.close();
                    showToast(`Monthly inspection scheduled for ${result.freezer_name}.`);
                    window.setTimeout(() => window.location.reload(), 700);
                } catch (error) {
                    showToast("The inspection schedule could not be saved. Check your connection and try again.");
                } finally {
                    saveInspectionButton.disabled = false;
                    saveInspectionButton.textContent = "Save schedule";
                }
            });
        }

        const inventorySearch = document.getElementById("inventorySearch");
        const stockFilter = document.getElementById("stockFilter");
        const inventoryRows = document.getElementById("inventoryRows");
        const emptyInventory = document.getElementById("emptyInventory");

        function filterInventory() {
            if (!inventorySearch || !stockFilter || !inventoryRows || !emptyInventory) return;
            const query = inventorySearch.value.trim().toLowerCase();
            const status = stockFilter.value;
            let visibleCount = 0;
            inventoryRows.querySelectorAll("tr").forEach((row) => {
                const matchesText = row.textContent.toLowerCase().includes(query);
                const matchesStatus = status === "all" || row.dataset.stock === status;
                row.hidden = !(matchesText && matchesStatus);
                if (!row.hidden) visibleCount++;
            });
            emptyInventory.hidden = visibleCount !== 0;
        }

        inventorySearch?.addEventListener("input", filterInventory);
        stockFilter?.addEventListener("change", filterInventory);

        const stockDialog = document.getElementById("stockDialog");
        const stockForm = document.getElementById("stockForm");
        if (stockDialog && stockForm) {
            document.getElementById("openStockDialog").addEventListener("click", () => stockDialog.showModal());
            document.getElementById("closeStockDialog").addEventListener("click", () => stockDialog.close());
            document.getElementById("cancelStockDialog").addEventListener("click", () => stockDialog.close());
            stockDialog.addEventListener("click", (event) => {
                if (event.target === stockDialog) stockDialog.close();
            });

            stockForm.addEventListener("submit", (event) => {
                event.preventDefault();
                if (!stockForm.reportValidity()) return;

                const formData = new FormData(stockForm);
                const product = formData.get("product").trim();
                const sku = formData.get("sku").trim() || "NEW-ITEM";
                const quantity = Number(formData.get("quantity"));
                const freezer = formData.get("freezer");
                const bestBefore = formData.get("bestBefore");
                const row = document.createElement("tr");
                const stockStatus = quantity <= 10 ? "low" : "in";
                row.dataset.stock = stockStatus;

                const productCell = document.createElement("td");
                const productName = document.createElement("span");
                productName.className = "product-name";
                productName.textContent = product;
                const productCode = document.createElement("span");
                productCode.className = "product-code";
                productCode.textContent = `SKU · ${sku}`;
                productCell.append(productName, productCode);

                const freezerCell = document.createElement("td");
                freezerCell.textContent = freezer;
                const quantityCell = document.createElement("td");
                quantityCell.className = "quantity";
                quantityCell.textContent = `${quantity.toLocaleString()} kg`;
                const statusCell = document.createElement("td");
                const badge = document.createElement("span");
                badge.className = `badge ${stockStatus === "low" ? "badge-low" : "badge-good"}`;
                badge.textContent = stockStatus === "low" ? "Low stock" : "In stock";
                statusCell.append(badge);
                const dateCell = document.createElement("td");
                dateCell.textContent = bestBefore ? dateFormatter.format(new Date(`${bestBefore}T00:00:00`)) : "—";
                row.append(productCell, freezerCell, quantityCell, statusCell, dateCell);
                inventoryRows.prepend(row);

                const inventoryCount = document.getElementById("inventoryCount");
                const currentCount = Number(inventoryCount.textContent.replaceAll(",", ""));
                inventoryCount.textContent = (currentCount + 1).toLocaleString();
                stockForm.reset();
                stockDialog.close();
                filterInventory();
                showToast(`${product} added to inventory.`);
            });
        }
    </script>
</body>
</html>
