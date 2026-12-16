<?php
/**
 * Binary Project Banner Image Streamer (PDO: Supabase PostgreSQL & MySQL)
 * Decodes stored data:image/...;base64,... banners and streams them with proper
 * image MIME headers & browser/CDN caching so JSON API responses remain tiny.
 */

require_once __DIR__ . '/../db.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    exit('Invalid project ID.');
}

try {
    $stmt = $conn->prepare('SELECT image_url FROM projects WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
} catch (PDOException $e) {
    error_log('project_image fetch error: ' . $e->getMessage());
    http_response_code(500);
    exit('Failed to load image.');
}

$rawImage = trim((string)($row['image_url'] ?? ''));
if ($rawImage === '') {
    http_response_code(404);
    exit('Image not found.');
}

if (preg_match('/^data:(image\/[a-zA-Z0-9+.-]+);base64,(.+)$/s', $rawImage, $matches)) {
    $mimeType = strtolower($matches[1]);
    $binary = base64_decode($matches[2], true);

    if ($binary === false || $binary === '') {
        http_response_code(500);
        exit('Corrupted image data.');
    }

    $etag = '"' . md5($id . ':' . strlen($binary) . ':' . ($_GET['v'] ?? '')) . '"';
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
        http_response_code(304);
        exit();
    }

    if (!headers_sent()) {
        header('Content-Type: ' . $mimeType);
        header('Content-Length: ' . strlen($binary));
        header('Cache-Control: public, max-age=86400, stale-while-revalidate=604800');
        header('ETag: ' . $etag);
    }

    echo $binary;
    exit();
}

// If image_url is a regular file path or external URL, redirect cleanly
if (preg_match('/^https?:\/\//i', $rawImage)) {
    header('Location: ' . $rawImage, true, 302);
    exit();
}

$cleanRel = '/' . ltrim($rawImage, '/');
header('Location: ' . $cleanRel, true, 302);
exit();
