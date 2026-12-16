<?php
/**
 * Admin PIN Authentication, Lock & Change PIN Endpoint (PDO)
 */

require_once __DIR__ . '/api_helper.php';

if (!headers_sent()) {
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $auth = ensureAdminAuthRow($conn);
    sendSuccess('PIN status retrieved', [
        'unlocked'       => isAdminUnlocked($conn),
        'is_default_pin' => isDefaultPinValue($auth['is_default_pin'] ?? 0)
    ]);
}

if ($method !== 'POST') {
    sendError('Method not allowed', 405);
}

$data = getJsonInput();
$action = strtolower(trim((string)($data['action'] ?? '')));

switch ($action) {
    case 'unlock':
        $waitSeconds = checkPinRateLimit();
        if ($waitSeconds > 0) {
            sendError("Too many failed attempts. Please wait {$waitSeconds} seconds before trying again.", 429);
        }

        $pin = trim((string)($data['pin'] ?? ''));
        if (!isValidPinFormat($pin)) {
            sendError('Please enter a valid 4 to 6 digit numeric PIN.', 400);
        }

        if (!verifyAdminPin($conn, $pin)) {
            $lockedFor = recordFailedPinAttempt();
            if ($lockedFor > 0) {
                sendError("Incorrect PIN. Too many failed attempts — locked for {$lockedFor} seconds.", 429);
            }
            sendError('Incorrect PIN. Access denied.', 401);
        }

        markAdminUnlocked($conn);
        sendSuccess('Admin CMS unlocked successfully.', ['unlocked' => true]);
        break;

    case 'lock':
        lockAdminSession();
        sendSuccess('Admin CMS locked.', ['unlocked' => false]);
        break;

    case 'change_pin':
        requireAdminPinAuth($conn, $data);

        $currentPin = trim((string)($data['current_pin'] ?? ''));
        $newPin = trim((string)($data['new_pin'] ?? ''));
        $confirmPin = trim((string)($data['confirm_pin'] ?? ''));

        if (!verifyAdminPin($conn, $currentPin)) {
            sendError('Current PIN is incorrect.', 401);
        }

        if (!isValidNewPinFormat($newPin)) {
            sendError('New PIN must be 4 to 6 numeric digits (0-9).', 400);
        }

        if ($newPin !== $confirmPin) {
            sendError('New PIN and Confirm New PIN do not match.', 400);
        }

        if ($currentPin === $newPin) {
            sendError('New PIN must be different from your current PIN.', 400);
        }

        if (!updateAdminPin($conn, $newPin)) {
            sendError('Failed to update PIN in database.', 500);
        }

        markAdminUnlocked($conn);
        sendSuccess('Admin PIN updated successfully!');
        break;

    default:
        sendError('Unsupported PIN action.', 400);
}
