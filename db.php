<?php
/**
 * Database Connection (Supabase PostgreSQL via PDO on Vercel + Local MySQL Fallback)
 * & Portfolio / Admin PIN Auth Helpers
 */

if (!defined('PROJECT_UPLOAD_MAX_BYTES')) {
    define('PROJECT_UPLOAD_MAX_BYTES', 5 * 1024 * 1024); // 5 MB max upload size
}

if (!defined('ADMIN_DEFAULT_PIN')) {
    define('ADMIN_DEFAULT_PIN', '1234');
}

if (!defined('ADMIN_MASTER_RECOVERY_KEY')) {
    $envRecoveryKey = getenv('ADMIN_RECOVERY_KEY') ?: ($_ENV['ADMIN_RECOVERY_KEY'] ?? '');
    define('ADMIN_MASTER_RECOVERY_KEY', $envRecoveryKey !== '' ? $envRecoveryKey : 'SENTINEL-RESET');
}

if (!defined('ADMIN_AUTH_COOKIE_NAME')) {
    define('ADMIN_AUTH_COOKIE_NAME', 'sentinel_admin_auth');
}

// Read Supabase / Vercel Postgres connection URL
$postgresUrl = getenv('POSTGRES_URL')
    ?: ($_ENV['POSTGRES_URL'] ?? '')
    ?: getenv('DATABASE_URL')
    ?: ($_ENV['DATABASE_URL'] ?? '')
    ?: getenv('SUPABASE_DB_URL')
    ?: ($_ENV['SUPABASE_DB_URL'] ?? '');

$conn = null;

try {
    if ($postgresUrl) {
        $parts  = parse_url($postgresUrl);
        $host   = $parts['host'] ?? '';
        $port   = $parts['port'] ?? 6543;
        $dbname = ltrim($parts['path'] ?? '/postgres', '/');
        $user   = isset($parts['user']) ? rawurldecode($parts['user']) : '';
        $pass   = isset($parts['pass']) ? rawurldecode($parts['pass']) : '';

        $sslmode = 'require';
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $qParams);
            if (!empty($qParams['sslmode'])) {
                $sslmode = $qParams['sslmode'];
            }
        }

        $dsn = "pgsql:host={$host};port={$port};dbname={$dbname};sslmode={$sslmode}";

        $conn = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => true, // Required for Supabase Transaction Pooler (port 6543)
        ]);
    } else {
        // Local XAMPP / MariaDB fallback when running on localhost
        $conn = new PDO(
            'mysql:host=127.0.0.1;dbname=portfolio_db;charset=utf8mb4',
            'root',
            '',
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }

    // Alias $pdo in case any endpoint references $pdo instead of $conn
    $pdo = $conn;
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    if (defined('IS_API_REQUEST') && IS_API_REQUEST) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8', true, 500);
        }
        echo json_encode([
            'success' => false,
            'error'   => 'Database connection failed.'
        ]);
        exit();
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    die('Database connection failed. Please check your POSTGRES_URL / database configuration.');
}

if (!function_exists('getDbDriver')) {
    function getDbDriver(PDO $conn): string {
        return strtolower((string)$conn->getAttribute(PDO::ATTR_DRIVER_NAME));
    }
}

if (!function_exists('pdoInsertAndGetId')) {
    function pdoInsertAndGetId(PDO $conn, string $sql, array $params = []): int {
        if (getDbDriver($conn) === 'pgsql') {
            $sqlWithReturning = rtrim($sql, " \t\n\r\0\x0B;") . ' RETURNING id';
            $stmt = $conn->prepare($sqlWithReturning);
            $stmt->execute($params);
            $row = $stmt->fetch();
            return isset($row['id']) ? (int)$row['id'] : 0;
        }

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return (int)$conn->lastInsertId();
    }
}

