<?php
/**
 * Consolidated Public Portfolio API Endpoint
 * Reads projects via MySQL VIEW `v_portfolio_projects`
 */

require_once __DIR__ . '/../api_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

// 1. Fetch Profile
$profileRes = $conn->query("SELECT * FROM profile WHERE id = 1");
$profile = $profileRes ? $profileRes->fetch_assoc() : null;

// 2. Fetch Skills grouped by Category
$skillsRes = $conn->query("SELECT * FROM skills ORDER BY sort_order ASC, id ASC");
$skillsGrouped = [];
if ($skillsRes) {
    while ($row = $skillsRes->fetch_assoc()) {
        $cat = trim($row['category']);
        if (!isset($skillsGrouped[$cat])) {
            $skillsGrouped[$cat] = [];
        }
        $skillsGrouped[$cat][] = [
            'id'         => (int)$row['id'],
            'name'       => $row['name'],
            'category'   => $row['category'],
            'icon'       => $row['icon'] ?? '',
            'sort_order' => (int)$row['sort_order']
        ];
    }
}

$skillsList = [];
foreach ($skillsGrouped as $category => $items) {
    $skillsList[] = [
        'category' => $category,
        'items'    => $items
    ];
}

// 3. Fetch Projects from SQL VIEW v_portfolio_projects
$projectsRes = $conn->query("SELECT * FROM v_portfolio_projects ORDER BY id DESC");
$projects = [];
if ($projectsRes) {
    while ($row = $projectsRes->fetch_assoc()) {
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
}

// 4. Fetch Experiences
$experiencesRes = $conn->query("SELECT * FROM experiences ORDER BY sort_order ASC, id DESC");
$experiences = [];
if ($experiencesRes) {
    while ($row = $experiencesRes->fetch_assoc()) {
        $experiences[] = [
            'id'           => (int)$row['id'],
            'role_title'   => $row['role_title'],
            'organization' => $row['organization'],
            'period'       => $row['period'],
            'description'  => $row['description'],
            'type'         => $row['type']
        ];
    }
}

sendJson([
    'success' => true,
    'source'  => [
        'projects' => 'v_portfolio_projects'
    ],
    'data'    => [
        'profile'     => $profile,
        'skills'      => $skillsList,
        'all_skills'  => $skillsRes ? $skillsGrouped : [],
        'projects'    => $projects,
        'experiences' => $experiences
    ]
]);
