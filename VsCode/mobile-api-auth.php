<?php
declare(strict_types=1);

function mobileApiJsonResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}

function mobileApiReadJsonObject(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (!is_string($contentType) || stripos($contentType, 'application/json') !== 0) {
        mobileApiJsonResponse(415, ['error' => 'json_required']);
    }

    try {
        $input = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        mobileApiJsonResponse(400, ['error' => 'invalid_json']);
    }

    if (!is_array($input) || array_is_list($input)) {
        mobileApiJsonResponse(400, ['error' => 'invalid_json']);
    }

    return $input;
}

function mobileApiBearerToken(): ?string
{
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($authorization === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (is_string($name) && strcasecmp($name, 'Authorization') === 0 && is_string($value)) {
                $authorization = $value;
                break;
            }
        }
    }
    if (!is_string($authorization) || !preg_match('/\ABearer ([a-f0-9]{64})\z/i', $authorization, $matches)) {
        return null;
    }

    return strtolower($matches[1]);
}

function mobileApiAuthenticate(PDO $pdo, string $token): ?array
{
    $query = $pdo->prepare(
        'SELECT u.id, u.first_name, u.last_name, u.email, u.organization, u.role
         FROM mobile_api_tokens t
         JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = :token_hash AND t.expires_at > UTC_TIMESTAMP() AND u.is_active = 1
         LIMIT 1'
    );
    $query->execute(['token_hash' => hash('sha256', $token)]);
    $user = $query->fetch();

    return $user ?: null;
}
