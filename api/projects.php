<?php
/**
 * Projects REST API Endpoint (Postman-Accessible)
 *
 * - GET    /api/projects.php                  -> List all projects from v_portfolio_projects VIEW
 * - GET    /api/projects.php?id=1             -> Get single project from v_portfolio_projects VIEW
 * - GET    /api/projects.php?tag=PHP          -> Filter projects by tag via v_portfolio_projects VIEW
 * - GET    /api/projects.php?search=Clearance -> Search projects via v_portfolio_projects VIEW
 * - GET    /api/projects.php?has_demo=1       -> Filter projects with live demo via v_portfolio_projects VIEW
 * - POST   /api/projects.php                  -> Create (or multipart update) project
 * - PUT    /api/projects.php                  -> Update existing project
 * - DELETE /api/projects.php?id=1             -> Delete project
 */

require_once __DIR__ . '/../api_helper.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

/**
 * Helper to fetch a single project from the SQL VIEW v_portfolio_projects
 */
function fetchProjectFromView(mysqli $conn, int $id): ?array {
    $stmt = $conn->prepare("SELECT * FROM v_portfolio_projects WHERE id = ?");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? formatProjectRow($row) : null;
}

/**
 * Helper to update an existing project record (supports multipart upload and JSON PUT)
 */
function performProjectUpdate(mysqli $conn, int $id, array $data, array $upload): void {
    $chk = $conn->prepare("SELECT * FROM projects WHERE id = ?");
    $chk->bind_param("i", $id);
    $chk->execute();
    $existing = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$existing) {
        sendError('Project not found', 404);
    }

    $title = array_key_exists('title', $data) ? trim((string)$data['title']) : (string)$existing['title'];
    if ($title === '') {
        sendError('Project title cannot be empty');
    }

    $description = array_key_exists('description', $data)
        ? trim((string)$data['description'])
        : (string)($existing['description'] ?? '');
    $tags = array_key_exists('tags', $data)
        ? trim((string)$data['tags'])
        : (string)($existing['tags'] ?? '');
    $github_url = array_key_exists('github_url', $data)
        ? trim((string)$data['github_url'])
        : (string)($existing['github_url'] ?? '');
    $demo_url = array_key_exists('demo_url', $data)
        ? trim((string)$data['demo_url'])
        : (string)($existing['demo_url'] ?? '');

    // Determine final relative image path:
    // 1. Newly uploaded image file takes highest priority
    // 2. Explicit remove_image flag clears banner
    // 3. Explicit non-empty image_url updates path
    // 4. Otherwise keep existing image stored in MySQL
    if (!empty($upload['uploaded']) && !empty($upload['path'])) {
        $image_url = $upload['path'];
    } elseif (!empty($data['remove_image']) && (string)$data['remove_image'] === '1') {
        $image_url = '';
    } elseif (array_key_exists('image_url', $data) && trim((string)$data['image_url']) !== '') {
        $image_url = trim((string)$data['image_url']);
    } elseif (!empty($data['existing_image_url'])) {
        $image_url = trim((string)$data['existing_image_url']);
    } else {
        $image_url = (string)($existing['image_url'] ?? '');
    }

    $stmt = $conn->prepare(
        "UPDATE projects SET title = ?, description = ?, image_url = ?, tags = ?, github_url = ?, demo_url = ? WHERE id = ?"
    );
    $stmt->bind_param("ssssssi", $title, $description, $image_url, $tags, $github_url, $demo_url, $id);

    if ($stmt->execute()) {
        $stmt->close();
        $updated = fetchProjectFromView($conn, $id);
        sendSuccess('Project updated successfully', $updated, 200, ['source' => 'v_portfolio_projects']);
    } else {
        $err = $conn->error;
        $stmt->close();
        sendError('Failed to update project: ' . $err, 500);
    }
}

