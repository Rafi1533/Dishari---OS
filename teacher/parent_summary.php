<?php
// ============================================================================
// DISHARI OS — BANGLA PARENT PROGRESS SUMMARY CO-PILOT (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header('Location: login.php');
    exit;
}

$teacherId = (int)$_SESSION['user_id'];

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

// Fetch All Students from dishari_os
$students = $pdo->query("
    SELECT u.id, u.full_name, u.phone, s.institution_name, s.class_level, s.subject_group, s.xp_points, s.streak_days
    FROM users u
    JOIN students s ON s.user_id = u.id
    WHERE u.role = 'student'
    ORDER BY u.full_name ASC
")->fetchAll();

$selectedId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : (!empty($students) ? (int)$students[0]['id'] : 0);
$selectedStudent = null;
foreach ($students as $st) {
    if ((int)$st['id'] === $selectedId) {
        $selectedStudent = $st;
        break;
    }
}

$masteryRows = [];
$avgMastery  = 0;
$strongest   = null;
$weakest     = null;
$latestSnap  = null;
$passports   = [];
$banglaNote  = '';
$englishNote = '';

if ($selectedStudent) {
    // 1. Fetch Student's Bloom Mastery Across Concepts
    $mStmt = $pdo->prepare("
        SELECT c.title_en, c.title_bn, s.code AS subject_code,
               m.bloom_remember, m.bloom_understand, m.bloom_apply,
               m.bloom_analyse, m.bloom_evaluate, m.bloom_create, m.overall_mastery
        FROM user_concept_mastery m
        JOIN curriculum_concepts c ON c.id = m.concept_id
        JOIN subjects s ON s.id = c.subject_id
        WHERE m.user_id = :uid
        ORDER BY m.overall_mastery DESC
    ");
    $mStmt->execute([':uid' => $selectedId]);
    $masteryRows = $mStmt->fetchAll();

    if (!empty($masteryRows)) {
        $sum = 0;
        foreach ($masteryRows as $mr) {
            $sum += (int)$mr['overall_mastery'];
        }
        $avgMastery = (int)round($sum / count($masteryRows));
        $strongest  = $masteryRows[0];
        $weakest    = $masteryRows[count($masteryRows) - 1];
    }

    // 2. Fetch Latest Snap-to-Solve Focus Area
    $sStmt = $pdo->prepare("
        SELECT mistake_line_number, mistake_explanation_bn, mistake_explanation_en, created_at
        FROM snap_autopsies
        WHERE user_id = :uid
        ORDER BY id DESC LIMIT 1
    ");
    $sStmt->execute([':uid' => $selectedId]);
    $latestSnap = $sStmt->fetch();

    // 3. Fetch Verified QR Skill Passports (uses exact dishari_os columns)
    $pStmt = $pdo->prepare("
        SELECT sp.id, sp.passport_uuid, o.title_en, o.title_bn
        FROM skill_passports sp
        JOIN occupations o ON o.id = sp.occupation_id
        WHERE sp.user_id = :uid AND sp.is_revoked = 0
    ");
    $pStmt->execute([':uid' => $selectedId]);
    $passports = $pStmt->fetchAll();

    // Compose Bangla & English Parent Summary from Live DB Telemetry
    $stName    = $selectedStudent['full_name'];
    $stClass   = $selectedStudent['class_level'] . ' (' . $selectedStudent['subject_group'] . ')';
    $stXp      = (int)$selectedStudent['xp_points'];
    $stStreak  = (int)$selectedStudent['streak_days'];
    $strongBn  = $strongest ? $strongest['title_bn'] . ' (' . (int)$strongest['overall_mastery'] . '%)' : 'প্রাথমিক পাঠ্যক্রম অনুশীলন শুরু হয়েছে';
    $weakBn    = $weakest ? $weakest['title_bn'] . ' (' . (int)$weakest['overall_mastery'] . '%)' : 'সকল অধ্যায়ে নিয়মিত চর্চা প্রয়োজন';
    $snapBn    = $latestSnap ? $latestSnap['mistake_explanation_bn'] : 'সাম্প্রতিক সমাধানগুলোতে বড় কোনো গাণিতিক ত্রুটি পাওয়া যায়নি।';
    $passCount = count($passports);

    $banglaNote = "আসসালামু আলাইকুম / আদাব,\n\n"
        . "সম্মানিত অভিভাবক, দিশারী ওএস (Dishari OS)-এর মাধ্যমে আপনার সন্তান {$stName} (শ্রেণি: {$stClass}, প্রতিষ্ঠান: {$selectedStudent['institution_name']}) এর সাম্প্রতিক পড়াশোনার অগ্রগতি নিচে তুলে ধরা হলো:\n\n"
        . "• অর্জিত পয়েন্ট ও ধারাবাহিকতা: {$stXp} XP এবং একটানা {$stStreak} দিনের স্টাডি স্ট্রিক।\n"
        . "• গড় ব্লুম দক্ষতা (Bloom Mastery): {$avgMastery}%।\n"
        . "• সবচেয়ে ভালো দক্ষতা: {$strongBn}।\n"
        . "• যে অধ্যায়ে আরও মনোযোগ প্রয়োজন: {$weakBn}।\n"
        . "• শিক্ষক ও এআই পর্যবেক্ষণ: {$snapBn}\n"
        . "• ভেরিফায়েড স্কিল পাসপোর্ট: {$passCount}টি ক্যারিয়ার স্কিল পাসপোর্ট অর্জিত হয়েছে।\n\n"
        . "পরামর্শ: প্রতিদিন অন্তত ২০ মিনিট দিশারী অ্যাপে অনুশীলন করলে দুর্বল অধ্যায়গুলোতে দ্রুত উন্নতি হবে।\n\n"
        . "বিনীত,\n{$teacher['full_name']}\n{$teacher['teaching_subject']}, {$teacher['institution_name']}";

    $strongEn = $strongest ? $strongest['title_en'] . ' (' . (int)$strongest['overall_mastery'] . '%)' : 'Initial curriculum modules in progress';
    $weakEn   = $weakest ? $weakest['title_en'] . ' (' . (int)$weakest['overall_mastery'] . '%)' : 'Regular daily practice across chapters';
    $snapEn   = $latestSnap ? $latestSnap['mistake_explanation_en'] : 'No critical step-by-step calculation errors flagged recently.';

    $englishNote = "Dear Guardian,\n\n"
        . "Here is the live learning progress report for {$stName} ({$stClass}, {$selectedStudent['institution_name']}) recorded on Dishari OS:\n\n"
        . "• XP & Consistency: {$stXp} XP earned with a {$stStreak}-day active study streak.\n"
        . "• Average Bloom’s Taxonomy Mastery: {$avgMastery}%.\n"
        . "• Strongest Chapter: {$strongEn}.\n"
        . "• Priority Focus Area: {$weakEn}.\n"
        . "• Diagnostic Observation: {$snapEn}\n"
        . "• Verified QR Skill Passports: {$passCount} earned.\n\n"
        . "Recommended Home Support: Encourage 20 minutes of daily Adaptive Quest practice on the priority chapter above.\n\n"
        . "Warm regards,\n{$teacher['full_name']}\n{$teacher['teaching_subject']}, {$teacher['institution_name']}";

    logAudit($pdo, $teacherId, 'teacher', 'GENERATED_PARENT_SUMMARY', 'student:' . $selectedId);
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bangla Parent Co-Pilot — Dishari OS | Zero Core</title>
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

        .container { max-width: 1240px; margin: 0 auto; padding: 28px 24px; }
        h1 { font-family: 'Syne', sans-serif; font-size: 1.75rem; font-weight: 800; }
        .sub { color: var(--muted); font-size: 0.9rem; margin-top: 4px; margin-bottom: 22px; }

        .selector-bar {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 18px 22px;
            margin-bottom: 24px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 14px;
        }
        select {
            flex: 1;
            min-width: 260px;
            padding: 11px 14px;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            font-family: inherit;
            font-size: 0.92rem;
            background: var(--white);
        }
        .btn-dark {
            padding: 11px 20px;
            border: none;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-size: 0.86rem;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-outline {
            padding: 10px 18px;
            border: 1.5px solid var(--line);
            border-radius: 999px;
            background: var(--white);
            color: var(--ink);
            font-size: 0.84rem;
            font-weight: 700;
            cursor: pointer;
        }

        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 22px;
        }
        .card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 24px;
        }
        .report-box {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 18px;
            font-size: 0.92rem;
            line-height: 1.65;
            white-space: pre-wrap;
            margin: 14px 0;
        }
        .copy-status {
            font-size: 0.8rem;
            font-weight: 700;
            color: #047857;
            margin-left: 10px;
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
        @media print {
            .topbar, .selector-bar, .no-print, .foot-bar { display: none !important; }
            body { background: #fff; }
            .grid-2 { grid-template-columns: 1fr; }
        }
        @media (max-width: 960px) {
            .grid-2 { grid-template-columns: 1fr; }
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
        <h1>Bangla Parent Progress Co-Pilot (অভিভাবক প্রতিবেদন)</h1>
        <p class="sub">Synthesizes live Bloom mastery, XP streaks, and Snap-to-Solve diagnostics from <strong>dishari_os</strong> into an empathetic guardian update.</p>

        <form method="GET" class="selector-bar">
            <label for="student_id" style="font-weight:800; font-size:0.86rem;">Select Student:</label>
            <select id="student_id" name="student_id">
                <?php foreach ($students as $st): ?>
                    <option value="<?= (int)$st['id'] ?>" <?= (int)$st['id'] === $selectedId ? 'selected' : '' ?>>
                        <?= htmlspecialchars($st['full_name'] . ' — ' . $st['class_level'] . ' (' . $st['institution_name'] . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-dark">Load Live Report ↗</button>
            <button type="button" class="btn-outline" onclick="window.print()">Print Report 🖨️</button>
        </form>

        <?php if (!$selectedStudent): ?>
            <div class="card">
                <p style="color:var(--muted);">No students found in <code>dishari_os</code> yet.</p>
            </div>
        <?php else: ?>
            <div class="grid-2">
                <!-- BANGLA GUARDIAN SUMMARY -->
                <section class="card">
                    <h2 style="font-size:1.15rem; font-weight:800;">বাংলা অভিভাবক প্রতিবেদন (Bangla Summary)</h2>
                    <p style="font-size:0.82rem; color:var(--muted);">Ready to send via WhatsApp, SMS, or printed parent slip.</p>

                    <div id="bnText" class="report-box"><?= htmlspecialchars($banglaNote) ?></div>

                    <div class="no-print">
                        <button type="button" class="btn-dark" onclick="copyReport('bnText', 'bnStatus')">Copy Bangla Report 📋</button>
                        <span id="bnStatus" class="copy-status"></span>
                    </div>
                </section>

                <!-- ENGLISH GUARDIAN SUMMARY -->
                <section class="card">
                    <h2 style="font-size:1.15rem; font-weight:800;">English Guardian Progress Report</h2>
                    <p style="font-size:0.82rem; color:var(--muted);">Official institutional summary synced with live student telemetry.</p>

                    <div id="enText" class="report-box"><?= htmlspecialchars($englishNote) ?></div>

                    <div class="no-print">
                        <button type="button" class="btn-outline" onclick="copyReport('enText', 'enStatus')">Copy English Report 📋</button>
                        <span id="enStatus" class="copy-status"></span>
                    </div>
                </section>
            </div>
        <?php endif; ?>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (Bangla Parent Co-Pilot)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>

    <script>
        function copyReport(elId, statusId) {
            const text = document.getElementById(elId).innerText;
            navigator.clipboard.writeText(text).then(() => {
                document.getElementById(statusId).textContent = '✓ Copied to clipboard!';
                setTimeout(() => { document.getElementById(statusId).textContent = ''; }, 2500);
            });
        }
    </script>
</body>
</html>