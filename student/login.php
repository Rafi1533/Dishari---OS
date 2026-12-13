<?php
require_once __DIR__ . '/../config/db.php';

if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'student') {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$emailInput = '';

// Handle One-Click Demo Student Login (?demo=1)
if (isset($_GET['demo']) && $_GET['demo'] === '1') {
    try {
        $stmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.email, s.class_level, s.institution_type
            FROM users u
            JOIN students s ON s.user_id = u.id
            WHERE u.role = 'student' AND u.is_demo = 1
            LIMIT 1
        ");
        $stmt->execute();
        $demoStudent = $stmt->fetch();

        // Auto-create demo student Aurin Jahan if database hasn't been seeded yet
        if (!$demoStudent) {
            $pdo->beginTransaction();
            $insU = $pdo->prepare("
                INSERT INTO users (full_name, email, phone, password_hash, role, is_demo)
                VALUES ('Aurin Jahan', 'aurin.demo@dishari.edu.bd', '01700000001', :hash, 'student', 1)
            ");
            $insU->execute([':hash' => password_hash('demo1234', PASSWORD_DEFAULT)]);
            $demoId = (int)$pdo->lastInsertId();

            $insS = $pdo->prepare("
                INSERT INTO students (user_id, institution_name, institution_type, class_level, subject_group, xp_points, streak_days)
                VALUES (:uid, 'Rangpur Govt. Girls College', 'General', 'Class 12 (HSC 2nd Year)', 'Science', 420, 5)
            ");
            $insS->execute([':uid' => $demoId]);

            $insP = $pdo->prepare("INSERT INTO user_preferences (user_id, preferred_lang, theme) VALUES (:uid, 'bn', 'light')");
            $insP->execute([':uid' => $demoId]);

            $pdo->commit();
            $demoStudent = [
                'id'               => $demoId,
                'full_name'        => 'Aurin Jahan',
                'email'            => 'aurin.demo@dishari.edu.bd',
                'class_level'      => 'Class 12 (HSC 2nd Year)',
                'institution_type' => 'General',
            ];
        }

        $_SESSION['user_id']          = (int)$demoStudent['id'];
        $_SESSION['full_name']        = $demoStudent['full_name'];
        $_SESSION['email']            = $demoStudent['email'];
        $_SESSION['role']             = 'student';
        $_SESSION['class_level']      = $demoStudent['class_level'];
        $_SESSION['institution_type'] = $demoStudent['institution_type'];

        logAudit($pdo, (int)$demoStudent['id'], 'student', 'DEMO_STUDENT_LOGIN');
        header('Location: dashboard.php');
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = 'Demo login error: ' . htmlspecialchars($e->getMessage());
    }
}

// Standard Email + Password Login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = trim($_POST['email'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($emailInput === '' || $password === '') {
        $error = 'Please enter both your email and password.';
    } else {
        $stmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.email, u.password_hash, u.is_active,
                   s.class_level, s.institution_type
            FROM users u
            JOIN students s ON s.user_id = u.id
            WHERE u.email = :email AND u.role = 'student'
            LIMIT 1
        ");
        $stmt->execute([':email' => $emailInput]);
        $student = $stmt->fetch();

        if (!$student || !password_verify($password, $student['password_hash'])) {
            $error = 'Invalid student email or password.';
            logAudit($pdo, null, 'student', 'STUDENT_LOGIN_FAILED', $emailInput);
        } elseif ((int)$student['is_active'] !== 1) {
            $error = 'This account has been deactivated. Contact your institution admin.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id']          = (int)$student['id'];
            $_SESSION['full_name']        = $student['full_name'];
            $_SESSION['email']            = $student['email'];
            $_SESSION['role']             = 'student';
            $_SESSION['class_level']      = $student['class_level'];
            $_SESSION['institution_type'] = $student['institution_type'];

            logAudit($pdo, (int)$student['id'], 'student', 'STUDENT_LOGIN_SUCCESS');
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
    <title>Student Sign In — Dishari OS | Zero Core</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #fafafa;
            --card: #ffffff;
            --ink: #09090b;
            --muted: #52525b;
            --line: #e4e4e7;
            --emerald: #10b981;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: var(--bg);
            color: var(--ink);
            font-family: 'Plus Jakarta Sans', 'Hind Siliguri', sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 24px;
        }
        .topbar {
            max-width: 460px;
            width: 100%;
            margin: 0 auto 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--ink);
            font-family: 'Syne', sans-serif;
            font-weight: 800;
            font-size: 1.05rem;
        }
        .brand .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--emerald); }
        .back-link { text-decoration: none; color: var(--muted); font-size: 0.88rem; font-weight: 600; }

        .auth-card {
            max-width: 460px;
            width: 100%;
            margin: 0 auto;
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 24px;
            padding: 36px 32px;
            box-shadow: 0 18px 45px rgba(0, 0, 0, 0.03);
        }
        .kicker {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            color: var(--emerald);
            margin-bottom: 8px;
        }
        h1 {
            font-family: 'Syne', sans-serif;
            font-size: 1.85rem;
            font-weight: 800;
            letter-spacing: -0.03em;
            margin-bottom: 6px;
        }
        .sub { color: var(--muted); font-size: 0.92rem; margin-bottom: 24px; }

        .error-msg {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 0.86rem;
            margin-bottom: 18px;
        }

        .field { margin-bottom: 16px; }
        label {
            display: block;
            font-size: 0.82rem;
            font-weight: 700;
            margin-bottom: 6px;
        }
        input {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid var(--line);
            border-radius: 12px;
            font-size: 0.94rem;
            font-family: inherit;
        }
        input:focus { outline: none; border-color: var(--ink); }

        .btn-dark {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 999px;
            background: var(--ink);
            color: #fff;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            margin-top: 6px;
        }
        .btn-dark:hover { background: #27272a; }

        .divider {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 20px 0;
            color: var(--muted);
            font-size: 0.78rem;
        }
        .divider::before, .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: var(--line);
        }

        .btn-demo {
            display: block;
            width: 100%;
            text-align: center;
            text-decoration: none;
            padding: 13px;
            border-radius: 999px;
            border: 1px solid var(--line);
            background: #f4f4f5;
            color: var(--ink);
            font-size: 0.9rem;
            font-weight: 700;
        }
        .btn-demo:hover { border-color: var(--ink); background: #fff; }

        .switch-row {
            margin-top: 20px;
            text-align: center;
            font-size: 0.88rem;
            color: var(--muted);
        }
        .switch-row a { color: var(--ink); font-weight: 700; text-decoration: none; }
        .footer-note { text-align: center; margin-top: 28px; font-size: 0.82rem; color: var(--muted); }
    </style>
</head>
<body>

    <div class="topbar">
        <a href="../index.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>
        <a href="../index.php" class="back-link">← Back to Home</a>
    </div>

    <main class="auth-card">
        <span class="kicker">STUDENT PORTAL • SIGN IN</span>
        <h1>Welcome back</h1>
        <p class="sub">Sign in to continue your NCTB quests, AI tutoring, and Skill Passport.</p>

        <?php if ($error !== ''): ?>
            <div class="error-msg"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <div class="field">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" placeholder="student@example.com"
                       value="<?= htmlspecialchars($emailInput) ?>" required>
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Enter your password" required>
            </div>

            <button type="submit" class="btn-dark">Sign In to Student Portal ↗</button>
        </form>

        <div class="divider">OR</div>

        <a href="login.php?demo=1" class="btn-demo">⚡ One-Click Demo Student (Aurin Jahan)</a>

        <div class="switch-row">
            New student? <a href="register.php">Create an account</a>
        </div>
    </main>

    <div class="footer-note">Developed by <strong>Zero Core</strong></div>

</body>
</html>