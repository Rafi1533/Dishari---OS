<?php
// ============================================================================
// DISHARI OS — TEACHER REGISTRATION (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'teacher') {
    header('Location: dashboard.php');
    exit;
}

$errors = [];
$old = [
    'full_name'        => '',
    'email'            => '',
    'phone'            => '',
    'institution_name' => '',
    'teaching_subject' => '',
    'qualification'    => '',
    'teacher_reg_id'   => '',
    'preferred_lang'   => 'bn',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $val) {
        $old[$key] = trim($_POST[$key] ?? '');
    }
    $password       = $_POST['password'] ?? '';
    $retypePassword = $_POST['retype_password'] ?? '';

    if ($old['full_name'] === '' || mb_strlen($old['full_name']) < 2) {
        $errors[] = 'Please enter your full name.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($old['phone'] === '' || !preg_match('/^[0-9+\-\s]{7,20}$/', $old['phone'])) {
        $errors[] = 'Please enter a valid phone number.';
    }
    if ($old['institution_name'] === '') {
        $errors[] = 'Please enter your School, Madrasah, or College name.';
    }
    if ($old['teaching_subject'] === '') {
        $errors[] = 'Please enter your primary teaching subject.';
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
                    VALUES (:name, :email, :phone, :hash, 'teacher')
                ");
                $stmtUser->execute([
                    ':name'  => $old['full_name'],
                    ':email' => $old['email'],
                    ':phone' => $old['phone'],
                    ':hash'  => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $newUserId = (int)$pdo->lastInsertId();

                $instStmt = $pdo->prepare("SELECT id FROM institutions WHERE name = :iname LIMIT 1");
                $instStmt->execute([':iname' => $old['institution_name']]);
                $instRow       = $instStmt->fetch();
                $institutionId = $instRow ? (int)$instRow['id'] : null;

                $stmtTeacher = $pdo->prepare("
                    INSERT INTO teachers (
                        user_id, institution_id, institution_name,
                        teaching_subject, qualification, teacher_reg_id
                    ) VALUES (
                        :uid, :inst_id, :inst_name,
                        :subj, :qual, :reg_id
                    )
                ");
                $stmtTeacher->execute([
                    ':uid'       => $newUserId,
                    ':inst_id'   => $institutionId,
                    ':inst_name' => $old['institution_name'],
                    ':subj'      => $old['teaching_subject'],
                    ':qual'      => $old['qualification'] !== '' ? $old['qualification'] : null,
                    ':reg_id'    => $old['teacher_reg_id'] !== '' ? $old['teacher_reg_id'] : null,
                ]);

                $lang = in_array($old['preferred_lang'], ['en', 'bn'], true) ? $old['preferred_lang'] : 'bn';
                $pdo->prepare("
                    INSERT INTO user_preferences (user_id, preferred_lang, theme)
                    VALUES (:uid, :lang, 'light')
                ")->execute([':uid' => $newUserId, ':lang' => $lang]);

                $pdo->commit();

                logAudit($pdo, $newUserId, 'teacher', 'TEACHER_REGISTERED', 'teachers:' . $newUserId, [
                    'institution' => $old['institution_name'],
                    'subject'     => $old['teaching_subject'],
                ]);

                session_regenerate_id(true);
                $_SESSION['user_id']          = $newUserId;
                $_SESSION['full_name']        = $old['full_name'];
                $_SESSION['email']            = $old['email'];
                $_SESSION['role']             = 'teacher';
                $_SESSION['institution_name'] = $old['institution_name'];
                $_SESSION['teaching_subject'] = $old['teaching_subject'];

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
    <title>Teacher Registration — Dishari OS | Zero Core</title>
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
            --blue: #2563eb;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: var(--white);
            color: var(--ink);
            font-family: 'Plus Jakarta Sans', 'Hind Siliguri', sans-serif;
            min-height: 100vh;
            display: grid;
            grid-template-columns: 0.85fr 1.15fr;
        }
        .left-rail {
            background: var(--surface);
            border-right: 1px solid var(--line);
            padding: 36px 44px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: sticky;
            top: 0;
            height: 100vh;
        }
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
        .brand .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--blue); }

        .rail-copy h2 {
            font-family: 'Syne', sans-serif;
            font-size: 2rem;
            font-weight: 800;
            letter-spacing: -0.03em;
            line-height: 1.12;
            margin-bottom: 14px;
        }
        .rail-copy p { color: var(--muted); font-size: 0.94rem; line-height: 1.6; margin-bottom: 24px; }
        .track-list { display: grid; gap: 10px; }
        .track-item {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 12px 16px;
            font-size: 0.85rem;
        }
        .track-item strong { display: block; color: var(--ink); }
        .track-item span { color: var(--muted); font-size: 0.78rem; }
        .rail-foot { font-size: 0.8rem; color: var(--muted); }

        .right-form {
            padding: 36px 56px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .top-links {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.86rem;
            margin-bottom: 28px;
        }
        .top-links a { text-decoration: none; color: var(--muted); font-weight: 600; }
        .top-links a:hover { color: var(--ink); }

        .form-container { max-width: 620px; width: 100%; margin: 0 auto; }
        .kicker {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            color: #1d4ed8;
            background: #eff6ff;
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 12px;
        }
        h1 { font-family: 'Syne', sans-serif; font-size: 2.1rem; font-weight: 800; letter-spacing: -0.035em; margin-bottom: 6px; }
        .subtitle { color: var(--muted); font-size: 0.94rem; margin-bottom: 26px; }

        .error-box {
            background: #fef2f2;
            border-left: 3px solid #ef4444;
            color: #991b1b;
            padding: 14px 16px;
            border-radius: 10px;
            margin-bottom: 22px;
            font-size: 0.86rem;
        }
        .error-box ul { padding-left: 18px; }

        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .span-2 { grid-column: 1 / -1; }

        label.field-label { display: block; font-size: 0.8rem; font-weight: 700; margin-bottom: 7px; color: var(--ink); }
        input, select {
            width: 100%;
            padding: 12px 14px;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            font-size: 0.93rem;
            font-family: inherit;
            color: var(--ink);
            background: var(--white);
        }
        input:focus, select:focus {
            outline: none;
            border-color: var(--ink);
            box-shadow: 0 0 0 4px rgba(9, 9, 11, 0.05);
        }
        .btn-submit {
            width: 100%;
            margin-top: 24px;
            padding: 15px;
            border: none;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-size: 0.96rem;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-submit:hover { background: #27272a; }

        .signin-prompt { margin-top: 20px; text-align: center; font-size: 0.88rem; color: var(--muted); }
        .signin-prompt a { color: var(--ink); font-weight: 700; text-decoration: underline; text-underline-offset: 3px; }

        @media (max-width: 980px) {
            body { grid-template-columns: 1fr; }
            .left-rail { display: none; }
            .right-form { padding: 28px 22px; }
        }
        @media (max-width: 600px) { .grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

    <aside class="left-rail">
        <a href="../index.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>
        <div class="rail-copy">
            <h2>Teacher & Parent<br>Co-Pilot.</h2>
            <p>Author NCTB-aligned Creative Questions (CQ) and MCQs directly into the student quest pool, track class Bloom mastery, and generate Bangla parent summaries.</p>
            <div class="track-list">
                <div class="track-item">
                    <strong>Live Student Quest Publishing</strong>
                    <span>Questions you publish appear immediately in student quests</span>
                </div>
                <div class="track-item">
                    <strong>Class Misconception Telemetry</strong>
                    <span>Monitor Snap-to-Solve errors and low-grounding queries</span>
                </div>
            </div>
        </div>
        <div class="rail-foot">Developed by <strong>Zero Core</strong></div>
    </aside>

    <main class="right-form">
        <div class="top-links">
            <a href="../index.php">← Home</a>
            <a href="login.php">Already registered? Sign in →</a>
        </div>

        <div class="form-container">
            <span class="kicker">EDUCATOR ONBOARDING</span>
            <h1>Create Teacher Account.</h1>
            <p class="subtitle">Connect to your institution in <strong>dishari_os</strong> to manage assessments and student progress.</p>

            <?php if (!empty($errors)): ?>
                <div class="error-box">
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?= htmlspecialchars($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php" novalidate>
                <div class="grid-2">
                    <div>
                        <label class="field-label" for="full_name">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" placeholder="e.g., Shirin Akter"
                               value="<?= htmlspecialchars($old['full_name']) ?>" required>
                    </div>

                    <div>
                        <label class="field-label" for="phone">Phone Number *</label>
                        <input type="tel" id="phone" name="phone" placeholder="017XXXXXXXX"
                               value="<?= htmlspecialchars($old['phone']) ?>" required>
                    </div>

                    <div class="span-2">
                        <label class="field-label" for="email">Educator Email *</label>
                        <input type="email" id="email" name="email" placeholder="shirin.teacher@school.edu.bd"
                               value="<?= htmlspecialchars($old['email']) ?>" required>
                    </div>

                    <div class="span-2">
                        <label class="field-label" for="institution_name">Institution Name *</label>
                        <input type="text" id="institution_name" name="institution_name"
                               placeholder="e.g., Rangpur Govt. Girls College"
                               value="<?= htmlspecialchars($old['institution_name']) ?>" required>
                    </div>

                    <div>
                        <label class="field-label" for="teaching_subject">Primary Teaching Subject *</label>
                        <input type="text" id="teaching_subject" name="teaching_subject"
                               placeholder="e.g., Physics & General Science"
                               value="<?= htmlspecialchars($old['teaching_subject']) ?>" required>
                    </div>

                    <div>
                        <label class="field-label" for="qualification">Qualification</label>
                        <input type="text" id="qualification" name="qualification"
                               placeholder="e.g., M.Sc. in Physics, B.Ed."
                               value="<?= htmlspecialchars($old['qualification']) ?>">
                    </div>

                    <div>
                        <label class="field-label" for="teacher_reg_id">Teacher Index / Reg ID</label>
                        <input type="text" id="teacher_reg_id" name="teacher_reg_id"
                               placeholder="Optional NTRCA / MPO Index"
                               value="<?= htmlspecialchars($old['teacher_reg_id']) ?>">
                    </div>

                    <div>
                        <label class="field-label" for="preferred_lang">Interface Language</label>
                        <select id="preferred_lang" name="preferred_lang">
                            <option value="bn" <?= $old['preferred_lang'] === 'bn' ? 'selected' : '' ?>>বাংলা (Bangla)</option>
                            <option value="en" <?= $old['preferred_lang'] === 'en' ? 'selected' : '' ?>>English</option>
                        </select>
                    </div>

                    <div>
                        <label class="field-label" for="password">Password *</label>
                        <input type="password" id="password" name="password" placeholder="Min. 6 characters" required>
                    </div>

                    <div>
                        <label class="field-label" for="retype_password">Retype Password *</label>
                        <input type="password" id="retype_password" name="retype_password" placeholder="Confirm password" required>
                    </div>
                </div>

                <button type="submit" class="btn-submit">Create Educator Account ↗</button>
            </form>

            <div class="signin-prompt">
                Already have an educator account? <a href="login.php">Sign in here</a>
            </div>
        </div>

        <div style="height:16px;"></div>
    </main>
</body>
</html>