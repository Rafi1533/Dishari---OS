<?php
// ============================================================================
// DISHARI OS — PDO DATABASE CONNECTION (dishari_os)
// Developed by Zero Core
// ============================================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'dishari_os');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

$dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS,$options);
} catch (PDOException $e) {
    http_response_code(500);
    die("Database connection failed for <strong>" . htmlspecialchars(DB_NAME) . "</strong>: " . htmlspecialchars($e->getMessage()));
}

/**
 * Helper: Log user and security actions to audit_logs
 */
function logAudit(PDO $pdo, ?int $userId, string $role, string$action, ?string $target = null, array$meta = []): void
{
    try {
        $stmt =$pdo->prepare("
            INSERT INTO audit_logs (user_id, actor_role, action_type, target_entity, metadata_json, ip_address)
            VALUES (:uid, :role, :action, :target, :meta, :ip)
        ");
        $stmt->execute([
            ':uid'    => $userId,
            ':role'   => $role,
            ':action' => $action,
            ':target' => $target,
            ':meta'   => !empty($meta) ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            ':ip'     => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
        ]);
    } catch (Throwable $t) {
        // Non-blocking audit fallback
    }
}