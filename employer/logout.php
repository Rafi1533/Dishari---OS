<?php
// ============================================================================
// DISHARI OS — EMPLOYER SIGN OUT (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (!empty($_SESSION['user_id'])) {
    logAudit($pdo, (int)$_SESSION['user_id'], 'employer', 'EMPLOYER_LOGOUT');
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']
    );
}
session_destroy();

header('Location: login.php');
exit;