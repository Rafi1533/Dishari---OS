<?php
// ============================================================================
// DISHARI OS — EMPLOYER SIGN IN + 1-CLICK DEMO EMPLOYER (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'employer') {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$emailInput = '';

// One-Click Demo Employer Login (?demo=1)
if (isset($_GET['demo']) && $_GET['demo'] === '1') {
    try {
        $stmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.email, e.institution_name
            FROM users u
            JOIN employers e ON e.user_id = u.id
            WHERE u.role = 'employer' AND u.is_demo = 1
            LIMIT 1
        ");
        $stmt->execute();
        $demoEmp = $stmt->fetch();

        if (!$demoEmp) {
            $pdo->beginTransaction();
            $insU = $pdo->prepare("
                INSERT INTO users (full_name, email, phone, password_hash, role, is_demo)
                VALUES ('Tanvir Ahmed', 'tanvir.hr@dishari.edu.bd', '01700000003', :hash, 'employer', 1)
            ");
            $insU->execute([':hash' => password_hash('demo1234', PASSWORD_DEFAULT)]);
            $demoId = (int)$pdo->lastInsertId();

            $insE = $pdo->prepare("
                INSERT INTO employers (user_id, institution_name, industry_sector)
                VALUES (:uid, 'Dhaka Bio-Labs & Tech Ltd.', 'Healthcare & Diagnostics')
            ");
            $insE->execute([':uid' => $demoId]);

            $pdo->prepare("INSERT INTO user_preferences (user_id, preferred_lang, theme) VALUES (:uid, 'en', 'light')")
                ->execute([':uid' => $demoId]);

            $pdo->commit();
            $demoEmp = [
                'id'               => $demoId,
                'full_name'        => 'Tanvir Ahmed',
                'email'            => 'tanvir.hr@dishari.edu.bd',
                'institution_name' => 'Dhaka Bio-Labs & Tech Ltd.',
            ];
        }

        session_regenerate_id(true);
        $_SESSION['user_id']          = (int)$demoEmp['id'];
        $_SESSION['full_name']        = $demoEmp['full_name'];
        $_SESSION['email']            = $demoEmp['email'];
        $_SESSION['role']             = 'employer';
        $_SESSION['institution_name'] = $demoEmp['institution_name'];

        logAudit($pdo, (int)$demoEmp['id'], 'employer', 'DEMO_EMPLOYER_LOGIN');
        header('Location: dashboard.php');
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = 'Demo login error: ' . htmlspecialchars($e->getMessage());
    }
}

// Standard Employer Sign In
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = trim($_POST['email'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($emailInput === '' || $password === '') {
        $error = 'Please enter both your email and password.';
    } else {
        $stmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.email, u.password_hash, u.is_active, e.institution_name
            FROM users u
            JOIN employers e ON e.user_id = u.id
            WHERE u.email = :email AND u.role = 'employer'
            LIMIT 1
        ");
        $stmt->execute([':email' => $emailInput]);
        $emp = $stmt->fetch();

        if (!$emp || !password_verify($password, $emp['password_hash'])) {
            $error = 'Invalid employer email or password.';
            logAudit($pdo, null, 'employer', 'EMPLOYER_LOGIN_FAILED', $emailInput);
        } elseif ((int)$emp['is_active'] !== 1) {
            $error = 'This employer account is inactive.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id']          = (int)$emp['id'];
            $_SESSION['full_name']        = $emp['full_name'];
            $_SESSION['email']            = $emp['email'];
            $_SESSION['role']             = 'employer';
            $_SESSION['institution_name'] = $emp['institution_name'];

            logAudit($pdo, (int)$emp['id'], 'employer', 'EMPLOYER_LOGIN_SUCCESS');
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
    <title>Employer Sign In — Dishari OS | Zero Core</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --white: #ffffff;
            --surface: #f8fafc;
            --ink: #09090b;
            --muted: #64748b;
            --line: #e2e8f0;
            --amber: #d97706;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: var(--white);
            color: var(--ink);
            font-family: 'Plus Jakarta Sans', 'Hind Siliguri', sans-serif;
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1.05fr 0.95fr;
        }
        .visual-pane {
            background: var(--surface);
            border-right: 1px solid var(--line);
            padding: 36px 48px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }
        #emp-three { position: absolute; inset: 0; width: 100%; height: 100%; z-index: 1; }
        .pane-top, .pane-bottom { position: relative; z-index: 2; }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--ink);
            font-family: 'Syne', sans-serif;
            font-weight: 800;
            font-size: 1.1rem;
        }
        .brand .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--amber); }

        .quote-card {
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(14px);
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 22px 24px;
            max-width: 440px;
        }
        .quote-card p { font-size: 0.95rem; font-weight: 600; line-height: 1.5; margin-bottom: 10px; }
        .quote-meta { display: flex; justify-content: space-between; font-size: 0.78rem; color: var(--muted); }

        .form-pane {
            padding: 36px 56px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background: var(--white);
        }
        .form-nav { display: flex; justify-content: space-between; align-items: center; font-size: 0.85rem; }
        .form-nav a { text-decoration: none; color: var(--muted); font-weight: 600; }
        .form-nav a:hover { color: var(--ink); }

        .form-box { max-width: 410px; width: 100%; margin: auto 0; padding: 24px 0; }
        .role-pill {
            display: inline-flex;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #b45309;
            background: #fef3c7;
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 14px;
        }
        h1 { font-family: 'Syne', sans-serif; font-size: 2.2rem; font-weight: 800; letter-spacing: -0.035em; line-height: 1.1; margin-bottom: 8px; }
        .lead { color: var(--muted); font-size: 0.94rem; margin-bottom: 28px; }

        .error-banner {
            background: #fef2f2;
            border-left: 3px solid #ef4444;
            color: #991b1b;
            padding: 12px 14px;
            border-radius: 8px;
            font-size: 0.86rem;
            margin-bottom: 20px;
        }
        .input-group { margin-bottom: 18px; }
        .input-group label { display: block; font-size: 0.8rem; font-weight: 700; margin-bottom: 7px; }
        input {
            width: 100%;
            padding: 13px 16px;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            font-size: 0.95rem;
            font-family: inherit;
        }
        input:focus { outline: none; border-color: var(--ink); }
        .btn-primary {
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            margin-top: 6px;
        }
        .btn-primary:hover { background: #27272a; }

        .sep { display: flex; align-items: center; gap: 12px; margin: 22px 0; color: var(--muted); font-size: 0.76rem; font-weight: 600; }
        .sep::before, .sep::after { content: ''; flex: 1; height: 1px; background: var(--line); }

        .btn-demo {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            text-decoration: none;
            padding: 13px 18px;
            border-radius: 14px;
            border: 1.5px solid var(--line);
            background: var(--surface);
            color: var(--ink);
            font-size: 0.88rem;
            font-weight: 700;
        }
        .btn-demo:hover { border-color: var(--ink); background: var(--white); }
        .btn-demo span.badge { font-size: 0.72rem; background: #fef3c7; color: #b45309; padding: 3px 9px; border-radius: 999px; }

        .bottom-links { margin-top: 24px; font-size: 0.88rem; color: var(--muted); }
        .bottom-links a { color: var(--ink); font-weight: 700; text-decoration: underline; text-underline-offset: 3px; }
        .form-footer { display: flex; justify-content: space-between; font-size: 0.78rem; color: var(--muted); }

        @media (max-width: 960px) {
            body { grid-template-columns: 1fr; }
            .visual-pane { display: none; }
            .form-pane { padding: 28px 24px; }
        }
    </style>
</head>
<body>

    <aside class="visual-pane">
        <canvas id="emp-three"></canvas>
        <div class="pane-top">
            <a href="../index.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>
        </div>
        <div class="pane-bottom">
            <div class="quote-card">
                <p>“Discover verified youth talent through cryptographic QR Skill Passports and consent-first hiring.”</p>
                <div class="quote-meta">
                    <span>দক্ষতা-ভিত্তিক নিয়োগ পোর্টাল</span>
                    <strong>dishari_os • Employer</strong>
                </div>
            </div>
        </div>
    </aside>

    <main class="form-pane">
        <div class="form-nav">
            <a href="../index.php">← Back to Home</a>
            <a href="register.php">Register Organization</a>
        </div>

        <div class="form-box">
            <span class="role-pill">Talent Marketplace</span>
            <h1>Employer Sign in.</h1>
            <p class="lead">Access verified Skill Passports, request candidate consent, and publish SkillBridge tasks.</p>

            <?php if ($error !== ''): ?>
                <div class="error-banner"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <div class="input-group">
                    <label for="email">Organization Email</label>
                    <input type="email" id="email" name="email" placeholder="hr@company.com.bd"
                           value="<?= htmlspecialchars($emailInput) ?>" required>
                </div>

                <div class="input-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="••••••••" required>
                </div>

                <button type="submit" class="btn-primary">Enter Talent Marketplace ↗</button>
            </form>

            <div class="sep">INSTANT PREVIEW</div>

            <a href="login.php?demo=1" class="btn-demo">
                <span>Demo Employer: Dhaka Bio-Labs & Tech</span>
                <span class="badge">1-Click ↗</span>
            </a>

            <div class="bottom-links">
                New organization on Dishari OS? <a href="register.php">Create hiring account</a>
            </div>
        </div>

        <div class="form-footer">
            <span>Dishari OS • দিশারী</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </div>
    </main>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script>
        const canvas = document.getElementById('emp-three');
        if (canvas && window.innerWidth > 960) {
            const scene = new THREE.Scene();
            const camera = new THREE.PerspectiveCamera(45, canvas.clientWidth / canvas.clientHeight, 0.1, 100);
            camera.position.z = 6.5;

            const renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: true });
            renderer.setSize(canvas.clientWidth, canvas.clientHeight);
            renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));

            scene.add(new THREE.HemisphereLight(0xffffff, 0xe2e8f0, 1.3));
            const dirLight = new THREE.DirectionalLight(0xd97706, 1.2);
            dirLight.position.set(4, 6, 5);
            scene.add(dirLight);

            const geom = new THREE.OctahedronGeometry(1.65, 1);
            const mat = new THREE.MeshPhysicalMaterial({
                color: 0xd97706,
                roughness: 0.2,
                metalness: 0.1,
                clearcoat: 1.0
            });
            const shape = new THREE.Mesh(geom, mat);
            shape.position.y = 0.25;
            scene.add(shape);

            let mx = 0, my = 0;
            window.addEventListener('mousemove', (e) => {
                mx = (e.clientX / window.innerWidth - 0.5) * 2;
                my = (e.clientY / window.innerHeight - 0.5) * 2;
            });

            function animate() {
                requestAnimationFrame(animate);
                shape.rotation.x += 0.003;
                shape.rotation.y += 0.005;
                shape.position.x += (mx * 0.4 - shape.position.x) * 0.05;
                shape.position.y += (0.25 - my * 0.3 - shape.position.y) * 0.05;
                renderer.render(scene, camera);
            }
            animate();
        }
    </script>
</body>
</html>