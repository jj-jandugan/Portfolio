<?php
/**
 * Public Contact Form Transmission Endpoint (PDO: Supabase PostgreSQL & MySQL)
 */

require_once __DIR__ . '/api_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$data = getJsonInput();
$name = trim((string)($data['name'] ?? ''));
$email = trim((string)($data['email'] ?? ''));
$message = trim((string)($data['message'] ?? ''));

if ($name === '' || $email === '' || $message === '') {
    sendError('All fields (name, email, message) are required');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendError('Please provide a valid email address');
}

try {
    $newId = pdoInsertAndGetId(
        $conn,
        'INSERT INTO messages (name, email, message) VALUES (?, ?, ?)',
        [$name, $email, $message]
    );
    sendSuccess('Message transmitted successfully! I will get back to you shortly.', ['id' => $newId]);
} catch (PDOException $e) {
    error_log('Contact message insert error: ' . $e->getMessage());
    sendError('Failed to transmit message.', 500);
}
