<?php
// ============================================================================
// DISHARI OS — STUDENT FEATURE HUB DASHBOARD (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

// Handle Quick Preference Updates (Language & 2G Lite Mode)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pref_action'])) {
    if ($_POST['pref_action'] === 'toggle_lang') {
        $newLang = ($_POST['current_lang'] ?? 'bn') === 'bn' ? 'en' : 'bn';
        $pdo->prepare("
            INSERT INTO user_preferences (user_id, preferred_lang)
            VALUES (:uid, :lang)
            ON DUPLICATE KEY UPDATE preferred_lang = VALUES(preferred_lang)
        ")->execute([':uid' => $userId, ':lang' => $newLang]);
    } elseif ($_POST['pref_action'] === 'toggle_2g') {
        $new2g = ((int)($_POST['current_2g'] ?? 0)) === 1 ? 0 : 1;
        $pdo->prepare("
            INSERT INTO user_preferences (user_id, lite_2g_mode)
            VALUES (:uid, :lite)
            ON DUPLICATE KEY UPDATE lite_2g_mode = VALUES(lite_2g_mode)
        ")->execute([':uid' => $userId, ':lite' => $new2g]);
    }
    header('Location: dashboard.php');
    exit;
}

// 1. Fetch Student Profile & Preferences
$stmt = $pdo->prepare("
    SELECT u.full_name, u.email, u.phone, u.is_demo,
           s.institution_name, s.institution_type, s.class_level,
           s.subject_group, s.subject_other_detail, s.xp_points, s.streak_days,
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

$lang    = $student['preferred_lang'];
$is2g    = (int)$student['lite_2g_mode'] === 1;
$displaySubject = ($student['subject_group'] === 'Others' && !empty($student['subject_other_detail']))
    ? $student['subject_other_detail']
    : $student['subject_group'];

// 2. Fetch Live Counts from dishari_os for Each Module Card
$conceptCount = (int)$pdo->query("SELECT COUNT(*) FROM curriculum_concepts")->fetchColumn();
$questCount   = (int)$pdo->query("SELECT COUNT(*) FROM quest_activities")->fetchColumn();

$mAvgStmt = $pdo->prepare("SELECT COALESCE(ROUND(AVG(overall_mastery)), 0) FROM user_concept_mastery WHERE user_id = :uid");
$mAvgStmt->execute([':uid' => $userId]);
$avgMastery = (int)$mAvgStmt->fetchColumn();

$snapStmt = $pdo->prepare("SELECT COUNT(*) FROM snap_autopsies WHERE user_id = :uid");
$snapStmt->execute([':uid' => $userId]);
$snapCount = (int)$snapStmt->fetchColumn();

$occCount = (int)$pdo->query("SELECT COUNT(*) FROM occupations")->fetchColumn();

$passStmt = $pdo->prepare("SELECT COUNT(*) FROM skill_passports WHERE user_id = :uid AND is_revoked = 0");
$passStmt->execute([':uid' => $userId]);
$passportCount = (int)$passStmt->fetchColumn();

$reqStmt = $pdo->prepare("SELECT COUNT(*) FROM marketplace_consents WHERE student_id = :uid AND status = 'requested'");
$reqStmt->execute([':uid' => $userId]);
$pendingConsents = (int)$reqStmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="<?= $lang === 'bn' ? 'bn' : 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Workspace Hub — Dishari OS | Zero Core</title>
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

        /* TOP NAVIGATION BAR */
        .topbar {
            background: var(--white);
            border-bottom: 1px solid var(--line);
            padding: 16px 36px;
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
            font-family: <?= $is2g ? "system-ui, sans-serif" : "'Syne', sans-serif" ?>;
            font-weight: 800;
            font-size: 1.1rem;
        }
        .brand .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--emerald); }

        .top-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }
        .chip-btn {
            padding: 7px 14px;
            border-radius: 999px;
            border: 1.5px solid var(--line);
            background: var(--white);
            color: var(--ink);
            font-size: 0.8rem;
            font-weight: 700;
            cursor: pointer;
        }
        .chip-btn.active-2g {
            background: #fef3c7;
            border-color: #f59e0b;
            color: #92400e;
        }
        .logout-link {
            text-decoration: none;
            color: #dc2626;
            font-size: 0.82rem;
            font-weight: 700;
            padding: 7px 14px;
            border-radius: 999px;
            background: #fef2f2;
            border: 1px solid #fecaca;
        }

        .container {
            max-width: 1240px;
            margin: 0 auto;
            padding: 32px 24px;
        }

        /* PROFILE & STAT BANNER */
        .welcome-banner {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 24px;
            padding: 28px 32px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
        }
        .kicker {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #047857;
            background: var(--emerald-soft);
            padding: 4px 11px;
            border-radius: 999px;
            margin-bottom: 8px;
        }
        h1 {
            font-family: <?= $is2g ? "system-ui, sans-serif" : "'Syne', sans-serif" ?>;
            font-size: 1.9rem;
            font-weight: 800;
            letter-spacing: -0.03em;
        }
        .meta-line {
            color: var(--muted);
            font-size: 0.9rem;
            margin-top: 4px;
        }
        .kpi-row {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }
        .kpi-box {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 12px 18px;
            min-width: 115px;
        }
        .kpi-box span {
            display: block;
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--muted);
            text-transform: uppercase;
        }
        .kpi-box strong {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--ink);
        }

        /* 6-MODULE GRID (SEPARATE DEDICATED PAGES) */
        .section-title {
            font-size: 0.78rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 14px;
        }
        .feature-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }
        .feature-card {
            background: var(--white);
            border: 1.5px solid var(--line);
            border-radius: 22px;
            padding: 26px;
            text-decoration: none;
            color: var(--ink);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
        }
        .feature-card:hover {
            transform: translateY(-3px);
            border-color: var(--ink);
            box-shadow: 0 14px 32px rgba(9, 9, 11, 0.06);
        }
        .card-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
        }
        .icon-badge {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: var(--surface);
            border: 1px solid var(--line);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
        }
        .live-tag {
            font-size: 0.74rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
            background: var(--emerald-soft);
            color: #047857;
        }
        .live-tag.warn {
            background: #fef3c7;
            color: #92400e;
        }
        .feature-card h2 {
            font-family: <?= $is2g ? "system-ui, sans-serif" : "'Syne', sans-serif" ?>;
            font-size: 1.18rem;
            font-weight: 800;
            margin-bottom: 8px;
        }
        .feature-card p {
            font-size: 0.87rem;
            color: var(--muted);
            line-height: 1.55;
            margin-bottom: 22px;
        }
        .launch-btn {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            padding: 12px 18px;
            border-radius: 999px;
            background: var(--ink);
            color: var(--white);
            font-size: 0.85rem;
            font-weight: 700;
        }

        .footer-bar {
            margin-top: 36px;
            padding-top: 18px;
            border-top: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            font-size: 0.8rem;
            color: var(--muted);
        }

        @media (max-width: 980px) {
            .feature-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 640px) {
            .feature-grid { grid-template-columns: 1fr; }
            .topbar { padding: 14px 18px; }
        }
    </style>
