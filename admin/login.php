<?php
// ============================================================================
// DISHARI OS — ADMIN & AI GOVERNANCE SIGN IN (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin') {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$emailInput = '';

// One-Click Demo Admin Login (?demo=1)
if (isset($_GET['demo']) && $_GET['demo'] === '1') {
    try {
        $stmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.email, a.admin_level
            FROM users u
            JOIN admins a ON a.user_id = u.id
            WHERE u.role = 'admin' AND u.is_demo = 1
            LIMIT 1
        ");
        $stmt->execute();
        $demoAdmin = $stmt->fetch();

        if (!$demoAdmin) {
            $pdo->beginTransaction();

            $insU = $pdo->prepare("
                INSERT INTO users (full_name, email, phone, password_hash, role, is_demo)
                VALUES ('Zero Core Governance Admin', 'admin@dishari.edu.bd', '01700000000', :hash, 'admin', 1)
            ");
            $insU->execute([':hash' => password_hash('admin1234', PASSWORD_DEFAULT)]);
            $demoId = (int)$pdo->lastInsertId();

            $insA = $pdo->prepare("
                INSERT INTO admins (user_id, nid_number, admin_level, can_edit_guardrails)
                VALUES (:uid, '1990269000001', 'super_admin', 1)
            ");
            $insA->execute([':uid' => $demoId]);

            $pdo->prepare("INSERT INTO user_preferences (user_id, preferred_lang, theme) VALUES (:uid, 'en', 'light')")
                ->execute([':uid' => $demoId]);

            $pdo->commit();

            $demoAdmin = [
                'id'          => $demoId,
                'full_name'   => 'Zero Core Governance Admin',
                'email'       => 'admin@dishari.edu.bd',
                'admin_level' => 'super_admin',
            ];
        }

        session_regenerate_id(true);
        $_SESSION['user_id']     = (int)$demoAdmin['id'];
        $_SESSION['full_name']   = $demoAdmin['full_name'];
        $_SESSION['email']       = $demoAdmin['email'];
        $_SESSION['role']        = 'admin';
        $_SESSION['admin_level'] = $demoAdmin['admin_level'];

        logAudit($pdo, (int)$demoAdmin['id'], 'admin', 'DEMO_ADMIN_LOGIN');
        header('Location: dashboard.php');
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = 'Admin demo error: ' . htmlspecialchars($e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = trim($_POST['email'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($emailInput === '' || $password === '') {
        $error = 'Please enter both admin email and password.';
    } else {
        $stmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.email, u.password_hash, u.is_active, a.admin_level
            FROM users u
            JOIN admins a ON a.user_id = u.id
            WHERE u.email = :email AND u.role = 'admin'
            LIMIT 1
        ");
        $stmt->execute([':email' => $emailInput]);
        $admin = $stmt->fetch();

        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            $error = 'Invalid administrator credentials.';
            logAudit($pdo, null, 'admin', 'ADMIN_LOGIN_FAILED', $emailInput);
        } elseif ((int)$admin['is_active'] !== 1) {
            $error = 'Administrator account is disabled.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id']     = (int)$admin['id'];
            $_SESSION['full_name']   = $admin['full_name'];
            $_SESSION['email']       = $admin['email'];
            $_SESSION['role']        = 'admin';
            $_SESSION['admin_level'] = $admin['admin_level'];

            logAudit($pdo, (int)$admin['id'], 'admin', 'ADMIN_LOGIN_SUCCESS');
            header('Location: dashboard.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin & AI Governance Sign In — Dishari OS | Zero Core</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: #f8fafc;
            color: #09090b;
            font-family: 'Plus Jakarta Sans', sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 32px 20px;
        }
        .card {
            max-width: 440px;
            width: 100%;
            margin: auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            padding: 34px;
        }
        .pill {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            background: #f1f5f9;
            color: #09090b;
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 12px;
        }
        h1 { font-family: 'Syne', sans-serif; font-size: 1.85rem; margin-bottom: 6px; }
        p.sub { font-size: 0.9rem; color: #64748b; margin-bottom: 22px; }
        .err {
            background: #fef2f2;
            border-left: 3px solid #ef4444;
            color: #991b1b;
            padding: 11px 14px;
            border-radius: 8px;
            font-size: 0.85rem;
            margin-bottom: 16px;
        }
        label { display: block; font-size: 0.8rem; font-weight: 700; margin-bottom: 6px; }
        input {
            width: 100%;
            padding: 12px 14px;
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            font-family: inherit;
            font-size: 0.94rem;
            margin-bottom: 16px;
        }
        .btn-dark {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 999px;
            background: #09090b;
            color: #ffffff;
            font-weight: 700;
            font-size: 0.94rem;
            cursor: pointer;
        }
        .btn-demo {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 14px;
            padding: 12px 16px;
            border-radius: 14px;
            border: 1.5px solid #e2e8f0;
            background: #f8fafc;
            color: #09090b;
            text-decoration: none;
            font-size: 0.86rem;
            font-weight: 700;
        }
        .btn-demo:hover { border-color: #09090b; background: #ffffff; }
    </style>
</head>
<body>
    <div style="text-align:center;">
        <a href="../index.php" style="text-decoration:none; color:#64748b; font-size:0.86rem; font-weight:700;">← Back to Dishari OS Home</a>
    </div>

    <div class="card">
        <span class="pill">AI Safety & Curriculum Governance</span>
        <h1>Admin Sign in.</h1>
        <p class="sub">Manage O*NET career roles, NCTB curriculum concepts, AI guardrails, and Skill Passport integrity in <strong>dishari_os</strong>.</p>

        <?php if ($error !== ''): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <form method="POST" action="login.php">
            <label for="email">Admin Email</label>
            <input type="email" id="email" name="email" value="<?= htmlspecialchars($emailInput) ?>" placeholder="admin@dishari.edu.bd" required>

            <label for="password">Password</label>
            <input type="password" id="password" name="password" placeholder="••••••••" required>

            <button type="submit" class="btn-dark">Enter Governance Console ↗</button>
        </form>

        <a href="login.php?demo=1" class="btn-demo">
            <span>1-Click Demo Governance Admin</span>
            <span>↗</span>
        </a>

        <div style="text-align:center; margin-top:16px; font-size:0.86rem; color:#64748b;">
            Need a governance account? <a href="register.php" style="color:#09090b; font-weight:700;">Register Admin</a>
        </div>
    </div>

    <p style="text-align:center; font-size:0.8rem; color:#64748b;">
        <strong>Dishari OS</strong> • Developed by <strong>Zero Core</strong>
    </p>
</body>
</html>