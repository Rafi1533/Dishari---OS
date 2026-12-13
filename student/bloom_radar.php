<?php
// ============================================================================
// DISHARI OS — 6-LEVEL BLOOM'S TAXONOMY MASTERY RADAR (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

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

// Fetch All Subjects for Filter Bar
$subjects    = $pdo->query("SELECT id, code, title_en, title_bn FROM subjects ORDER BY id ASC")->fetchAll();
$selectedSub = isset($_GET['subject']) ? trim($_GET['subject']) : '';

// Query All Concepts Joined with Student's Live Mastery in dishari_os
$sql = "
    SELECT c.id AS concept_id, c.concept_code, c.chapter_ref, c.title_en, c.title_bn,
           s.code AS subject_code, s.title_en AS subject_en, s.title_bn AS subject_bn,
           COALESCE(m.bloom_remember, 0)   AS bloom_remember,
           COALESCE(m.bloom_understand, 0) AS bloom_understand,
           COALESCE(m.bloom_apply, 0)      AS bloom_apply,
           COALESCE(m.bloom_analyse, 0)    AS bloom_analyse,
           COALESCE(m.bloom_evaluate, 0)   AS bloom_evaluate,
           COALESCE(m.bloom_create, 0)     AS bloom_create,
           COALESCE(m.overall_mastery, 0)  AS overall_mastery,
           COALESCE(m.rasch_ability, 0.00) AS rasch_ability
    FROM curriculum_concepts c
    JOIN subjects s ON s.id = c.subject_id
    LEFT JOIN user_concept_mastery m ON m.concept_id = c.id AND m.user_id = :uid
";
$params = [':uid' => $userId];
if ($selectedSub !== '') {
    $sql .= " WHERE s.code = :scode";
    $params[':scode'] = $selectedSub;
}
$sql .= " ORDER BY s.id ASC, c.id ASC";

$cStmt = $pdo->prepare($sql);
$cStmt->execute($params);
$rows = $cStmt->fetchAll();

// Compute Aggregate 6-Level Bloom Averages
$bloomTotals = [
    'Remember'   => 0,
    'Understand' => 0,
    'Apply'      => 0,
    'Analyse'    => 0,
    'Evaluate'   => 0,
    'Create'     => 0,
];
$overallSum = 0;
$raschSum   = 0.0;
$count      = count($rows);

foreach ($rows as $r) {
    $bloomTotals['Remember']   += (int)$r['bloom_remember'];
    $bloomTotals['Understand'] += (int)$r['bloom_understand'];
    $bloomTotals['Apply']      += (int)$r['bloom_apply'];
    $bloomTotals['Analyse']    += (int)$r['bloom_analyse'];
    $bloomTotals['Evaluate']   += (int)$r['bloom_evaluate'];
    $bloomTotals['Create']     += (int)$r['bloom_create'];
    $overallSum                += (int)$r['overall_mastery'];
    $raschSum                  += (float)$r['rasch_ability'];
}

$bloomAverages = [];
foreach ($bloomTotals as $tier => $sum) {
    $bloomAverages[$tier] = $count > 0 ? (int)round($sum / $count) : 0;
}
$avgOverall = $count > 0 ? (int)round($overallSum / $count) : 0;
$avgRasch   = $count > 0 ? number_format($raschSum / $count, 2) : '0.00';

