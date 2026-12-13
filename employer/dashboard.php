<?php
// ============================================================================
// DISHARI OS — EMPLOYER TALENT MARKETPLACE & SKILLBRIDGE PUBLISHER (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'employer') {
    header('Location: login.php');
    exit;
}

$employerId = (int)$_SESSION['user_id'];
$flash      = '';
$errMsg     = '';

// Fetch Employer Profile
$eStmt = $pdo->prepare("
    SELECT u.full_name, u.email, e.institution_name, e.industry_sector
    FROM users u
    JOIN employers e ON e.user_id = u.id
    WHERE u.id = :uid
    LIMIT 1
");
$eStmt->execute([':uid' => $employerId]);
$employer = $eStmt->fetch();
if (!$employer) {
    header('Location: logout.php');
    exit;
}

// ============================================================================
// HANDLE POST ACTIONS: REQUEST CONSENT OR PUBLISH SKILLBRIDGE TASK
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Request Candidate Identity Reveal (Consent-First Marketplace)
    if ($action === 'request_consent') {
        $passportId = (int)($_POST['passport_id'] ?? 0);
        $studentId  = (int)($_POST['student_id'] ?? 0);
        $message    = trim($_POST['employer_message'] ?? '');

        if ($passportId > 0 && $studentId > 0) {
            $chk = $pdo->prepare("
                SELECT id FROM marketplace_consents
                WHERE employer_id = :eid AND passport_id = :pid
                LIMIT 1
            ");
            $chk->execute([':eid' => $employerId, ':pid' => $passportId]);

            if ($chk->fetch()) {
                $errMsg = 'You have already sent an identity reveal request for this Skill Passport.';
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO marketplace_consents (
                        employer_id, student_id, passport_id, status, employer_message
                    ) VALUES (
                        :eid, :sid, :pid, 'requested', :msg
                    )
                ");
                $ins->execute([
                    ':eid' => $employerId,
                    ':sid' => $studentId,
                    ':pid' => $passportId,
                    ':msg' => $message !== '' ? $message : ($employer['institution_name'] . ' would like to review your verified profile for a junior role.'),
                ]);

                logAudit($pdo, $employerId, 'employer', 'MARKETPLACE_CONSENT_REQUESTED', 'passport:' . $passportId, [
                    'student_id' => $studentId,
                ]);
                $flash = '✓ Consent request sent! The candidate stays anonymized until they approve in their Skill Passport portal.';
            }
        }
    }

    // 2. Publish New SkillBridge "Day in the Life" Work Task
    if ($action === 'publish_skillbridge') {
        $occId       = (int)($_POST['occupation_id'] ?? 0);
        $conceptId   = (int)($_POST['concept_id'] ?? 0);
        $titleEn     = trim($_POST['title_en'] ?? '');
        $titleBn     = trim($_POST['title_bn'] ?? '');
        $scenarioEn  = trim($_POST['scenario_en'] ?? '');
        $scenarioBn  = trim($_POST['scenario_bn'] ?? '');
        $criteria    = trim($_POST['evaluation_criteria'] ?? '');
        $duration    = max(10, min(120, (int)($_POST['duration_minutes'] ?? 25)));

        if ($occId <= 0 || $conceptId <= 0 || $titleEn === '' || $scenarioEn === '') {
            $errMsg = 'Please select an Occupation, NCTB Concept, Task Title, and Work Scenario.';
        } else {
            $insTask = $pdo->prepare("
                INSERT INTO skillbridge_tasks (
                    occupation_id, concept_id, title_en, title_bn,
                    scenario_en, scenario_bn, evaluation_criteria, duration_minutes
                ) VALUES (
                    :oid, :cid, :ten, :tbn, :sen, :sbn, :crit, :dur
                )
            ");
            $insTask->execute([
                ':oid'  => $occId,
                ':cid'  => $conceptId,
                ':ten'  => $titleEn,
                ':tbn'  => $titleBn !== '' ? $titleBn : $titleEn,
                ':sen'  => $scenarioEn,
                ':sbn'  => $scenarioBn !== '' ? $scenarioBn : $scenarioEn,
                ':crit' => $criteria !== '' ? $criteria : $titleEn,
                ':dur'  => $duration,
            ]);
            $newTaskId = (int)$pdo->lastInsertId();

            logAudit($pdo, $employerId, 'employer', 'EMPLOYER_PUBLISHED_SKILLBRIDGE', 'task:' . $newTaskId);
            $flash = "✓ SkillBridge Work Lab #{$newTaskId} published! Students can now complete it in Career Navigator.";
        }
    }
}

// ============================================================================
// FETCH VERIFIED SKILL PASSPORTS + CONSENT STATUS FROM dishari_os
// ============================================================================
$filterOcc = isset($_GET['occ']) ? (int)$_GET['occ'] : 0;

$sql = "
    SELECT sp.id AS passport_id, sp.passport_uuid, sp.user_id AS student_id,
           sp.verified_skills_json, sp.issued_at,
           o.id AS occ_id, o.title_en AS occ_en, o.onet_code,
           s.class_level, s.subject_group, s.institution_name AS school_name, s.xp_points,
           u.full_name, u.email, u.phone,
           mc.status AS consent_status
    FROM skill_passports sp
    JOIN occupations o ON o.id = sp.occupation_id
    JOIN users u ON u.id = sp.user_id
    JOIN students s ON s.user_id = u.id
    LEFT JOIN marketplace_consents mc
           ON mc.passport_id = sp.id AND mc.employer_id = :eid
    WHERE sp.is_revoked = 0
";
$params = [':eid' => $employerId];
if ($filterOcc > 0) {
    $sql .= " AND o.id = :oid";
    $params[':oid'] = $filterOcc;
}
$sql .= " ORDER BY sp.issued_at DESC";

$pStmt = $pdo->prepare($sql);
$pStmt->execute($params);
$candidates = $pStmt->fetchAll();

// Fetch Occupations & Concepts for Filter and SkillBridge Publisher
$occupations = $pdo->query("SELECT id, onet_code, title_en FROM occupations ORDER BY id ASC")->fetchAll();
$concepts    = $pdo->query("
    SELECT c.id, c.title_en, s.code AS subject_code
    FROM curriculum_concepts c
    JOIN subjects s ON s.id = c.subject_id
    ORDER BY c.id ASC
")->fetchAll();

// KPIs
$totalPassports  = count($candidates);
$approvedCount   = count(array_filter($candidates, fn($c) => ($c['consent_status'] ?? '') === 'approved'));
$pendingCount    = count(array_filter($candidates, fn($c) => ($c['consent_status'] ?? '') === 'requested'));
$totalTasks      = (int)$pdo->query("SELECT COUNT(*) FROM skillbridge_tasks")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employer Talent Marketplace — Dishari OS | Zero Core</title>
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
            --emerald: #10b981;
            --emerald-soft: #ecfdf5;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: var(--surface);
            color: var(--ink);
            font-family: 'Plus Jakarta Sans', 'Hind Siliguri', sans-serif;
            min-height: 100vh;
        }
        .topbar {
            background: var(--white);
            border-bottom: 1px solid var(--line);
            padding: 18px 40px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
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
        .brand .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--amber); }
        .nav-right { display: flex; align-items: center; gap: 16px; font-size: 0.86rem; }
        .logout-btn {
            text-decoration: none;
            color: #dc2626;
            font-weight: 700;
            padding: 8px 14px;
            border: 1px solid #fecaca;
            border-radius: 999px;
            background: #fef2f2;
        }

        .container { max-width: 1280px; margin: 0 auto; padding: 32px 26px; }
        .role-tag {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #b45309;
            background: #fef3c7;
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 10px;
        }
        h1 { font-family: 'Syne', sans-serif; font-size: 1.95rem; font-weight: 800; letter-spacing: -0.03em; }
        .sub { color: var(--muted); font-size: 0.92rem; margin-top: 4px; margin-bottom: 24px; }

        .flash {
            background: var(--emerald-soft);
            border: 1px solid #a7f3d0;
            color: #065f46;
            padding: 13px 16px;
            border-radius: 12px;
            font-size: 0.88rem;
            font-weight: 600;
            margin-bottom: 18px;
        }
        .err {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
            padding: 13px 16px;
            border-radius: 12px;
            font-size: 0.88rem;
            font-weight: 600;
            margin-bottom: 18px;
        }

        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 28px;
        }
        .kpi-card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 20px;
        }
        .kpi-card span { font-size: 0.76rem; font-weight: 700; color: var(--muted); text-transform: uppercase; }
        .kpi-card strong { display: block; font-family: 'Syne', sans-serif; font-size: 1.85rem; margin-top: 6px; }

        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 22px;
        }
        .filter-pill {
            text-decoration: none;
            padding: 8px 14px;
            border-radius: 999px;
            border: 1.5px solid var(--line);
            background: var(--white);
            color: var(--muted);
            font-size: 0.82rem;
            font-weight: 700;
        }
        .filter-pill.active {
            background: var(--ink);
            border-color: var(--ink);
            color: var(--white);
        }

        .grid-main {
            display: grid;
            grid-template-columns: 1.2fr 0.8fr;
            gap: 24px;
        }
        .card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 24px;
        }
        .cand-item {
            border: 1.5px solid var(--line);
            border-radius: 18px;
            padding: 18px;
            margin-bottom: 14px;
        }
        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .badge.anon { background: #f1f5f9; color: #334155; }
        .badge.req  { background: #fef3c7; color: #92400e; }
        .badge.ok   { background: var(--emerald-soft); color: #047857; }

        .skill-chip {
            display: inline-block;
            background: var(--surface);
            border: 1px solid var(--line);
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 600;
            margin: 4px 4px 0 0;
        }
        .reveal-box {
            margin-top: 12px;
            padding: 12px 14px;
            border-radius: 12px;
            background: var(--emerald-soft);
            border: 1px solid #a7f3d0;
            font-size: 0.85rem;
            color: #065f46;
        }

        label.field-label { display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 5px; }
        input, select, textarea {
            width: 100%;
            padding: 10px 13px;
            border: 1.5px solid var(--line);
            border-radius: 11px;
            font-family: inherit;
            font-size: 0.88rem;
            background: var(--white);
            margin-bottom: 12px;
        }
        .btn-dark {
            width: 100%;
            padding: 12px 18px;
            border: none;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-weight: 700;
            font-size: 0.88rem;
            cursor: pointer;
        }
        .btn-sm-dark {
            padding: 8px 15px;
            border: none;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        .foot-bar {
            margin-top: 34px;
            padding-top: 16px;
            border-top: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            font-size: 0.8rem;
            color: var(--muted);
        }
        @media (max-width: 980px) {
            .kpi-grid { grid-template-columns: 1fr 1fr; }
            .grid-main { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <header class="topbar">
        <a href="../index.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>
        <div class="nav-right">
            <span><strong><?= htmlspecialchars($employer['institution_name']) ?></strong> • <?= htmlspecialchars($employer['industry_sector']) ?></span>
            <a href="logout.php" class="logout-btn">Sign out →</a>
        </div>
    </header>

    <main class="container">
        <span class="role-tag">Consent-First Talent Marketplace</span>
        <h1>Verified Skill Passport Discovery</h1>
        <p class="sub">Discover youth candidates by cryptographic QR Skill Passports. Personal identities remain anonymized until the candidate approves your request.</p>

        <?php if ($flash !== ''): ?><div class="flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
        <?php if ($errMsg !== ''): ?><div class="err"><?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

        <div class="kpi-grid">
            <div class="kpi-card">
                <span>Verified Passports</span>
                <strong><?= $totalPassports ?></strong>
            </div>
            <div class="kpi-card">
                <span>Approved Reveals</span>
                <strong><?= $approvedCount ?></strong>
            </div>
            <div class="kpi-card">
                <span>Pending Consent</span>
                <strong><?= $pendingCount ?></strong>
            </div>
            <div class="kpi-card">
                <span>Active SkillBridge Labs</span>
                <strong><?= $totalTasks ?></strong>
            </div>
        </div>

        <div class="filter-bar">
            <a href="dashboard.php" class="filter-pill <?= $filterOcc === 0 ? 'active' : '' ?>">All O*NET Roles</a>
            <?php foreach ($occupations as $occ): ?>
                <a href="dashboard.php?occ=<?= (int)$occ['id'] ?>"
                   class="filter-pill <?= $filterOcc === (int)$occ['id'] ? 'active' : '' ?>">
                    <?= htmlspecialchars($occ['title_en']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="grid-main">
            <section class="card">
                <h2 style="font-size:1.15rem; font-weight:800; margin-bottom:4px;">Verified Candidate Passports (<?= $totalPassports ?>)</h2>
                <p style="font-size:0.83rem; color:var(--muted); margin-bottom:16px;">Every credential can be independently verified via <code>verify.php</code>.</p>

                <?php if (empty($candidates)): ?>
                    <div style="padding:22px; background:var(--surface); border:1px dashed #cbd5e1; border-radius:16px; font-size:0.88rem; color:var(--muted);">
                        No verified Skill Passports match this filter yet. Students mint passports after passing SkillBridge work labs and AI Vivas!
                    </div>
                <?php else: ?>
                    <?php foreach ($candidates as $cand):
                        $status     = $cand['consent_status'] ?? 'none';
                        $isApproved = ($status === 'approved');
                        $anonCode   = 'CAND-' . strtoupper(substr($cand['passport_uuid'], 0, 8));
                        $skills     = json_decode($cand['verified_skills_json'], true) ?: [];
                    ?>
                        <div class="cand-item">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:8px;">
                                <div>
                                    <?php if ($isApproved): ?>
                                        <span class="badge ok">✓ IDENTITY UNLOCKED BY CANDIDATE</span>
                                        <h3 style="font-size:1.08rem; font-weight:800;"><?= htmlspecialchars($cand['full_name']) ?></h3>
                                    <?php else: ?>
                                        <span class="badge <?= $status === 'requested' ? 'req' : 'anon' ?>">
                                            <?= $status === 'requested' ? '⏳ CONSENT REQUESTED (ANONYMIZED)' : '🔒 ANONYMIZED CANDIDATE' ?>
                                        </span>
                                        <h3 style="font-size:1.08rem; font-weight:800;"><?= htmlspecialchars($anonCode) ?></h3>
                                    <?php endif; ?>
                                    <p style="font-size:0.84rem; color:var(--muted);">
                                        Target Role: <strong style="color:var(--ink);"><?= htmlspecialchars($cand['occ_en']) ?></strong> (O*NET <?= htmlspecialchars($cand['onet_code']) ?>) •
                                        <?= htmlspecialchars($cand['class_level'] . ' • ' . $cand['subject_group']) ?> • ⚡ <?= (int)$cand['xp_points'] ?> XP
                                    </p>
                                </div>

                                <a href="../verify.php?uuid=<?= urlencode($cand['passport_uuid']) ?>" target="_blank" class="btn-sm-dark" style="background:var(--surface); color:var(--ink); border:1px solid var(--line);">
                                    Verify QR Hash ↗
                                </a>
                            </div>

                            <div style="margin:10px 0;">
                                <?php foreach ($skills as $sk): ?>
                                    <span class="skill-chip">
                                        ✓ <?= htmlspecialchars($sk['skill_label_en'] ?? 'Verified Competency') ?> (<?= (int)($sk['mastery'] ?? 80) ?>%)
                                    </span>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($isApproved): ?>
                                <div class="reveal-box">
                                    <strong>Contact Details Revealed:</strong>
                                    Email: <strong><?= htmlspecialchars($cand['email']) ?></strong> •
                                    Phone: <strong><?= htmlspecialchars($cand['phone']) ?></strong> •
                                    Institution: <strong><?= htmlspecialchars($cand['school_name']) ?></strong>
                                </div>
                            <?php elseif ($status === 'none'): ?>
                                <form method="POST" style="margin-top:12px; display:flex; gap:8px; flex-wrap:wrap;">
                                    <input type="hidden" name="action" value="request_consent">
                                    <input type="hidden" name="passport_id" value="<?= (int)$cand['passport_id'] ?>">
                                    <input type="hidden" name="student_id" value="<?= (int)$cand['student_id'] ?>">
                                    <input type="text" name="employer_message" style="flex:1; min-width:220px; margin-bottom:0;"
                                           placeholder="Short role pitch (e.g., Paid Junior Lab Intern in Dhaka)">
                                    <button type="submit" class="btn-sm-dark">Request Identity Consent ↗</button>
                                </form>
                            <?php elseif ($status === 'declined'): ?>
                                <p style="font-size:0.8rem; color:#991b1b; margin-top:8px;">Candidate declined identity reveal for this role.</p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <section class="card">
                <h2 style="font-size:1.15rem; font-weight:800; margin-bottom:4px;">Publish SkillBridge Work Lab</h2>
                <p style="font-size:0.83rem; color:var(--muted); margin-bottom:16px;">Create a real-world micro-work challenge in <code>skillbridge_tasks</code> to screen candidates before hiring.</p>

                <form method="POST">
                    <input type="hidden" name="action" value="publish_skillbridge">

                    <label class="field-label">Target O*NET Occupation *</label>
                    <select name="occupation_id" required>
                        <option value="">Select Occupation...</option>
                        <?php foreach ($occupations as $occ): ?>
                            <option value="<?= (int)$occ['id'] ?>"><?= htmlspecialchars($occ['title_en']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label class="field-label">Linked NCTB Science/ICT Concept *</label>
                    <select name="concept_id" required>
                        <option value="">Select NCTB Concept...</option>
                        <?php foreach ($concepts as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['subject_code'] . ' • ' . $c['title_en']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label class="field-label">Work Lab Title (English) *</label>
                    <input type="text" name="title_en" placeholder="e.g., Clinic Water Quality & pH Audit" required>

                    <label class="field-label">কাজের শিরোনাম (বাংলা)</label>
                    <input type="text" name="title_bn" placeholder="যেমন: ক্লিনিকের পানির মান ও pH পরীক্ষা">

                    <label class="field-label">Work Scenario & Deliverable (English) *</label>
                    <textarea name="scenario_en" rows="3" placeholder="Describe the data, problem, and expected output..." required></textarea>

                    <label class="field-label">Evaluation Keywords / Rubric</label>
                    <input type="text" name="evaluation_criteria" placeholder="e.g., calibration, neutral, sample, dilution, safety">

                    <label class="field-label">Estimated Duration (Minutes)</label>
                    <input type="number" name="duration_minutes" value="25" min="10" max="120">

                    <button type="submit" class="btn-dark">Publish SkillBridge Work Lab ↗</button>
                </form>
            </section>
        </div>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (Employer Talent Marketplace)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>
</body>
</html>