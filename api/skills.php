<?php
require_once __DIR__ . '/../api_helper.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $category = $_GET['category'] ?? null;
        if ($category) {
            $stmt = $conn->prepare("SELECT * FROM skills WHERE category = ? ORDER BY sort_order ASC, id ASC");
            $stmt->bind_param("s", $category);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            $result = $conn->query("SELECT * FROM skills ORDER BY category ASC, sort_order ASC, id ASC");
        }
        $skills = [];
        while ($row = $result->fetch_assoc()) {
            $skills[] = $row;
        }
        sendSuccess('Skills retrieved successfully', $skills);
        break;

    case 'POST':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $name = trim($data['name'] ?? '');
        $category = trim($data['category'] ?? 'WEB DEVELOPMENT & FRAMEWORKS');
        $icon = trim($data['icon'] ?? '');
        $sort_order = isset($data['sort_order']) ? (int)$data['sort_order'] : 0;

        if (empty($name)) {
            sendError('Technology name is required');
        }

        $stmt = $conn->prepare("INSERT INTO skills (name, category, icon, sort_order) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("sssi", $name, $category, $icon, $sort_order);
        if ($stmt->execute()) {
            $newId = $stmt->insert_id;
            $res = $conn->query("SELECT * FROM skills WHERE id = $newId");
            sendSuccess('Skill created successfully', $res->fetch_assoc(), 201);
        } else {
            sendError('Failed to create skill: ' . $conn->error, 500);
        }
        break;

    case 'PUT':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $id = isset($data['id']) ? (int)$data['id'] : 0;
        if (!$id) {
            sendError('Valid skill ID is required');
        }

        $name = trim($data['name'] ?? '');
        $category = trim($data['category'] ?? '');
        $icon = trim($data['icon'] ?? '');
        $sort_order = isset($data['sort_order']) ? (int)$data['sort_order'] : 0;

        if (empty($name)) {
            sendError('Technology name cannot be empty');
        }

        $stmt = $conn->prepare("UPDATE skills SET name = ?, category = ?, icon = ?, sort_order = ? WHERE id = ?");
        $stmt->bind_param("sssii", $name, $category, $icon, $sort_order, $id);
        if ($stmt->execute()) {
            $res = $conn->query("SELECT * FROM skills WHERE id = $id");
            sendSuccess('Skill updated successfully', $res->fetch_assoc());
        } else {
            sendError('Failed to update skill: ' . $conn->error, 500);
        }
        break;

    case 'DELETE':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($data['id']) ? (int)$data['id'] : 0);
        if (!$id) {
            sendError('Valid skill ID is required for deletion');
        }

        $stmt = $conn->prepare("DELETE FROM skills WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            sendSuccess('Skill deleted successfully', ['id' => $id]);
        } else {
            sendError('Failed to delete skill: ' . $conn->error, 500);
        }
        break;

    default:
        sendError('Method not allowed', 405);
}
