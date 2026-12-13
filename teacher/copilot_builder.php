<?php
// ============================================================================
// DISHARI OS — TEACHER CO-PILOT: NCTB CQ/MCQ & KB CHUNK BUILDER (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header('Location: login.php');
    exit;
}

$teacherId = (int)$_SESSION['user_id'];
$flash     = '';
$errMsg    = '';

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

// Fetch All Curriculum Concepts from dishari_os
$concepts = $pdo->query("
    SELECT c.id, c.concept_code, c.chapter_ref, c.title_en, c.title_bn, s.code AS subject_code
    FROM curriculum_concepts c
    JOIN subjects s ON s.id = c.subject_id
    ORDER BY s.id ASC, c.id ASC
")->fetchAll();

// ============================================================================
// HANDLE POST ACTIONS: PUBLISH QUEST (MCQ/CQ) OR PUBLISH KB PASSAGE
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Publish NCTB MCQ / CQ directly into quest_activities
    if ($action === 'publish_quest') {
        $conceptId   = (int)($_POST['concept_id'] ?? 0);
        $questStage  = $_POST['quest_stage'] ?? 'adaptive_sprint';
        $bloomLevel  = $_POST['bloom_level'] ?? 'understand';
        $xpReward    = max(10, min(100, (int)($_POST['xp_reward'] ?? 20)));
        $promptEn    = trim($_POST['prompt_en'] ?? '');
        $promptBn    = trim($_POST['prompt_bn'] ?? '');
        $optA        = trim($_POST['opt_a'] ?? '');
        $optB        = trim($_POST['opt_b'] ?? '');
        $optC        = trim($_POST['opt_c'] ?? '');
        $optD        = trim($_POST['opt_d'] ?? '');
        $correctAns  = trim($_POST['correct_answer'] ?? '');
        $expEn       = trim($_POST['explanation_en'] ?? '');
        $expBn       = trim($_POST['explanation_bn'] ?? '');

        $validStages = ['concept_sandbox', 'adaptive_sprint', 'real_world_challenge', 'coop_boss'];
        $validBlooms = ['remember', 'understand', 'apply', 'analyse', 'evaluate', 'create'];

        if ($conceptId <= 0 || $promptEn === '' || $promptBn === '' || $correctAns === '') {
            $errMsg = 'Please select a chapter and fill in the English prompt, Bangla prompt, and exact Answer Key.';
        } elseif (!in_array($questStage, $validStages, true) || !in_array($bloomLevel, $validBlooms, true)) {
            $errMsg = 'Invalid quest stage or Bloom level selected.';
        } else {
            $optionsArray = array_values(array_filter([$optA, $optB, $optC, $optD], fn($v) => $v !== ''));
            $optionsJson  = !empty($optionsArray) ? json_encode($optionsArray, JSON_UNESCAPED_UNICODE) : null;

            try {
                $insQ = $pdo->prepare("
                    INSERT INTO quest_activities (
                        concept_id, quest_stage, bloom_level, prompt_en, prompt_bn,
                        options_json, correct_answer, explanation_en, explanation_bn, xp_reward
                    ) VALUES (
                        :cid, :stage, :bloom, :pen, :pbn,
                        :opts, :ans, :een, :ebn, :xp
                    )
                ");
                $insQ->execute([
                    ':cid'   => $conceptId,
                    ':stage' => $questStage,
                    ':bloom' => $bloomLevel,
                    ':pen'   => $promptEn,
                    ':pbn'   => $promptBn,
                    ':opts'  => $optionsJson,
                    ':ans'   => $correctAns,
                    ':een'   => $expEn !== '' ? $expEn : 'Verified NCTB curriculum answer key.',
                    ':ebn'   => $expBn !== '' ? $expBn : 'এনসিটিবি পাঠ্যবই ভিত্তিক সঠিক উত্তর।',
                    ':xp'    => $xpReward,
                ]);
                $newQuestId = (int)$pdo->lastInsertId();

                logAudit($pdo, $teacherId, 'teacher', 'TEACHER_PUBLISHED_QUEST', 'quest:' . $newQuestId, [
                    'stage' => $questStage,
                    'bloom' => $bloomLevel,
                ]);
                $flash = "✓ Published Question #{$newQuestId} to Student Learning Quests! Students can solve it immediately.";
            } catch (Throwable $e) {
                $errMsg = 'Database error: ' . htmlspecialchars($e->getMessage());
            }
        }
    }

    // 2. Publish Verified NCTB / OpenStax Chunk into kb_chunks
    if ($action === 'publish_kb') {
        $conceptId      = (int)($_POST['kb_concept_id'] ?? 0);
        $sourceName     = trim($_POST['source_name'] ?? 'NCTB');
        $chapterPointer = trim($_POST['chapter_pointer'] ?? '');
        $contentEn      = trim($_POST['content_en'] ?? '');
        $contentBn      = trim($_POST['content_bn'] ?? '');
        $keywordsEn     = trim($_POST['keywords_en'] ?? '');
        $keywordsBn     = trim($_POST['keywords_bn'] ?? '');

        if ($conceptId <= 0 || $chapterPointer === '' || $contentEn === '' || $contentBn === '') {
            $errMsg = 'Please complete Chapter, Chapter Pointer, English Passage, and Bangla Passage.';
        } else {
            try {
                $insKb = $pdo->prepare("
                    INSERT INTO kb_chunks (
                        concept_id, source_name, chapter_pointer, license_type,
                        content_en, content_bn, keywords_en, keywords_bn
                    ) VALUES (
                        :cid, :src, :ptr, 'NCTB Reference',
                        :cen, :cbn, :ken, :kbn
                    )
                ");
                $insKb->execute([
                    ':cid' => $conceptId,
                    ':src' => $sourceName,
                    ':ptr' => $chapterPointer,
                    ':cen' => $contentEn,
                    ':cbn' => $contentBn,
                    ':ken' => $keywordsEn,
                    ':kbn' => $keywordsBn,
                ]);
                $newKbId = (int)$pdo->lastInsertId();

                logAudit($pdo, $teacherId, 'teacher', 'TEACHER_ADDED_KB_CHUNK', 'kb_chunks:' . $newKbId);
                $flash = "✓ Added Curriculum Passage #{$newKbId} to kb_chunks. The Student AI Teacher can now cite it!";
            } catch (Throwable $e) {
                $errMsg = 'Database error: ' . htmlspecialchars($e->getMessage());
            }
        }
    }
}

// Fetch Recently Published Quests from dishari_os
$recentQuests = $pdo->query("
    SELECT q.id, q.quest_stage, q.bloom_level, q.prompt_en, q.prompt_bn, q.correct_answer, q.xp_reward,
           s.code AS subject_code, c.title_en AS concept_en
    FROM quest_activities q
    JOIN curriculum_concepts c ON c.id = q.concept_id
    JOIN subjects s ON s.id = c.subject_id
    ORDER BY q.id DESC
    LIMIT 8
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NCTB CQ & MCQ Co-Pilot — Dishari OS | Zero Core</title>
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
            grid-template-columns: 1.15fr 0.85fr;
            gap: 22px;
            margin-bottom: 30px;
        }
        .card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 24px;
        }
        .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }

        label.field-label {
            display: block;
            font-size: 0.78rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        input, select, textarea {
            width: 100%;
            padding: 10px 13px;
            border: 1.5px solid var(--line);
            border-radius: 11px;
            font-family: inherit;
            font-size: 0.88rem;
            background: var(--white);
            margin-bottom: 12px;
        }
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

        .table-card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 24px;
            overflow-x: auto;
        }
        table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
        th, td { text-align: left; padding: 12px 10px; border-bottom: 1px solid var(--line); }
        th { font-size: 0.74rem; text-transform: uppercase; color: var(--muted); }
        .pill {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            background: #eff6ff;
            color: #1d4ed8;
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
            .grid-2, .row-2 { grid-template-columns: 1fr; }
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
        <h1>NCTB CQ & MCQ Co-Pilot Builder</h1>
        <p class="sub">Author bilingual Creative Questions (সৃজনশীল), Bloom-tagged MCQs, and textbook grounding passages directly into <strong>dishari_os</strong>.</p>

        <?php if ($flash !== ''): ?><div class="flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
        <?php if ($errMsg !== ''): ?><div class="err"><?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

        <div class="grid-2">
            <!-- LEFT: PUBLISH CQ / MCQ TO STUDENT QUESTS -->
            <section class="card">
                <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:4px;">1. Publish Question to Student Quests</h2>
                <p style="font-size:0.83rem; color:var(--muted); margin-bottom:16px;">Writes directly into <code>quest_activities</code> and appears live in <code>student/quests.php</code>.</p>

                <form method="POST">
                    <input type="hidden" name="action" value="publish_quest">

                    <label class="field-label">NCTB Chapter / Concept *</label>
                    <select name="concept_id" required>
                        <option value="">Select NCTB Chapter...</option>
                        <?php foreach ($concepts as $c): ?>
                            <option value="<?= (int)$c['id'] ?>">
                                <?= htmlspecialchars($c['subject_code'] . ' • ' . $c['title_en'] . ' (' . $c['chapter_ref'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <div class="row-2">
                        <div>
                            <label class="field-label">Quest Stage *</label>
                            <select name="quest_stage">
                                <option value="concept_sandbox">1. Concept Sandbox</option>
                                <option value="adaptive_sprint" selected>2. Adaptive Sprint</option>
                                <option value="real_world_challenge">3. Real-World Challenge (CQ)</option>
                                <option value="coop_boss">4. Co-op Boss Battle</option>
                            </select>
                        </div>
                        <div>
                            <label class="field-label">Bloom's Taxonomy Tier *</label>
                            <select name="bloom_level">
                                <option value="remember">Remember (জ্ঞান)</option>
                                <option value="understand" selected>Understand (অনুধাবন)</option>
                                <option value="apply">Apply (প্রয়োগ)</option>
                                <option value="analyse">Analyse (উচ্চতর দক্ষতা)</option>
                                <option value="evaluate">Evaluate</option>
                                <option value="create">Create</option>
                            </select>
                        </div>
                    </div>

                    <label class="field-label">Question / CQ Stem (English) *</label>
                    <textarea name="prompt_en" rows="2" placeholder="Enter question or Creative Question scenario in English..." required></textarea>

                    <label class="field-label">প্রশ্ন / সৃজনশীল উদ্দীপক (বাংলা) *</label>
                    <textarea name="prompt_bn" rows="2" placeholder="বাংলায় প্রশ্ন বা সৃজনশীল উদ্দীপক লিখুন..." required></textarea>

                    <label class="field-label">MCQ Options (Leave blank for open CQ / numerical answer)</label>
                    <div class="row-2">
                        <input type="text" name="opt_a" placeholder="Option A">
                        <input type="text" name="opt_b" placeholder="Option B">
                        <input type="text" name="opt_c" placeholder="Option C">
                        <input type="text" name="opt_d" placeholder="Option D">
                    </div>

                    <div class="row-2">
                        <div>
                            <label class="field-label">Exact Answer Key *</label>
                            <input type="text" name="correct_answer" placeholder="Must match winning option or exact value" required>
                        </div>
                        <div>
                            <label class="field-label">XP Reward</label>
                            <input type="number" name="xp_reward" value="25" min="10" max="100">
                        </div>
                    </div>

                    <div class="row-2">
                        <div>
                            <label class="field-label">Answer Key Explanation (English)</label>
                            <input type="text" name="explanation_en" placeholder="Step-by-step solution note">
                        </div>
                        <div>
                            <label class="field-label">উত্তর ব্যাখ্যা (বাংলা)</label>
                            <input type="text" name="explanation_bn" placeholder="সমাধানের সংক্ষিপ্ত ব্যাখ্যা">
                        </div>
                    </div>

                    <button type="submit" class="btn-dark">Publish Live to Student Quests ↗</button>
                </form>
            </section>

            <!-- RIGHT: ADD GROUNDED PASSAGE TO KB_CHUNKS -->
            <section class="card">
                <h2 style="font-size:1.12rem; font-weight:800; margin-bottom:4px;">2. Add AI Teacher Knowledge Passage</h2>
                <p style="font-size:0.83rem; color:var(--muted); margin-bottom:16px;">Adds a verified NCTB or OpenStax summary into <code>kb_chunks</code> so the AI Teacher cites it with high grounding.</p>

                <form method="POST">
                    <input type="hidden" name="action" value="publish_kb">

                    <label class="field-label">Linked Concept *</label>
                    <select name="kb_concept_id" required>
                        <option value="">Select NCTB Concept...</option>
                        <?php foreach ($concepts as $c): ?>
                            <option value="<?= (int)$c['id'] ?>">
                                <?= htmlspecialchars($c['subject_code'] . ' • ' . $c['title_en']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <div class="row-2">
                        <div>
                            <label class="field-label">Source Name</label>
                            <select name="source_name">
                                <option value="NCTB">NCTB Textbook</option>
                                <option value="OpenStax">OpenStax (CC BY 4.0)</option>
                            </select>
                        </div>
                        <div>
                            <label class="field-label">Chapter Pointer *</label>
                            <input type="text" name="chapter_pointer" placeholder="e.g., NCTB Physics Ch 4, Sec 4.2" required>
                        </div>
                    </div>

                    <label class="field-label">Verified Summary (English) *</label>
                    <textarea name="content_en" rows="3" placeholder="Concise curriculum-accurate summary..." required></textarea>

                    <label class="field-label">পাঠ্যবই সারসংক্ষেপ (বাংলা) *</label>
                    <textarea name="content_bn" rows="3" placeholder="এনসিটিবি পাঠ্যবই অনুযায়ী মূল সূত্র বা ব্যাখ্যা..." required></textarea>

                    <div class="row-2">
                        <div>
                            <label class="field-label">Search Keywords (EN)</label>
                            <input type="text" name="keywords_en" placeholder="force, mass, newton, acceleration">
                        </div>
                        <div>
                            <label class="field-label">সার্চ কিওয়ার্ড (BN)</label>
                            <input type="text" name="keywords_bn" placeholder="বল, ভর, ত্বরণ, নিউটনের সূত্র">
                        </div>
                    </div>

                    <button type="submit" class="btn-dark">Save Passage to AI Knowledge Base ↗</button>
                </form>
            </section>
        </div>

        <!-- LIVE PUBLISHED QUESTIONS TABLE -->
        <section class="table-card">
            <h2 style="font-size:1.1rem; font-weight:800; margin-bottom:14px;">Live Quest Pool in dishari_os (Latest 8)</h2>
            <?php if (empty($recentQuests)): ?>
                <p style="color:var(--muted); font-size:0.88rem;">No quests published yet. Use the form above to publish your first NCTB MCQ or Creative Question!</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Subject & Chapter</th>
                            <th>Stage & Bloom</th>
                            <th>Question Prompt</th>
                            <th>Answer Key</th>
                            <th>XP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentQuests as $rq): ?>
                            <tr>
                                <td>#<?= (int)$rq['id'] ?></td>
                                <td><strong><?= htmlspecialchars($rq['subject_code']) ?></strong><br><small style="color:var(--muted);"><?= htmlspecialchars($rq['concept_en']) ?></small></td>
                                <td><span class="pill"><?= htmlspecialchars($rq['quest_stage'] . ' • ' . $rq['bloom_level']) ?></span></td>
                                <td><?= htmlspecialchars($rq['prompt_en']) ?><br><small style="color:var(--muted);"><?= htmlspecialchars($rq['prompt_bn']) ?></small></td>
                                <td><strong><?= htmlspecialchars($rq['correct_answer']) ?></strong></td>
                                <td>+<?= (int)$rq['xp_reward'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (Teacher Co-Pilot Builder)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>
</body>
</html>