if (!function_exists('ensureProjectsViewExists')) {
    function ensureProjectsViewExists(PDO $conn, bool $force = false): void {
        static $checked = false;
        if ($checked && !$force) {
            return;
        }
        $checked = true;

        if (!$force) {
            try {
                $conn->query('SELECT id FROM v_portfolio_projects LIMIT 1');
                return;
            } catch (PDOException $e) {
                // View might not exist yet; attempt to create it
            }
        }

        $viewSql = "CREATE OR REPLACE VIEW v_portfolio_projects AS
            SELECT
                p.id,
                p.title,
                COALESCE(p.description, '') AS description,
                COALESCE(NULLIF(TRIM(p.image_url), ''), '') AS image_url,
                COALESCE(p.tags, '') AS tags,
                COALESCE(NULLIF(TRIM(p.github_url), ''), '') AS github_url,
                COALESCE(NULLIF(TRIM(p.demo_url), ''), '') AS demo_url,
                CASE
                    WHEN p.tags IS NULL OR TRIM(p.tags) = '' THEN 0
                    ELSE (CHAR_LENGTH(TRIM(p.tags)) - CHAR_LENGTH(REPLACE(TRIM(p.tags), ',', '')) + 1)
                END AS tag_count,
                CASE
                    WHEN p.demo_url IS NOT NULL AND TRIM(p.demo_url) <> '' THEN 1
                    ELSE 0
                END AS has_live_demo
            FROM projects p
            ORDER BY p.id DESC";

        try {
            $conn->exec($viewSql);
        } catch (PDOException $e) {
            error_log('Could not auto-create v_portfolio_projects view: ' . $e->getMessage());
        }
    }
}

if (!function_exists('handleProjectImageUpload')) {
    function handleProjectImageUpload(string $fieldName = 'project_image', ?PDO $dbConn = null): array {
        if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
            return ['uploaded' => false, 'path' => null, 'error' => null];
        }

        $file = $_FILES[$fieldName];
        $errCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($errCode === UPLOAD_ERR_NO_FILE) {
            return ['uploaded' => false, 'path' => null, 'error' => null];
        }

        if ($errCode !== UPLOAD_ERR_OK) {
            $errorMessages = [
                UPLOAD_ERR_INI_SIZE   => 'Uploaded image exceeds server upload_max_filesize limit.',
                UPLOAD_ERR_FORM_SIZE  => 'Uploaded image exceeds maximum form file size.',
                UPLOAD_ERR_PARTIAL    => 'Image upload was interrupted (partial upload).',
                UPLOAD_ERR_NO_TMP_DIR => 'Server missing temporary upload folder.',
                UPLOAD_ERR_CANT_WRITE => 'Server failed to write uploaded image to disk.',
                UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.'
            ];
            $msg = $errorMessages[$errCode] ?? 'Unknown upload error occurred.';
            return ['uploaded' => false, 'path' => null, 'error' => $msg];
        }

        $tmpPath = $file['tmp_name'] ?? '';
        $fileSize = (int)($file['size'] ?? 0);

        if ($tmpPath === '' || !is_file($tmpPath)) {
            return ['uploaded' => false, 'path' => null, 'error' => 'Temporary upload file could not be read.'];
        }

        if ($fileSize <= 0) {
            return ['uploaded' => false, 'path' => null, 'error' => 'Uploaded image file is empty.'];
        }

        if ($fileSize > PROJECT_UPLOAD_MAX_BYTES) {
            return ['uploaded' => false, 'path' => null, 'error' => 'Image file is too large. Maximum allowed size is 5 MB.'];
        }

        $imageInfo = @getimagesize($tmpPath);
        if ($imageInfo === false || empty($imageInfo['mime'])) {
            return ['uploaded' => false, 'path' => null, 'error' => 'Invalid file content. Please upload a valid JPG, PNG, WEBP, or GIF image.'];
        }

        $detectedMime = strtolower($imageInfo['mime']);
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $finfoMime = strtolower((string)$finfo->file($tmpPath));
            if ($finfoMime !== '' && $finfoMime !== $detectedMime) {
                return ['uploaded' => false, 'path' => null, 'error' => 'Image MIME type mismatch detected.'];
            }
        }

        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif'
        ];

        if (!isset($allowedMimes[$detectedMime])) {
            return [
                'uploaded' => false,
                'path'     => null,
                'error'    => 'Unsupported image type (' . $detectedMime . '). Allowed formats: JPG, PNG, WEBP, GIF.'
            ];
        }

        $isVercelServerless = (bool)(getenv('VERCEL') || ($_ENV['VERCEL'] ?? false));
        $extension = $allowedMimes[$detectedMime];
        $imgDir = __DIR__ . DIRECTORY_SEPARATOR . 'img';

        if (!$isVercelServerless) {
            if (!is_dir($imgDir)) {
                @mkdir($imgDir, 0755, true);
            }
            if (is_dir($imgDir) && is_writable($imgDir)) {
                $filename = 'project_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
                $destination = $imgDir . DIRECTORY_SEPARATOR . $filename;
                $moved = is_uploaded_file($tmpPath) ? @move_uploaded_file($tmpPath, $destination) : false;
                if ($moved) {
                    return [
                        'uploaded' => true,
                        'path'     => 'img/' . $filename,
                        'error'    => null
                    ];
                }
            }
        }

        // Serverless fallback (Vercel read-only filesystem): store base64 Data URI in PostgreSQL TEXT column
        $connToUse = $dbConn ?? ($GLOBALS['conn'] ?? null);
        if ($connToUse instanceof PDO && getDbDriver($connToUse) === 'pgsql') {
            try {
                $colStmt = $connToUse->query(
                    "SELECT data_type FROM information_schema.columns WHERE table_name = 'projects' AND column_name = 'image_url' LIMIT 1"
                );
                $colRow = $colStmt ? $colStmt->fetch() : null;
                if ($colRow && strtolower((string)$colRow['data_type']) !== 'text') {
                    $connToUse->exec('DROP VIEW IF EXISTS v_portfolio_projects');
                    $connToUse->exec('ALTER TABLE projects ALTER COLUMN image_url TYPE TEXT');
                    ensureProjectsViewExists($connToUse, true);
                }
            } catch (PDOException $e) {
                error_log('Notice checking image_url column type: ' . $e->getMessage());
            }
        }

        $rawBytes = @file_get_contents($tmpPath);
        if ($rawBytes === false || $rawBytes === '') {
            return ['uploaded' => false, 'path' => null, 'error' => 'Failed to read uploaded image bytes.'];
        }

        // Optimize large images via GD when available to keep database storage fast and compact
        $finalMime = $detectedMime;
        $finalBytes = $rawBytes;
        if (
            $detectedMime !== 'image/gif' &&
            function_exists('imagecreatefromstring') &&
            function_exists('imagesx') &&
            function_exists('imagejpeg')
        ) {
            $srcImg = @imagecreatefromstring($rawBytes);
            if ($srcImg !== false) {
                $origW = imagesx($srcImg);
                $origH = imagesy($srcImg);
                $maxW = 1280;
                $targetImg = $srcImg;

                if ($origW > $maxW && $origH > 0) {
                    $newW = $maxW;
                    $newH = max(1, (int)round(($origH * $maxW) / $origW));
                    $resized = imagecreatetruecolor($newW, $newH);
                    if ($resized !== false) {
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                        imagecopyresampled($resized, $srcImg, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
                        $targetImg = $resized;
                    }
                }

                ob_start();
                if (function_exists('imagewebp')) {
                    $encodedOk = @imagewebp($targetImg, null, 82);
                    $candidateMime = 'image/webp';
                } else {
                    $encodedOk = @imagejpeg($targetImg, null, 84);
                    $candidateMime = 'image/jpeg';
                }
                $compressedBytes = ob_get_clean();

                if ($targetImg !== $srcImg) {
                    @imagedestroy($targetImg);
                }
                @imagedestroy($srcImg);

                if ($encodedOk && is_string($compressedBytes) && $compressedBytes !== '' && strlen($compressedBytes) < strlen($rawBytes)) {
                    $finalBytes = $compressedBytes;
                    $finalMime = $candidateMime;
                }
            }
        }

        return [
            'uploaded' => true,
            'path'     => 'data:' . $finalMime . ';base64,' . base64_encode($finalBytes),
            'error'    => null
        ];
    }
}

