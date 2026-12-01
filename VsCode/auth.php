<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function redirectToForm(string $form, string $error): never
{
    header('Location: ' . $form . '.html?error=' . rawurlencode($error), true, 303);
    exit;
}

function postString(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? $value : '';
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['csrf'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['csrf_token' => $_SESSION['csrf_token']], JSON_THROW_ON_ERROR);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Method not allowed.');
}

$action = postString('auth_action');
$form = $action === 'register' ? 'register' : 'login';
$submittedToken = postString('csrf_token');
if (!hash_equals($_SESSION['csrf_token'], $submittedToken)) {
    redirectToForm($form, 'csrf');
}

try {
    $pdo = database();

    if ($action === 'register') {
        $firstName = trim(postString('firstName'));
        $lastName = trim(postString('lastName'));
        $email = strtolower(trim(postString('email')));
        $role = postString('role');
        $password = postString('password');
        $confirmPassword = postString('confirmPassword');
        $termsAccepted = postString('acceptTerms') === 'on';
        $assignableRoles = ['field_officer', 'outlet_manager', 'technician'];

        if (
            $firstName === '' || strlen($firstName) > 60 ||
            $lastName === '' || strlen($lastName) > 60 ||
            !preg_match('/\A[\p{L}\p{M}][\p{L}\p{M} .\'-]*\z/u', $firstName) ||
            !preg_match('/\A[\p{L}\p{M}][\p{L}\p{M} .\'-]*\z/u', $lastName) ||
            strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false ||
            !in_array($role, $assignableRoles, true) ||
            strlen($password) < 8 || strlen($password) > 128 ||
            !hash_equals($password, $confirmPassword) ||
            !$termsAccepted
        ) {
            redirectToForm('register', 'invalid_registration');
        }

        $insert = $pdo->prepare(
            'INSERT INTO users (first_name, last_name, email, organization, role, password_hash)
             VALUES (:first_name, :last_name, :email, \'\', :role, :password_hash)'
        );
        try {
            $insert->execute([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'role' => $role,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                redirectToForm('register', 'email_exists');
            }
            throw $exception;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $pdo->lastInsertId();
        $_SESSION['user_name'] = $firstName . ' ' . $lastName;
        $_SESSION['user_email'] = $email;
        $_SESSION['user_role'] = $role;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        header('Location: authentication.php', true, 303);
        exit;
    }

    if ($action === 'login') {
        $email = strtolower(trim(postString('email')));
        $password = postString('password');
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false || $password === '' || strlen($password) > 128) {
            redirectToForm('login', 'invalid_credentials');
        }

        $select = $pdo->prepare(
            'SELECT id, first_name, last_name, email, role, password_hash, is_active
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $select->execute(['email' => $email]);
        $user = $select->fetch();

        if (!$user || !(int) $user['is_active'] || !password_verify($password, $user['password_hash'])) {
            redirectToForm('login', 'invalid_credentials');
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        header('Location: authentication.php', true, 303);
        exit;
    }

    redirectToForm('login', 'invalid_credentials');
} catch (PDOException $exception) {
    error_log('Coldspace database error: ' . $exception->getMessage());
    redirectToForm($form, 'service_unavailable');
}
