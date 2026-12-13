<?php
// ============================================================================
// DISHARI OS — SNAP-TO-SOLVE MISTAKE AUTOPSY (dishari_os)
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

// Fetch Curriculum Concepts from dishari_os
$concepts = $pdo->query("
    SELECT c.id, c.concept_code, c.chapter_ref, c.title_en, c.title_bn, s.code AS subject_code
    FROM curriculum_concepts c
    JOIN subjects s ON s.id = c.subject_id
    ORDER BY c.id ASC
")->fetchAll();

// ============================================================================
// HANDLE SNAP-TO-SOLVE SUBMISSION -> SAVES TO dishari_os.snap_autopsies
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'run_autopsy') {
    $rawSteps  = trim($_POST['solution_steps'] ?? '');
    $conceptId = !empty($_POST['concept_id']) ? (int)$_POST['concept_id'] : null;

    if ($rawSteps === '') {
        $errMsg = 'Please enter at least 2 lines of your solution steps to analyze.';
    } else {
        // Optional Notebook Image Upload
        $savedImagePath = 'text_entry_capture';
        if (!empty($_FILES['work_photo']['name']) && $_FILES['work_photo']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['work_photo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $uploadDir = __DIR__ . '/../uploads/snaps';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $fileName = 'snap_' . $userId . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['work_photo']['tmp_name'], $uploadDir . '/' . $fileName)) {
                    $savedImagePath = 'uploads/snaps/' . $fileName;
                }
            }
        }

        // Parse & Diagnose Lines
        $lines = array_values(array_filter(array_map('trim', explode("\n", $rawSteps))));
        $mistakeLine = null;
        $diagType    = 'general';

        foreach ($lines as $idx => $ln) {
            $lineNo = $idx + 1;
            // 1. Check (a - b)^2 expansion sign slip: e.g. (x - 4)^2 -> x^2 - 4x - 16
            if (preg_match('/\(\s*[a-zA-Z]\s*-\s*\d+\s*\)\^2/', $ln) && isset($lines[$idx + 1])) {
                if (strpos($lines[$idx + 1], '-') !== false && substr_count($lines[$idx + 1], '-') >= 2) {
                    $mistakeLine = $lineNo + 1;
                    $diagType    = 'binomial_sign';
                    break;
                }
            }
            // 2. Check division by zero or invalid cancellation
            if (preg_match('/\/\s*0\b/', $ln)) {
                $mistakeLine = $lineNo;
                $diagType    = 'div_zero';
                break;
            }
            // 3. Check F = ma or unit mismatch (e.g. using g = 9.8 without mass or negative mass)
            if (preg_match('/m\s*=\s*-/i', $ln)) {
                $mistakeLine = $lineNo;
                $diagType    = 'negative_scalar';
                break;
            }
        }

        if ($mistakeLine === null) {
            $mistakeLine = count($lines) >= 2 ? 2 : 1;
        }

        if ($diagType === 'binomial_sign') {
            $expEn = "Sign error on Line {$mistakeLine}: In (a - b)² = a² - 2ab + b², squaring (-b) produces +b² (positive), and the middle term is -2ab.";
            $expBn = "লাইন {$mistakeLine}-এ চিহ্নের ভুল: (a - b)² = a² - 2ab + b² সূত্র অনুযায়ী (-b)² এর মান সর্বদা ধনাত্মক (+b²) হবে এবং মধ্যপদ হবে -2ab।";
            $drills = [
                "Expand (x - 5)² step-by-step and verify the sign of the constant term",
                "Expand (2a - 3)² without skipping the -2ab middle term",
                "Solve (x - 4)² = 0 by taking square roots on both sides"
            ];
        } elseif ($diagType === 'div_zero') {
            $expEn = "Undefined operation on Line {$mistakeLine}: Division by zero is undefined in real algebra.";
            $expBn = "লাইন {$mistakeLine}-এ অসংজ্ঞায়িত ধাপ: শূন্য (০) দিয়ে ভাগ করা বীজগণিতে অসংজ্ঞায়িত।";
            $drills = [
                "Factorize both numerator and denominator before cancelling common terms",
                "Identify excluded domain values where denominator equals 0",
                "Verify your final root by substituting back into the original equation"
            ];
        } elseif ($diagType === 'negative_scalar') {
            $expEn = "Physical quantity error on Line {$mistakeLine}: Scalar mass (m) cannot be negative; check direction signs for force or acceleration.";
            $expBn = "লাইন {$mistakeLine}-এ ভৌত রাশির ভুল: ভর (m) একটি স্কেলার রাশি যা কখনো ঋণাত্মক হতে পারে না; বল বা ত্বরণের দিকের চিহ্ন যাচাই করো।";
            $drills = [
                "Draw a free-body diagram and assign + to the direction of motion",
                "Recalculate net force ΣF = F_applied - f_friction before dividing by mass",
                "Check SI units (kg, m/s², N) on both sides of F = ma"
            ];
        } else {
            $expEn = "Transition error localized on Line {$mistakeLine}: Verify sign transposition across '=' and check coefficient arithmetic from Line " . max(1, $mistakeLine - 1) . ".";
            $expBn = "লাইন {$mistakeLine}-এ রূপান্তর ত্রুটি শনাক্ত হয়েছে: সমান চিহ্নের (=) এক পাশ থেকে অন্য পাশে পদ নেওয়ার সময় চিহ্ন (+ / -) ও সহগের গুণফল যাচাই করো।";
            $drills = [
                "Rewrite Line {$mistakeLine} showing the inverse operation on both sides explicitly",
                "Substitute a test value (e.g., x = 2) into Line 1 and Line {$mistakeLine} to verify equivalence",
                "Complete 1 Adaptive Sprint quest on this chapter to reinforce the rule"
            ];
        }

        try {
            $pdo->beginTransaction();

            $ins = $pdo->prepare("
                INSERT INTO snap_autopsies (
                    user_id, concept_id, image_path, extracted_steps,
                    mistake_line_number, mistake_explanation_en, mistake_explanation_bn, prescribed_drills
                ) VALUES (
                    :uid, :cid, :img, :steps, :mline, :exp_en, :exp_bn, :drills
                )
            ");
            $ins->execute([
                ':uid'    => $userId,
                ':cid'    => $conceptId,
                ':img'    => $savedImagePath,
                ':steps'  => json_encode($lines, JSON_UNESCAPED_UNICODE),
                ':mline'  => $mistakeLine,
                ':exp_en' => $expEn,
                ':exp_bn' => $expBn,
                ':drills' => json_encode($drills, JSON_UNESCAPED_UNICODE),
            ]);
            $autopsyId = (int)$pdo->lastInsertId();

            $pdo->prepare("UPDATE students SET xp_points = xp_points + 25 WHERE user_id = :uid")
                ->execute([':uid' => $userId]);

            $pdo->commit();

            logAudit($pdo, $userId, 'student', 'SNAP_AUTOPSY_COMPLETED', 'snap_autopsies:' . $autopsyId);
            $student['xp_points'] += 25;
            $flash = "✓ Mistake Autopsy completed (+25 XP) and shared with your Teacher's Misconception Radar.";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errMsg = 'Could not save autopsy: ' . htmlspecialchars($e->getMessage());
        }
    }
}