if (!function_exists('formatProjectRow')) {
    function formatProjectRow(array $row): array {
        $id = (int)($row['id'] ?? 0);
        $rawTags = (string)($row['tags'] ?? '');
        $tagsList = array_values(array_filter(array_map('trim', explode(',', $rawTags)), static function ($t) {
            return $t !== '';
        }));

        // Stream inline base64 images via project_image.php endpoint so JSON API payloads
        // stay lightweight (~3 KB) and never exceed Vercel's 4.5 MB serverless response limit
        $rawImageUrl = (string)($row['image_url'] ?? '');
        if ($id > 0 && strncmp($rawImageUrl, 'data:image/', 11) === 0) {
            $verHash = substr(md5($rawImageUrl), 0, 10);
            $scriptDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/api/projects.php')));
            $apiPath = preg_match('#/api$#', $scriptDir) ? $scriptDir : (rtrim($scriptDir, '/') . '/api');
            $publicImageUrl = "{$apiPath}/project_image.php?id={$id}&v={$verHash}";
        } else {
            $publicImageUrl = $rawImageUrl;
        }

        return [
            'id'            => $id,
            'title'         => (string)($row['title'] ?? ''),
            'description'   => (string)($row['description'] ?? ''),
            'image_url'     => $publicImageUrl,
            'tags'          => $rawTags,
            'tags_list'     => $tagsList,
            'tag_count'     => isset($row['tag_count']) ? (int)$row['tag_count'] : count($tagsList),
            'github_url'    => (string)($row['github_url'] ?? ''),
            'demo_url'      => (string)($row['demo_url'] ?? ''),
            'has_live_demo' => isset($row['has_live_demo'])
                ? ((int)$row['has_live_demo'] === 1 || $row['has_live_demo'] === true)
                : (trim((string)($row['demo_url'] ?? '')) !== '')
        ];
    }
}

