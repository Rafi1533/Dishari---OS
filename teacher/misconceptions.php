<?php
// ============================================================================
// DISHARI OS — TEACHER CLASS MISCONCEPTION & ESCALATION RADAR (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header('Location: login.php');
    exit;
}

$teacherId = (int)$_SESSION['user_id'];
$flash     = '';

// Fetch Teacher Profile
$tStmt = $pdo->prepare("
    SELECT u.full_name, t.institution_name, t.teaching_subject
    FROM users u
    JOIN teachers t ON t.user_id = u.id
    WHERE u.id = :uid
    LIMIT 1
");
$tStmt->execute([':uid' => $teacherId]);
$teacher = $tStmt->fetch();
if (!$teacher) {
    header('Location: logout.php');
    exit;
}

// ============================================================================
// HANDLE TEACHER RESOLUTION OF ESCALATED SESSION
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resolve_escalation') {
    $sessionId = (int)($_POST['session_id'] ?? 0);
    if ($sessionId > 0) {
        $upd = $pdo->prepare("UPDATE tutor_sessions SET status = 'completed' WHERE id = :sid");
        $upd->execute([':sid' => $sessionId]);

        logAudit($pdo, $teacherId, 'teacher', 'TEACHER_RESOLVED_ESCALATION', 'tutor_sessions:' . $sessionId);
        $flash = "✓ Escalated tutoring session #{$sessionId} marked as resolved.";
    }
}

// ============================================================================
// QUERY LIVE ESCALATIONS, LOW-GROUNDING QUERIES & SNAP AUTOPSIES
// ============================================================================