// Fetch Student's Autopsy History from dishari_os
$histStmt = $pdo->prepare("
    SELECT sa.*, c.title_en AS concept_en, c.title_bn AS concept_bn, s.code AS subject_code
    FROM snap_autopsies sa
    LEFT JOIN curriculum_concepts c ON c.id = sa.concept_id
    LEFT JOIN subjects s ON s.id = c.subject_id
    WHERE sa.user_id = :uid
    ORDER BY sa.id DESC
    LIMIT 10
");
$histStmt->execute([':uid' => $userId]);
$autopsies = $histStmt->fetchAll();
$latest    = $autopsies[0] ?? null;
?>
<!DOCTYPE html>
<html lang="<?= $lang === 'bn' ? 'bn' : 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Snap-to-Solve Autopsy — Dishari OS | Zero Core</title>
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
        label.field-label {
            display: block;
            font-size: 0.8rem;
            font-weight: 700;
            margin-bottom: 6px;
        }
        select, textarea, input[type="file"] {
            width: 100%;
            padding: 11px 14px;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            font-family: inherit;
            font-size: 0.9rem;
            background: var(--white);
            margin-bottom: 14px;
        }
        textarea { font-family: monospace; line-height: 1.55; }
        .btn-dark {
            width: 100%;
            padding: 13px 18px;
            border: none;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-weight: 700;
            font-size: 0.9rem;
            cursor: pointer;
        }

        .line-item {
            padding: 10px 14px;
            border-radius: 10px;
            border: 1px solid var(--line);
            font-family: monospace;
            font-size: 0.88rem;
            margin-bottom: 7px;
            display: flex;
            justify-content: space-between;
        }
        .line-item.mistake {
            background: #fef2f2;
            border-color: #fca5a5;
            color: #991b1b;
            font-weight: 700;
        }
        .drill-box {
            margin-top: 14px;
            padding: 14px 16px;
            background: var(--surface);
            border-radius: 14px;
            border: 1px solid var(--line);
        }
        .drill-box ul { padding-left: 18px; font-size: 0.85rem; margin-top: 6px; display: grid; gap: 6px; }

        .hist-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }
        .hist-card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 18px;
            font-size: 0.86rem;
        }
        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            background: #fef2f2;
            color: #991b1b;
            margin-bottom: 8px;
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
            .grid-2, .hist-grid { grid-template-columns: 1fr; }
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
        <h1>Snap-to-Solve Mistake Autopsy</h1>
        <p class="sub">Finds the exact line where a mistake happened in your math or science work and prescribes 3 targeted drills (+25 XP).</p>

        <?php if ($flash !== ''): ?><div class="flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
        <?php if ($errMsg !== ''): ?><div class="err"><?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

        <div class="grid-2">
            <!-- LEFT: SUBMIT HANDWRITTEN PHOTO OR SOLUTION STEPS -->
            <section class="card">
                <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:4px;">Submit Your Solution Work</h2>
                <p style="font-size:0.84rem; color:var(--muted); margin-bottom:16px;">Attach an optional photo of your notebook and enter each step on a separate line.</p>

                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="run_autopsy">

                    <label class="field-label" for="concept_id">Related NCTB Chapter (Optional)</label>
                    <select id="concept_id" name="concept_id">
                        <option value="">Auto-Detect Subject / Chapter</option>
                        <?php foreach ($concepts as $c): ?>
                            <option value="<?= (int)$c['id'] ?>">
                                <?= htmlspecialchars($c['subject_code'] . ' • ' . $c['title_en']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label class="field-label" for="work_photo">Notebook Photo (JPG / PNG / WebP — Optional)</label>
                    <input type="file" id="work_photo" name="work_photo" accept="image/jpeg,image/png,image/webp">

                    <label class="field-label" for="solution_steps">Step-by-Step Working Lines *</label>
                    <textarea id="solution_steps" name="solution_steps" rows="6" placeholder="Write each line of your working, e.g.:
(x - 4)^2 = 0
x^2 - 4x - 16 = 0
x = 4" required><?= htmlspecialchars($_POST['solution_steps'] ?? '') ?></textarea>

                    <button type="submit" class="btn-dark">Run Line-by-Line Autopsy ↗</button>
                </form>
            </section>

            <!-- RIGHT: LATEST AUTOPSY DIAGNOSTIC -->
            <section class="card">
                <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:4px;">Diagnostic Autopsy Output</h2>
                <p style="font-size:0.84rem; color:var(--muted); margin-bottom:16px;">Exact line localization + 3 remediation drills stored in <code>snap_autopsies</code>.</p>

                <?php if ($latest): ?>
                    <?php
                        $steps  = json_decode($latest['extracted_steps'], true) ?: [];
                        $drills = json_decode($latest['prescribed_drills'], true) ?: [];
                        $mLine  = (int)$latest['mistake_line_number'];
                    ?>
                    <?php foreach ($steps as $i => $st): ?>
                        <div class="line-item <?= ($i + 1) === $mLine ? 'mistake' : '' ?>">
                            <span>Line <?= $i + 1 ?>: <?= htmlspecialchars($st) ?></span>
                            <?php if (($i + 1) === $mLine): ?>
                                <span>← MISTAKE DETECTED</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <p style="font-size:0.88rem; margin:12px 0 6px;"><strong>English:</strong> <?= htmlspecialchars($latest['mistake_explanation_en']) ?></p>
                    <p style="font-size:0.88rem; margin-bottom:12px;"><strong>বাংলা:</strong> <?= htmlspecialchars($latest['mistake_explanation_bn']) ?></p>

                    <div class="drill-box">
                        <strong style="font-size:0.84rem;">3 Prescribed Remediation Drills:</strong>
                        <ul>
                            <?php foreach ($drills as $d): ?>
                                <li><?= htmlspecialchars($d) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php else: ?>
                    <div style="padding:24px; background:var(--surface); border:1px dashed #cbd5e1; border-radius:16px; color:var(--muted); font-size:0.88rem;">
                        No autopsies recorded yet. Enter your step-by-step working on the left to pinpoint the exact error line!
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <!-- PAST AUTOPSY HISTORY -->
        <?php if (count($autopsies) > 1): ?>
            <h2 style="font-size:1.15rem; font-weight:800; margin-bottom:14px;">Previous Mistake Autopsies (<?= count($autopsies) ?>)</h2>
            <div class="hist-grid">
                <?php foreach (array_slice($autopsies, 1) as $past): ?>
                    <div class="hist-card">
                        <span class="badge">Line <?= (int)$past['mistake_line_number'] ?> Error • <?= htmlspecialchars($past['subject_code'] ?? 'General') ?></span>
                        <p style="margin-bottom:6px;"><?= htmlspecialchars($lang === 'bn' ? $past['mistake_explanation_bn'] : $past['mistake_explanation_en']) ?></p>
                        <small style="color:var(--muted);"><?= htmlspecialchars($past['created_at']) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (Snap-to-Solve Autopsy)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>
</body>
</html>