<?php
// ============================================================================
// DISHARI OS — TEACHER COMMAND HUB DASHBOARD (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

// Fetch Teacher Profile from dishari_os
$stmt = $pdo->prepare("
    SELECT u.full_name, u.email, u.phone,
           t.institution_name, t.teaching_subject, t.qualification, t.teacher_reg_id
    FROM users u
    JOIN teachers t ON t.user_id = u.id
    WHERE u.id = :uid
    LIMIT 1
");
$stmt->execute([':uid' => $userId]);
$teacher = $stmt->fetch();

if (!$teacher) {
    header('Location: logout.php');
    exit;
}

// Live Metrics from dishari_os
$totalStudents = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
$totalQuests   = (int)$pdo->query("SELECT COUNT(*) FROM quest_activities")->fetchColumn();
$totalSnaps    = (int)$pdo->query("SELECT COUNT(*) FROM snap_autopsies")->fetchColumn();
$lowGrounding  = (int)$pdo->query("
    SELECT COUNT(*) FROM tutor_sessions WHERE status = 'escalated_to_teacher'
")->fetchColumn() + (int)$pdo->query("
    SELECT COUNT(*) FROM tutor_turns WHERE policy_decision = 'decline_low_grounding'
")->fetchColumn();

// Live Student Cohort Preview
$cohortStmt = $pdo->query("
    SELECT u.id, u.full_name, s.institution_name, s.class_level, s.subject_group, s.xp_points,
           COALESCE(ROUND(AVG(m.overall_mastery)), 0) AS avg_mastery
    FROM users u
    JOIN students s ON s.user_id = u.id
    LEFT JOIN user_concept_mastery m ON m.user_id = u.id
    WHERE u.role = 'student'
    GROUP BY u.id, u.full_name, s.institution_name, s.class_level, s.subject_group, s.xp_points
    ORDER BY s.xp_points DESC
    LIMIT 10
");
$cohort = $cohortStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Hub — Dishari OS | Zero Core</title>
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
        .brand .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--blue); }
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

        .container { max-width: 1220px; margin: 0 auto; padding: 34px 28px; }
        .hero-head { margin-bottom: 28px; }
        .role-tag {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #1d4ed8;
            background: #eff6ff;
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 10px;
        }
        h1 { font-family: 'Syne', sans-serif; font-size: 2rem; font-weight: 800; letter-spacing: -0.03em; }
        .sub { color: var(--muted); font-size: 0.94rem; margin-top: 4px; }

        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 30px;
        }
        .kpi-card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 20px;
        }
        .kpi-card span { font-size: 0.78rem; font-weight: 700; color: var(--muted); text-transform: uppercase; }
        .kpi-card strong { display: block; font-family: 'Syne', sans-serif; font-size: 1.85rem; margin-top: 6px; }

        .section-label {
            font-size: 0.76rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 14px;
        }
        .module-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 34px;
        }
        .mod-card {
            background: var(--white);
            border: 1.5px solid var(--line);
            border-radius: 22px;
            padding: 26px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            text-decoration: none;
            color: var(--ink);
            transition: transform 0.2s, border-color 0.2s, box-shadow 0.2s;
        }
        .mod-card:hover {
            transform: translateY(-3px);
            border-color: var(--ink);
            box-shadow: 0 16px 36px rgba(9, 9, 11, 0.06);
        }
        .mod-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: var(--surface);
            border: 1px solid var(--line);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            margin-bottom: 16px;
        }
        .mod-card h2 { font-family: 'Syne', sans-serif; font-size: 1.2rem; font-weight: 800; margin-bottom: 8px; }
        .mod-card p { font-size: 0.88rem; color: var(--muted); line-height: 1.55; margin-bottom: 20px; }
        .mod-cta {
            display: inline-flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            padding: 11px 16px;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-size: 0.84rem;
            font-weight: 700;
        }

        .table-card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 24px;
            overflow-x: auto;
        }
        table { width: 100%; border-collapse: collapse; font-size: 0.88rem; }
        th, td { text-align: left; padding: 12px 14px; border-bottom: 1px solid var(--line); }
        th { font-size: 0.76rem; text-transform: uppercase; color: var(--muted); }
        .pill {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
            background: #ecfdf5;
            color: #047857;
        }
        .action-link {
            text-decoration: none;
            color: var(--blue);
            font-weight: 700;
            font-size: 0.82rem;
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
            .kpi-grid { grid-template-columns: 1fr 1fr; }
            .module-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <header class="topbar">
        <a href="../index.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>
        <div class="nav-right">
            <span><strong><?= htmlspecialchars($teacher['full_name']) ?></strong> • <?= htmlspecialchars($teacher['teaching_subject']) ?></span>
            <a href="logout.php" class="logout-btn">Sign out →</a>
        </div>
    </header>

    <main class="container">
        <div class="hero-head">
            <span class="role-tag">Teacher & Parent Co-Pilot • <?= htmlspecialchars($teacher['institution_name']) ?></span>
            <h1>Educator Command Hub</h1>
            <p class="sub">Select a dedicated tool below to author NCTB assessments, inspect student misconceptions, or generate Bangla parent reports.</p>
        </div>

        <div class="kpi-grid">
            <div class="kpi-card">
                <span>Active Students</span>
                <strong><?= $totalStudents ?></strong>
            </div>
            <div class="kpi-card">
                <span>Published NCTB Quests</span>
                <strong><?= $totalQuests ?></strong>
            </div>
            <div class="kpi-card">
                <span>Snap-to-Solve Autopsies</span>
                <strong><?= $totalSnaps ?></strong>
            </div>
            <div class="kpi-card">
                <span>Escalated / Low-Grounding</span>
                <strong><?= $lowGrounding ?></strong>
            </div>
        </div>

        <div class="section-label">Dedicated Educator Modules</div>
        <div class="module-grid">
            <a href="copilot_builder.php" class="mod-card">
                <div>
                    <div class="mod-icon">✍️</div>
                    <h2>NCTB CQ & MCQ Co-Pilot</h2>
                    <p>Create bilingual Creative Questions (সৃজনশীল) and Bloom-tagged MCQs with answer keys. Published items go live immediately in the Student Quest pool.</p>
                </div>
                <span class="mod-cta"><span>Open Question Builder</span><span>↗</span></span>
            </a>

            <a href="misconceptions.php" class="mod-card">
                <div>
                    <div class="mod-icon">🔍</div>
                    <h2>Class Misconception Radar</h2>
                    <p>Inspect real line-by-line math mistakes from <code>snap_autopsies</code> and questions escalated or declined by the AI Tutor below the grounding threshold.</p>
                </div>
                <span class="mod-cta"><span>Inspect Class Errors</span><span>↗</span></span>
            </a>

            <a href="parent_summary.php" class="mod-card">
                <div>
                    <div class="mod-icon">👨‍👩‍👧</div>
                    <h2>Bangla Parent Co-Pilot</h2>
                    <p>Select any learner to auto-generate an empathetic, printable Bangla progress summary (অভিভাবক প্রতিবেদন) with Bloom mastery and next study steps.</p>
                </div>
                <span class="mod-cta"><span>Generate Parent Report</span><span>↗</span></span>
            </a>
        </div>

        <div class="section-label">Live Student Cohort (dishari_os)</div>
        <div class="table-card">
            <?php if (empty($cohort)): ?>
                <p style="color:var(--muted); font-size:0.9rem;">No students registered in <code>dishari_os</code> yet.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Student Name</th>
                            <th>Class & Group</th>
                            <th>Institution</th>
                            <th>XP Points</th>
                            <th>Avg Bloom Mastery</th>
                            <th>Parent Report</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cohort as $st): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($st['full_name']) ?></strong></td>
                                <td><?= htmlspecialchars($st['class_level'] . ' • ' . $st['subject_group']) ?></td>
                                <td><?= htmlspecialchars($st['institution_name']) ?></td>
                                <td><span class="pill">⚡ <?= (int)$st['xp_points'] ?> XP</span></td>
                                <td><strong><?= (int)$st['avg_mastery'] ?>%</strong></td>
                                <td>
                                    <a href="parent_summary.php?student_id=<?= (int)$st['id'] ?>" class="action-link">
                                        Bangla Summary ↗
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (Educator Portal)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>
</body>
</html>