// 1. Escalated Tutor Sessions
$escStmt = $pdo->query("
    SELECT ts.id AS session_id, ts.pedagogy_method, ts.created_at,
           u.full_name AS student_name, s.class_level, s.institution_name,
           c.title_en AS concept_en, sub.code AS subject_code,
           (
               SELECT tt.redacted_message
               FROM tutor_turns tt
               WHERE tt.session_id = ts.id AND tt.sender = 'student'
               ORDER BY tt.id DESC LIMIT 1
           ) AS last_student_question
    FROM tutor_sessions ts
    JOIN users u ON u.id = ts.user_id
    JOIN students s ON s.user_id = u.id
    LEFT JOIN curriculum_concepts c ON c.id = ts.concept_id
    LEFT JOIN subjects sub ON sub.id = c.subject_id
    WHERE ts.status = 'escalated_to_teacher'
    ORDER BY ts.id DESC
    LIMIT 15
");
$escalatedSessions = $escStmt->fetchAll();

// 2. Low-Grounding Declined Turns (Syllabus Blind Spots)
$lowStmt = $pdo->query("
    SELECT tt.id, tt.redacted_message, tt.grounding_score, tt.created_at,
           u.full_name AS student_name, s.class_level
    FROM tutor_turns tt
    JOIN tutor_sessions ts ON ts.id = tt.session_id
    JOIN users u ON u.id = ts.user_id
    JOIN students s ON s.user_id = u.id
    WHERE tt.sender = 'student' AND tt.policy_decision = 'decline_low_grounding'
    ORDER BY tt.id DESC
    LIMIT 12
");
$lowGroundingQueries = $lowStmt->fetchAll();

// 3. Student Snap-to-Solve Mistake Autopsies
$snapStmt = $pdo->query("
    SELECT sa.id, sa.extracted_steps, sa.mistake_line_number,
           sa.mistake_explanation_en, sa.mistake_explanation_bn, sa.created_at,
           u.full_name AS student_name, s.class_level,
           c.title_en AS concept_en, sub.code AS subject_code
    FROM snap_autopsies sa
    JOIN users u ON u.id = sa.user_id
    JOIN students s ON s.user_id = u.id
    LEFT JOIN curriculum_concepts c ON c.id = sa.concept_id
    LEFT JOIN subjects sub ON sub.id = c.subject_id
    ORDER BY sa.id DESC
    LIMIT 15
");
$classAutopsies = $snapStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Misconception Radar — Dishari OS | Zero Core</title>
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
            font-family: 'Syne', sans-serif;
            font-weight: 800;
            font-size: 1.05rem;
        }
        .brand .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--blue); }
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

        .container { max-width: 1280px; margin: 0 auto; padding: 28px 24px; }
        h1 { font-family: 'Syne', sans-serif; font-size: 1.75rem; font-weight: 800; }
        .sub { color: var(--muted); font-size: 0.9rem; margin-top: 4px; margin-bottom: 22px; }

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

        .grid-2 {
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
        .item-box {
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 16px;
            margin-bottom: 12px;
            background: var(--surface);
        }
        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .badge.warn { background: #fef3c7; color: #92400e; }
        .badge.err  { background: #fef2f2; color: #991b1b; }
        .badge.blue { background: #eff6ff; color: #1d4ed8; }

        .btn-sm-dark {
            padding: 7px 14px;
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
        .btn-sm-outline {
            padding: 7px 14px;
            border: 1px solid var(--line);
            border-radius: 999px;
            background: var(--white);
            color: var(--ink);
            font-size: 0.78rem;
            font-weight: 700;
            text-decoration: none;
            display: inline-block;
        }

        .autopsy-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }
        .step-pill {
            font-family: monospace;
            font-size: 0.8rem;
            padding: 6px 10px;
            border-radius: 8px;
            background: var(--white);
            border: 1px solid var(--line);
            margin-bottom: 5px;
        }
        .step-pill.bad {
            background: #fef2f2;
            border-color: #fca5a5;
            color: #991b1b;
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
            .grid-2, .autopsy-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <header class="topbar">
        <a href="dashboard.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>
        <div style="display:flex; align-items:center; gap:12px;">
            <span style="font-size:0.84rem;"><strong><?= htmlspecialchars($teacher['full_name']) ?></strong></span>
            <a href="dashboard.php" class="btn-back">← Educator Hub</a>
        </div>
    </header>

    <main class="container">
        <h1>Class Misconception & Escalation Radar</h1>
        <p class="sub">Real-time view of student questions escalated from AI Tutor, low-grounding syllabus gaps, and Snap-to-Solve line mistakes.</p>

        <?php if ($flash !== ''): ?><div class="flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>

        <div class="grid-2">
            <!-- LEFT: STUDENT ESCALATED QUESTIONS -->
            <section class="card">
                <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:4px;">1. Student Escalations (<?= count($escalatedSessions) ?>)</h2>
                <p style="font-size:0.83rem; color:var(--muted); margin-bottom:16px;">Questions escalated directly by learners from <code>student/ai_tutor.php</code>.</p>

                <?php if (empty($escalatedSessions)): ?>
                    <div style="padding:20px; background:var(--surface); border:1px dashed #cbd5e1; border-radius:14px; font-size:0.86rem; color:var(--muted);">
                        No pending student escalations right now.
                    </div>
                <?php else: ?>
                    <?php foreach ($escalatedSessions as $es): ?>
                        <div class="item-box">
                            <span class="badge warn">ESCALATED • <?= htmlspecialchars($es['subject_code'] ?? 'General') ?></span>
                            <strong style="display:block; font-size:0.94rem;">
                                <?= htmlspecialchars($es['student_name']) ?> (<?= htmlspecialchars($es['class_level']) ?>)
                            </strong>
                            <p style="font-size:0.86rem; margin:8px 0 12px; color:var(--ink);">
                                “<?= htmlspecialchars($es['last_student_question'] ?? 'Student requested teacher review of session #' . $es['session_id']) ?>”
                            </p>
                            <div style="display:flex; flex-wrap:wrap; gap:8px;">
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="action" value="resolve_escalation">
                                    <input type="hidden" name="session_id" value="<?= (int)$es['session_id'] ?>">
                                    <button type="submit" class="btn-sm-dark">Mark Resolved ✓</button>
                                </form>
                                <a href="copilot_builder.php" class="btn-sm-outline">Add Missing KB Passage ↗</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <!-- RIGHT: LOW-GROUNDING AI DECLINES -->
            <section class="card">
                <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:4px;">2. Low-Grounding Syllabus Gaps (<?= count($lowGroundingQueries) ?>)</h2>
                <p style="font-size:0.83rem; color:var(--muted); margin-bottom:16px;">Queries declined by the AI Tutor because retrieved passage confidence fell below threshold.</p>

                <?php if (empty($lowGroundingQueries)): ?>
                    <div style="padding:20px; background:var(--surface); border:1px dashed #cbd5e1; border-radius:14px; font-size:0.86rem; color:var(--muted);">
                        All recent student queries met the curriculum grounding threshold.
                    </div>
                <?php else: ?>
                    <?php foreach ($lowGroundingQueries as $lq): ?>
                        <div class="item-box">
                            <span class="badge blue">SCORE: <?= htmlspecialchars($lq['grounding_score']) ?> • <?= htmlspecialchars($lq['student_name']) ?></span>
                            <p style="font-size:0.86rem; margin-bottom:10px;">
                                “<?= htmlspecialchars($lq['redacted_message']) ?>”
                            </p>
                            <a href="copilot_builder.php" class="btn-sm-dark">Publish Grounding Passage ↗</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>

        <!-- BOTTOM: CLASS-WIDE SNAP-TO-SOLVE MISTAKE AUTOPSIES -->
        <section class="card">
            <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:4px;">3. Class Snap-to-Solve Mistake Autopsies (<?= count($classAutopsies) ?>)</h2>
            <p style="font-size:0.83rem; color:var(--muted); margin-bottom:16px;">Live line-by-line errors detected in student solutions across <code>dishari_os.snap_autopsies</code>.</p>

            <?php if (empty($classAutopsies)): ?>
                <div style="padding:20px; background:var(--surface); border:1px dashed #cbd5e1; border-radius:14px; font-size:0.86rem; color:var(--muted);">
                    No Snap-to-Solve mistake autopsies logged by students yet.
                </div>
            <?php else: ?>
                <div class="autopsy-grid">
                    <?php foreach ($classAutopsies as $ca):
                        $steps = json_decode($ca['extracted_steps'], true) ?: [];
                        $mLine = (int)$ca['mistake_line_number'];
                    ?>
                        <div class="item-box" style="margin-bottom:0;">
                            <span class="badge err">
                                LINE <?= $mLine ?> MISTAKE • <?= htmlspecialchars($ca['subject_code'] ?? 'General') ?>
                            </span>
                            <strong style="display:block; font-size:0.94rem; margin-bottom:8px;">
                                <?= htmlspecialchars($ca['student_name']) ?> (<?= htmlspecialchars($ca['class_level']) ?>)
                            </strong>

                            <?php foreach ($steps as $idx => $st): ?>
                                <div class="step-pill <?= ($idx + 1) === $mLine ? 'bad' : '' ?>">
                                    L<?= $idx + 1 ?>: <?= htmlspecialchars($st) ?>
                                </div>
                            <?php endforeach; ?>

                            <p style="font-size:0.83rem; margin-top:8px; color:var(--ink);">
                                <?= htmlspecialchars($ca['mistake_explanation_en']) ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (Class Misconception Radar)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>
</body>
</html>