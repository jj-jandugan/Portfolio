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