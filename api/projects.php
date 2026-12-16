<?php
/**
 * Projects REST API Endpoint (Postman-Accessible, PDO: Supabase PostgreSQL & MySQL)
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

require_once __DIR__ . '/api_helper.php';

ensureProjectsViewExists($conn);

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

define(
    'PROJECT_LIGHTWEIGHT_COLS',
    "id, title, description,
     CASE
         WHEN image_url LIKE 'data:image/%' THEN CONCAT('data:image/stream;', id, ';', CHAR_LENGTH(image_url))
         ELSE image_url
     END AS image_url,
     tags, github_url, demo_url, tag_count, has_live_demo"
);

define(
    'PROJECT_FALLBACK_TABLE_COLS',
    "id, title, COALESCE(description, '') AS description,
     CASE
         WHEN image_url LIKE 'data:image/%' THEN CONCAT('data:image/stream;', id, ';', CHAR_LENGTH(image_url))
         ELSE COALESCE(image_url, '')
     END AS image_url,
     COALESCE(tags, '') AS tags,
     COALESCE(github_url, '') AS github_url,
     COALESCE(demo_url, '') AS demo_url"
);

/**
 * Fetch a single project from the SQL VIEW v_portfolio_projects (with base-table fallback)
 */
function fetchProjectFromView(PDO $conn, int $id): ?array {
    try {
        $stmt = $conn->prepare('SELECT ' . PROJECT_LIGHTWEIGHT_COLS . ' FROM v_portfolio_projects WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
    } catch (PDOException $e) {
        ensureProjectsViewExists($conn, true);
        $stmt = $conn->prepare('SELECT ' . PROJECT_FALLBACK_TABLE_COLS . ' FROM projects WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
    }

    return $row ? formatProjectRow($row) : null;
}

/**
 * Check if a candidate image_url string is just a reference to our own streaming endpoint
 */
function isSelfStreamImageRef(string $val): bool {
    return strpos($val, 'project_image.php') !== false;
}

/**
 * Update an existing project record (supports multipart upload and JSON PUT)
 */
function performProjectUpdate(PDO $conn, int $id, array $data, array $upload): void {
    $chk = $conn->prepare('SELECT * FROM projects WHERE id = ?');
    $chk->execute([$id]);
    $existing = $chk->fetch();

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

    $manualImgInput = array_key_exists('image_url', $data) ? trim((string)$data['image_url']) : '';
    $existingImgInput = !empty($data['existing_image_url']) ? trim((string)$data['existing_image_url']) : '';

    if (!empty($upload['uploaded']) && !empty($upload['path'])) {
        $image_url = $upload['path'];
    } elseif (!empty($data['remove_image']) && (string)$data['remove_image'] === '1') {
        $image_url = '';
    } elseif ($manualImgInput !== '' && !isSelfStreamImageRef($manualImgInput)) {
        $image_url = $manualImgInput;
    } elseif ($existingImgInput !== '' && !isSelfStreamImageRef($existingImgInput)) {
        $image_url = $existingImgInput;
    } else {
        $image_url = (string)($existing['image_url'] ?? '');
    }

    try {
        $stmt = $conn->prepare(
            'UPDATE projects SET title = ?, description = ?, image_url = ?, tags = ?, github_url = ?, demo_url = ? WHERE id = ?'
        );
        $stmt->execute([$title, $description, $image_url, $tags, $github_url, $demo_url, $id]);

        $updated = fetchProjectFromView($conn, $id);
        sendSuccess('Project updated successfully', $updated, 200, ['source' => 'v_portfolio_projects']);
    } catch (PDOException $e) {
        error_log('Project update error: ' . $e->getMessage());
        sendError('Failed to update project.', 500);
    }
}

switch ($method) {
    case 'GET':
        try {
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

            // Dynamic filtering on SQL VIEW v_portfolio_projects (PostgreSQL & MySQL ANSI SQL)
            $conditions = [];
            $params = [];

            $tag = strtolower(trim((string)($_GET['tag'] ?? '')));
            if ($tag !== '') {
                $conditions[] = "(LOWER(CONCAT(',', REPLACE(COALESCE(tags, ''), ', ', ','), ',')) LIKE ? OR LOWER(COALESCE(tags, '')) LIKE ?)";
                $params[] = '%,' . $tag . ',%';
                $params[] = '%' . $tag . '%';
            }

            $search = strtolower(trim((string)($_GET['search'] ?? ($_GET['q'] ?? ''))));
            if ($search !== '') {
                $conditions[] = "(LOWER(COALESCE(title, '')) LIKE ? OR LOWER(COALESCE(description, '')) LIKE ? OR LOWER(COALESCE(tags, '')) LIKE ?)";
                $likeTerm = '%' . $search . '%';
                $params[] = $likeTerm;
                $params[] = $likeTerm;
                $params[] = $likeTerm;
            }

            if (isset($_GET['has_demo']) && $_GET['has_demo'] !== '') {
                $hasDemo = ((int)$_GET['has_demo'] === 1 || strtolower((string)$_GET['has_demo']) === 'true') ? 1 : 0;
                $conditions[] = 'has_live_demo = ?';
                $params[] = $hasDemo;
            }

            $whereSql = !empty($conditions) ? (' WHERE ' . implode(' AND ', $conditions)) : '';
            $limitSql = '';
            if (isset($_GET['limit']) && (int)$_GET['limit'] > 0) {
                $limit = min(100, (int)$_GET['limit']);
                $limitSql = ' LIMIT ' . $limit;
            }

            $sql = 'SELECT ' . PROJECT_LIGHTWEIGHT_COLS . ' FROM v_portfolio_projects' . $whereSql . ' ORDER BY id DESC' . $limitSql;

            try {
                if (!empty($params)) {
                    $stmt = $conn->prepare($sql);
                    $stmt->execute($params);
                    $rows = $stmt->fetchAll();
                } else {
                    $stmt = $conn->query($sql);
                    $rows = $stmt ? $stmt->fetchAll() : [];
                }
            } catch (PDOException $viewErr) {
                // Self-heal view and fall back to projects base table if view was missing
                ensureProjectsViewExists($conn, true);
                $fallbackConditions = array_map(static function ($cond) {
                    return str_replace('has_live_demo = ?', "(CASE WHEN demo_url IS NOT NULL AND TRIM(demo_url) <> '' THEN 1 ELSE 0 END) = ?", $cond);
                }, $conditions);
                $fbWhere = !empty($fallbackConditions) ? (' WHERE ' . implode(' AND ', $fallbackConditions)) : '';
                $fbSql = 'SELECT ' . PROJECT_FALLBACK_TABLE_COLS . ' FROM projects' . $fbWhere . ' ORDER BY id DESC' . $limitSql;
                if (!empty($params)) {
                    $stmt = $conn->prepare($fbSql);
                    $stmt->execute($params);
                    $rows = $stmt->fetchAll();
                } else {
                    $stmt = $conn->query($fbSql);
                    $rows = $stmt ? $stmt->fetchAll() : [];
                }
            }

            $projects = [];
            foreach ($rows as $row) {
                $projects[] = formatProjectRow($row);
            }

            sendSuccess('Projects retrieved successfully', $projects, 200, [
                'source' => 'v_portfolio_projects',
                'count'  => count($projects)
            ]);
        } catch (PDOException $e) {
            error_log('Projects GET error: ' . $e->getMessage());
            sendError('Query error while retrieving projects.', 500);
        }
        break;

    case 'POST':
        $data = getJsonInput();
        requireAdminPinAuth($conn, $data);

        $upload = handleProjectImageUpload('project_image', $conn);
        if ($upload['error'] !== null) {
            sendError($upload['error'], 400);
        }

        // Multipart update when id > 0 or _method=PUT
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

        try {
            $newId = pdoInsertAndGetId(
                $conn,
                'INSERT INTO projects (title, description, image_url, tags, github_url, demo_url) VALUES (?, ?, ?, ?, ?, ?)',
                [$title, $description, $image_url, $tags, $github_url, $demo_url]
            );
            $created = $newId > 0 ? fetchProjectFromView($conn, $newId) : null;
            sendSuccess('Project created successfully', $created, 201, ['source' => 'v_portfolio_projects']);
        } catch (PDOException $e) {
            error_log('Project create error: ' . $e->getMessage());
            sendError('Failed to create project.', 500);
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

        try {
            $chk = $conn->prepare('SELECT id FROM projects WHERE id = ?');
            $chk->execute([$id]);
            if (!$chk->fetch()) {
                sendError('Project not found', 404);
            }

            $stmt = $conn->prepare('DELETE FROM projects WHERE id = ?');
            $stmt->execute([$id]);
            sendSuccess('Project deleted successfully', ['id' => $id]);
        } catch (PDOException $e) {
            error_log('Project delete error: ' . $e->getMessage());
            sendError('Failed to delete project.', 500);
        }
        break;

    default:
        sendError('Method not allowed', 405);
}
