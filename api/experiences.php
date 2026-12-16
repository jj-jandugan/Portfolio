<?php
/**
 * Experiences REST API Endpoint (PDO: Supabase PostgreSQL & MySQL)
 */

require_once __DIR__ . '/api_helper.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

switch ($method) {
    case 'GET':
        try {
            $stmt = $conn->query('SELECT * FROM experiences ORDER BY sort_order ASC, id DESC');
            $items = $stmt ? $stmt->fetchAll() : [];
            sendSuccess('Experiences retrieved', $items);
        } catch (PDOException $e) {
            error_log('Experiences GET error: ' . $e->getMessage());
            sendSuccess('Experiences retrieved', []);
        }
        break;

    case 'POST':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $role_title = trim((string)($data['role_title'] ?? ''));
        $organization = trim((string)($data['organization'] ?? ''));
        $period = trim((string)($data['period'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $type = trim((string)($data['type'] ?? 'experience'));
        $sort_order = isset($data['sort_order']) ? (int)$data['sort_order'] : 0;

        if ($role_title === '' || $organization === '') {
            sendError('Role title and organization are required');
        }

        try {
            $newId = pdoInsertAndGetId(
                $conn,
                'INSERT INTO experiences (role_title, organization, period, description, type, sort_order) VALUES (?, ?, ?, ?, ?, ?)',
                [$role_title, $organization, $period, $description, $type, $sort_order]
            );
            $stmt = $conn->prepare('SELECT * FROM experiences WHERE id = ?');
            $stmt->execute([$newId]);
            sendSuccess('Experience added successfully', $stmt->fetch(), 201);
        } catch (PDOException $e) {
            error_log('Experience create error: ' . $e->getMessage());
            sendError('Failed to create experience.', 500);
        }
        break;

    case 'PUT':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $id = isset($data['id']) ? (int)$data['id'] : 0;
        if ($id <= 0) {
            sendError('Valid experience ID is required');
        }

        $role_title = trim((string)($data['role_title'] ?? ''));
        $organization = trim((string)($data['organization'] ?? ''));
        $period = trim((string)($data['period'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $type = trim((string)($data['type'] ?? 'experience'));
        $sort_order = isset($data['sort_order']) ? (int)$data['sort_order'] : 0;

        try {
            $stmt = $conn->prepare(
                'UPDATE experiences SET role_title = ?, organization = ?, period = ?, description = ?, type = ?, sort_order = ? WHERE id = ?'
            );
            $stmt->execute([$role_title, $organization, $period, $description, $type, $sort_order, $id]);

            $fetch = $conn->prepare('SELECT * FROM experiences WHERE id = ?');
            $fetch->execute([$id]);
            sendSuccess('Experience updated successfully', $fetch->fetch());
        } catch (PDOException $e) {
            error_log('Experience update error: ' . $e->getMessage());
            sendError('Failed to update experience.', 500);
        }
        break;

    case 'DELETE':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($data['id']) ? (int)$data['id'] : 0);
        if ($id <= 0) {
            sendError('Valid experience ID is required');
        }

        try {
            $stmt = $conn->prepare('DELETE FROM experiences WHERE id = ?');
            $stmt->execute([$id]);
            sendSuccess('Experience deleted successfully', ['id' => $id]);
        } catch (PDOException $e) {
            error_log('Experience delete error: ' . $e->getMessage());
            sendError('Failed to delete experience.', 500);
        }
        break;

    default:
        sendError('Method not allowed', 405);
}
