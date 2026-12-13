<?php
require_once __DIR__ . '/../config/db.php';

if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'student') {
    header('Location: dashboard.php');
    exit;
}

$errors = [];
$old = [
    'full_name'            => '',
    'email'                => '',
    'phone'                => '',
    'class_level'          => '',
    'institution_name'     => '',
    'institution_type'     => 'General',
    'subject_group'        => 'Science',
    'subject_other_detail' => '',
    'preferred_lang'       => 'bn',
];

$allowedClasses = [
    'Class 6', 'Class 7', 'Class 8',
    'Class 9', 'Class 10', 'SSC Candidate',
    'Class 11 (HSC 1st Year)', 'Class 12 (HSC 2nd Year)', 'HSC Candidate'
];
$allowedInstTypes = ['Madrasha', 'General', 'Vocational'];
$allowedSubjects  = ['Science', 'Arts', 'Humanities', 'Commerce', 'Business Studies', 'General', 'Others'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $val) {
        $old[$key] = trim($_POST[$key] ?? '');
    }
    $password       = $_POST['password'] ?? '';
    $retypePassword = $_POST['retype_password'] ?? '';

    // Validation
    if ($old['full_name'] === '' || mb_strlen($old['full_name']) < 2) {
        $errors[] = 'Please enter your full name.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($old['phone'] === '' || !preg_match('/^[0-9+\-\s]{7,20}$/', $old['phone'])) {
        $errors[] = 'Please enter a valid phone number.';
    }
    if (!in_array($old['class_level'], $allowedClasses, true)) {
        $errors[] = 'Please select your Class (School to College).';
    }
    if ($old['institution_name'] === '') {
        $errors[] = 'Please enter your Institution name.';
    }
    if (!in_array($old['institution_type'], $allowedInstTypes, true)) {
        $errors[] = 'Please select a valid Type of Institution.';
    }
    if (!in_array($old['subject_group'], $allowedSubjects, true)) {
        $errors[] = 'Please select a valid Subject / Group.';
    }
    if ($old['subject_group'] === 'Others' && $old['subject_other_detail'] === '') {
        $errors[] = 'Please specify your Vocational trade or custom subject.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }
    if ($password !== $retypePassword) {
        $errors[] = 'Password and Retype Password do not match.';
    }

    if (empty($errors)) {
        // Check duplicate email
        $check = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
        $check->execute([':email' => $old['email']]);
        if ($check->fetch()) {
            $errors[] = 'An account with this email already exists. Please sign in.';
        } else {
            try {
                $pdo->beginTransaction();

                // 1. Insert into users
                $stmtUser = $pdo->prepare("
                    INSERT INTO users (full_name, email, phone, password_hash, role)
                    VALUES (:name, :email, :phone, :hash, 'student')
                ");
                $stmtUser->execute([
                    ':name'  => $old['full_name'],
                    ':email' => $old['email'],
                    ':phone' => $old['phone'],
                    ':hash'  => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $newUserId = (int)$pdo->lastInsertId();

                // 2. Match institution if already in institutions table
                $instStmt = $pdo->prepare("SELECT id FROM institutions WHERE name = :iname LIMIT 1");
                $instStmt->execute([':iname' => $old['institution_name']]);
                $instRow = $instStmt->fetch();
                $institutionId = $instRow ? (int)$instRow['id'] : null;

                // 3. Insert into students
                $stmtStudent = $pdo->prepare("
                    INSERT INTO students (
                        user_id, institution_id, institution_name, institution_type,
                        class_level, subject_group, subject_other_detail
                    ) VALUES (
                        :uid, :inst_id, :inst_name, :inst_type,
                        :class_lvl, :subj_grp, :subj_other
                    )
                ");
                $stmtStudent->execute([
                    ':uid'        => $newUserId,
                    ':inst_id'    => $institutionId,
                    ':inst_name'  => $old['institution_name'],
                    ':inst_type'  => $old['institution_type'],
                    ':class_lvl'  => $old['class_level'],
                    ':subj_grp'   => $old['subject_group'],
                    ':subj_other' => ($old['subject_group'] === 'Others') ? $old['subject_other_detail'] : null,
                ]);

                // 4. Initialize user_preferences
                $lang = in_array($old['preferred_lang'], ['en', 'bn'], true) ? $old['preferred_lang'] : 'bn';
                $stmtPref = $pdo->prepare("
                    INSERT INTO user_preferences (user_id, preferred_lang, theme)
                    VALUES (:uid, :lang, 'light')
                ");
                $stmtPref->execute([
                    ':uid'  => $newUserId,
                    ':lang' => $lang,
                ]);

                $pdo->commit();

                logAudit($pdo, $newUserId, 'student', 'STUDENT_REGISTERED', 'students:' . $newUserId, [
                    'institution_type' => $old['institution_type'],
                    'class_level'      => $old['class_level'],
                ]);

                // Auto sign-in and redirect to Student Dashboard
                $_SESSION['user_id']          = $newUserId;
                $_SESSION['full_name']        = $old['full_name'];
                $_SESSION['email']            = $old['email'];
                $_SESSION['role']             = 'student';
                $_SESSION['class_level']      = $old['class_level'];
                $_SESSION['institution_type'] = $old['institution_type'];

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
    <title>Student Registration — Dishari OS | Zero Core</title>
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
            --danger: #ef4444;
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
            max-width: 680px;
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
        .back-link:hover { color: var(--ink); }

        .auth-card {
            max-width: 680px;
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

        .alert-box {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
            padding: 14px 16px;
            border-radius: 14px;
            margin-bottom: 20px;
            font-size: 0.88rem;
        }
        .alert-box ul { padding-left: 18px; }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        .full-col { grid-column: 1 / -1; }

        label {
            display: block;
            font-size: 0.82rem;
            font-weight: 700;
            margin-bottom: 6px;
            color: var(--ink);
        }
        input, select {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid var(--line);
            border-radius: 12px;
            font-size: 0.92rem;
            font-family: inherit;
            background: #fff;
            color: var(--ink);
            transition: border-color 0.2s;
        }
        input:focus, select:focus {
            outline: none;
            border-color: var(--ink);
        }
        #otherSubjectWrap {
            display: none;
            animation: fadeIn 0.25s ease;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-4px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .btn-submit {
            width: 100%;
            margin-top: 22px;
            padding: 14px;
            border: none;
            border-radius: 999px;
            background: var(--ink);
            color: #fff;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s, transform 0.2s;
        }
        .btn-submit:hover { background: #27272a; transform: translateY(-1px); }

        .switch-row {
            margin-top: 18px;
            text-align: center;
            font-size: 0.88rem;
            color: var(--muted);
        }
        .switch-row a { color: var(--ink); font-weight: 700; text-decoration: none; }

        .footer-note {
            text-align: center;
            margin-top: 28px;
            font-size: 0.82rem;
            color: var(--muted);
        }
        @media (max-width: 640px) {
            .form-grid { grid-template-columns: 1fr; }
            .auth-card { padding: 26px 20px; }
        }
    </style>
</head>
<body>

    <div class="topbar">
        <a href="../index.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>
        <a href="../index.php" class="back-link">← Back to Home</a>
    </div>

    <main class="auth-card">
        <span class="kicker">STUDENT PORTAL • REGISTRATION</span>
        <h1>Create your Student Account</h1>
        <p class="sub">Access NCTB & OpenStax AI tutoring, Bloom quests, and your QR Skill Passport.</p>

        <?php if (!empty($errors)): ?>
            <div class="alert-box">
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= htmlspecialchars($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" novalidate>
            <div class="form-grid">
                <div>
                    <label for="full_name">Full Name *</label>
                    <input type="text" id="full_name" name="full_name" placeholder="e.g., Aurin Jahan"
                           value="<?= htmlspecialchars($old['full_name']) ?>" required>
                </div>

                <div>
                    <label for="phone">Phone Number *</label>
                    <input type="tel" id="phone" name="phone" placeholder="e.g., 017XXXXXXXX"
                           value="<?= htmlspecialchars($old['phone']) ?>" required>
                </div>

                <div class="full-col">
                    <label for="email">Email Address *</label>
                    <input type="email" id="email" name="email" placeholder="student@example.com"
                           value="<?= htmlspecialchars($old['email']) ?>" required>
                </div>

                <div>
                    <label for="class_level">Class (School to College) *</label>
                    <select id="class_level" name="class_level" required>
                        <option value="">-- Select Class --</option>
                        <?php foreach ($allowedClasses as $cls): ?>
                            <option value="<?= htmlspecialchars($cls) ?>" <?= $old['class_level'] === $cls ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cls) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="institution_type">Type of Institution *</label>
                    <select id="institution_type" name="institution_type" required>
                        <?php foreach ($allowedInstTypes as $type): ?>
                            <option value="<?= htmlspecialchars($type) ?>" <?= $old['institution_type'] === $type ? 'selected' : '' ?>>
                                <?= htmlspecialchars($type) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="full-col">
                    <label for="institution_name">Institution Name *</label>
                    <input type="text" id="institution_name" name="institution_name"
                           placeholder="e.g., Rangpur Zilla School / Technical Training Center"
                           value="<?= htmlspecialchars($old['institution_name']) ?>" required>
                </div>

                <div>
                    <label for="subject_group">Subject / Group *</label>
                    <select id="subject_group" name="subject_group" required>
                        <?php foreach ($allowedSubjects as $subj): ?>
                            <option value="<?= htmlspecialchars($subj) ?>" <?= $old['subject_group'] === $subj ? 'selected' : '' ?>>
                                <?= htmlspecialchars($subj) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="preferred_lang">Preferred Language</label>
                    <select id="preferred_lang" name="preferred_lang">
                        <option value="bn" <?= $old['preferred_lang'] === 'bn' ? 'selected' : '' ?>>বাংলা (Bangla)</option>
                        <option value="en" <?= $old['preferred_lang'] === 'en' ? 'selected' : '' ?>>English</option>
                    </select>
                </div>

                <!-- Dynamic Textbox shown when Subject = Others (mostly for Vocational) -->
                <div class="full-col" id="otherSubjectWrap">
                    <label for="subject_other_detail">Specify Trade / Subject (Vocational or Other) *</label>
                    <input type="text" id="subject_other_detail" name="subject_other_detail"
                           placeholder="e.g., Electrical Works, Computer Operation, Automotive, Welding"
                           value="<?= htmlspecialchars($old['subject_other_detail']) ?>">
                </div>

                <div>
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" placeholder="Min. 6 characters" required>
                </div>

                <div>
                    <label for="retype_password">Retype Password *</label>
                    <input type="password" id="retype_password" name="retype_password" placeholder="Confirm password" required>
                </div>
            </div>

            <button type="submit" class="btn-submit">Create Student Account ↗</button>
        </form>

        <div class="switch-row">
            Already have a student account? <a href="login.php">Sign in here</a>
        </div>
    </main>

    <div class="footer-note">Developed by <strong>Zero Core</strong></div>

    <script>
        const subjectSelect = document.getElementById('subject_group');
        const instTypeSelect = document.getElementById('institution_type');
        const otherWrap = document.getElementById('otherSubjectWrap');
        const otherInput = document.getElementById('subject_other_detail');

        function toggleOtherField() {
            if (subjectSelect.value === 'Others') {
                otherWrap.style.display = 'block';
                otherInput.required = true;
            } else {
                otherWrap.style.display = 'none';
                otherInput.required = false;
            }
        }

        // Auto-select "Others" when Vocational is chosen if user hasn't picked a group yet
        instTypeSelect.addEventListener('change', () => {
            if (instTypeSelect.value === 'Vocational') {
                subjectSelect.value = 'Others';
                toggleOtherField();
            }
        });

        subjectSelect.addEventListener('change', toggleOtherField);
        toggleOtherField(); // Run on page load for validation sticky state
    </script>
</body>
</html>