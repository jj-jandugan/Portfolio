<?php
/**
 * Consolidated Public Portfolio API Endpoint (PDO: Supabase PostgreSQL & MySQL)
 * Reads projects via SQL VIEW `v_portfolio_projects`
 */

require_once __DIR__ . '/api_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

ensureProjectsViewExists($conn);

try {
    // 1. Fetch Profile
    $profileStmt = $conn->query('SELECT * FROM profile WHERE id = 1 LIMIT 1');
    $profile = ($profileStmt ? $profileStmt->fetch() : null) ?: null;

    // 2. Fetch Skills grouped by Category
    $skillsStmt = $conn->query('SELECT * FROM skills ORDER BY sort_order ASC, id ASC');
    $skillRows = $skillsStmt ? $skillsStmt->fetchAll() : [];
    $skillsGrouped = [];

    foreach ($skillRows as $row) {
        $cat = trim((string)($row['category'] ?? 'OTHER'));
        if (!isset($skillsGrouped[$cat])) {
            $skillsGrouped[$cat] = [];
        }
        $skillsGrouped[$cat][] = [
            'id'         => (int)$row['id'],
            'name'       => (string)$row['name'],
            'category'   => (string)$row['category'],
            'icon'       => (string)($row['icon'] ?? ''),
            'sort_order' => (int)($row['sort_order'] ?? 0)
        ];
    }

    $skillsList = [];
    foreach ($skillsGrouped as $category => $items) {
        $skillsList[] = [
            'category' => $category,
            'items'    => $items
        ];
    }

    // 3. Fetch Projects from SQL VIEW v_portfolio_projects
    $projectsStmt = $conn->query('SELECT * FROM v_portfolio_projects ORDER BY id DESC');
    $projectRows = $projectsStmt ? $projectsStmt->fetchAll() : [];
    $projects = [];

    foreach ($projectRows as $row) {
        $formatted = formatProjectRow($row);
        $projects[] = [
            'id'            => $formatted['id'],
            'title'         => $formatted['title'],
            'description'   => $formatted['description'],
            'image_url'     => $formatted['image_url'],
            'tags'          => $formatted['tags_list'],
            'tags_raw'      => $formatted['tags'],
            'tag_count'     => $formatted['tag_count'],
            'github_url'    => $formatted['github_url'],
            'demo_url'      => $formatted['demo_url'],
            'has_live_demo' => $formatted['has_live_demo']
        ];
    }

    // 4. Fetch Experiences (graceful empty fallback if table is optional)
    $experiences = [];
    try {
        $expStmt = $conn->query('SELECT * FROM experiences ORDER BY sort_order ASC, id DESC');
        $expRows = $expStmt ? $expStmt->fetchAll() : [];
        foreach ($expRows as $row) {
            $experiences[] = [
                'id'           => (int)$row['id'],
                'role_title'   => (string)($row['role_title'] ?? ''),
                'organization' => (string)($row['organization'] ?? ''),
                'period'       => (string)($row['period'] ?? ''),
                'description'  => (string)($row['description'] ?? ''),
                'type'         => (string)($row['type'] ?? 'experience')
            ];
        }
    } catch (PDOException $e) {
        $experiences = [];
    }

    sendJson([
        'success' => true,
        'source'  => [
            'projects' => 'v_portfolio_projects'
        ],
        'data'    => [
            'profile'     => $profile,
            'skills'      => $skillsList,
            'all_skills'  => $skillsGrouped,
            'projects'    => $projects,
            'experiences' => $experiences
        ]
    ]);
} catch (PDOException $e) {
    error_log('Portfolio API error: ' . $e->getMessage());
    sendError('Failed to load portfolio data.', 500);
}
