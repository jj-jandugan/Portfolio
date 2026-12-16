<?php
/**
 * Admin PIN Authentication, Lock, Change PIN, Recovery Email & Forgot-PIN Reset Endpoint (PDO)
 */

require_once __DIR__ . '/api_helper.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $auth = ensureAdminAuthRow($conn);
    $recEmail = trim((string)($auth['recovery_email'] ?? ''));
    $hasDistinctRecovery = ($recEmail !== '' && !isSameAsProfileEmail($conn, $recEmail));

    sendSuccess('PIN status retrieved', [
        'unlocked'           => isAdminUnlocked($conn),
        'email_hint'         => getMaskedAdminEmailHint($conn),
        'has_recovery_email' => $hasDistinctRecovery,
        'is_default_pin'     => ((int)($auth['is_default_pin'] ?? 0) === 1)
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
            sendError('Please enter a valid 4 to 8 digit numeric PIN.', 400);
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

    case 'update_recovery_email':
        requireAdminPinAuth($conn, $data);

        $recoveryEmail = trim((string)($data['recovery_email'] ?? ''));
        $result = updateAdminRecoveryEmail($conn, $recoveryEmail);
        if (!$result['ok']) {
            sendError((string)$result['error'], 400);
        }

        sendSuccess('PIN recovery email saved successfully!', [
            'recovery_email' => $recoveryEmail,
            'email_hint'     => getMaskedAdminEmailHint($conn)
        ]);
        break;

    case 'reset_pin':
        $waitSeconds = checkPinRateLimit();
        if ($waitSeconds > 0) {
            sendError("Too many failed attempts. Please wait {$waitSeconds} seconds before trying again.", 429);
        }

        $recoveryEmail = trim((string)($data['recovery_email'] ?? ''));
        $useDefault = !empty($data['reset_to_default']);
        $newPin = $useDefault ? ADMIN_DEFAULT_PIN : trim((string)($data['new_pin'] ?? ''));

        if ($recoveryEmail === '') {
            sendError('Please enter your PIN recovery email address.', 400);
        }

        if (!isValidPinFormat($newPin)) {
            sendError('New PIN must be 4 to 8 numeric digits (0-9).', 400);
        }

        $verify = verifyPinRecovery($conn, $recoveryEmail);
        if (!$verify['ok']) {
            if (!empty($verify['is_auth_failure'])) {
                $lockedFor = recordFailedPinAttempt();
                if ($lockedFor > 0) {
                    sendError("Incorrect recovery email. Locked for {$lockedFor} seconds due to repeated attempts.", 429);
                }
                sendError((string)$verify['error'], 401);
            }
            sendError((string)$verify['error'], 400);
        }

        try {
            if ($useDefault) {
                $defaultHash = password_hash(ADMIN_DEFAULT_PIN, PASSWORD_DEFAULT);
                $stmt = $conn->prepare('UPDATE admin_auth SET pin_hash = ?, is_default_pin = 1 WHERE id = 1');
                $ok = $stmt->execute([$defaultHash]);
            } else {
                $ok = updateAdminPin($conn, $newPin);
            }
        } catch (PDOException $e) {
            error_log('PIN reset DB error: ' . $e->getMessage());
            $ok = false;
        }

        if (!$ok) {
            sendError('Failed to save new PIN. Please try again.', 500);
        }

        markAdminUnlocked($conn);
        $msg = $useDefault
            ? 'PIN reset back to default (1234)! Unlocking Admin CMS...'
            : 'PIN reset successfully! Unlocking Admin CMS...';
        sendSuccess($msg, ['unlocked' => true]);
        break;

    case 'change_pin':
        requireAdminPinAuth($conn, $data);

        $auth = ensureAdminAuthRow($conn);
        $recEmail = trim((string)($auth['recovery_email'] ?? ''));
        if ($recEmail === '' || isSameAsProfileEmail($conn, $recEmail)) {
            sendError('Please save a PIN Recovery Email (different from your profile email) first before changing your PIN.', 400);
        }

        $currentPin = trim((string)($data['current_pin'] ?? ''));
        $newPin = trim((string)($data['new_pin'] ?? ''));

        if (!verifyAdminPin($conn, $currentPin)) {
            sendError('Current PIN is incorrect.', 401);
        }

        if (!isValidPinFormat($newPin)) {
            sendError('New PIN must be 4 to 8 numeric digits (0-9).', 400);
        }

        if ($currentPin === $newPin) {
            sendError('New PIN must be different from your current PIN.', 400);
        }

        if (!updateAdminPin($conn, $newPin)) {
            sendError('Failed to update PIN in database.', 500);
        }

        // Refresh stateless signed cookie with updated pin_hash so current admin stays unlocked
        markAdminUnlocked($conn);
        sendSuccess('Admin PIN updated successfully!');
        break;

    default:
        sendError('Unsupported PIN action.', 400);
}