// Identify Lowest Bloom Tier (Growth Focus Area)
$weakestTier  = 'Remember';
$weakestScore = 101;
foreach ($bloomAverages as $tier => $val) {
    if ($val < $weakestScore) {
        $weakestScore = $val;
        $weakestTier  = $tier;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= $lang === 'bn' ? 'bn' : 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bloom’s Mastery Radar — Dishari OS | Zero Core</title>
    <?php if (!$is2g): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        .sub { color: var(--muted); font-size: 0.9rem; margin-top: 4px; }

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

        .radar-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 22px;
            margin-bottom: 28px;
        }
        .card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 24px;
        }
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 18px;
        }
        .mini-stat {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 12px 14px;
        }
        .mini-stat span { display: block; font-size: 0.72rem; font-weight: 700; color: var(--muted); text-transform: uppercase; }
        .mini-stat strong { font-size: 1.25rem; font-weight: 800; color: var(--ink); }

        .tier-row { margin-bottom: 12px; }
        .tier-label {
            display: flex;
            justify-content: space-between;
            font-size: 0.84rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        .bar-bg {
            height: 10px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
        }
        .bar-fill {
            height: 100%;
            background: var(--emerald);
            border-radius: 999px;
        }

        .table-wrap {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 24px;
            overflow-x: auto;
        }
        table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
        th, td { text-align: left; padding: 12px 10px; border-bottom: 1px solid var(--line); }
        th { font-size: 0.74rem; text-transform: uppercase; color: var(--muted); }
        .badge {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 700;
            background: var(--emerald-soft);
            color: #047857;
        }
        .practice-btn {
            text-decoration: none;
            padding: 6px 12px;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-size: 0.76rem;
            font-weight: 700;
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
            .radar-grid { grid-template-columns: 1fr; }
            .kpi-strip { grid-template-columns: 1fr; }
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
        <h1>6-Level Bloom’s Taxonomy Mastery Radar</h1>
        <p class="sub">Real-time cognitive progression & Rasch ability ($\theta$) synced from <code>dishari_os.user_concept_mastery</code>.</p>

        <!-- SUBJECT FILTER BAR -->
        <div class="filter-bar">
            <a href="bloom_radar.php" class="filter-pill <?= $selectedSub === '' ? 'active' : '' ?>">All Subjects (<?= $count ?> Chapters)</a>
            <?php foreach ($subjects as $sub): ?>
                <a href="bloom_radar.php?subject=<?= urlencode($sub['code']) ?>"
                   class="filter-pill <?= $selectedSub === $sub['code'] ? 'active' : '' ?>">
                    <?= htmlspecialchars($lang === 'bn' ? $sub['title_bn'] : $sub['title_en']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="radar-grid">
            <!-- LEFT: RADAR VISUALIZATION -->
            <section class="card">
                <h2 style="font-size:1.1rem; font-weight:800; margin-bottom:4px;">Cognitive Shape (Remember → Create)</h2>
                <p style="font-size:0.83rem; color:var(--muted); margin-bottom:16px;">
                    <?= $is2g ? '2G Lite Mode active: Displaying zero-script progress bars.' : 'Interactive 6-axis Bloom’s Taxonomy radar chart.' ?>
                </p>

                <?php if (!$is2g): ?>
                    <div style="max-width:400px; margin:0 auto;">
                        <canvas id="bloomChart"></canvas>
                    </div>
                <?php else: ?>
                    <?php foreach ($bloomAverages as $tier => $val): ?>
                        <div class="tier-row">
                            <div class="tier-label"><span><?= htmlspecialchars($tier) ?></span><span><?= $val ?>%</span></div>
                            <div class="bar-bg"><div class="bar-fill" style="width:<?= $val ?>%;"></div></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <!-- RIGHT: TIER BREAKDOWN & GROWTH RECOMMENDATION -->
            <section class="card">
                <div class="kpi-strip">
                    <div class="mini-stat">
                        <span>Overall Mastery</span>
                        <strong><?= $avgOverall ?>%</strong>
                    </div>
                    <div class="mini-stat">
                        <span>Rasch Ability ($\theta$)</span>
                        <strong><?= htmlspecialchars($avgRasch) ?></strong>
                    </div>
                    <div class="mini-stat">
                        <span>Next Growth Tier</span>
                        <strong><?= htmlspecialchars($weakestTier) ?></strong>
                    </div>
                </div>

                <h3 style="font-size:0.95rem; font-weight:800; margin-bottom:12px;">Tier-by-Tier Breakdown</h3>
                <?php foreach ($bloomAverages as $tier => $val): ?>
                    <div class="tier-row">
                        <div class="tier-label">
                            <span><?= htmlspecialchars($tier) ?></span>
                            <span><?= $val ?>%</span>
                        </div>
                        <div class="bar-bg"><div class="bar-fill" style="width:<?= $val ?>%;"></div></div>
                    </div>
                <?php endforeach; ?>

                <div style="margin-top:18px; padding:14px; border-radius:14px; background:var(--emerald-soft); border:1px solid #a7f3d0; font-size:0.85rem; color:#065f46;">
                    <strong>Recommended Action:</strong> Your lowest cognitive tier is <strong><?= htmlspecialchars($weakestTier) ?> (<?= $weakestScore ?>%)</strong>.
                    Solve targeted quests to push this tier upward!
                    <div style="margin-top:10px;">
                        <a href="quests.php<?= $selectedSub !== '' ? '?subject=' . urlencode($selectedSub) : '' ?>" class="practice-btn">
                            Practice <?= htmlspecialchars($weakestTier) ?> Quests ↗
                        </a>
                    </div>
                </div>
            </section>
        </div>

        <!-- CHAPTER-BY-CHAPTER MASTERY MATRIX -->
        <section class="table-wrap">
            <h2 style="font-size:1.1rem; font-weight:800; margin-bottom:14px;">NCTB Chapter Mastery Matrix</h2>
            <table>
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>NCTB Chapter / Concept</th>
                        <th>Remember</th>
                        <th>Understand</th>
                        <th>Apply</th>
                        <th>Analyse</th>
                        <th>Evaluate</th>
                        <th>Create</th>
                        <th>Rasch $\theta$</th>
                        <th>Overall</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($r['subject_code']) ?></strong></td>
                            <td>
                                <strong><?= htmlspecialchars($lang === 'bn' ? $r['title_bn'] : $r['title_en']) ?></strong><br>
                                <span style="font-size:0.76rem; color:var(--muted);"><?= htmlspecialchars($r['chapter_ref']) ?></span>
                            </td>
                            <td><?= (int)$r['bloom_remember'] ?>%</td>
                            <td><?= (int)$r['bloom_understand'] ?>%</td>
                            <td><?= (int)$r['bloom_apply'] ?>%</td>
                            <td><?= (int)$r['bloom_analyse'] ?>%</td>
                            <td><?= (int)$r['bloom_evaluate'] ?>%</td>
                            <td><?= (int)$r['bloom_create'] ?>%</td>
                            <td><?= number_format((float)$r['rasch_ability'], 2) ?></td>
                            <td><span class="badge"><?= (int)$r['overall_mastery'] ?>%</span></td>
                            <td>
                                <a href="quests.php?subject=<?= urlencode($r['subject_code']) ?>" class="practice-btn">Quest ↗</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (Bloom’s Mastery Radar)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>

    <?php if (!$is2g): ?>
    <script>
        const ctx = document.getElementById('bloomChart');
        if (ctx) {
            new Chart(ctx, {
                type: 'radar',
                data: {
                    labels: <?= json_encode(array_keys($bloomAverages)) ?>,
                    datasets: [{
                        label: 'Bloom Mastery (%)',
                        data: <?= json_encode(array_values($bloomAverages)) ?>,
                        backgroundColor: 'rgba(16, 185, 129, 0.18)',
                        borderColor: '#10b981',
                        borderWidth: 2.5,
                        pointBackgroundColor: '#09090b',
                        pointRadius: 4
                    }]
                },
                options: {
                    scales: {
                        r: {
                            min: 0,
                            max: 100,
                            ticks: { stepSize: 20, backdropColor: 'transparent' }
                        }
                    },
                    plugins: { legend: { display: false } }
                }
            });
        }
    </script>
    <?php endif; ?>
</body>
</html>