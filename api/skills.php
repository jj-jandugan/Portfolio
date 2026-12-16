<?php
/**
 * Skills & Technology REST API Endpoint (PDO: Supabase PostgreSQL & MySQL)
 */

require_once __DIR__ . '/api_helper.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

switch ($method) {
    case 'GET':
        try {
            $category = $_GET['category'] ?? null;
            if ($category !== null && trim((string)$category) !== '') {
                $stmt = $conn->prepare('SELECT * FROM skills WHERE category = ? ORDER BY sort_order ASC, id ASC');
                $stmt->execute([trim((string)$category)]);
                $skills = $stmt->fetchAll();
            } else {
                $stmt = $conn->query('SELECT * FROM skills ORDER BY category ASC, sort_order ASC, id ASC');
                $skills = $stmt ? $stmt->fetchAll() : [];
            }
            sendSuccess('Skills retrieved successfully', $skills);
        } catch (PDOException $e) {
            error_log('Skills GET error: ' . $e->getMessage());
            sendError('Failed to retrieve skills.', 500);
        }
        break;

    case 'POST':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $name = trim((string)($data['name'] ?? ''));
        $category = trim((string)($data['category'] ?? 'WEB DEVELOPMENT & FRAMEWORKS'));
        $icon = trim((string)($data['icon'] ?? ''));
        $sort_order = isset($data['sort_order']) ? (int)$data['sort_order'] : 0;

        if ($name === '') {
            sendError('Technology name is required');
        }

        try {
            $newId = pdoInsertAndGetId(
                $conn,
                'INSERT INTO skills (name, category, icon, sort_order) VALUES (?, ?, ?, ?)',
                [$name, $category, $icon, $sort_order]
            );
            $stmt = $conn->prepare('SELECT * FROM skills WHERE id = ?');
            $stmt->execute([$newId]);
            sendSuccess('Skill created successfully', $stmt->fetch(), 201);
        } catch (PDOException $e) {
            error_log('Skill create error: ' . $e->getMessage());
            sendError('Failed to create skill.', 500);
        }
        break;

    case 'PUT':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $id = isset($data['id']) ? (int)$data['id'] : 0;
        if ($id <= 0) {
            sendError('Valid skill ID is required');
        }

        $name = trim((string)($data['name'] ?? ''));
        $category = trim((string)($data['category'] ?? ''));
        $icon = trim((string)($data['icon'] ?? ''));
        $sort_order = isset($data['sort_order']) ? (int)$data['sort_order'] : 0;

        if ($name === '') {
            sendError('Technology name cannot be empty');
        }

        try {
            $stmt = $conn->prepare('UPDATE skills SET name = ?, category = ?, icon = ?, sort_order = ? WHERE id = ?');
            $stmt->execute([$name, $category, $icon, $sort_order, $id]);

            $fetch = $conn->prepare('SELECT * FROM skills WHERE id = ?');
            $fetch->execute([$id]);
            sendSuccess('Skill updated successfully', $fetch->fetch());
        } catch (PDOException $e) {
            error_log('Skill update error: ' . $e->getMessage());
            sendError('Failed to update skill.', 500);
        }
        break;

    case 'DELETE':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($data['id']) ? (int)$data['id'] : 0);
        if ($id <= 0) {
            sendError('Valid skill ID is required for deletion');
        }

        try {
            $stmt = $conn->prepare('DELETE FROM skills WHERE id = ?');
            $stmt->execute([$id]);
            sendSuccess('Skill deleted successfully', ['id' => $id]);
        } catch (PDOException $e) {
            error_log('Skill delete error: ' . $e->getMessage());
            sendError('Failed to delete skill.', 500);
        }
        break;

    default:
        sendError('Method not allowed', 405);
}
