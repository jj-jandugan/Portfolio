<?php
/**
 * REST API Helper Functions (Headers & JSON I/O)
 */

if (!defined('IS_API_REQUEST')) {
    define('IS_API_REQUEST', true);
}

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Admin-Pin');
}

if (!isset($_SERVER['REQUEST_METHOD'])) {
    $_SERVER['REQUEST_METHOD'] = 'GET';
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    if (!headers_sent()) {
        http_response_code(200);
    }
    exit();
}

require_once __DIR__ . '/../db.php';

/**
 * Parse incoming request payload from JSON body, multipart/form-data ($_POST),
 * or URL-encoded body (for PUT/DELETE requests in Postman).
 */
function getJsonInput(): array {
    if (!empty($_POST)) {
        return $_POST;
    }

    $rawInput = file_get_contents('php://input');
    if ($rawInput !== false && trim($rawInput) !== '') {
        $decoded = json_decode($rawInput, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        if (strpos($contentType, 'application/x-www-form-urlencoded') !== false || strpos($rawInput, '=') !== false) {
            $parsedForm = [];
            parse_str($rawInput, $parsedForm);
            if (is_array($parsedForm) && !empty($parsedForm)) {
                return $parsedForm;
            }
        }
    }

    return [];
}

/**
 * Send JSON HTTP response and terminate execution
 */
function sendJson(array $data, int $statusCode = 200): void {
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

function sendError(string $message, int $statusCode = 400): void {
    sendJson([
        'success' => false,
        'error' => $message
    ], $statusCode);
}

function sendSuccess(string $message = 'Success', $data = null, int $statusCode = 200, array $extra = []): void {
    $response = array_merge([
        'success' => true,
        'message' => $message
    ], $extra);

    if ($data !== null) {
        $response['data'] = $data;
    }

    sendJson($response, $statusCode);
}

/**
 * Guard Admin CMS mutation endpoints (POST / PUT / DELETE) with PHP Session PIN Auth
 * (Also accepts optional X-Admin-Pin header or admin_pin payload field for Postman)
 */
function requireAdminPinAuth(PDO $conn, ?array $payload = null): void {
    if (isAdminUnlocked($conn)) {
        return;
    }

    $headerPin = trim((string)($_SERVER['HTTP_X_ADMIN_PIN'] ?? ''));
    $bodyPin = is_array($payload) ? trim((string)($payload['admin_pin'] ?? '')) : '';
    $candidatePin = $headerPin !== '' ? $headerPin : $bodyPin;

    if ($candidatePin !== '') {
        $waitSeconds = checkPinRateLimit();
        if ($waitSeconds > 0) {
            sendError("Too many failed PIN attempts. Try again in {$waitSeconds}s.", 429);
        }
        if (verifyAdminPin($conn, $candidatePin)) {
            clearFailedPinAttempts();
            return;
        }
        recordFailedPinAttempt();
        sendError('Invalid Admin PIN.', 401);
    }

    sendError('Unauthorized. Admin PIN verification required.', 401);
}
