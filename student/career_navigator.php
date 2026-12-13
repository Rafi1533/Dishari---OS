<?php
// ============================================================================
// DISHARI OS — CAREER NAVIGATOR & SKILLBRIDGE WORK LABS (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$flash  = '';
$errMsg = '';

// Ensure skillbridge_submissions table exists in dishari_os
$pdo->exec("
    CREATE TABLE IF NOT EXISTS skillbridge_submissions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        task_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        submission_text TEXT NOT NULL,
        score_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
        passed TINYINT(1) NOT NULL DEFAULT 0,
        submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB
");

// Fetch Student Profile & Preferences
$stmt = $pdo->prepare("
    SELECT u.full_name, s.xp_points,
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

// ============================================================================
// HANDLE SKILLBRIDGE MICRO-WORK SUBMISSION
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_skillbridge') {
    $taskId   = (int)($_POST['task_id'] ?? 0);
    $workBody = trim($_POST['submission_text'] ?? '');

    $tStmt = $pdo->prepare("SELECT * FROM skillbridge_tasks WHERE id = :tid LIMIT 1");
    $tStmt->execute([':tid' => $taskId]);
    $task = $tStmt->fetch();

    if ($task && mb_strlen($workBody, 'UTF-8') >= 15) {
        // Evaluate submission against rubric keywords / expected output
        $rubricText = mb_strtolower(($task['evaluation_criteria'] ?? $task['expected_output'] ?? $task['title_en']), 'UTF-8');
        $keywords   = array_filter(preg_split('/[\s,.;:()]+/u', $rubricText), fn($w) => mb_strlen($w) >= 4);
        $lowerWork  = mb_strtolower($workBody, 'UTF-8');

        $hits = 0;
        foreach ($keywords as $kw) {
            if (mb_strpos($lowerWork, $kw) !== false) {
                $hits++;
            }
        }
        $lengthBonus = mb_strlen($workBody, 'UTF-8') >= 45 ? 45 : 25;
        $kwScore     = count($keywords) > 0 ? (int)round(($hits / min(count($keywords), 5)) * 55) : 50;
        $score       = min(100, $lengthBonus + $kwScore);
        $passed      = $score >= 60 ? 1 : 0;

        $pdo->beginTransaction();
        $insSub = $pdo->prepare("
            INSERT INTO skillbridge_submissions (task_id, user_id, submission_text, score_percent, passed)
            VALUES (:tid, :uid, :txt, :sc, :ps)
        ");
        $insSub->execute([
            ':tid' => $taskId,
            ':uid' => $userId,
            ':txt' => $workBody,
            ':sc'  => $score,
            ':ps'  => $passed,
        ]);

        if ($passed === 1) {
            $pdo->prepare("UPDATE students SET xp_points = xp_points + 40 WHERE user_id = :uid")
                ->execute([':uid' => $userId]);

            $cid = (int)$task['concept_id'];
            $pdo->prepare("
                INSERT INTO user_concept_mastery (user_id, concept_id, bloom_apply, bloom_analyse, bloom_evaluate, overall_mastery)
                VALUES (:uid, :cid, 30, 25, 20, 25)
                ON DUPLICATE KEY UPDATE
                    bloom_apply     = LEAST(100, bloom_apply + 20),
                    bloom_analyse   = LEAST(100, bloom_analyse + 15),
                    bloom_evaluate  = LEAST(100, bloom_evaluate + 15),
                    overall_mastery = LEAST(100, overall_mastery + 15)
            ")->execute([':uid' => $userId, ':cid' => $cid]);

            $student['xp_points'] += 40;
            $flash = "✓ SkillBridge Lab Passed ({$score}%)! +40 XP awarded. You are now eligible to take the 3-Question AI Viva for this occupation!";
        } else {
            $errMsg = "Score: {$score}% (60% required to pass). Add more specific calculations or technical reasoning and resubmit.";
        }
        $pdo->commit();

        logAudit($pdo, $userId, 'student', 'SKILLBRIDGE_SUBMITTED', 'task:' . $taskId, ['score' => $score, 'passed' => $passed]);
    } else {
        $errMsg = 'Please provide a complete step-by-step work response (at least 15 characters).';
    }
}

// ============================================================================
// FETCH STUDENT MASTERY, O*NET OCCUPATIONS & SKILLBRIDGE LABS FROM dishari_os
// ============================================================================
$mStmt = $pdo->prepare("SELECT concept_id, overall_mastery FROM user_concept_mastery WHERE user_id = :uid");
$mStmt->execute([':uid' => $userId]);
$masteryMap = [];
foreach ($mStmt->fetchAll() as $mr) {
    $masteryMap[(int)$mr['concept_id']] = (int)$mr['overall_mastery'];
}

$occupations = $pdo->query("SELECT * FROM occupations ORDER BY id ASC")->fetchAll();
$skillMaps   = $pdo->query("
    SELECT osm.*, c.title_en AS concept_en, c.title_bn AS concept_bn, s.code AS subject_code
    FROM occupation_skill_map osm
    JOIN curriculum_concepts c ON c.id = osm.concept_id
    JOIN subjects s ON s.id = c.subject_id
")->fetchAll();

$skillsByOcc = [];
foreach ($skillMaps as $sm) {
    $skillsByOcc[(int)$sm['occupation_id']][] = $sm;
}

$careerCards = [];
foreach ($occupations as $occ) {
    $oid    = (int)$occ['id'];
    $reqs   = $skillsByOcc[$oid] ?? [];
    $wTotal = 0.0;
    $wScore = 0.0;
    $gapLabel = 'All mapped skills complete';
    $gapSubject = '';
    $maxGap = 0;

    foreach ($reqs as $r) {
        $cid   = (int)$r['concept_id'];
        $reqM  = max(1, (int)$r['required_mastery']);
        $w     = (float)$r['weight'];
        $currM = $masteryMap[$cid] ?? 0;

        $wScore += min(1.0, $currM / $reqM) * $w;
        $wTotal += $w;

        $delta = $reqM - $currM;
        if ($delta > $maxGap) {
            $maxGap     = $delta;
            $gapLabel   = ($lang === 'bn' && !empty($r['skill_label_bn']) ? $r['skill_label_bn'] : $r['skill_label_en']) . " ({$currM}% / {$reqM}%)";
            $gapSubject = $r['subject_code'];
        }
    }

    $readiness = $wTotal > 0 ? (int)round(($wScore / $wTotal) * 100) : 0;
    $careerCards[] = [
        'occ'         => $occ,
        'readiness'   => $readiness,
        'gap_label'   => $gapLabel,
        'gap_subject' => $gapSubject,
        'has_gap'     => ($maxGap > 0),
    ];
}

// Fetch SkillBridge Tasks + Student's Best Score per Task
$tasks = $pdo->query("
    SELECT st.*, o.title_en AS occ_en, o.title_bn AS occ_bn, o.onet_code,
           c.title_en AS concept_en, s.code AS subject_code
    FROM skillbridge_tasks st
    JOIN occupations o ON o.id = st.occupation_id
    JOIN curriculum_concepts c ON c.id = st.concept_id
    JOIN subjects s ON s.id = c.subject_id
    ORDER BY st.id ASC
")->fetchAll();

$subStmt = $pdo->prepare("
    SELECT task_id, MAX(score_percent) AS best_score, MAX(passed) AS is_passed
    FROM skillbridge_submissions
    WHERE user_id = :uid
    GROUP BY task_id
");
$subStmt->execute([':uid' => $userId]);
$mySubs = [];
foreach ($subStmt->fetchAll() as $sr) {
    $mySubs[(int)$sr['task_id']] = $sr;
}
?>
<!DOCTYPE html>
<html lang="<?= $lang === 'bn' ? 'bn' : 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Career Navigator & SkillBridge — Dishari OS | Zero Core</title>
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

        .sec-title {
            font-size: 0.8rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 14px;
        }

        .cards-3 {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 34px;
        }
        .cards-2 {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }
        .card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 22px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            background: var(--emerald-soft);
            color: #047857;
            margin-bottom: 10px;
        }
        .bar-bg {
            height: 9px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
            margin: 10px 0;
        }
        .bar-fill { height: 100%; background: var(--emerald); }

        .gap-box {
            margin-top: 12px;
            padding: 10px 12px;
            border-radius: 12px;
            background: #fffbeb;
            border: 1px solid #fde68a;
            font-size: 0.8rem;
            color: #92400e;
        }
        .gap-box.ready {
            background: var(--emerald-soft);
            border-color: #a7f3d0;
            color: #065f46;
        }

        textarea {
            width: 100%;
            padding: 11px 13px;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            font-family: inherit;
            font-size: 0.88rem;
            margin: 12px 0;
        }
        .btn-dark {
            display: inline-block;
            width: 100%;
            text-align: center;
            text-decoration: none;
            padding: 11px 16px;
            border: none;
            border-radius: 12px;
            background: var(--ink);
            color: var(--white);
            font-weight: 700;
            font-size: 0.85rem;
            cursor: pointer;
        }
        .btn-outline {
            display: inline-block;
            margin-top: 8px;
            text-decoration: none;
            padding: 7px 12px;
            border-radius: 999px;
            border: 1px solid var(--ink);
            color: var(--ink);
            font-size: 0.76rem;
            font-weight: 700;
        }
        .empty-state {
            background: var(--white);
            border: 1px dashed #cbd5e1;
            border-radius: 18px;
            padding: 24px;
            font-size: 0.88rem;
            color: var(--muted);
            margin-bottom: 28px;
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
            .cards-3, .cards-2 { grid-template-columns: 1fr; }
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
        <h1>Career Navigator & SkillBridge Labs</h1>
        <p class="sub">Maps your NCTB mastery to O*NET occupations in Bangladesh, highlights your biggest skill gap, and lets you prove skills in short work tasks.</p>

        <?php if ($flash !== ''): ?><div class="flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
        <?php if ($errMsg !== ''): ?><div class="err"><?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

        <!-- PART 1: O*NET CAREER NAVIGATOR -->
        <div class="sec-title">1. O*NET Occupation & Skill Graph Matches</div>
        <?php if (empty($careerCards)): ?>
            <div class="empty-state">
                No occupations added in <code>dishari_os.occupations</code> yet. Once occupations are configured, your readiness scores and skill gaps appear here automatically.
            </div>
        <?php else: ?>
            <div class="cards-3">
                <?php foreach ($careerCards as $cc): $occ = $cc['occ']; ?>
                    <div class="card">
                        <div>
                            <span class="badge">O*NET <?= htmlspecialchars($occ['onet_code']) ?> • <?= htmlspecialchars(strtoupper($occ['local_demand_bd'])) ?> DEMAND</span>
                            <h2 style="font-size:1.08rem; font-weight:800; margin-bottom:6px;">
                                <?= htmlspecialchars($lang === 'bn' ? $occ['title_bn'] : $occ['title_en']) ?>
                            </h2>
                            <p style="font-size:0.84rem; color:var(--muted); line-height:1.5; margin-bottom:10px;">
                                <?= htmlspecialchars($lang === 'bn' ? $occ['description_bn'] : $occ['description_en']) ?>
                            </p>
                            <small style="display:block; font-weight:700;">Avg Salary (BD): <?= htmlspecialchars($occ['avg_salary_bdt']) ?></small>

                            <div class="bar-bg"><div class="bar-fill" style="width:<?= (int)$cc['readiness'] ?>%;"></div></div>
                            <strong style="font-size:0.86rem;"><?= (int)$cc['readiness'] ?>% Concept Readiness</strong>

                            <div class="gap-box <?= !$cc['has_gap'] ? 'ready' : '' ?>">
                                <strong><?= $cc['has_gap'] ? 'Biggest Skill Gap:' : 'Status:' ?></strong>
                                <?= htmlspecialchars($cc['gap_label']) ?>
                                <?php if ($cc['has_gap'] && $cc['gap_subject'] !== ''): ?>
                                    <br><a href="quests.php?subject=<?= urlencode($cc['gap_subject']) ?>" class="btn-outline">Close Gap in Quests ↗</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- PART 2: SKILLBRIDGE "DAY IN THE LIFE" WORK SIMULATIONS -->
        <div class="sec-title">2. SkillBridge Micro-Work Simulations (Unlocks QR Skill Passport)</div>
        <?php if (empty($tasks)): ?>
            <div class="empty-state">
                No SkillBridge tasks configured in <code>dishari_os.skillbridge_tasks</code> yet.
            </div>
        <?php else: ?>
            <div class="cards-2">
                <?php foreach ($tasks as $tk):
                    $tid    = (int)$tk['id'];
                    $subRow = $mySubs[$tid] ?? null;
                ?>
                    <div class="card">
                        <div>
                            <span class="badge">
                                <?= (int)$tk['duration_minutes'] ?> MIN LAB • <?= htmlspecialchars($tk['occ_en']) ?>
                                <?= ($subRow && (int)$subRow['is_passed'] === 1) ? ' • PASSED (' . (int)$subRow['best_score'] . '%)' : '' ?>
                            </span>
                            <h3 style="font-size:1.06rem; font-weight:800; margin-bottom:6px;">
                                <?= htmlspecialchars($lang === 'bn' ? $tk['title_bn'] : $tk['title_en']) ?>
                            </h3>
                            <p style="font-size:0.86rem; color:var(--muted); line-height:1.55;">
                                <?= htmlspecialchars($lang === 'bn' ? $tk['scenario_bn'] : $tk['scenario_en']) ?>
                            </p>
                        </div>

                        <form method="POST">
                            <input type="hidden" name="action" value="submit_skillbridge">
                            <input type="hidden" name="task_id" value="<?= $tid ?>">
                            <textarea name="submission_text" rows="4" placeholder="Write your step-by-step analysis, calculation, or lab decision..." required></textarea>
                            <button type="submit" class="btn-dark">Submit Work Output (+40 XP) ↗</button>
                        </form>

                        <?php if ($subRow && (int)$subRow['is_passed'] === 1): ?>
                            <a href="skill_passport.php?occupation_id=<?= (int)$tk['occupation_id'] ?>" class="btn-outline" style="text-align:center; margin-top:10px;">
                                Proceed to 3-Question AI Viva & QR Passport ↗
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (Career Navigator & SkillBridge)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>
</body>
</html>