switch ($method) {
    case 'GET':
        // Single project lookup by ?id=
        $id = isset($_GET['id']) && $_GET['id'] !== '' ? (int)$_GET['id'] : null;
        if ($id !== null) {
            if ($id <= 0) {
                sendError('Invalid project ID parameter', 400);
            }
            $project = fetchProjectFromView($conn, $id);
            if ($project) {
                sendSuccess('Project retrieved successfully', $project, 200, [
                    'source' => 'v_portfolio_projects'
                ]);
            } else {
                sendError('Project not found', 404);
            }
        }

        // Dynamic filtering on SQL VIEW v_portfolio_projects
        $conditions = [];
        $types = '';
        $params = [];

        $tag = trim((string)($_GET['tag'] ?? ''));
        if ($tag !== '') {
            $conditions[] = "(FIND_IN_SET(LOWER(?), LOWER(REPLACE(tags, ', ', ','))) > 0 OR tags LIKE ?)";
            $types .= 'ss';
            $params[] = $tag;
            $params[] = '%' . $tag . '%';
        }

        $search = trim((string)($_GET['search'] ?? ($_GET['q'] ?? '')));
        if ($search !== '') {
            $conditions[] = "(title LIKE ? OR description LIKE ? OR tags LIKE ?)";
            $types .= 'sss';
            $likeTerm = '%' . $search . '%';
            $params[] = $likeTerm;
            $params[] = $likeTerm;
            $params[] = $likeTerm;
        }

        if (isset($_GET['has_demo']) && $_GET['has_demo'] !== '') {
            $hasDemo = ((int)$_GET['has_demo'] === 1 || strtolower((string)$_GET['has_demo']) === 'true') ? 1 : 0;
            $conditions[] = "has_live_demo = ?";
            $types .= 'i';
            $params[] = $hasDemo;
        }

        $sql = "SELECT * FROM v_portfolio_projects";
        if (!empty($conditions)) {
            $sql .= " WHERE " . implode(" AND ", $conditions);
        }
        $sql .= " ORDER BY id DESC";

        if (isset($_GET['limit']) && (int)$_GET['limit'] > 0) {
            $limit = min(100, (int)$_GET['limit']);
            $sql .= " LIMIT " . $limit;
        }

        if (!empty($params)) {
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                sendError('Query error: ' . $conn->error, 500);
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            $result = $conn->query($sql);
            if (!$result) {
                sendError('Query error: ' . $conn->error, 500);
            }
        }

        $projects = [];
        while ($row = $result->fetch_assoc()) {
            $projects[] = formatProjectRow($row);
        }

        sendSuccess('Projects retrieved successfully', $projects, 200, [
            'source' => 'v_portfolio_projects',
            'count'  => count($projects)
        ]);
        break;

    case 'POST':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        // Validate uploaded image file if provided in multipart/form-data
        $upload = handleProjectImageUpload('project_image');
        if ($upload['error'] !== null) {
            sendError($upload['error'], 400);
        }

        // Check if this multipart POST is updating an existing project (id > 0 or _method=PUT)
        $overrideMethod = strtoupper(trim((string)($data['_method'] ?? '')));
        $editId = isset($data['id']) && (int)$data['id'] > 0
            ? (int)$data['id']
            : (isset($_GET['id']) && (int)$_GET['id'] > 0 ? (int)$_GET['id'] : 0);

        if ($editId > 0 || $overrideMethod === 'PUT') {
            if ($editId <= 0) {
                sendError('Valid project ID is required for update');
            }
            performProjectUpdate($conn, $editId, $data, $upload);
        }

        // Otherwise create a new project
        $title = trim((string)($data['title'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $tags = trim((string)($data['tags'] ?? ''));
        $github_url = trim((string)($data['github_url'] ?? ''));
        $demo_url = trim((string)($data['demo_url'] ?? ''));

        if ($title === '') {
            sendError('Project title is required');
        }

        $image_url = (!empty($upload['uploaded']) && !empty($upload['path']))
            ? $upload['path']
            : trim((string)($data['image_url'] ?? ''));

        $stmt = $conn->prepare(
            "INSERT INTO projects (title, description, image_url, tags, github_url, demo_url) VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("ssssss", $title, $description, $image_url, $tags, $github_url, $demo_url);

        if ($stmt->execute()) {
            $newId = (int)$stmt->insert_id;
            $stmt->close();
            $created = fetchProjectFromView($conn, $newId);
            sendSuccess('Project created successfully', $created, 201, ['source' => 'v_portfolio_projects']);
        } else {
            $err = $conn->error;
            $stmt->close();
            sendError('Failed to create project: ' . $err, 500);
        }
        break;

    case 'PUT':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $id = isset($_GET['id']) && (int)$_GET['id'] > 0
            ? (int)$_GET['id']
            : (isset($data['id']) ? (int)$data['id'] : 0);

        if ($id <= 0) {
            sendError('Valid project ID is required');
        }

        performProjectUpdate($conn, $id, $data, ['uploaded' => false, 'path' => null, 'error' => null]);
        break;

    case 'DELETE':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $id = isset($_GET['id']) && (int)$_GET['id'] > 0
            ? (int)$_GET['id']
            : (isset($data['id']) ? (int)$data['id'] : 0);

        if ($id <= 0) {
            sendError('Valid project ID is required for deletion');
        }

        $chk = $conn->prepare("SELECT id FROM projects WHERE id = ?");
        $chk->bind_param("i", $id);
        $chk->execute();
        $exists = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$exists) {
            sendError('Project not found', 404);
        }

        $stmt = $conn->prepare("DELETE FROM projects WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            $stmt->close();
            sendSuccess('Project deleted successfully', ['id' => $id]);
        } else {
            $err = $conn->error;
            $stmt->close();
            sendError('Failed to delete project: ' . $err, 500);
        }
        break;

    default:
        sendError('Method not allowed', 405);
}
