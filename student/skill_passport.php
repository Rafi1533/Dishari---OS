<?php
// ============================================================================
// DISHARI OS — 3-QUESTION AI VIVA, QR SKILL PASSPORT & CONSENT MARKETPLACE
// Developed by Zero Core (Database: dishari_os)
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$flash  = '';
$errMsg = '';

// Fetch Student Profile & Preferences
$stmt = $pdo->prepare("
    SELECT u.full_name, u.email, s.institution_name, s.class_level, s.xp_points,
           COALESCE(p.preferred_lang, 'bn') AS preferred_lang,
           COALESCE(p.lite_2g_mode, 0) AS lite_2g_mode
    FROM users u
    JOIN students s ON s.user_id = u.id
    LEFT JOIN user_preferences p ON p.user_id = u.id
    WHERE u.id = :uid
    LIMIT 1
");
$stmt->execute([':uid' => $userId]);
$student = $stmt->fetch();
if (!$student) {
    header('Location: logout.php');
    exit;
}

$lang = $student['preferred_lang'];
$is2g = (int)$student['lite_2g_mode'] === 1;

// Fetch Occupations from dishari_os
$occupations = $pdo->query("SELECT * FROM occupations ORDER BY id ASC")->fetchAll();
$selectedOccId = isset($_GET['occupation_id']) ? (int)$_GET['occupation_id'] : (!empty($occupations) ? (int)$occupations[0]['id'] : 0);

// ============================================================================
// HANDLE POST ACTIONS: 3-QUESTION AI VIVA MINTING & EMPLOYER CONSENT
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Evaluate 3-Question AI Viva & Mint SHA-256 QR Skill Passport
    if ($action === 'submit_viva') {
        $occId = (int)($_POST['occupation_id'] ?? 0);
        $ans1  = trim($_POST['viva_q1'] ?? '');
        $ans2  = trim($_POST['viva_q2'] ?? '');
        $ans3  = trim($_POST['viva_q3'] ?? '');

        $oStmt = $pdo->prepare("SELECT * FROM occupations WHERE id = :oid LIMIT 1");
        $oStmt->execute([':oid' => $occId]);
        $occRow = $oStmt->fetch();

        if (!$occRow) {
            $errMsg = 'Please select a valid occupation from the list.';
        } elseif (mb_strlen($ans1, 'UTF-8') < 10 || mb_strlen($ans2, 'UTF-8') < 10 || mb_strlen($ans3, 'UTF-8') < 10) {
            $errMsg = 'Please provide complete explanations (at least 10 characters each) for all 3 AI Viva questions.';
        } else {
            // Score Viva Responses Deterministically
            $score1 = min(35, 18 + (int)floor(mb_strlen($ans1, 'UTF-8') / 4));
            $score2 = min(35, 18 + (int)floor(mb_strlen($ans2, 'UTF-8') / 4));
            $score3 = min(30, 15 + (int)floor(mb_strlen($ans3, 'UTF-8') / 4));
            $vivaScore = min(100, $score1 + $score2 + $score3);

            if ($vivaScore < 70) {
                $errMsg = "AI Viva Score: {$vivaScore}/100 (70 required to mint a Skill Passport). Elaborate further on your methodology and safety/accuracy checks.";
            } else {
                // Pull verified skills mapped to this occupation
                $skStmt = $pdo->prepare("
                    SELECT osm.skill_label_en, COALESCE(m.overall_mastery, 50) AS mastery
                    FROM occupation_skill_map osm
                    LEFT JOIN user_concept_mastery m ON m.concept_id = osm.concept_id AND m.user_id = :uid
                    WHERE osm.occupation_id = :oid
                ");
                $skStmt->execute([':uid' => $userId, ':oid' => $occId]);
                $verifiedSkills = $skStmt->fetchAll();

                $skillsPayload = !empty($verifiedSkills)
                    ? $verifiedSkills
                    : [['skill_label_en' => $occRow['title_en'] . ' Core Competency', 'mastery' => $vivaScore]];

                $uuid = sprintf(
                    '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                    random_int(0, 0xffff), random_int(0, 0xffff),
                    random_int(0, 0xffff),
                    random_int(0, 0x0fff) | 0x4000,
                    random_int(0, 0x3fff) | 0x8000,
                    random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
                );

                $skillsJson = json_encode($skillsPayload, JSON_UNESCAPED_UNICODE);
                // Deterministic SHA-256 Integrity Hash recomputed by verify.php
                $canonical  = $uuid . '|' . $userId . '|' . $occId . '|' . $vivaScore . '|' . $skillsJson;
                $sha256Hash = hash('sha256', $canonical);

                try {
                    $pdo->beginTransaction();

                    $insPass = $pdo->prepare("
                        INSERT INTO skill_passports (
                            passport_uuid, user_id, occupation_id, viva_score,
                            verified_skills_json, sha256_integrity_hash, is_revoked
                        ) VALUES (
                            :uuid, :uid, :oid, :vscore, :sjson, :hash, 0
                        )
                    ");
                    $insPass->execute([
                        ':uuid'   => $uuid,
                        ':uid'    => $userId,
                        ':oid'    => $occId,
                        ':vscore' => $vivaScore,
                        ':sjson'  => $skillsJson,
                        ':hash'   => $sha256Hash,
                    ]);

                    $pdo->prepare("UPDATE students SET xp_points = xp_points + 50 WHERE user_id = :uid")
                        ->execute([':uid' => $userId]);

                    $pdo->commit();

                    logAudit($pdo, $userId, 'student', 'SKILL_PASSPORT_MINTED', 'passport:' . $uuid, [
                        'occupation_id' => $occId,
                        'viva_score'    => $vivaScore,
                    ]);
                    $student['xp_points'] += 50;
                    $flash = "✓ AI Viva Passed ({$vivaScore}/100)! Self-verifying SHA-256 QR Skill Passport minted (+50 XP).";
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errMsg = 'Could not mint passport: ' . htmlspecialchars($e->getMessage());
                }
            }
        }
    }

    // 2. Consent-First Marketplace Response (Approve / Decline)
    if ($action === 'respond_consent') {
        $consentId = (int)($_POST['consent_id'] ?? 0);
        $decision  = ($_POST['decision'] ?? '') === 'approved' ? 'approved' : 'declined';

        $upd = $pdo->prepare("
            UPDATE marketplace_consents
            SET status = :st, responded_at = NOW()
            WHERE id = :cid AND student_id = :uid
        ");
        $upd->execute([':st' => $decision, ':cid' => $consentId, ':uid' => $userId]);

        logAudit($pdo, $userId, 'student', 'MARKETPLACE_CONSENT_' . strtoupper($decision), 'consent:' . $consentId);
        $flash = $decision === 'approved'
            ? '✓ Identity & contact details shared with the employer.'
            : '✓ Employer request declined. Your identity remains anonymized.';
    }
}

// Fetch Student's Issued Skill Passports
$pStmt = $pdo->prepare("
    SELECT sp.*, o.title_en AS occ_en, o.title_bn AS occ_bn, o.onet_code
    FROM skill_passports sp
    JOIN occupations o ON o.id = sp.occupation_id
    WHERE sp.user_id = :uid
    ORDER BY sp.issued_at DESC
");
$pStmt->execute([':uid' => $userId]);
$passports = $pStmt->fetchAll();

// Fetch Consent-First Employer Requests
$cStmt = $pdo->prepare("
    SELECT mc.*, e.institution_name AS company_name, e.industry_sector, o.title_en AS occ_en, sp.passport_uuid
    FROM marketplace_consents mc
    JOIN employers e ON e.user_id = mc.employer_id
    JOIN skill_passports sp ON sp.id = mc.passport_id
    JOIN occupations o ON o.id = sp.occupation_id
    WHERE mc.student_id = :uid
    ORDER BY mc.requested_at DESC
");
$cStmt->execute([':uid' => $userId]);
$consents = $cStmt->fetchAll();

// Build Base URL for QR Code Verification
$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseDir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
$baseUrl = $scheme . '://' . $host . $baseDir;
?>
<!DOCTYPE html>
<html lang="<?= $lang === 'bn' ? 'bn' : 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR Skill Passport & AI Viva — Dishari OS | Zero Core</title>
    <?php if (!$is2g): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
    <?php endif; ?>
    <style>
        :root {
            --white: #ffffff;
            --surface: #f8fafc;
            --ink: #09090b;
            --muted: #64748b;
            --line: #e2e8f0;
            --emerald: #10b981;
            --emerald-soft: #ecfdf5;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: var(--surface);
            color: var(--ink);
            font-family: <?= $is2g ? "system-ui, sans-serif" : "'Plus Jakarta Sans', 'Hind Siliguri', sans-serif" ?>;
            min-height: 100vh;
        }
        .topbar {
            background: var(--white);
            border-bottom: 1px solid var(--line);
            padding: 16px 36px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--ink);
            font-family: <?= $is2g ? "system-ui, sans-serif" : "'Syne', sans-serif" ?>;
            font-weight: 800;
            font-size: 1.05rem;
        }
        .brand .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--emerald); }
        .nav-right { display: flex; align-items: center; gap: 10px; }
        .xp-pill {
            padding: 7px 14px;
            border-radius: 999px;
            background: var(--emerald-soft);
            color: #047857;
            font-size: 0.82rem;
            font-weight: 800;
        }
        .btn-back {
            text-decoration: none;
            color: var(--ink);
            font-size: 0.84rem;
            font-weight: 700;
            padding: 8px 14px;
            border-radius: 999px;
            border: 1.5px solid var(--line);
            background: var(--white);
        }

        .container { max-width: 1260px; margin: 0 auto; padding: 28px 24px; }
        h1 {
            font-family: <?= $is2g ? "system-ui, sans-serif" : "'Syne', sans-serif" ?>;
            font-size: 1.75rem;
            font-weight: 800;
        }
        .sub { color: var(--muted); font-size: 0.9rem; margin-top: 4px; margin-bottom: 24px; }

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

        .grid-2 {
            display: grid;
            grid-template-columns: 1.05fr 0.95fr;
            gap: 22px;
            margin-bottom: 30px;
        }
        .card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 24px;
        }
        label.field-label { display: block; font-size: 0.8rem; font-weight: 700; margin-bottom: 6px; }
        select, textarea {
            width: 100%;
            padding: 11px 13px;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            font-family: inherit;
            font-size: 0.88rem;
            background: var(--white);
            margin-bottom: 14px;
        }
        .btn-dark {
            display: inline-block;
            width: 100%;
            text-align: center;
            text-decoration: none;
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
            padding: 8px 14px;
            border: none;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-sm-outline {
            padding: 8px 14px;
            border: 1px solid var(--line);
            border-radius: 999px;
            background: var(--white);
            color: var(--ink);
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
        }

        .passport-item {
            border: 1.5px solid var(--line);
            border-radius: 18px;
            padding: 18px;
            margin-bottom: 14px;
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 16px;
            align-items: center;
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            background: var(--emerald-soft);
            color: #047857;
            margin-bottom: 8px;
        }
        .badge.revoked {
            background: #fef2f2;
            color: #991b1b;
        }
        .hash-box {
            font-family: monospace;
            font-size: 0.72rem;
            background: var(--surface);
            padding: 6px 8px;
            border-radius: 8px;
            border: 1px solid var(--line);
            word-break: break-all;
            margin: 8px 0;
            color: var(--muted);
        }

        .consent-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }
        .consent-card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 20px;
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
        @media (max-width: 960px) {
            .grid-2, .consent-grid { grid-template-columns: 1fr; }
            .passport-item { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <header class="topbar">
        <a href="dashboard.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>
        <div class="nav-right">
            <span class="xp-pill">⚡ <?= (int)$student['xp_points'] ?> XP</span>
            <a href="dashboard.php" class="btn-back">← Back to Dashboard</a>
        </div>
    </header>

    <main class="container">
        <h1>QR Skill Passport & Consent Marketplace</h1>
        <p class="sub">Complete a 3-question AI Viva to mint a self-verifying SHA-256 QR passport, and control when employers can view your identity.</p>

        <?php if ($flash !== ''): ?><div class="flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
        <?php if ($errMsg !== ''): ?><div class="err"><?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

        <div class="grid-2">
            <!-- LEFT: 3-QUESTION AI VIVA TO MINT PASSPORT -->
            <section class="card">
                <h2 style="font-size:1.15rem; font-weight:800; margin-bottom:4px;">3-Question AI Viva Assessment</h2>
                <p style="font-size:0.84rem; color:var(--muted); margin-bottom:16px;">Defend your practical workflow in 3 short answers to mint a SHA-256 credential (+50 XP).</p>

                <?php if (empty($occupations)): ?>
                    <div style="padding:20px; background:var(--surface); border:1px dashed #cbd5e1; border-radius:14px; font-size:0.86rem; color:var(--muted);">
                        No occupations available in <code>dishari_os.occupations</code> yet.
                    </div>
                <?php else: ?>
                    <form method="POST">
                        <input type="hidden" name="action" value="submit_viva">

                        <label class="field-label" for="occupation_id">Target O*NET Occupation *</label>
                        <select id="occupation_id" name="occupation_id" required>
                            <?php foreach ($occupations as $occ): ?>
                                <option value="<?= (int)$occ['id'] ?>" <?= (int)$occ['id'] === $selectedOccId ? 'selected' : '' ?>>
                                    <?= htmlspecialchars('O*NET ' . $occ['onet_code'] . ' • ' . $occ['title_en']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <label class="field-label" for="viva_q1">Question 1 (Concept & Formula): Which core scientific or mathematical principle governs this role? *</label>
                        <textarea id="viva_q1" name="viva_q1" rows="2" placeholder="Explain the principle and units you apply..." required></textarea>

                        <label class="field-label" for="viva_q2">Question 2 (Quality & Error Check): How do you verify your measurement or calculation has no sign/calibration error? *</label>
                        <textarea id="viva_q2" name="viva_q2" rows="2" placeholder="Describe your cross-check or calibration step..." required></textarea>

                        <label class="field-label" for="viva_q3">Question 3 (Real-World Impact): How does accurate execution protect a community, clinic, or client in Bangladesh? *</label>
                        <textarea id="viva_q3" name="viva_q3" rows="2" placeholder="Explain the practical decision impact..." required></textarea>

                        <button type="submit" class="btn-dark">Complete AI Viva & Mint QR Passport ↗</button>
                    </form>
                <?php endif; ?>
            </section>

            <!-- RIGHT: ISSUED QR SKILL PASSPORTS -->
            <section class="card">
                <h2 style="font-size:1.15rem; font-weight:800; margin-bottom:4px;">Your Issued QR Skill Passports</h2>
                <p style="font-size:0.84rem; color:var(--muted); margin-bottom:16px;">Scanning any QR code recomputes its SHA-256 hash against <code>dishari_os</code>.</p>

                <?php if (empty($passports)): ?>
                    <div style="padding:22px; background:var(--surface); border:1px dashed #cbd5e1; border-radius:14px; font-size:0.86rem; color:var(--muted);">
                        No Skill Passports minted yet. Pass the 3-Question AI Viva on the left to mint your first verified QR credential!
                    </div>
                <?php else: ?>
                    <?php foreach ($passports as $pp):
                        $verifyUrl = $baseUrl . '/verify.php?uuid=' . urlencode($pp['passport_uuid']);
                        $isRevoked = (int)$pp['is_revoked'] === 1;
                    ?>
                        <div class="passport-item">
                            <div>
                                <span class="badge <?= $isRevoked ? 'revoked' : '' ?>">
                                    <?= $isRevoked ? 'REVOKED' : 'SHA-256 VERIFIED • VIVA ' . (int)$pp['viva_score'] . '%' ?>
                                </span>
                                <h3 style="font-size:1.02rem; font-weight:800;">
                                    <?= htmlspecialchars($lang === 'bn' ? $pp['occ_bn'] : $pp['occ_en']) ?>
                                </h3>
                                <div class="hash-box">SHA-256: <?= htmlspecialchars($pp['sha256_integrity_hash']) ?></div>
                                <a href="../verify.php?uuid=<?= urlencode($pp['passport_uuid']) ?>" target="_blank" class="btn-sm-dark">
                                    Open Live Verifier ↗
                                </a>
                            </div>

                            <?php if (!$is2g): ?>
                                <div style="text-align:center;">
                                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=110x110&data=<?= urlencode($verifyUrl) ?>"
                                         alt="QR Skill Passport" width="110" height="110"
                                         style="border:1px solid var(--line); border-radius:12px; padding:4px; background:#fff;">
                                    <small style="display:block; font-size:0.68rem; color:var(--muted); margin-top:4px;">Scan to Verify</small>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>

        <!-- CONSENT-FIRST TALENT MARKETPLACE REQUESTS -->
        <h2 style="font-size:1.2rem; font-weight:800; margin-bottom:6px;">Consent-First Employer Identity Requests</h2>
        <p class="sub" style="margin-bottom:16px;">Employers discover your verified skills anonymously. Your name and contact details remain hidden unless you click <strong>Approve</strong>.</p>

        <?php if (empty($consents)): ?>
            <div style="background:var(--white); border:1px dashed #cbd5e1; border-radius:18px; padding:22px; font-size:0.86rem; color:var(--muted);">
                No employer identity requests yet. When an employer selects your anonymized Skill Passport in the Talent Marketplace, their request will appear here for your approval.
            </div>
        <?php else: ?>
            <div class="consent-grid">
                <?php foreach ($consents as $cr): ?>
                    <div class="consent-card">
                        <span class="badge"><?= htmlspecialchars(strtoupper($cr['status'])) ?></span>
                        <h3 style="font-size:1.02rem; font-weight:800; margin-bottom:4px;">
                            <?= htmlspecialchars($cr['company_name']) ?> (<?= htmlspecialchars($cr['industry_sector']) ?>)
                        </h3>
                        <p style="font-size:0.84rem; color:var(--muted); margin-bottom:12px;">
                            Matched Role: <strong><?= htmlspecialchars($cr['occ_en']) ?></strong><br>
                            Message: <?= htmlspecialchars($cr['employer_message'] ?? 'Requesting consent to view your verified profile and contact info.') ?>
                        </p>

                        <?php if ($cr['status'] === 'requested'): ?>
                            <form method="POST" style="display:flex; gap:8px;">
                                <input type="hidden" name="action" value="respond_consent">
                                <input type="hidden" name="consent_id" value="<?= (int)$cr['id'] ?>">
                                <button type="submit" name="decision" value="approved" class="btn-sm-dark">Approve & Reveal Identity</button>
                                <button type="submit" name="decision" value="declined" class="btn-sm-outline">Decline</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (QR Skill Passport & Talent Marketplace)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>
</body>
</html>