</head>
<body>

    <header class="topbar">
        <a href="../index.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>

        <div class="top-controls">
            <!-- Toggle 2G Lite Mode (Persists to user_preferences in dishari_os) -->
            <form method="POST" style="display:inline;">
                <input type="hidden" name="pref_action" value="toggle_2g">
                <input type="hidden" name="current_2g" value="<?= $is2g ? 1 : 0 ?>">
                <button type="submit" class="chip-btn <?= $is2g ? 'active-2g' : '' ?>">
                    📡 2G Lite: <?= $is2g ? 'ON' : 'OFF' ?>
                </button>
            </form>

            <!-- Toggle Bangla / English (Persists to user_preferences in dishari_os) -->
            <form method="POST" style="display:inline;">
                <input type="hidden" name="pref_action" value="toggle_lang">
                <input type="hidden" name="current_lang" value="<?= htmlspecialchars($lang) ?>">
                <button type="submit" class="chip-btn">
                    🌐 <?= $lang === 'bn' ? 'বাংলা (Switch to EN)' : 'English (বাংলায় দেখুন)' ?>
                </button>
            </form>

            <a href="logout.php" class="logout-link">Sign out →</a>
        </div>
    </header>

    <main class="container">
        <!-- STUDENT PROFILE & LIVE METRICS -->
        <section class="welcome-banner">
            <div>
                <span class="kicker"><?= htmlspecialchars($student['institution_type']) ?> Track • <?= htmlspecialchars($student['class_level']) ?></span>
                <h1>
                    <?= $lang === 'bn'
                        ? 'স্বাগতম, ' . htmlspecialchars($student['full_name'])
                        : 'Welcome, ' . htmlspecialchars($student['full_name']) ?>
                </h1>
                <p class="meta-line">
                    <?= htmlspecialchars($student['institution_name']) ?> • Group: <strong><?= htmlspecialchars($displaySubject) ?></strong>
                </p>
            </div>

            <div class="kpi-row">
                <div class="kpi-box">
                    <span>Total XP</span>
                    <strong>⚡ <?= (int)$student['xp_points'] ?></strong>
                </div>
                <div class="kpi-box">
                    <span>Streak</span>
                    <strong>🔥 <?= (int)$student['streak_days'] ?>d</strong>
                </div>
                <div class="kpi-box">
                    <span>Bloom Avg</span>
                    <strong>📊 <?= $avgMastery ?>%</strong>
                </div>
                <div class="kpi-box">
                    <span>Passports</span>
                    <strong>🪪 <?= $passportCount ?></strong>
                </div>
            </div>
        </section>

        <!-- DEDICATED FEATURE PAGES LAUNCHER -->
        <div class="section-title">
            <?= $lang === 'bn' ? 'আপনার লার্নিং ও ক্যারিয়ার মডিউলসমূহ (প্রতিটি ফিচারের আলাদা পেজ)' : 'Student Learning & Workforce Modules (Dedicated Pages)' ?>
        </div>

        <div class="feature-grid">
            <!-- 1. AI TEACHER -->
            <a href="api_tutor.php" class="feature-card">
                <div>
                    <div class="card-head">
                        <div class="icon-badge">🤖</div>
                        <span class="live-tag"><?= $conceptCount ?> NCTB Chapters</span>
                    </div>
                    <h2><?= $lang === 'bn' ? 'এআই শিক্ষক (AI Teacher)' : 'Curriculum AI Teacher' ?></h2>
                    <p>
                        <?= $lang === 'bn'
                            ? 'সোক্রেটিক, ব্লুম ল্যাডার, ফাইনম্যান ও স্ক্যাফোল্ডিং—৪টি পদ্ধতিতে পাঠ্যবইয়ের সূত্র ও গ্রাউন্ডিং স্কোরসহ উত্তর পান।'
                            : 'Ask questions in Bangla or English across 4 pedagogy modes with NCTB/OpenStax citations and live explainability trace.' ?>
                    </p>
                </div>
                <div class="launch-btn"><span>Open AI Teacher</span><span>↗</span></div>
            </a>

            <!-- 2. 4-PART LEARNING QUESTS -->
            <a href="quests.php" class="feature-card">
                <div>
                    <div class="card-head">
                        <div class="icon-badge">🎯</div>
                        <span class="live-tag"><?= $questCount ?> Active Quests</span>
                    </div>
                    <h2><?= $lang === 'bn' ? 'লার্নিং কোয়েস্ট (Quests)' : '4-Part Learning Quests' ?></h2>
                    <p>
                        <?= $lang === 'bn'
                            ? 'Concept Sandbox, Adaptive Sprint, Real-World Challenge ও Co-op League সমাধান করে XP ও দক্ষতা বাড়ান।'
                            : 'Climb Concept Sandbox, Adaptive Sprint, Real-World Challenges, and Co-op Boss battles in Math, Science & ICT.' ?>
                    </p>
                </div>
                <div class="launch-btn"><span>Start Quests</span><span>↗</span></div>
            </a>

            <!-- 3. BLOOM'S MASTERY RADAR -->
            <a href="bloom_radar.php" class="feature-card">
                <div>
                    <div class="card-head">
                        <div class="icon-badge">📊</div>
                        <span class="live-tag"><?= $avgMastery ?>% Mastery</span>
                    </div>
                    <h2><?= $lang === 'bn' ? 'ব্লুমস মাস্টারি রাডার' : 'Bloom’s Mastery Radar' ?></h2>
                    <p>
                        <?= $lang === 'bn'
                            ? 'Remember থেকে Create পর্যন্ত ব্লুমস ট্যাক্সোনমির ৬টি স্তরে আপনার বিষয়ভিত্তিক অগ্রগতি ও দুর্বলতা দেখুন।'
                            : 'Visualize your 6-tier cognitive progression (Remember to Create) and Rasch ability score per NCTB chapter.' ?>
                    </p>
                </div>
                <div class="launch-btn"><span>View Bloom Radar</span><span>↗</span></div>
            </a>

            <!-- 4. SNAP-TO-SOLVE AUTOPSY -->
            <a href="snap_solve.php" class="feature-card">
                <div>
                    <div class="card-head">
                        <div class="icon-badge">📸</div>
                        <span class="live-tag"><?= $snapCount ?> Autopsies</span>
                    </div>
                    <h2><?= $lang === 'bn' ? 'স্ন্যাপ-টু-সলভ (Snap-to-Solve)' : 'Snap-to-Solve Autopsy' ?></h2>
                    <p>
                        <?= $lang === 'bn'
                            ? 'হাতে লেখা বা টাইপ করা অঙ্কের সমাধানের ঠিক কোন লাইনে ভুল হয়েছে তা শনাক্ত করুন এবং ৩টি অনুশীলন পান।'
                            : 'Pinpoint the exact line where a sign, step, or formula slipped in your work and get 3 targeted remediation drills.' ?>
                    </p>
                </div>
                <div class="launch-btn"><span>Run Mistake Autopsy</span><span>↗</span></div>
            </a>

            <!-- 5. CAREER NAVIGATOR & SKILLBRIDGE -->
            <a href="career_navigator.php" class="feature-card">
                <div>
                    <div class="card-head">
                        <div class="icon-badge">🧭</div>
                        <span class="live-tag"><?= $occCount ?> O*NET Careers</span>
                    </div>
                    <h2><?= $lang === 'bn' ? 'ক্যারিয়ার নেভিগেটর ও স্কিলব্রিজ' : 'Career Navigator & SkillBridge' ?></h2>
                    <p>
                        <?= $lang === 'bn'
                            ? 'আপনার অর্জিত দক্ষতার সাথে বাস্তব পেশার ম্যাচিং, স্কিল গ্যাপ এবং বাস্তব কর্মক্ষেত্রের সিমুলেশন সম্পন্ন করুন।'
                            : 'Map your mastery to O*NET jobs in Bangladesh, spot your biggest skill gap, and complete real-world work labs.' ?>
                    </p>
                </div>
                <div class="launch-btn"><span>Explore Careers & Labs</span><span>↗</span></div>
            </a>

            <!-- 6. QR SKILL PASSPORT & CONSENT MARKETPLACE -->
            <a href="skill_passport.php" class="feature-card">
                <div>
                    <div class="card-head">
                        <div class="icon-badge">🪪</div>
                        <span class="live-tag <?= $pendingConsents > 0 ? 'warn' : '' ?>">
                            <?= $pendingConsents > 0 ? "{$pendingConsents} Pending Request" : "{$passportCount} Verified Passports" ?>
                        </span>
                    </div>
                    <h2><?= $lang === 'bn' ? 'কিউআর স্কিল পাসপোর্ট ও মার্কেটপ্লেস' : 'QR Skill Passport & Marketplace' ?></h2>
                    <p>
                        <?= $lang === 'bn'
                            ? '৩ প্রশ্নের এআই ভাইভা দিয়ে SHA-256 পাসপোর্ট তৈরি করুন এবং নিয়োগদাতাদের পরিচয় দেখার অনুমতি নিয়ন্ত্রণ করুন।'
                            : 'Pass a 3-question AI Viva to mint a self-verifying QR passport and approve/decline employer contact requests.' ?>
                    </p>
                </div>
                <div class="launch-btn"><span>Open Passport & Viva</span><span>↗</span></div>
            </a>
        </div>

        <footer class="footer-bar">
            <span><strong>Dishari OS</strong> • দিশারী (Student Portal • DB: dishari_os)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>
</body>
</html>