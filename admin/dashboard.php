<?php
// ============================================================================
// DISHARI OS — ADMIN & AI GOVERNANCE CONSOLE (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

$adminId = (int)$_SESSION['user_id'];
$flash   = '';
$errMsg  = '';

// Fetch Admin Governance Profile from `users` + `admins`
$aStmt = $pdo->prepare("
    SELECT u.full_name, u.email, a.nid_number, a.admin_level, a.can_edit_guardrails
    FROM users u
    JOIN admins a ON a.user_id = u.id
    WHERE u.id = :uid
    LIMIT 1
");
$aStmt->execute([':uid' => $adminId]);
$adminProfile = $aStmt->fetch();

if (!$adminProfile) {
    header('Location: logout.php');
    exit;
}

// Role-Based Capability Flags
$adminLevel          = $adminProfile['admin_level'] ?? 'super_admin';
$isSuperAdmin        = ($adminLevel === 'super_admin');
$canManageCurriculum = ($isSuperAdmin || $adminLevel === 'curriculum_admin');
$canManageTrust      = ($isSuperAdmin || $adminLevel === 'trust_officer');
$canEditGuardrails   = ($isSuperAdmin && (int)$adminProfile['can_edit_guardrails'] === 1);

// ============================================================================
// HANDLE ADMIN ACTIONS (WITH STRICT BACKEND ROLE ENFORCEMENT)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Add NCTB Subject & Curriculum Concept
    if ($action === 'add_nctb_concept') {
        if (!$canManageCurriculum) {
            $errMsg = 'Access denied: only Super Admins and Curriculum Admins can publish NCTB concepts.';
        } else {
            $subCode    = strtoupper(trim($_POST['subject_code'] ?? ''));
            $subNameEn  = trim($_POST['subject_name_en'] ?? '');
            $subNameBn  = trim($_POST['subject_name_bn'] ?? '');
            $conCode    = strtoupper(trim($_POST['concept_code'] ?? ''));
            $chapterRef = trim($_POST['chapter_ref'] ?? '');
            $titleEn    = trim($_POST['title_en'] ?? '');
            $titleBn    = trim($_POST['title_bn'] ?? '');

            if ($subCode === '' || $subNameEn === '' || $conCode === '' || $titleEn === '') {
                $errMsg = 'Please fill in Subject Code, Subject Name, Concept Code, and Chapter Title.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $sCheck = $pdo->prepare("SELECT id FROM subjects WHERE code = :code LIMIT 1");
                    $sCheck->execute([':code' => $subCode]);
                    $sRow = $sCheck->fetch();

                    if ($sRow) {
                        $subjectId = (int)$sRow['id'];
                    } else {
                        $insSub = $pdo->prepare("
                            INSERT INTO subjects (code, name_en, name_bn)
                            VALUES (:code, :nen, :nbn)
                        ");
                        $insSub->execute([
                            ':code' => $subCode,
                            ':nen'  => $subNameEn,
                            ':nbn'  => $subNameBn !== '' ? $subNameBn : $subNameEn,
                        ]);
                        $subjectId = (int)$pdo->lastInsertId();
                    }

                    $insCon = $pdo->prepare("
                        INSERT INTO curriculum_concepts (
                            subject_id, concept_code, chapter_ref, title_en, title_bn
                        ) VALUES (
                            :sid, :ccode, :cref, :ten, :tbn
                        )
                    ");
                    $insCon->execute([
                        ':sid'   => $subjectId,
                        ':ccode' => $conCode,
                        ':cref'  => $chapterRef !== '' ? $chapterRef : ($subCode . ' Chapter'),
                        ':ten'   => $titleEn,
                        ':tbn'   => $titleBn !== '' ? $titleBn : $titleEn,
                    ]);
                    $newConId = (int)$pdo->lastInsertId();

                    $pdo->commit();
                    logAudit($pdo, $adminId, 'admin', 'ADDED_NCTB_CONCEPT', 'curriculum_concepts:' . $newConId);
                    $flash = "✓ Added NCTB Concept [{$conCode}] {$titleEn} under {$subNameEn}!";
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errMsg = 'Could not add NCTB concept: ' . htmlspecialchars($e->getMessage());
                }
            }
        }
    }

    // 2. Add O*NET Occupation & Optional Skill Map
    if ($action === 'add_onet_occupation') {
        if (!$canManageCurriculum) {
            $errMsg = 'Access denied: only Super Admins and Curriculum Admins can publish O*NET occupations.';
        } else {
            $onetCode   = trim($_POST['onet_code'] ?? '');
            $titleEn    = trim($_POST['occ_title_en'] ?? '');
            $titleBn    = trim($_POST['occ_title_bn'] ?? '');
            $descEn     = trim($_POST['occ_desc_en'] ?? '');
            $salaryBdt  = trim($_POST['avg_salary_bdt'] ?? '20,000 - 35,000 BDT');
            $demand     = $_POST['local_demand_bd'] ?? 'high';
            $mapConcept = (int)($_POST['map_concept_id'] ?? 0);
            $skillLabel = trim($_POST['skill_label_en'] ?? '');

            if ($onetCode === '' || $titleEn === '') {
                $errMsg = 'Please enter both the O*NET Code and Occupation Title.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $insOcc = $pdo->prepare("
                        INSERT INTO occupations (
                            onet_code, title_en, title_bn, description_en, description_bn,
                            avg_salary_bdt, local_demand_bd
                        ) VALUES (
                            :code, :ten, :tbn, :den, :dbn, :sal, :dem
                        )
                    ");
                    $insOcc->execute([
                        ':code' => $onetCode,
                        ':ten'  => $titleEn,
                        ':tbn'  => $titleBn !== '' ? $titleBn : $titleEn,
                        ':den'  => $descEn !== '' ? $descEn : $titleEn,
                        ':dbn'  => $titleBn !== '' ? $titleBn : $titleEn,
                        ':sal'  => $salaryBdt !== '' ? $salaryBdt : '20,000 - 35,000 BDT',
                        ':dem'  => in_array($demand, ['high', 'medium', 'emerging'], true) ? $demand : 'high',
                    ]);
                    $newOccId = (int)$pdo->lastInsertId();

                    if ($mapConcept > 0) {
                        $insMap = $pdo->prepare("
                            INSERT INTO occupation_skill_map (
                                occupation_id, concept_id, skill_label_en, skill_label_bn, required_mastery, weight
                            ) VALUES (
                                :oid, :cid, :slen, :slbn, 75, 1.00
                            )
                        ");
                        $lbl = $skillLabel !== '' ? $skillLabel : ($titleEn . ' Core Competency');
                        $insMap->execute([
                            ':oid'  => $newOccId,
                            ':cid'  => $mapConcept,
                            ':slen' => $lbl,
                            ':slbn' => $lbl,
                        ]);
                    }

                    $pdo->commit();
                    logAudit($pdo, $adminId, 'admin', 'ADDED_ONET_OCCUPATION', 'occupations:' . $newOccId);
                    $flash = "✓ Added O*NET Occupation [{$onetCode}] {$titleEn}! It is now live in Employer & Student portals.";
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errMsg = 'Could not add O*NET occupation: ' . htmlspecialchars($e->getMessage());
                }
            }
        }
    }

    // 3. Update AI Guardrails
    if ($action === 'update_guardrails') {
        if (!$canEditGuardrails) {
            $errMsg = 'Access denied: only Super Admins with guardrail permissions can update AI safety thresholds.';
        } else {
            $threshold  = max(0.10, min(0.95, (float)($_POST['grounding_threshold'] ?? 0.45)));
            $piiEnabled = isset($_POST['pii_redaction_enabled']) ? 1 : 0;

            try {
                $exists = (int)$pdo->query("SELECT COUNT(*) FROM system_guardrails")->fetchColumn();
                if ($exists > 0) {
                    $pdo->prepare("
                        UPDATE system_guardrails
                        SET grounding_threshold = :th, pii_redaction_enabled = :pii
                    ")->execute([':th' => $threshold, ':pii' => $piiEnabled]);
                } else {
                    $pdo->prepare("
                        INSERT INTO system_guardrails (grounding_threshold, pii_redaction_enabled)
                        VALUES (:th, :pii)
                    ")->execute([':th' => $threshold, ':pii' => $piiEnabled]);
                }

                logAudit($pdo, $adminId, 'admin', 'UPDATED_AI_GUARDRAILS', 'system_guardrails', [
                    'threshold' => $threshold,
                    'pii'       => $piiEnabled,
                ]);
                $flash = "✓ AI Safety Guardrails updated (Grounding Threshold: {$threshold}).";
            } catch (Throwable $e) {
                $errMsg = 'Guardrails update error: ' . htmlspecialchars($e->getMessage());
            }
        }
    }

    // 4. Toggle Skill Passport Revocation
    if ($action === 'toggle_passport') {
        if (!$canManageTrust) {
            $errMsg = 'Access denied: only Super Admins and Trust Officers can revoke or restore Skill Passports.';
        } else {
            $pid    = (int)($_POST['passport_id'] ?? 0);
            $revoke = (int)($_POST['revoke'] ?? 0);
            if ($pid > 0) {
                $pdo->prepare("UPDATE skill_passports SET is_revoked = :rev WHERE id = :pid")
                    ->execute([':rev' => $revoke, ':pid' => $pid]);
                logAudit($pdo, $adminId, 'admin', $revoke ? 'PASSPORT_REVOKED' : 'PASSPORT_RESTORED', 'passport:' . $pid);
                $flash = $revoke ? "✓ Skill Passport #{$pid} revoked." : "✓ Skill Passport #{$pid} restored.";
            }
        }
    }
}

// Fetch Reference Lists & Telemetry
$concepts = $pdo->query("
    SELECT c.id, c.concept_code, c.title_en, s.code AS subject_code
    FROM curriculum_concepts c
    JOIN subjects s ON s.id = c.subject_id
    ORDER BY c.id DESC
")->fetchAll();

$occupations = $pdo->query("SELECT id, onet_code, title_en, avg_salary_bdt FROM occupations ORDER BY id DESC")->fetchAll();

$guard = $pdo->query("SELECT * FROM system_guardrails LIMIT 1")->fetch() ?: [
    'grounding_threshold'   => 0.45,
    'pii_redaction_enabled' => 1,
];

$kbCount   = (int)$pdo->query("SELECT COUNT(*) FROM kb_chunks")->fetchColumn();
$passCount = (int)$pdo->query("SELECT COUNT(*) FROM skill_passports")->fetchColumn();

$passports = $canManageTrust ? $pdo->query("
    SELECT sp.id, sp.passport_uuid, sp.is_revoked, sp.issued_at,
           u.full_name, o.title_en AS occ_en
    FROM skill_passports sp
    JOIN users u ON u.id = sp.user_id
    JOIN occupations o ON o.id = sp.occupation_id
    ORDER BY sp.id DESC
    LIMIT 10
")->fetchAll() : [];

$audits = $canManageTrust ? $pdo->query("
    SELECT *
    FROM audit_logs
    ORDER BY id DESC
    LIMIT 15
")->fetchAll() : [];

$maskedNid = str_repeat('•', max(0, strlen((string)$adminProfile['nid_number']) - 4))
           . substr((string)$adminProfile['nid_number'], -4);

$roleSubtitle = match ($adminLevel) {
    'curriculum_admin' => 'Curriculum Governance Scope: Manage national NCTB subjects/chapters and O*NET career roles.',
    'trust_officer'    => 'Trust & Safety Scope: Verify QR Skill Passport integrity, revoke compromised credentials, and inspect audit trails.',
    default            => 'Super Admin Scope: Full control over NCTB curriculum, O*NET roles, AI safety guardrails, and credential governance.',
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin & AI Governance — Dishari OS | Zero Core</title>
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
            --emerald: #10b981;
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
            gap: 14px;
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
        .brand .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--ink); }
        .nav-right { display: flex; align-items: center; gap: 14px; font-size: 0.85rem; }
        .role-badge {
            background: #f1f5f9;
            color: var(--ink);
            padding: 5px 11px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 0.76rem;
            text-transform: uppercase;
        }
        .logout-btn {
            text-decoration: none;
            color: #dc2626;
            font-weight: 700;
            padding: 8px 14px;
            border: 1px solid #fecaca;
            border-radius: 999px;
            background: #fef2f2;
            font-size: 0.84rem;
        }
        .container { max-width: 1280px; margin: 0 auto; padding: 32px 26px; }
        h1 { font-family: 'Syne', sans-serif; font-size: 1.9rem; font-weight: 800; margin-bottom: 6px; }
        .sub { color: var(--muted); font-size: 0.92rem; margin-bottom: 24px; }
        .flash {
            background: #ecfdf5;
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

        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 22px;
            margin-bottom: 26px;
        }
        .card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 24px;
            overflow-x: auto;
            margin-bottom: 24px;
        }
        .grid-2 .card { margin-bottom: 0; }
        .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        label.field { display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 5px; }
        input[type="text"], input[type="number"], select {
            width: 100%;
            padding: 10px 12px;
            border: 1.5px solid var(--line);
            border-radius: 11px;
            font-family: inherit;
            font-size: 0.88rem;
            margin-bottom: 12px;
            background: var(--white);
        }
        .btn-dark {
            padding: 12px 20px;
            border: none;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-weight: 700;
            font-size: 0.86rem;
            cursor: pointer;
            width: 100%;
        }
        .chip-list { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 14px; }
        .chip {
            font-size: 0.75rem;
            font-weight: 700;
            background: var(--surface);
            border: 1px solid var(--line);
            padding: 4px 10px;
            border-radius: 999px;
        }
        table { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
        th, td { text-align: left; padding: 11px 10px; border-bottom: 1px solid var(--line); }
        th { font-size: 0.74rem; text-transform: uppercase; color: var(--muted); }
        .foot-bar {
            margin-top: 32px;
            padding-top: 16px;
            border-top: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            font-size: 0.8rem;
            color: var(--muted);
        }
        @media (max-width: 960px) {
            .kpi-grid, .grid-2, .row-2 { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <header class="topbar">
        <a href="../index.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>
        <div class="nav-right">
            <span><strong><?= htmlspecialchars($adminProfile['full_name']) ?></strong> (NID: <?= htmlspecialchars($maskedNid) ?>)</span>
            <span class="role-badge"><?= htmlspecialchars(str_replace('_', ' ', $adminLevel)) ?></span>
            <a href="logout.php" class="logout-btn">Sign out →</a>
        </div>
    </header>

    <main class="container">
        <h1>Governance Console — <?= htmlspecialchars(ucwords(str_replace('_', ' ', $adminLevel))) ?></h1>
        <p class="sub"><?= htmlspecialchars($roleSubtitle) ?></p>

        <?php if ($flash !== ''): ?><div class="flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
        <?php if ($errMsg !== ''): ?><div class="err"><?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

        <div class="kpi-grid">
            <div class="kpi-card"><span>NCTB Concepts</span><strong><?= count($concepts) ?></strong></div>
            <div class="kpi-card"><span>O*NET Occupations</span><strong><?= count($occupations) ?></strong></div>
            <div class="kpi-card"><span>Grounded KB Passages</span><strong><?= $kbCount ?></strong></div>
            <div class="kpi-card"><span>Issued Skill Passports</span><strong><?= $passCount ?></strong></div>
        </div>

        <!-- CURRICULUM & O*NET MODULES (Visible to super_admin & curriculum_admin) -->
        <?php if ($canManageCurriculum): ?>
            <div class="grid-2">
                <!-- 1. ADD NCTB SUBJECT & CONCEPT -->
                <section class="card">
                    <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:4px;">1. Add NCTB Curriculum Concept</h2>
                    <p style="font-size:0.83rem; color:var(--muted); margin-bottom:14px;">Populates Teacher Quest Builder, AI Tutor, and Employer SkillBridge dropdowns.</p>

                    <form method="POST">
                        <input type="hidden" name="action" value="add_nctb_concept">

                        <div class="row-2">
                            <div>
                                <label class="field">Subject Code *</label>
                                <input type="text" name="subject_code" placeholder="e.g., CHE, PHY, ICT" required>
                            </div>
                            <div>
                                <label class="field">Subject Name (English) *</label>
                                <input type="text" name="subject_name_en" placeholder="e.g., Chemistry" required>
                            </div>
                        </div>

                        <div class="row-2">
                            <div>
                                <label class="field">Concept Code *</label>
                                <input type="text" name="concept_code" placeholder="e.g., CHE-07" required>
                            </div>
                            <div>
                                <label class="field">NCTB Chapter Ref</label>
                                <input type="text" name="chapter_ref" placeholder="e.g., NCTB Chemistry Ch 7">
                            </div>
                        </div>

                        <label class="field">Chapter / Concept Title (English) *</label>
                        <input type="text" name="title_en" placeholder="e.g., Acids, Bases & pH Balance" required>

                        <label class="field">অধ্যায়ের শিরোনাম (বাংলা)</label>
                        <input type="text" name="title_bn" placeholder="যেমন: অম্ল, ক্ষারক ও pH সমতা">

                        <button type="submit" class="btn-dark">Publish NCTB Concept ↗</button>
                    </form>

                    <?php if (!empty($concepts)): ?>
                        <div class="chip-list">
                            <?php foreach ($concepts as $c): ?>
                                <span class="chip"><?= htmlspecialchars($c['subject_code'] . ' • ' . $c['title_en']) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- 2. ADD O*NET OCCUPATION -->
                <section class="card">
                    <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:4px;">2. Add O*NET Career Occupation</h2>
                    <p style="font-size:0.83rem; color:var(--muted); margin-bottom:14px;">Populates Employer SkillBridge & Student Career Navigator roles.</p>

                    <form method="POST">
                        <input type="hidden" name="action" value="add_onet_occupation">

                        <div class="row-2">
                            <div>
                                <label class="field">O*NET Code *</label>
                                <input type="text" name="onet_code" placeholder="e.g., 19-4021.00" required>
                            </div>
                            <div>
                                <label class="field">Local Demand (BD)</label>
                                <select name="local_demand_bd">
                                    <option value="high">High Demand</option>
                                    <option value="medium">Medium Demand</option>
                                    <option value="emerging">Emerging Role</option>
                                </select>
                            </div>
                        </div>

                        <label class="field">Occupation Title (English) *</label>
                        <input type="text" name="occ_title_en" placeholder="e.g., Junior Diagnostic & Water Lab Technician" required>

                        <label class="field">পেশার নাম (বাংলা)</label>
                        <input type="text" name="occ_title_bn" placeholder="যেমন: জুনিয়র ডায়াগনস্টিক ও ওয়াটার ল্যাব টেকনিশিয়ান">

                        <div class="row-2">
                            <div>
                                <label class="field">Starting Salary Range (BDT)</label>
                                <input type="text" name="avg_salary_bdt" value="18,000 - 28,000 BDT">
                            </div>
                            <div>
                                <label class="field">Map to NCTB Concept</label>
                                <select name="map_concept_id">
                                    <option value="0">Optional NCTB Link...</option>
                                    <?php foreach ($concepts as $c): ?>
                                        <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['subject_code'] . ' • ' . $c['title_en']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <label class="field">Mapped Core Competency Label</label>
                        <input type="text" name="skill_label_en" placeholder="e.g., pH Calibration & Sample Testing">

                        <button type="submit" class="btn-dark">Publish O*NET Occupation ↗</button>
                    </form>

                    <?php if (!empty($occupations)): ?>
                        <div class="chip-list">
                            <?php foreach ($occupations as $o): ?>
                                <span class="chip"><?= htmlspecialchars($o['onet_code'] . ' • ' . $o['title_en']) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>

        <!-- AI SAFETY GUARDRAILS (Visible ONLY to super_admin with can_edit_guardrails = 1) -->
        <?php if ($canEditGuardrails): ?>
            <section class="card">
                <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:4px;">3. AI Grounding & Privacy Guardrails (Super Admin Only)</h2>
                <p style="font-size:0.83rem; color:var(--muted); margin-bottom:16px;">Applied live to every turn in <code>student/api_tutor.php</code>.</p>

                <form method="POST" style="max-width:520px;">
                    <input type="hidden" name="action" value="update_guardrails">

                    <label class="field" for="grounding_threshold">Minimum Citation Grounding Score (0.10 – 0.95)</label>
                    <input type="number" step="0.05" min="0.10" max="0.95" id="grounding_threshold"
                           name="grounding_threshold"
                           value="<?= htmlspecialchars((string)($guard['grounding_threshold'] ?? 0.45)) ?>" required>

                    <label style="display:flex; align-items:center; gap:8px; font-size:0.86rem; font-weight:700; margin-bottom:18px;">
                        <input type="checkbox" name="pii_redaction_enabled"
                               <?= (int)($guard['pii_redaction_enabled'] ?? 1) === 1 ? 'checked' : '' ?>>
                        Enforce Automatic Student PII Redaction (Phone & Email masking)
                    </label>

                    <button type="submit" class="btn-dark">Save Governance Policy ↗</button>
                </form>
            </section>
        <?php endif; ?>

        <!-- TRUST & SAFETY MODULES (Visible to super_admin & trust_officer) -->
        <?php if ($canManageTrust): ?>
            <section class="card">
                <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:12px;">QR Skill Passport Registry (Revocation & Integrity)</h2>
                <?php if (empty($passports)): ?>
                    <p style="color:var(--muted); font-size:0.86rem;">No Skill Passports issued yet.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Holder</th>
                                <th>Occupation</th>
                                <th>Status</th>
                                <th>Governance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($passports as $pp): $rev = (int)$pp['is_revoked'] === 1; ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($pp['full_name']) ?></strong></td>
                                    <td><?= htmlspecialchars($pp['occ_en']) ?></td>
                                    <td><?= $rev ? '<span style="color:#dc2626; font-weight:700;">REVOKED</span>' : '<span style="color:#047857; font-weight:700;">ACTIVE</span>' ?></td>
                                    <td>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="toggle_passport">
                                            <input type="hidden" name="passport_id" value="<?= (int)$pp['id'] ?>">
                                            <input type="hidden" name="revoke" value="<?= $rev ? 0 : 1 ?>">
                                            <button type="submit" style="padding:5px 11px; border-radius:999px; border:1px solid #cbd5e1; background:#fff; font-size:0.75rem; font-weight:700; cursor:pointer;">
                                                <?= $rev ? 'Restore' : 'Revoke' ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <section class="card">
                <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:12px;">System Audit Trail (Latest 15 Events)</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Role</th>
                            <th>Action Type</th>
                            <th>Details</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($audits as $au):
                            $detail = $au['target_entity']
                                   ?? $au['target']
                                   ?? $au['entity']
                                   ?? $au['details']
                                   ?? $au['meta_json']
                                   ?? $au['metadata']
                                   ?? '-';
                        ?>
                            <tr>
                                <td>#<?= (int)$au['id'] ?></td>
                                <td><strong><?= htmlspecialchars(strtoupper((string)($au['actor_role'] ?? 'SYSTEM'))) ?></strong></td>
                                <td><?= htmlspecialchars((string)($au['action_type'] ?? 'EVENT')) ?></td>
                                <td><code><?= htmlspecialchars((string)$detail) ?></code></td>
                                <td><?= htmlspecialchars((string)($au['created_at'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (AI Governance & Trust)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>
</body>
</html>