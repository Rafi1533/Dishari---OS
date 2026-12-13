<?php
// ============================================================================
// DISHARI OS — PUBLIC SELF-VERIFYING QR SKILL PASSPORT ENDPOINT (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/config/db.php';

$uuid = trim($_GET['uuid'] ?? '');
$passport = null;
$hashValid = false;

if ($uuid !== '') {
    $stmt = $pdo->prepare("
        SELECT sp.*, u.full_name, s.institution_name, s.class_level,
               o.title_en AS occ_en, o.title_bn AS occ_bn, o.onet_code
        FROM skill_passports sp
        JOIN users u ON u.id = sp.user_id
        JOIN students s ON s.user_id = sp.user_id
        JOIN occupations o ON o.id = sp.occupation_id
        WHERE sp.passport_uuid = :uuid
        LIMIT 1
    ");
    $stmt->execute([':uuid' => $uuid]);
    $passport = $stmt->fetch();

    if ($passport) {
        // Recompute SHA-256 Integrity Hash live to detect any tampering
        $canonical = $passport['passport_uuid'] . '|' .
                     (int)$passport['user_id'] . '|' .
                     (int)$passport['occupation_id'] . '|' .
                     (int)$passport['viva_score'] . '|' .
                     $passport['verified_skills_json'];
        $recomputed = hash('sha256', $canonical);
        $hashValid  = hash_equals($passport['sha256_integrity_hash'], $recomputed) && ((int)$passport['is_revoked'] === 0);

        logAudit($pdo, null, 'employer', 'QR_PASSPORT_SCANNED', 'passport:' . $uuid, ['valid' => $hashValid]);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR Skill Passport Verifier — Dishari OS | Zero Core</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
    <style>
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
        .box {
            max-width: 620px;
            width: 100%;
            margin: auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            padding: 32px;
        }
        .status {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 800;
            margin-bottom: 14px;
        }
        .status.ok { background: #ecfdf5; color: #047857; }
        .status.bad { background: #fef2f2; color: #991b1b; }
        h1 { font-family: 'Syne', sans-serif; font-size: 1.7rem; margin-bottom: 8px; }
        .row { padding: 12px 0; border-bottom: 1px solid #e2e8f0; font-size: 0.9rem; }
        .row span { display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase; }
        .hash { font-family: monospace; font-size: 0.76rem; word-break: break-all; background: #f8fafc; padding: 10px; border-radius: 10px; margin-top: 6px; }
    </style>
</head>
<body>
    <div class="box">
        <?php if (!$passport): ?>
            <span class="status bad">✕ PASSPORT NOT FOUND</span>
            <h1>Invalid QR Credential</h1>
            <p style="color:#64748b; font-size:0.9rem;">No Skill Passport matching this UUID exists in <strong>dishari_os</strong>.</p>
        <?php else: ?>
            <span class="status <?= $hashValid ? 'ok' : 'bad' ?>">
                <?= $hashValid ? '✓ SHA-256 CRYPTOGRAPHICALLY VERIFIED' : '✕ TAMPERED OR REVOKED CREDENTIAL' ?>
            </span>
            <h1><?= htmlspecialchars($passport['occ_en']) ?></h1>
            <p style="color:#64748b; font-size:0.88rem; margin-bottom:18px;">O*NET Code: <?= htmlspecialchars($passport['onet_code']) ?></p>

            <div class="row"><span>Credential Holder</span><strong><?= htmlspecialchars($passport['full_name']) ?></strong> (<?= htmlspecialchars($passport['institution_name']) ?>)</div>
            <div class="row"><span>3-Question AI Viva Score</span><strong><?= (int)$passport['viva_score'] ?> / 100</strong></div>
            <div class="row"><span>Issued Timestamp</span><strong><?= htmlspecialchars($passport['issued_at']) ?></strong></div>
            <div class="row" style="border:none;">
                <span>Recomputed SHA-256 Integrity Hash</span>
                <div class="hash"><?= htmlspecialchars($passport['sha256_integrity_hash']) ?></div>
            </div>
        <?php endif; ?>
    </div>
    <p style="text-align:center; font-size:0.8rem; color:#64748b; margin-top:24px;">
        <strong>Dishari OS</strong> • Developed by <strong>Zero Core</strong>
    </p>
</body>
</html>