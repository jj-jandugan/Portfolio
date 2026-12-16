<?php
require_once __DIR__ . '/../api_helper.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $res = $conn->query("SELECT * FROM profile WHERE id = 1");
        if ($res && $res->num_rows > 0) {
            sendSuccess('Profile loaded', $res->fetch_assoc());
        } else {
            sendError('Profile not found', 404);
        }
        break;

    case 'POST':
    case 'PUT':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $existingRes = $conn->query("SELECT * FROM profile WHERE id = 1");
        $existing = ($existingRes && $existingRes->num_rows > 0) ? $existingRes->fetch_assoc() : [];

        $name             = array_key_exists('name', $data) ? trim((string)$data['name']) : (string)($existing['name'] ?? '');
        $title            = array_key_exists('title', $data) ? trim((string)$data['title']) : (string)($existing['title'] ?? '');
        $hero_description = array_key_exists('hero_description', $data) ? trim((string)$data['hero_description']) : (string)($existing['hero_description'] ?? '');
        $bio_who          = array_key_exists('bio_who', $data) ? trim((string)$data['bio_who']) : (string)($existing['bio_who'] ?? '');
        $bio_vision       = array_key_exists('bio_vision', $data) ? trim((string)$data['bio_vision']) : (string)($existing['bio_vision'] ?? '');
        $email            = array_key_exists('email', $data) ? trim((string)$data['email']) : (string)($existing['email'] ?? '');
        $phone            = array_key_exists('phone', $data) ? trim((string)$data['phone']) : (string)($existing['phone'] ?? '');
        $location         = array_key_exists('location', $data) ? trim((string)$data['location']) : (string)($existing['location'] ?? '');
        $status           = array_key_exists('status', $data) ? trim((string)$data['status']) : (string)($existing['status'] ?? 'System Status: Online');
        $github_url       = array_key_exists('github_url', $data) ? trim((string)$data['github_url']) : (string)($existing['github_url'] ?? '');
        $linkedin_url     = array_key_exists('linkedin_url', $data) ? trim((string)$data['linkedin_url']) : (string)($existing['linkedin_url'] ?? '');
        $gmail_url        = array_key_exists('gmail_url', $data) ? trim((string)$data['gmail_url']) : (string)($existing['gmail_url'] ?? '');
        $facebook_url     = array_key_exists('facebook_url', $data) ? trim((string)$data['facebook_url']) : (string)($existing['facebook_url'] ?? '');

        if ($name === '') {
            sendError('Name is required');
        }

        // Keep public profile email distinct from private PIN recovery email
        $authRow = ensureAdminAuthRow($conn);
        $storedRecEmail = strtolower(trim((string)($authRow['recovery_email'] ?? '')));
        $cleanProfileEmail = strtolower($email);
        $cleanGmailUrl = strtolower(trim((string)preg_replace('/^mailto:/i', '', $gmail_url)));
        if (
            $storedRecEmail !== '' &&
            ($cleanProfileEmail === $storedRecEmail || ($cleanGmailUrl !== '' && $cleanGmailUrl === $storedRecEmail))
        ) {
            sendError('Profile email must be different from your Admin PIN Recovery Email.', 400);
        }

        $stmt = $conn->prepare(
            "UPDATE profile SET name = ?, title = ?, hero_description = ?, bio_who = ?, bio_vision = ?, email = ?, phone = ?, location = ?, status = ?, github_url = ?, linkedin_url = ?, gmail_url = ?, facebook_url = ? WHERE id = 1"
        );
        $stmt->bind_param(
            "sssssssssssss",
            $name,
            $title,
            $hero_description,
            $bio_who,
            $bio_vision,
            $email,
            $phone,
            $location,
            $status,
            $github_url,
            $linkedin_url,
            $gmail_url,
            $facebook_url
        );

        if ($stmt->execute()) {
            $stmt->close();
            $res = $conn->query("SELECT * FROM profile WHERE id = 1");
            sendSuccess('Profile updated successfully', $res->fetch_assoc());
        } else {
            $err = $conn->error;
            $stmt->close();
            sendError('Failed to update profile: ' . $err, 500);
        }
        break;

    default:
        sendError('Method not allowed', 405);
}
