<?php
// ============================================================================
// DISHARI OS — 4-PART LEARNING QUESTS & CO-OP LEAGUES (dishari_os)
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

// Ensure Co-op League tables exist in dishari_os
$pdo->exec("
    CREATE TABLE IF NOT EXISTS coop_leagues (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        invite_code VARCHAR(12) NOT NULL UNIQUE,
        league_name VARCHAR(120) NOT NULL,
        boss_title VARCHAR(150) NOT NULL,
        boss_hp_total INT UNSIGNED NOT NULL DEFAULT 300,
        boss_hp_remaining INT UNSIGNED NOT NULL DEFAULT 300,
        status ENUM('active', 'defeated') NOT NULL DEFAULT 'active',
        created_by INT UNSIGNED NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB
");
$pdo->exec("
    CREATE TABLE IF NOT EXISTS coop_league_members (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        league_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        xp_contributed INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY uq_league_user (league_id, user_id)
    ) ENGINE=InnoDB
");
$pdo->exec("
    CREATE TABLE IF NOT EXISTS coop_league_events (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        league_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        event_type VARCHAR(40) NOT NULL,
        damage_dealt INT UNSIGNED NOT NULL DEFAULT 0,
        message VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB
");

// Fetch Student Profile & Preferences
$stmt = $pdo->prepare("
    SELECT u.full_name, s.xp_points, s.streak_days,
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
// HANDLE POST ACTIONS: SUBMIT QUEST, CREATE CO-OP LEAGUE, JOIN CO-OP LEAGUE
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Submit Quest Activity Answer
    if ($action === 'submit_quest') {
        $questId   = (int)($_POST['quest_id'] ?? 0);
        $answerRaw = trim($_POST['student_answer'] ?? '');

        $qStmt = $pdo->prepare("SELECT * FROM quest_activities WHERE id = :qid LIMIT 1");
        $qStmt->execute([':qid' => $questId]);
        $quest = $qStmt->fetch();

        if ($quest && $answerRaw !== '') {
            $isCorrect   = (mb_strtolower($answerRaw, 'UTF-8') === mb_strtolower(trim($quest['correct_answer']), 'UTF-8'));
            $bloomCol    = 'bloom_' . $quest['bloom_level'];
            $allowedCols = ['bloom_remember', 'bloom_understand', 'bloom_apply', 'bloom_analyse', 'bloom_evaluate', 'bloom_create'];
            $cid         = (int)$quest['concept_id'];

            if ($isCorrect && in_array($bloomCol, $allowedCols, true)) {
                $xp = (int)$quest['xp_reward'];

                $pdo->prepare("UPDATE students SET xp_points = xp_points + :xp WHERE user_id = :uid")
                    ->execute([':xp' => $xp, ':uid' => $userId]);

                // Update Bloom Mastery & rasch_ability in user_concept_mastery
                $pdo->prepare("
                    INSERT INTO user_concept_mastery (user_id, concept_id, {$bloomCol}, overall_mastery, rasch_ability)
                    VALUES (:uid, :cid, 25, 20, 0.25)
                    ON DUPLICATE KEY UPDATE
                        {$bloomCol} = LEAST(100, {$bloomCol} + 18),
                        overall_mastery = LEAST(100, overall_mastery + 12),
                        rasch_ability = LEAST(3.00, rasch_ability + 0.18)
                ")->execute([':uid' => $userId, ':cid' => $cid]);

                // Deal Boss Damage if student is in an active Co-op League
                $lgStmt = $pdo->prepare("
                    SELECT l.id, l.boss_hp_remaining
                    FROM coop_leagues l
                    JOIN coop_league_members m ON m.league_id = l.id
                    WHERE m.user_id = :uid AND l.status = 'active'
                    ORDER BY l.id DESC LIMIT 1
                ");
                $lgStmt->execute([':uid' => $userId]);
                $activeLeague = $lgStmt->fetch();

                $bossNote = '';
                if ($activeLeague) {
                    $dmg   = max(15, $xp);
                    $newHp = max(0, (int)$activeLeague['boss_hp_remaining'] - $dmg);
                    $newSt = $newHp === 0 ? 'defeated' : 'active';

                    $pdo->prepare("UPDATE coop_leagues SET boss_hp_remaining = :hp, status = :st WHERE id = :lid")
                        ->execute([':hp' => $newHp, ':st' => $newSt, ':lid' => (int)$activeLeague['id']]);

                    $pdo->prepare("UPDATE coop_league_members SET xp_contributed = xp_contributed + :xp WHERE league_id = :lid AND user_id = :uid")
                        ->execute([':xp' => $xp, ':lid' => (int)$activeLeague['id'], ':uid' => $userId]);

                    $pdo->prepare("
                        INSERT INTO coop_league_events (league_id, user_id, event_type, damage_dealt, message)
                        VALUES (:lid, :uid, 'boss_hit', :dmg, :msg)
                    ")->execute([
                        ':lid' => (int)$activeLeague['id'],
                        ':uid' => $userId,
                        ':dmg' => $dmg,
                        ':msg' => $student['full_name'] . " solved a quest and dealt {$dmg} HP damage!"
                    ]);
                    $bossNote = " + Dealt {$dmg} HP Co-op Boss damage!";
                }

                logAudit($pdo, $userId, 'student', 'QUEST_SOLVED', 'quest:' . $questId, ['xp' => $xp]);
                $student['xp_points'] += $xp;
                $flash = "✓ Correct! +{$xp} XP awarded and Bloom '{$quest['bloom_level']}' mastery updated.{$bossNote}";
            } else {
                $pdo->prepare("
                    UPDATE user_concept_mastery
                    SET rasch_ability = GREATEST(-3.00, rasch_ability - 0.10)
                    WHERE user_id = :uid AND concept_id = :cid
                ")->execute([':uid' => $userId, ':cid' => $cid]);

                $exp = $lang === 'bn' ? $quest['explanation_bn'] : $quest['explanation_en'];
                $errMsg = "✕ Not quite right. Textbook Explanation: " . $exp;
            }
        }
    }

    // 2. Create a Co-op Boss League
    if ($action === 'create_league') {
        $leagueName = trim($_POST['league_name'] ?? '');
        $bossTitle  = trim($_POST['boss_title'] ?? '');
        if ($leagueName !== '' && $bossTitle !== '') {
            $inviteCode = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
            $pdo->beginTransaction();
            $insL = $pdo->prepare("
                INSERT INTO coop_leagues (invite_code, league_name, boss_title, boss_hp_total, boss_hp_remaining, created_by)
                VALUES (:code, :lname, :btitle, 300, 300, :uid)
            ");
            $insL->execute([':code' => $inviteCode, ':lname' => $leagueName, ':btitle' => $bossTitle, ':uid' => $userId]);
            $leagueId = (int)$pdo->lastInsertId();

            $pdo->prepare("INSERT INTO coop_league_members (league_id, user_id, xp_contributed) VALUES (:lid, :uid, 0)")
                ->execute([':lid' => $leagueId, ':uid' => $userId]);
            $pdo->commit();

            $flash = "✓ Co-op League '{$leagueName}' created! Share Invite Code: {$inviteCode}";
        }
    }

    // 3. Join Existing Co-op League via Invite Code
    if ($action === 'join_league') {
        $code = strtoupper(trim($_POST['invite_code'] ?? ''));
        $fStmt = $pdo->prepare("SELECT id, league_name FROM coop_leagues WHERE invite_code = :code AND status = 'active' LIMIT 1");
        $fStmt->execute([':code' => $code]);
        $foundLeague = $fStmt->fetch();

        if ($foundLeague) {
            $pdo->prepare("
                INSERT IGNORE INTO coop_league_members (league_id, user_id, xp_contributed)
                VALUES (:lid, :uid, 0)
            ")->execute([':lid' => (int)$foundLeague['id'], ':uid' => $userId]);
            $flash = "✓ Joined Co-op League: " . $foundLeague['league_name'];
        } else {
            $errMsg = "✕ Invalid or inactive Co-op invite code.";
        }
    }
}

// ============================================================================
// QUERY LIVE SUBJECTS, QUESTS (q.quest_stage), AND CO-OP LEAGUES FROM dishari_os
// ============================================================================
$subjects = $pdo->query("SELECT id, code, title_en, title_bn FROM subjects ORDER BY id ASC")->fetchAll();
$selectedSub = isset($_GET['subject']) ? trim($_GET['subject']) : '';

if ($selectedSub !== '') {
    $qStmt = $pdo->prepare("
        SELECT q.*, c.title_en AS concept_en, c.title_bn AS concept_bn, c.chapter_ref,
               s.code AS subject_code, s.title_en AS subject_en
        FROM quest_activities q
        JOIN curriculum_concepts c ON c.id = q.concept_id
        JOIN subjects s ON s.id = c.subject_id
        WHERE s.code = :scode
        ORDER BY FIELD(q.quest_stage, 'concept_sandbox', 'adaptive_sprint', 'real_world_challenge', 'coop_boss'), q.id ASC
    ");
    $qStmt->execute([':scode' => $selectedSub]);
    $quests = $qStmt->fetchAll();
} else {
    $quests = $pdo->query("
        SELECT q.*, c.title_en AS concept_en, c.title_bn AS concept_bn, c.chapter_ref,
               s.code AS subject_code, s.title_en AS subject_en
        FROM quest_activities q
        JOIN curriculum_concepts c ON c.id = q.concept_id
        JOIN subjects s ON s.id = c.subject_id
        ORDER BY FIELD(q.quest_stage, 'concept_sandbox', 'adaptive_sprint', 'real_world_challenge', 'coop_boss'), q.id ASC
    ")->fetchAll();
}

// Group Quests into the 4 Learning Quest Stages using q.quest_stage
$stages = [
    'concept_sandbox'      => ['title' => '1. Concept Sandbox',         'desc' => 'Build foundational intuition with guided textbook scenarios.', 'items' => []],
    'adaptive_sprint'      => ['title' => '2. Adaptive Practice Sprint', 'desc' => 'Rasch-calibrated drills that adapt to your mastery level.',   'items' => []],
    'real_world_challenge' => ['title' => '3. Real-World Challenge',     'desc' => 'Apply NCTB concepts to practical Bangladesh problem cases.',  'items' => []],
    'coop_boss'            => ['title' => '4. Co-op Boss Battles',       'desc' => 'Solve multi-step boss problems to deal HP damage with peers.','items' => []],
];
foreach ($quests as $q) {
    $type = $q['quest_stage'];
    if (isset($stages[$type])) {
        $stages[$type]['items'][] = $q;
    }
}

// Fetch Student's Active Co-op League & Members
$myLeagueStmt = $pdo->prepare("
    SELECT l.*
    FROM coop_leagues l
    JOIN coop_league_members m ON m.league_id = l.id
    WHERE m.user_id = :uid
    ORDER BY l.id DESC LIMIT 1
");
$myLeagueStmt->execute([':uid' => $userId]);
$myLeague = $myLeagueStmt->fetch();

$leagueMembers = [];
if ($myLeague) {
    $memStmt = $pdo->prepare("
        SELECT u.full_name, m.xp_contributed
        FROM coop_league_members m
        JOIN users u ON u.id = m.user_id
        WHERE m.league_id = :lid
        ORDER BY m.xp_contributed DESC
    ");
    $memStmt->execute([':lid' => (int)$myLeague['id']]);
    $leagueMembers = $memStmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="<?= $lang === 'bn' ? 'bn' : 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>4-Part Learning Quests — Dishari OS | Zero Core</title>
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

        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 18px 0 26px;
        }
        .filter-pill {
            text-decoration: none;
            padding: 8px 15px;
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

        .coop-box {
            background: var(--white);
            border: 1.5px solid var(--line);
            border-radius: 20px;
            padding: 22px 26px;
            margin-bottom: 28px;
        }
        .coop-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
            margin-top: 14px;
        }
        .hp-bar {
            height: 12px;
            background: #fee2e2;
            border-radius: 999px;
            overflow: hidden;
            margin: 10px 0;
        }
        .hp-fill { height: 100%; background: #ef4444; }

        .stage-block { margin-bottom: 30px; }
        .stage-head { margin-bottom: 14px; }
        .stage-head h2 {
            font-family: <?= $is2g ? "system-ui, sans-serif" : "'Syne', sans-serif" ?>;
            font-size: 1.25rem;
            font-weight: 800;
        }
        .stage-head p { font-size: 0.85rem; color: var(--muted); }

        .quest-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
        }
        .q-card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .q-tag {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
            background: var(--emerald-soft);
            color: #047857;
            margin-bottom: 10px;
        }
        .q-card h3 { font-size: 0.96rem; font-weight: 700; margin-bottom: 6px; }
        .q-prompt { font-size: 0.88rem; line-height: 1.5; margin-bottom: 14px; color: var(--ink); }

        .opt-label {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 11px;
            border: 1px solid var(--line);
            border-radius: 10px;
            font-size: 0.84rem;
            margin-bottom: 7px;
            cursor: pointer;
        }
        .opt-label:hover { background: var(--surface); }

        input[type="text"] {
            width: 100%;
            padding: 10px 12px;
            border: 1.5px solid var(--line);
            border-radius: 10px;
            font-family: inherit;
            font-size: 0.88rem;
            margin-bottom: 10px;
        }
        .btn-dark {
            width: 100%;
            padding: 11px 16px;
            border: none;
            border-radius: 10px;
            background: var(--ink);
            color: var(--white);
            font-weight: 700;
            font-size: 0.84rem;
            cursor: pointer;
        }
        .empty-box {
            background: var(--white);
            border: 1px dashed #cbd5e1;
            border-radius: 16px;
            padding: 22px;
            font-size: 0.86rem;
            color: var(--muted);
        }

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
            .quest-grid { grid-template-columns: 1fr; }
            .coop-grid { grid-template-columns: 1fr; }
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
        <h1 style="font-size:1.75rem; font-weight:800;">4-Part Learning Quests</h1>
        <p style="color:var(--muted); font-size:0.9rem;">All quests are pulled live from <code>dishari_os.quest_activities</code> (including Teacher Co-Pilot published questions).</p>

        <div class="filter-bar">
            <a href="quests.php" class="filter-pill <?= $selectedSub === '' ? 'active' : '' ?>">All Subjects</a>
            <?php foreach ($subjects as $sub): ?>
                <a href="quests.php?subject=<?= urlencode($sub['code']) ?>"
                   class="filter-pill <?= $selectedSub === $sub['code'] ? 'active' : '' ?>">
                    <?= htmlspecialchars($lang === 'bn' ? $sub['title_bn'] : $sub['title_en']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($flash !== ''): ?><div class="flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
        <?php if ($errMsg !== ''): ?><div class="err"><?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

        <section class="coop-box">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                <div>
                    <strong style="font-size:1.05rem;">⚔️ Co-op Study League & Boss Battle</strong>
                    <p style="font-size:0.83rem; color:var(--muted);">Team up with classmates using a 6-character invite code—every solved quest damages the shared Boss HP!</p>
                </div>
                <?php if ($myLeague): ?>
                    <span class="q-tag" style="margin:0;">Invite Code: <strong><?= htmlspecialchars($myLeague['invite_code']) ?></strong></span>
                <?php endif; ?>
            </div>

            <?php if ($myLeague): ?>
                <?php
                    $hpTotal = max(1, (int)$myLeague['boss_hp_total']);
                    $hpRem   = (int)$myLeague['boss_hp_remaining'];
                    $hpPct   = (int)round(($hpRem / $hpTotal) * 100);
                ?>
                <div style="margin-top:14px; padding:14px; background:var(--surface); border-radius:14px; border:1px solid var(--line);">
                    <div style="display:flex; justify-content:space-between; font-size:0.86rem; font-weight:700;">
                        <span>League: <?= htmlspecialchars($myLeague['league_name']) ?> • Boss: <?= htmlspecialchars($myLeague['boss_title']) ?></span>
                        <span><?= $hpRem ?> / <?= $hpTotal ?> HP (<?= strtoupper($myLeague['status']) ?>)</span>
                    </div>
                    <div class="hp-bar"><div class="hp-fill" style="width:<?= $hpPct ?>%;"></div></div>
                    <div style="font-size:0.8rem; color:var(--muted);">
                        Squad Contributors:
                        <?php foreach ($leagueMembers as $lm): ?>
                            <strong style="color:var(--ink);"><?= htmlspecialchars($lm['full_name']) ?></strong> (<?= (int)$lm['xp_contributed'] ?> XP) &nbsp;
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="coop-grid">
                    <form method="POST" style="background:var(--surface); padding:14px; border-radius:14px; border:1px solid var(--line);">
                        <input type="hidden" name="action" value="create_league">
                        <strong style="display:block; font-size:0.84rem; margin-bottom:8px;">Create a Co-op League</strong>
                        <input type="text" name="league_name" placeholder="Squad Name (e.g., Rangpur HSC Squad)" required>
                        <input type="text" name="boss_title" placeholder="Boss Challenge (e.g., Vector & Newton Guardian)" required>
                        <button type="submit" class="btn-dark">Create League & Get Code</button>
                    </form>
                    <form method="POST" style="background:var(--surface); padding:14px; border-radius:14px; border:1px solid var(--line);">
                        <input type="hidden" name="action" value="join_league">
                        <strong style="display:block; font-size:0.84rem; margin-bottom:8px;">Join Friend's League</strong>
                        <input type="text" name="invite_code" placeholder="Enter 6-character code (e.g., A1B2C3)" maxlength="10" required>
                        <button type="submit" class="btn-dark">Join Squad</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <?php foreach ($stages as $stageKey => $stage): ?>
            <section class="stage-block">
                <div class="stage-head">
                    <h2><?= htmlspecialchars($stage['title']) ?></h2>
                    <p><?= htmlspecialchars($stage['desc']) ?></p>
                </div>

                <?php if (empty($stage['items'])): ?>
                    <div class="empty-box">
                        No quests in <strong><?= htmlspecialchars($stage['title']) ?></strong> for this filter yet.
                        Teachers can publish new questions directly from the Teacher Co-Pilot Builder!
                    </div>
                <?php else: ?>
                    <div class="quest-grid">
                        <?php foreach ($stage['items'] as $q): ?>
                            <?php $options = !empty($q['options_json']) ? json_decode($q['options_json'], true) : null; ?>
                            <div class="q-card">
                                <div>
                                    <span class="q-tag">
                                        <?= htmlspecialchars($q['subject_code']) ?> • <?= htmlspecialchars(strtoupper($q['bloom_level'])) ?> (+<?= (int)$q['xp_reward'] ?> XP)
                                    </span>
                                    <h3><?= htmlspecialchars($lang === 'bn' ? $q['concept_bn'] : $q['concept_en']) ?></h3>
                                    <p class="q-prompt">
                                        <?= htmlspecialchars($lang === 'bn' ? $q['prompt_bn'] : $q['prompt_en']) ?>
                                    </p>
                                </div>

                                <form method="POST">
                                    <input type="hidden" name="action" value="submit_quest">
                                    <input type="hidden" name="quest_id" value="<?= (int)$q['id'] ?>">

                                    <?php if (is_array($options) && !empty($options)): ?>
                                        <?php foreach ($options as $opt): ?>
                                            <label class="opt-label">
                                                <input type="radio" name="student_answer" value="<?= htmlspecialchars($opt) ?>" required>
                                                <span><?= htmlspecialchars($opt) ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <input type="text" name="student_answer" placeholder="Write your exact answer..." required>
                                    <?php endif; ?>

                                    <button type="submit" class="btn-dark">Submit Answer ↗</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (4-Part Learning Quests)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>
</body>
</html>