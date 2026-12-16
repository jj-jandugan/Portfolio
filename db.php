<?php
// Read Supabase Transaction Pooler URL injected by Vercel
$postgresUrl = getenv('POSTGRES_URL') ?: ($_ENV['POSTGRES_URL'] ?? getenv('DATABASE_URL'));

$conn = null;

try {
    if ($postgresUrl) {
        $parts  = parse_url($postgresUrl);
        $host   = $parts['host'] ?? '';
        $port   = $parts['port'] ?? 6543;
        $dbname = ltrim($parts['path'] ?? '/postgres', '/');
        $user   = $parts['user'] ?? '';
        $pass   = $parts['pass'] ?? '';

        $dsn = "pgsql:host={$host};port={$port};dbname={$dbname};sslmode=require";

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

    // Alias $pdo in case any API endpoint references $pdo instead of $conn
    $pdo = $conn;
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    die(json_encode(['error' => 'Database connection failed.']));
}

if (!function_exists('startAdminSession')) {
    function startAdminSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }
}

if (!function_exists('ensureAdminAuthRow')) {
    function ensureAdminAuthRow(PDO $conn): array
    {
        $stmt = $conn->query('SELECT * FROM admin_auth WHERE id = 1 LIMIT 1');
        $row  = $stmt->fetch();

        if (!$row) {
            $defaultPinHash      = password_hash('1234', PASSWORD_DEFAULT);
            $defaultRecoveryHash = password_hash('SENTINEL-RECOVERY', PASSWORD_DEFAULT);

            $insert = $conn->prepare(
                'INSERT INTO admin_auth (id, pin_hash, recovery_email, recovery_question, recovery_answer_hash, is_default_pin)
                 VALUES (1, :pin_hash, :recovery_email, :recovery_question, :recovery_answer_hash, 1)'
            );
            $insert->execute([
                ':pin_hash'             => $defaultPinHash,
                ':recovery_email'       => 'jjjandugan0622@gmail.com',
                ':recovery_question'    => 'What is your Admin Recovery Key?',
                ':recovery_answer_hash' => $defaultRecoveryHash,
            ]);

            $stmt = $conn->query('SELECT * FROM admin_auth WHERE id = 1 LIMIT 1');
            $row  = $stmt->fetch();
        }

        return $row ?: [];
    }
}

if (!function_exists('getMaskedAdminEmailHint')) {
    function getMaskedAdminEmailHint(?string $email): string
    {
        $email = trim((string) $email);
        if ($email === '' || strpos($email, '@') === false) {
            return 'No recovery email configured';
        }

        [$local, $domain] = explode('@', $email, 2);
        $visible = substr($local, 0, min(2, strlen($local)));
        return $visible . str_repeat('*', max(3, strlen($local) - strlen($visible))) . '@' . $domain;
    }
}