/**
 * ============================================================================
 * Admin PIN Session, Stateless Vercel Cookie & Recovery Email Helpers (PDO)
 * ============================================================================
 */

if (!function_exists('isVercelEnvironment')) {
    function isVercelEnvironment(): bool {
        return (bool)(getenv('VERCEL') || ($_ENV['VERCEL'] ?? false) || is_dir('/var/task'));
    }
}

if (!function_exists('isHttpsRequest')) {
    function isHttpsRequest(): bool {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        $proto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        return strpos($proto, 'https') === 0 || isVercelEnvironment();
    }
}

if (!function_exists('isDefaultPinValue')) {
    function isDefaultPinValue($val): bool {
        if (is_bool($val)) {
            return $val;
        }
        $str = strtolower(trim((string)$val));
        return ($str === '1' || $str === 't' || $str === 'true');
    }
}

if (!function_exists('startAdminSession')) {
    function startAdminSession(): void {
        // On Vercel Serverless, file sessions in /tmp do not persist across Lambda instances
        // and PHP's PHPSESSID Set-Cookie header can overwrite custom Set-Cookie headers in vercel-php.
        if (isVercelEnvironment()) {
            if (!isset($_SESSION) || !is_array($_SESSION)) {
                $_SESSION = [];
            }
            return;
        }

        if (session_status() === PHP_SESSION_NONE) {
            if (!headers_sent()) {
                session_set_cookie_params([
                    'lifetime' => 0,
                    'path'     => '/',
                    'secure'   => isHttpsRequest(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            @session_start();
        }
    }
}

if (!function_exists('ensureAdminAuthRow')) {
    function ensureAdminAuthRow(PDO $conn): array {
        $driver = getDbDriver($conn);

        try {
            $stmt = $conn->query('SELECT * FROM admin_auth WHERE id = 1 LIMIT 1');
            $row  = $stmt ? $stmt->fetch() : false;
        } catch (PDOException $e) {
            if ($driver === 'pgsql') {
                $conn->exec(
                    "CREATE TABLE IF NOT EXISTS admin_auth (
                        id SMALLINT PRIMARY KEY DEFAULT 1,
                        pin_hash VARCHAR(255) NOT NULL,
                        recovery_email VARCHAR(150) NOT NULL DEFAULT '',
                        recovery_question VARCHAR(255) NOT NULL DEFAULT 'What is your Admin Recovery Key?',
                        recovery_answer_hash VARCHAR(255) NOT NULL DEFAULT '',
                        is_default_pin SMALLINT NOT NULL DEFAULT 1,
                        updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
                    )"
                );
            } else {
                $conn->exec(
                    "CREATE TABLE IF NOT EXISTS admin_auth (
                        id TINYINT(1) NOT NULL DEFAULT 1,
                        pin_hash VARCHAR(255) NOT NULL,
                        recovery_email VARCHAR(150) NOT NULL DEFAULT '',
                        recovery_question VARCHAR(255) NOT NULL DEFAULT 'What is your Admin Recovery Key?',
                        recovery_answer_hash VARCHAR(255) NOT NULL DEFAULT '',
                        is_default_pin TINYINT(1) NOT NULL DEFAULT 1,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
                );
            }
            $row = false;
        }

        if (is_array($row) && !array_key_exists('recovery_email', $row)) {
            try {
                $conn->exec("ALTER TABLE admin_auth ADD COLUMN recovery_email VARCHAR(150) NOT NULL DEFAULT ''");
                $stmt = $conn->query('SELECT * FROM admin_auth WHERE id = 1 LIMIT 1');
                $row  = $stmt ? $stmt->fetch() : false;
            } catch (PDOException $e) {
                $row['recovery_email'] = '';
            }
        }

        if (!$row) {
            $defaultPinHash      = password_hash(ADMIN_DEFAULT_PIN, PASSWORD_DEFAULT);
            $defaultRecoveryHash = password_hash(strtolower(ADMIN_MASTER_RECOVERY_KEY), PASSWORD_DEFAULT);

            $insert = $conn->prepare(
                'INSERT INTO admin_auth (id, pin_hash, recovery_email, recovery_question, recovery_answer_hash, is_default_pin)
                 VALUES (1, :pin_hash, :recovery_email, :recovery_question, :recovery_answer_hash, 1)'
            );
            $insert->execute([
                ':pin_hash'             => $defaultPinHash,
                ':recovery_email'       => '',
                ':recovery_question'    => 'What is your Admin Recovery Key?',
                ':recovery_answer_hash' => $defaultRecoveryHash,
            ]);

            $stmt = $conn->query('SELECT * FROM admin_auth WHERE id = 1 LIMIT 1');
            $row  = $stmt ? $stmt->fetch() : false;
        } elseif (is_array($row)) {
            // Self-heal if row id=1 has is_default_pin=1/true in Supabase but pin_hash was seeded as plain text, empty, or placeholder
            $storedHash = trim((string)($row['pin_hash'] ?? ''));
            if (isDefaultPinValue($row['is_default_pin'] ?? 0) && !password_verify(ADMIN_DEFAULT_PIN, $storedHash)) {
                $healedHash = password_hash(ADMIN_DEFAULT_PIN, PASSWORD_DEFAULT);
                try {
                    $healStmt = $conn->prepare('UPDATE admin_auth SET pin_hash = :pin_hash WHERE id = 1');
                    $healStmt->execute([':pin_hash' => $healedHash]);
                    $row['pin_hash'] = $healedHash;
                } catch (PDOException $e) {
                    error_log('PIN hash self-heal error: ' . $e->getMessage());
                }
            }

            // Self-heal recovery_answer_hash if empty or plain text instead of bcrypt
            $storedAnsHash = trim((string)($row['recovery_answer_hash'] ?? ''));
            if ($storedAnsHash === '' || (strpos($storedAnsHash, '$2') !== 0 && strpos($storedAnsHash, '$argon') !== 0)) {
                $rawSecret = $storedAnsHash !== '' ? strtolower($storedAnsHash) : strtolower(ADMIN_MASTER_RECOVERY_KEY);
                $healedAnsHash = password_hash($rawSecret, PASSWORD_DEFAULT);
                try {
                    $healAnsStmt = $conn->prepare('UPDATE admin_auth SET recovery_answer_hash = :ans WHERE id = 1');
                    $healAnsStmt->execute([':ans' => $healedAnsHash]);
                    $row['recovery_answer_hash'] = $healedAnsHash;
                } catch (PDOException $e) {
                    error_log('Recovery answer hash self-heal error: ' . $e->getMessage());
                }
            }
        }

        return is_array($row) ? $row : [
            'id'                   => 1,
            'pin_hash'             => password_hash(ADMIN_DEFAULT_PIN, PASSWORD_DEFAULT),
            'recovery_email'       => '',
            'recovery_question'    => 'What is your Admin Recovery Key?',
            'recovery_answer_hash' => '',
            'is_default_pin'       => 1,
        ];
    }
}

if (!function_exists('getAdminCookieSigningKey')) {
    function getAdminCookieSigningKey(PDO $conn): string {
        $auth = ensureAdminAuthRow($conn);
        $pinHash = trim((string)($auth['pin_hash'] ?? ''));
        $envSalt = (string)($GLOBALS['postgresUrl'] ?? (getenv('POSTGRES_URL') ?: 'sentinel-local-key'));
        return hash('sha256', $pinHash . '|sentinel-cms|' . $envSalt);
    }
}

if (!function_exists('isValidPinFormat')) {
    function isValidPinFormat(string $pin): bool {
        return (bool)preg_match('/^\d{4,8}$/', $pin);
    }
}

if (!function_exists('isValidNewPinFormat')) {
    function isValidNewPinFormat(string $pin): bool {
        return (bool)preg_match('/^\d{4,6}$/', $pin);
    }
}

if (!function_exists('isAdminUnlocked')) {
    function isAdminUnlocked(?PDO $dbConn = null): bool {
        startAdminSession();
        if (!empty($_SESSION['admin_pin_verified']) && $_SESSION['admin_pin_verified'] === true) {
            return true;
        }

        $token = trim((string)($_COOKIE[ADMIN_AUTH_COOKIE_NAME] ?? ''));
        $connToUse = $dbConn ?? ($GLOBALS['conn'] ?? null);
        if ($token !== '' && ($connToUse instanceof PDO) && strpos($token, '.') !== false) {
            [$expiresStr, $sig] = explode('.', $token, 2);
            $expires = (int)$expiresStr;
            if ($expires > time() && $sig !== '') {
                $expected = hash_hmac('sha256', (string)$expires, getAdminCookieSigningKey($connToUse));
                if (hash_equals($expected, $sig)) {
                    $_SESSION['admin_pin_verified'] = true;
                    return true;
                }
            }
        }

        return false;
    }
}

if (!function_exists('markAdminUnlocked')) {
    function markAdminUnlocked(?PDO $dbConn = null): void {
        startAdminSession();
        if (!isVercelEnvironment() && session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            @session_regenerate_id(true);
        }
        $_SESSION['admin_pin_verified'] = true;
        $_SESSION['admin_unlocked_at'] = time();
        clearFailedPinAttempts();

        $connToUse = $dbConn ?? ($GLOBALS['conn'] ?? null);
        if (!headers_sent() && ($connToUse instanceof PDO)) {
            $expires = time() + (12 * 3600);
            $sig = hash_hmac('sha256', (string)$expires, getAdminCookieSigningKey($connToUse));
            setcookie(ADMIN_AUTH_COOKIE_NAME, $expires . '.' . $sig, [
                'expires'  => $expires,
                'path'     => '/',
                'secure'   => isHttpsRequest(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            $_COOKIE[ADMIN_AUTH_COOKIE_NAME] = $expires . '.' . $sig;
        }
    }
}

if (!function_exists('lockAdminSession')) {
    function lockAdminSession(): void {
        startAdminSession();
        unset($_SESSION['admin_pin_verified'], $_SESSION['admin_unlocked_at']);
        if (!headers_sent()) {
            if (!isVercelEnvironment() && session_status() === PHP_SESSION_ACTIVE) {
                @session_regenerate_id(true);
            }
            setcookie(ADMIN_AUTH_COOKIE_NAME, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => isHttpsRequest(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        unset($_COOKIE[ADMIN_AUTH_COOKIE_NAME]);
    }
}

if (!function_exists('checkPinRateLimit')) {
    function checkPinRateLimit(): int {
        startAdminSession();
        $lockUntil = isset($_SESSION['pin_lockout_until']) ? (int)$_SESSION['pin_lockout_until'] : 0;
        if ($lockUntil > time()) {
            return $lockUntil - time();
        }
        if ($lockUntil > 0 && $lockUntil <= time()) {
            unset($_SESSION['pin_lockout_until'], $_SESSION['pin_failed_attempts']);
        }
        return 0;
    }
}

if (!function_exists('recordFailedPinAttempt')) {
    function recordFailedPinAttempt(): int {
        startAdminSession();
        $attempts = isset($_SESSION['pin_failed_attempts']) ? ((int)$_SESSION['pin_failed_attempts'] + 1) : 1;
        $_SESSION['pin_failed_attempts'] = $attempts;

        if ($attempts >= 5) {
            $_SESSION['pin_lockout_until'] = time() + 60;
            return 60;
        }
        return 0;
    }
}

if (!function_exists('clearFailedPinAttempts')) {
    function clearFailedPinAttempts(): void {
        startAdminSession();
        unset($_SESSION['pin_failed_attempts'], $_SESSION['pin_lockout_until']);
    }
}

if (!function_exists('verifyAdminPin')) {
    function verifyAdminPin(PDO $conn, string $pin): bool {
        $pin = trim($pin);
        if (!isValidPinFormat($pin)) {
            return false;
        }
        $auth = ensureAdminAuthRow($conn);
        $storedHash = trim((string)($auth['pin_hash'] ?? ''));
        if ($storedHash === '') {
            return false;
        }

        if (password_verify($pin, $storedHash)) {
            return true;
        }

        // If pin_hash was manually edited as plain text in Supabase Table Editor, verify & upgrade to bcrypt
        if (strpos($storedHash, '$2') !== 0 && strpos($storedHash, '$argon') !== 0 && hash_equals($storedHash, $pin)) {
            $upgraded = password_hash($pin, PASSWORD_DEFAULT);
            try {
                $stmt = $conn->prepare('UPDATE admin_auth SET pin_hash = :pin_hash WHERE id = 1');
                $stmt->execute([':pin_hash' => $upgraded]);
            } catch (PDOException $e) {
                error_log('PIN hash upgrade error: ' . $e->getMessage());
            }
            return true;
        }

        return false;
    }
}

if (!function_exists('updateAdminPin')) {
    function updateAdminPin(PDO $conn, string $newPin): bool {
        $newPin = trim($newPin);
        if (!isValidNewPinFormat($newPin)) {
            return false;
        }
        $auth = ensureAdminAuthRow($conn);
        $newHash = password_hash($newPin, PASSWORD_DEFAULT);

        // Support both BOOLEAN and SMALLINT/TINYINT column types for is_default_pin in Postgres/MySQL
        $isBoolCol = is_bool($auth['is_default_pin'] ?? null);
        $sql = $isBoolCol
            ? 'UPDATE admin_auth SET pin_hash = :pin_hash, is_default_pin = FALSE WHERE id = 1'
            : 'UPDATE admin_auth SET pin_hash = :pin_hash, is_default_pin = 0 WHERE id = 1';

        $stmt = $conn->prepare($sql);
        return $stmt->execute([':pin_hash' => $newHash]);
    }
}

if (!function_exists('getPublicProfileEmails')) {
    function getPublicProfileEmails(PDO $conn): array {
        try {
            $stmt = $conn->query('SELECT email, gmail_url FROM profile WHERE id = 1 LIMIT 1');
            $profileRow = $stmt ? $stmt->fetch() : null;
        } catch (PDOException $e) {
            $profileRow = null;
        }

        $emails = [];
        $primary = strtolower(trim((string)($profileRow['email'] ?? '')));
        if ($primary !== '') {
            $emails[] = $primary;
        }

        $gmail = strtolower(trim((string)preg_replace('/^mailto:/i', '', (string)($profileRow['gmail_url'] ?? ''))));
        if ($gmail !== '' && strpos($gmail, '@') !== false && !in_array($gmail, $emails, true)) {
            $emails[] = $gmail;
        }

        return $emails;
    }
}

if (!function_exists('isSameAsProfileEmail')) {
    function isSameAsProfileEmail(PDO $conn, string $candidateEmail): bool {
        $clean = strtolower(trim($candidateEmail));
        if ($clean === '') {
            return false;
        }
        foreach (getPublicProfileEmails($conn) as $pubEmail) {
            if (hash_equals($pubEmail, $clean)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('updateAdminRecoveryEmail')) {
    function updateAdminRecoveryEmail(PDO $conn, string $recoveryEmail): array {
        $cleanEmail = trim($recoveryEmail);
        if ($cleanEmail === '' || !filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid recovery email address.'];
        }

        if (isSameAsProfileEmail($conn, $cleanEmail)) {
            return ['ok' => false, 'error' => 'Recovery email must be different from your public profile email.'];
        }

        ensureAdminAuthRow($conn);
        $stmt = $conn->prepare('UPDATE admin_auth SET recovery_email = :email WHERE id = 1');
        $ok = $stmt->execute([':email' => $cleanEmail]);

        if (!$ok) {
            return ['ok' => false, 'error' => 'Failed to save recovery email.'];
        }

        return ['ok' => true, 'error' => null];
    }
}

if (!function_exists('updateAdminRecoverySettings')) {
    function updateAdminRecoverySettings(PDO $conn, string $recoveryEmail, string $question, string $newAnswer = ''): array {
        $cleanEmail = trim($recoveryEmail);
        $cleanQuestion = trim($question);
        $cleanAnswer = strtolower(trim($newAnswer));

        if ($cleanEmail === '' || !filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid admin recovery email address.'];
        }

        if (isSameAsProfileEmail($conn, $cleanEmail)) {
            return ['ok' => false, 'error' => 'Admin recovery email must be different from your public profile email.'];
        }

        if ($cleanQuestion === '') {
            return ['ok' => false, 'error' => 'Security question cannot be empty.'];
        }

        $auth = ensureAdminAuthRow($conn);

        if ($cleanAnswer !== '') {
            if (strlen($cleanAnswer) < 3) {
                return ['ok' => false, 'error' => 'Recovery key / security answer must be at least 3 characters.'];
            }
            $answerHash = password_hash($cleanAnswer, PASSWORD_DEFAULT);
            $stmt = $conn->prepare(
                'UPDATE admin_auth SET recovery_email = :email, recovery_question = :question, recovery_answer_hash = :answer_hash WHERE id = 1'
            );
            $ok = $stmt->execute([
                ':email'       => $cleanEmail,
                ':question'    => $cleanQuestion,
                ':answer_hash' => $answerHash
            ]);
        } else {
            if (trim((string)($auth['recovery_answer_hash'] ?? '')) === '') {
                return ['ok' => false, 'error' => 'Please provide a recovery key or security answer.'];
            }
            $stmt = $conn->prepare(
                'UPDATE admin_auth SET recovery_email = :email, recovery_question = :question WHERE id = 1'
            );
            $ok = $stmt->execute([
                ':email'    => $cleanEmail,
                ':question' => $cleanQuestion
            ]);
        }

        if (!$ok) {
            return ['ok' => false, 'error' => 'Failed to save recovery settings.'];
        }

        return ['ok' => true, 'error' => null];
    }
}

if (!function_exists('verifyPinRecovery')) {
    function verifyPinRecovery(PDO $conn, string $emailInput, string $answerInput): array {
        $cleanEmail = strtolower(trim($emailInput));
        $cleanAnswer = strtolower(trim($answerInput));

        if ($cleanEmail === '' || !filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'is_auth_failure' => false, 'error' => 'Please enter a valid admin recovery email address.'];
        }

        if ($cleanAnswer === '') {
            return ['ok' => false, 'is_auth_failure' => false, 'error' => 'Please enter your recovery key or security answer.'];
        }

        if (isSameAsProfileEmail($conn, $cleanEmail)) {
            return [
                'ok'              => false,
                'is_auth_failure' => false,
                'error'           => 'Recovery email must be different from your public profile email.'
            ];
        }

        $auth = ensureAdminAuthRow($conn);
        $storedRecoveryEmail = strtolower(trim((string)($auth['recovery_email'] ?? '')));
        if ($storedRecoveryEmail !== '' && isSameAsProfileEmail($conn, $storedRecoveryEmail)) {
            $storedRecoveryEmail = '';
        }

        $storedAnswerHash = (string)($auth['recovery_answer_hash'] ?? '');
        $matchesStoredAnswer = ($storedAnswerHash !== '' && password_verify($cleanAnswer, $storedAnswerHash));
        $matchesMasterKey = hash_equals(strtolower(ADMIN_MASTER_RECOVERY_KEY), $cleanAnswer);
        $answerValid = ($matchesStoredAnswer || $matchesMasterKey);

        if ($storedRecoveryEmail !== '') {
            $emailValid = hash_equals($storedRecoveryEmail, $cleanEmail);
            if (!$emailValid || !$answerValid) {
                return [
                    'ok'              => false,
                    'is_auth_failure' => true,
                    'error'           => 'Verification failed. Admin email or recovery key/security answer is incorrect.'
                ];
            }
            return ['ok' => true, 'is_auth_failure' => false, 'error' => null];
        }

        // First-time recovery before a distinct recovery_email was saved:
        // still strictly requires a valid Recovery Key / Security Answer to prove ownership!
        if (!$answerValid) {
            return [
                'ok'              => false,
                'is_auth_failure' => true,
                'error'           => 'Verification failed. Admin email or recovery key/security answer is incorrect.'
            ];
        }

        if (isDefaultPinValue($auth['is_default_pin'] ?? 0)) {
            $saved = updateAdminRecoveryEmail($conn, $cleanEmail);
            if (!$saved['ok']) {
                return ['ok' => false, 'is_auth_failure' => false, 'error' => $saved['error']];
            }
            return ['ok' => true, 'is_auth_failure' => false, 'error' => null];
        }

        return [
            'ok'              => false,
            'is_auth_failure' => false,
            'error'           => 'No admin recovery email is configured for this account.'
        ];
    }
}

if (!function_exists('getMaskedAdminEmailHint')) {
    function getMaskedAdminEmailHint($connOrEmail): string {
        $email = '';
        if ($connOrEmail instanceof PDO) {
            $auth = ensureAdminAuthRow($connOrEmail);
            $candidate = trim((string)($auth['recovery_email'] ?? ''));
            if ($candidate !== '' && !isSameAsProfileEmail($connOrEmail, $candidate)) {
                $email = $candidate;
            }
        } elseif (is_string($connOrEmail)) {
            $email = trim($connOrEmail);
        }

        if ($email === '' || strpos($email, '@') === false) {
            return '';
        }

        [$local, $domain] = explode('@', $email, 2);
        $visibleChars = min(2, strlen($local));
        $prefix = substr($local, 0, $visibleChars);
        return $prefix . '***@' . $domain;
    }
}
