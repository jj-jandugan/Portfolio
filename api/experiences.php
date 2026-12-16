<?php
require_once __DIR__ . '/../api_helper.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $res = $conn->query("SELECT * FROM experiences ORDER BY sort_order ASC, id DESC");
        $items = [];
        while ($row = $res->fetch_assoc()) {
            $items[] = $row;
        }
        sendSuccess('Experiences retrieved', $items);
        break;

    case 'POST':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $role_title = trim($data['role_title'] ?? '');
        $organization = trim($data['organization'] ?? '');
        $period = trim($data['period'] ?? '');
        $description = trim($data['description'] ?? '');
        $type = trim($data['type'] ?? 'experience');
        $sort_order = isset($data['sort_order']) ? (int)$data['sort_order'] : 0;

        if (empty($role_title) || empty($organization)) {
            sendError('Role title and organization are required');
        }

        $stmt = $conn->prepare("INSERT INTO experiences (role_title, organization, period, description, type, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssi", $role_title, $organization, $period, $description, $type, $sort_order);
        if ($stmt->execute()) {
            $id = $stmt->insert_id;
            $res = $conn->query("SELECT * FROM experiences WHERE id = $id");
            sendSuccess('Experience added successfully', $res->fetch_assoc(), 201);
        } else {
            sendError('Failed to create experience: ' . $conn->error, 500);
        }
        break;

    case 'PUT':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $id = isset($data['id']) ? (int)$data['id'] : 0;
        if (!$id) {
            sendError('Valid experience ID is required');
        }

        $role_title = trim($data['role_title'] ?? '');
        $organization = trim($data['organization'] ?? '');
        $period = trim($data['period'] ?? '');
        $description = trim($data['description'] ?? '');
        $type = trim($data['type'] ?? 'experience');
        $sort_order = isset($data['sort_order']) ? (int)$data['sort_order'] : 0;

        $stmt = $conn->prepare("UPDATE experiences SET role_title = ?, organization = ?, period = ?, description = ?, type = ?, sort_order = ? WHERE id = ?");
        $stmt->bind_param("sssssii", $role_title, $organization, $period, $description, $type, $sort_order, $id);
        if ($stmt->execute()) {
            $res = $conn->query("SELECT * FROM experiences WHERE id = $id");
            sendSuccess('Experience updated successfully', $res->fetch_assoc());
        } else {
            sendError('Failed to update experience: ' . $conn->error, 500);
        }
        break;

    case 'DELETE':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($data['id']) ? (int)$data['id'] : 0);
        if (!$id) {
            sendError('Valid experience ID is required');
        }

        $stmt = $conn->prepare("DELETE FROM experiences WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            sendSuccess('Experience deleted successfully', ['id' => $id]);
        } else {
            sendError('Failed to delete experience: ' . $conn->error, 500);
        }
        break;

    default:
        sendError('Method not allowed', 405);
}
