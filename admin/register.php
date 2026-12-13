<?php
// ============================================================================
// DISHARI OS — ADMIN & AI GOVERNANCE REGISTRATION (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin') {
    header('Location: dashboard.php');
    exit;
}

define('ADMIN_INVITE_KEY', 'DISHARI-ADMIN-2026');

$adminCount   = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
$isFirstAdmin = ($adminCount === 0);

$errors = [];
$old = [
    'full_name'   => '',
    'email'       => '',
    'phone'       => '',
    'nid_number'  => '',
    'admin_level' => 'super_admin',
    'invite_key'  => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $val) {
        $old[$key] = trim($_POST[$key] ?? '');
    }
    $password       = $_POST['password'] ?? '';
    $retypePassword = $_POST['retype_password'] ?? '';

    if ($old['full_name'] === '' || mb_strlen($old['full_name']) < 2) {
        $errors[] = 'Please enter the administrator full name.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid administrator email address.';
    }
    if ($old['phone'] === '' || !preg_match('/^[0-9+\-\s]{7,20}$/', $old['phone'])) {
        $errors[] = 'Please enter a valid phone number.';
    }
    if (!preg_match('/^(\d{10}|\d{13}|\d{17})$/', $old['nid_number'])) {
        $errors[] = 'Please enter a valid Bangladesh National ID (10, 13, or 17 digits).';
    }
    if (!$isFirstAdmin && $old['invite_key'] !== ADMIN_INVITE_KEY) {
        $errors[] = 'Invalid Governance Invite Key (hint: DISHARI-ADMIN-2026).';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }
    if ($password !== $retypePassword) {
        $errors[] = 'Password and Retype Password do not match.';
    }

    if (empty($errors)) {
        $check = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
        $check->execute([':email' => $old['email']]);
        if ($check->fetch()) {
            $errors[] = 'An account with this email already exists. Please sign in.';
        } else {
            try {
                $pdo->beginTransaction();

                $stmtUser = $pdo->prepare("
                    INSERT INTO users (full_name, email, phone, password_hash, role)
                    VALUES (:name, :email, :phone, :hash, 'admin')
                ");
                $stmtUser->execute([
                    ':name'  => $old['full_name'],
                    ':email' => $old['email'],
                    ':phone' => $old['phone'],
                    ':hash'  => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $newAdminId = (int)$pdo->lastInsertId();

                $level = in_array($old['admin_level'], ['super_admin', 'curriculum_admin', 'trust_officer'], true)
                    ? $old['admin_level']
                    : 'super_admin';

                // Only super_admin receives guardrail edit privileges by default
                $canEditGuardrails = ($level === 'super_admin') ? 1 : 0;

                $stmtAdm = $pdo->prepare("
                    INSERT INTO admins (user_id, nid_number, admin_level, can_edit_guardrails)
                    VALUES (:uid, :nid, :lvl, :guard)
                ");
                $stmtAdm->execute([
                    ':uid'   => $newAdminId,
                    ':nid'   => $old['nid_number'],
                    ':lvl'   => $level,
                    ':guard' => $canEditGuardrails,
                ]);

                $pdo->prepare("
                    INSERT INTO user_preferences (user_id, preferred_lang, theme)
                    VALUES (:uid, 'en', 'light')
                ")->execute([':uid' => $newAdminId]);

                $pdo->commit();

                logAudit($pdo, $newAdminId, 'admin', 'ADMIN_REGISTERED', 'admins:' . $newAdminId, [
                    'email'               => $old['email'],
                    'admin_level'         => $level,
                    'can_edit_guardrails' => $canEditGuardrails,
                ]);

                session_regenerate_id(true);
                $_SESSION['user_id']     = $newAdminId;
                $_SESSION['full_name']   = $old['full_name'];
                $_SESSION['email']       = $old['email'];
                $_SESSION['role']        = 'admin';
                $_SESSION['admin_level'] = $level;

                header('Location: dashboard.php?welcome=1');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Registration failed: ' . htmlspecialchars($e->getMessage());
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Registration — Dishari OS | Zero Core</title>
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
        .top-bar {
            max-width: 540px;
            width: 100%;
            margin: 0 auto 16px;
            display: flex;
            justify-content: space-between;
            font-size: 0.85rem;
        }
        .top-bar a { text-decoration: none; color: #64748b; font-weight: 700; }
        .top-bar a:hover { color: #09090b; }

        .card {
            max-width: 540px;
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
            padding: 12px 14px;
            border-radius: 8px;
            font-size: 0.85rem;
            margin-bottom: 18px;
        }
        .err ul { padding-left: 18px; }

        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        label { display: block; font-size: 0.8rem; font-weight: 700; margin-bottom: 6px; }
        input, select {
            width: 100%;
            padding: 12px 14px;
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            font-family: inherit;
            font-size: 0.92rem;
            margin-bottom: 14px;
            background: #ffffff;
        }
        input:focus, select:focus { outline: none; border-color: #09090b; }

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
            margin-top: 6px;
        }
        .btn-dark:hover { background: #27272a; }

        .signin-note {
            text-align: center;
            margin-top: 18px;
            font-size: 0.86rem;
            color: #64748b;
        }
        .signin-note a { color: #09090b; font-weight: 700; }

        @media (max-width: 560px) { .grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="top-bar">
        <a href="../index.php">← Home</a>
        <a href="login.php">Admin Sign in →</a>
    </div>

    <div class="card">
        <span class="pill">AI Safety & Curriculum Governance</span>
        <h1>Create Admin Account.</h1>
        <p class="sub">Register a role-scoped Governance Administrator in <strong>dishari_os</strong> (<code>users</code> + <code>admins</code>).</p>

        <?php if (!empty($errors)): ?>
            <div class="err">
                <ul>
                    <?php foreach ($errors as $e): ?>
                        <li><?= htmlspecialchars($e) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" novalidate>
            <div class="grid-2">
                <div>
                    <label for="full_name">Administrator Name *</label>
                    <input type="text" id="full_name" name="full_name" placeholder="e.g., Nafis Rahman"
                           value="<?= htmlspecialchars($old['full_name']) ?>" required>
                </div>

                <div>
                    <label for="phone">Contact Phone *</label>
                    <input type="tel" id="phone" name="phone" placeholder="017XXXXXXXX"
                           value="<?= htmlspecialchars($old['phone']) ?>" required>
                </div>
            </div>

            <label for="email">Admin Email *</label>
            <input type="email" id="email" name="email" placeholder="admin@dishari.edu.bd"
                   value="<?= htmlspecialchars($old['email']) ?>" required>

            <div class="grid-2">
                <div>
                    <label for="nid_number">Bangladesh NID (10, 13, or 17 digits) *</label>
                    <input type="text" id="nid_number" name="nid_number" placeholder="e.g., 1995269123456"
                           value="<?= htmlspecialchars($old['nid_number']) ?>" required>
                </div>

                <div>
                    <label for="admin_level">Governance Role *</label>
                    <select id="admin_level" name="admin_level">
                        <option value="super_admin" <?= $old['admin_level'] === 'super_admin' ? 'selected' : '' ?>>Super Admin (Full Access)</option>
                        <option value="curriculum_admin" <?= $old['admin_level'] === 'curriculum_admin' ? 'selected' : '' ?>>Curriculum Admin (NCTB & O*NET)</option>
                        <option value="trust_officer" <?= $old['admin_level'] === 'trust_officer' ? 'selected' : '' ?>>Trust & Safety Officer (Passports & Audits)</option>
                    </select>
                </div>
            </div>

            <?php if (!$isFirstAdmin): ?>
                <label for="invite_key">Governance Invite Key *</label>
                <input type="text" id="invite_key" name="invite_key" placeholder="DISHARI-ADMIN-2026"
                       value="<?= htmlspecialchars($old['invite_key']) ?>" required>
            <?php endif; ?>

            <div class="grid-2">
                <div>
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" placeholder="Min. 6 characters" required>
                </div>

                <div>
                    <label for="retype_password">Retype Password *</label>
                    <input type="password" id="retype_password" name="retype_password" placeholder="Confirm password" required>
                </div>
            </div>

            <button type="submit" class="btn-dark">Create Governance Admin ↗</button>
        </form>

        <div class="signin-note">
            Already have an admin account? <a href="login.php">Sign in here</a>
        </div>
    </div>

    <p style="text-align:center; font-size:0.8rem; color:#64748b; margin-top:20px;">
        <strong>Dishari OS</strong> • Developed by <strong>Zero Core</strong>
    </p>
</body>
</html>