<?php
// ============================================================================
// DISHARI OS — DEDICATED AI TEACHER PAGE (dishari_os)
// Developed by Zero Core
// ============================================================================
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$notice = '';

// Handle Session Actions (New Session / Escalate to Teacher)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['session_action'] ?? '';
    if ($act === 'new_session') {
        $pdo->prepare("UPDATE tutor_sessions SET status = 'completed' WHERE user_id = :uid AND status = 'active'")
            ->execute([':uid' => $userId]);
        $notice = '✓ Started a fresh AI tutoring session.';
    } elseif ($act === 'escalate_teacher') {
        $pdo->prepare("UPDATE tutor_sessions SET status = 'escalated_to_teacher' WHERE user_id = :uid AND status = 'active'")
            ->execute([':uid' => $userId]);
        logAudit($pdo, $userId, 'student', 'TUTOR_SESSION_ESCALATED', 'user:' . $userId);
        $notice = '✓ Current session escalated to your Teacher’s Misconception Radar.';
    }
}

// Fetch Student Profile & Preferences
$stmt = $pdo->prepare("
    SELECT u.full_name, s.class_level, s.subject_group, s.subject_other_detail, s.xp_points,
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

// Fetch All Curriculum Concepts from dishari_os
$concepts = $pdo->query("
    SELECT c.id, c.concept_code, c.chapter_ref, c.title_en, c.title_bn, s.code AS subject_code
    FROM curriculum_concepts c
    JOIN subjects s ON s.id = c.subject_id
    ORDER BY c.id ASC
")->fetchAll();

// Fetch Active Guardrail Threshold
$gStmt = $pdo->query("SELECT setting_value FROM system_guardrails WHERE setting_key = 'grounding_threshold' LIMIT 1");
$activeThreshold = ($gRow = $gStmt->fetch()) ? $gRow['setting_value'] : '0.450';

// Fetch Active Session & Recent Turns
$sessStmt = $pdo->prepare("SELECT * FROM tutor_sessions WHERE user_id = :uid AND status = 'active' ORDER BY id DESC LIMIT 1");
$sessStmt->execute([':uid' => $userId]);
$activeSession = $sessStmt->fetch();

$turns = [];
if ($activeSession) {
    $tStmt = $pdo->prepare("SELECT * FROM tutor_turns WHERE session_id = :sid ORDER BY id ASC LIMIT 40");
    $tStmt->execute([':sid' => (int)$activeSession['id']]);
    $turns = $tStmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="<?= $lang === 'bn' ? 'bn' : 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Teacher — Dishari OS | Zero Core</title>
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
        .nav-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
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
        .xp-pill {
            padding: 7px 14px;
            border-radius: 999px;
            background: var(--emerald-soft);
            color: #047857;
            font-size: 0.82rem;
            font-weight: 800;
        }

        .container { max-width: 1280px; margin: 0 auto; padding: 26px 24px; }
        .notice {
            background: var(--emerald-soft);
            border: 1px solid #a7f3d0;
            color: #065f46;
            padding: 12px 16px;
            border-radius: 12px;
            font-size: 0.86rem;
            font-weight: 600;
            margin-bottom: 18px;
        }

        .layout-grid {
            display: grid;
            grid-template-columns: 1.45fr 0.55fr;
            gap: 20px;
        }
        .card {
            background: var(--white);
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 24px;
        }
        .card-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 16px;
        }
        h1 {
            font-family: <?= $is2g ? "system-ui, sans-serif" : "'Syne', sans-serif" ?>;
            font-size: 1.5rem;
            font-weight: 800;
            letter-spacing: -0.03em;
        }
        .sub { font-size: 0.85rem; color: var(--muted); margin-top: 3px; }

        /* 4 PEDAGOGY MODE BUTTONS */
        .pedagogy-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 8px;
            margin-bottom: 16px;
        }
        .ped-btn {
            padding: 10px 12px;
            border-radius: 12px;
            border: 1.5px solid var(--line);
            background: var(--white);
            text-align: left;
            cursor: pointer;
            transition: all 0.15s;
        }
        .ped-btn strong { display: block; font-size: 0.8rem; color: var(--ink); }
        .ped-btn span { display: block; font-size: 0.7rem; color: var(--muted); margin-top: 2px; }
        .ped-btn.active {
            background: var(--ink);
            border-color: var(--ink);
        }
        .ped-btn.active strong { color: var(--white); }
        .ped-btn.active span { color: #cbd5e1; }

        /* CHAT STREAM */
        .chat-stream {
            height: 410px;
            overflow-y: auto;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 18px;
            display: flex;
            flex-direction: column;
            gap: 14px;
            margin-bottom: 14px;
        }
        .bubble {
            max-width: 84%;
            padding: 13px 17px;
            border-radius: 18px;
            font-size: 0.92rem;
            line-height: 1.6;
            white-space: pre-line;
        }
        .bubble.student {
            align-self: flex-end;
            background: var(--ink);
            color: var(--white);
            border-bottom-right-radius: 4px;
        }
        .bubble.tutor {
            align-self: flex-start;
            background: var(--white);
            border: 1px solid var(--line);
            color: var(--ink);
            border-bottom-left-radius: 4px;
        }
        .cite-tag {
            display: block;
            margin-top: 8px;
            padding-top: 6px;
            border-top: 1px dashed var(--line);
            font-size: 0.74rem;
            font-weight: 700;
            color: #047857;
        }

        /* INPUT BAR */
        .compose-bar {
            display: grid;
            grid-template-columns: 210px 1fr auto;
            gap: 10px;
        }
        select, input[type="text"] {
            padding: 12px 14px;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            font-family: inherit;
            font-size: 0.92rem;
            background: var(--white);
        }
        .btn-send {
            padding: 12px 22px;
            border: none;
            border-radius: 12px;
            background: var(--ink);
            color: var(--white);
            font-weight: 700;
            font-size: 0.9rem;
            cursor: pointer;
        }
        .btn-send:hover { background: #27272a; }

        /* EXPLAINABILITY & SESSION CONTROLS */
        .trace-box {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 13px 15px;
            margin-bottom: 12px;
            font-size: 0.83rem;
        }
        .trace-box strong { display: block; font-size: 0.76rem; text-transform: uppercase; color: var(--muted); margin-bottom: 4px; }
        .trace-val { font-weight: 700; color: var(--ink); }

        .btn-outline-sm {
            width: 100%;
            padding: 10px 14px;
            border-radius: 12px;
            border: 1.5px solid var(--line);
            background: var(--white);
            font-size: 0.82rem;
            font-weight: 700;
            cursor: pointer;
            margin-top: 8px;
        }
        .btn-outline-sm:hover { border-color: var(--ink); }
        .btn-warn-sm {
            width: 100%;
            padding: 10px 14px;
            border-radius: 12px;
            border: 1.5px solid #fde68a;
            background: #fffbeb;
            color: #92400e;
            font-size: 0.82rem;
            font-weight: 700;
            cursor: pointer;
            margin-top: 8px;
        }

        .foot-bar {
            margin-top: 28px;
            padding-top: 16px;
            border-top: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            font-size: 0.8rem;
            color: var(--muted);
        }
        @media (max-width: 980px) {
            .layout-grid { grid-template-columns: 1fr; }
            .pedagogy-grid { grid-template-columns: 1fr 1fr; }
            .compose-bar { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <header class="topbar">
        <a href="dashboard.php" class="brand"><span class="dot"></span> DISHARI<strong>OS</strong></a>
        <div class="nav-actions">
            <span class="xp-pill" id="xpDisplay">⚡ <?= (int)$student['xp_points'] ?> XP</span>
            <button type="button" class="btn-back" id="langBtn" data-lang="<?= htmlspecialchars($lang) ?>">
                🌐 <?= $lang === 'bn' ? 'বাংলা' : 'English' ?>
            </button>
            <a href="dashboard.php" class="btn-back">← Back to Dashboard</a>
        </div>
    </header>

    <main class="container">
        <?php if ($notice !== ''): ?>
            <div class="notice"><?= htmlspecialchars($notice) ?></div>
        <?php endif; ?>

        <div class="layout-grid">
            <!-- LEFT: AI TEACHER WORKSPACE -->
            <section class="card">
                <div class="card-header">
                    <div>
                        <h1>Curriculum-Grounded AI Teacher</h1>
                        <p class="sub">No answer without an NCTB or OpenStax source • Deterministic policy engine</p>
                    </div>
                    <span id="netStatus" style="font-size:0.76rem; font-weight:700; color:#047857; background:var(--emerald-soft); padding:5px 11px; border-radius:999px;">
                        ● Online Sync Ready
                    </span>
                </div>

                <!-- 4 TEACHING METHODS SELECTOR -->
                <div class="pedagogy-grid" id="pedagogySelector">
                    <button type="button" class="ped-btn active" data-mode="socratic">
                        <strong>🤔 Socratic</strong>
                        <span>Guiding questions first</span>
                    </button>
                    <button type="button" class="ped-btn" data-mode="bloom_ladder">
                        <strong>🪜 Bloom Ladder</strong>
                        <span>Step up cognitive levels</span>
                    </button>
                    <button type="button" class="ped-btn" data-mode="feynman">
                        <strong>🧠 Feynman</strong>
                        <span>Teach back simply</span>
                    </button>
                    <button type="button" class="ped-btn" data-mode="scaffolding">
                        <strong>🧱 Scaffolding</strong>
                        <span>Fading step-by-step hints</span>
                    </button>
                </div>

                <!-- CHAT STREAM -->
                <div class="chat-stream" id="chatStream">
                    <?php if (empty($turns)): ?>
                        <div class="bubble tutor">
                            <?= $lang === 'bn'
                                ? 'আসসালামু আলাইকুম ' . htmlspecialchars($student['full_name']) . '! আমি দিশারী এআই শিক্ষক। উপরে যেকোনো একটি শিক্ষণ পদ্ধতি বেছে নিয়ে তোমার পাঠ্যবইয়ের প্রশ্ন করো।'
                                : 'Welcome ' . htmlspecialchars($student['full_name']) . '! Select one of the 4 teaching methods above and ask any question from your NCTB syllabus.' ?>
                            <span class="cite-tag">Policy Engine • Grounding Threshold: <?= htmlspecialchars($activeThreshold) ?></span>
                        </div>
                    <?php else: ?>
                        <?php foreach ($turns as $t): ?>
                            <div class="bubble <?= htmlspecialchars($t['sender']) ?>">
                                <?= htmlspecialchars($t['redacted_message']) ?>
                                <?php if ($t['sender'] === 'tutor'): ?>
                                    <span class="cite-tag">
                                        Decision: <?= htmlspecialchars($t['policy_decision']) ?> • Grounding Score: <?= htmlspecialchars($t['grounding_score']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- COMPOSE BAR -->
                <form id="askForm" class="compose-bar">
                    <select id="conceptId">
                        <option value="">Auto-Detect Chapter (<?= count($concepts) ?>)</option>
                        <?php foreach ($concepts as $c): ?>
                            <option value="<?= (int)$c['id'] ?>">
                                <?= htmlspecialchars($c['subject_code'] . ' • ' . $c['title_en']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" id="promptInput" placeholder="<?= $lang === 'bn' ? 'বাংলা বা ইংরেজিতে প্রশ্ন লিখুন...' : 'Type your curriculum question in English or Bangla...' ?>" required>
                    <button type="submit" class="btn-send">Ask Tutor ↗</button>
                </form>
            </section>

            <!-- RIGHT: EXPLAINABILITY AI PANEL & SESSION CONTROLS -->
            <aside class="card">
                <h2 style="font-size:1.1rem; font-weight:800; margin-bottom:4px;">Explainable AI Trace</h2>
                <p class="sub" style="margin-bottom:16px;">Every tutor turn is audited against curriculum passages & safety checks.</p>

                <div class="trace-box">
                    <strong>Policy Decision</strong>
                    <span class="trace-val" id="trPolicy">Waiting for query</span>
                </div>
                <div class="trace-box">
                    <strong>Grounding Score vs Threshold</strong>
                    <span class="trace-val" id="trGrounding">— / <?= htmlspecialchars($activeThreshold) ?></span>
                </div>
                <div class="trace-box">
                    <strong>Retrieved Chapter Pointer</strong>
                    <span class="trace-val" id="trSource">—</span>
                </div>
                <div class="trace-box">
                    <strong>PII & Safety Guard</strong>
                    <span class="trace-val" id="trSafety">Active (Phone/Email Redaction + Injection Filter)</span>
                </div>

                <form method="POST">
                    <button type="submit" name="session_action" value="new_session" class="btn-outline-sm">
                        ↻ Start Fresh Session
                    </button>
                    <button type="submit" name="session_action" value="escalate_teacher" class="btn-warn-sm">
                        ⚑ Escalate Question to Teacher
                    </button>
                </form>
            </aside>
        </div>

        <footer class="foot-bar">
            <span><strong>Dishari OS</strong> • দিশারী (AI Teacher Module)</span>
            <span>Developed by <strong>Zero Core</strong></span>
        </footer>
    </main>

    <script>
        let selectedPedagogy = 'socratic';
        const langBtn = document.getElementById('langBtn');
        let currentLang = langBtn.dataset.lang || 'bn';

        // Switch 4 Pedagogy Methods
        document.querySelectorAll('.ped-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.ped-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                selectedPedagogy = btn.dataset.mode;
            });
        });

        // Toggle Language
        langBtn.addEventListener('click', async () => {
            currentLang = currentLang === 'bn' ? 'en' : 'bn';
            langBtn.textContent = currentLang === 'bn' ? '🌐 বাংলা' : '🌐 English';
            await fetch('api_tutor.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'save_pref', lang: currentLang })
            });
        });

        // 2G Offline Queue + Live API Submission
        const OFFLINE_KEY = 'dishari_offline_tutor_queue';
        const netStatus = document.getElementById('netStatus');
        const chatStream = document.getElementById('chatStream');
        const askForm = document.getElementById('askForm');
        const promptInput = document.getElementById('promptInput');

        function appendBubble(sender, text, metaText = '') {
            const div = document.createElement('div');
            div.className = 'bubble ' + sender;
            div.textContent = text;
            if (metaText) {
                const span = document.createElement('span');
                span.className = 'cite-tag';
                span.textContent = metaText;
                div.appendChild(span);
            }
            chatStream.appendChild(div);
            chatStream.scrollTop = chatStream.scrollHeight;
        }

        async function sendPayload(payload) {
            const res = await fetch('api_tutor.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            return await res.json();
        }

        async function flushOfflineQueue() {
            const queue = JSON.parse(localStorage.getItem(OFFLINE_KEY) || '[]');
            if (!queue.length || !navigator.onLine) return;
            const remaining = [];
            for (const item of queue) {
                try {
                    const data = await sendPayload(item);
                    if (data.ok) {
                        appendBubble('tutor', '[2G Offline Synced] ' + data.reply, `${data.source_citation} • Grounding: ${data.grounding_score}`);
                    } else {
                        remaining.push(item);
                    }
                } catch (e) {
                    remaining.push(item);
                }
            }
            localStorage.setItem(OFFLINE_KEY, JSON.stringify(remaining));
        }

        window.addEventListener('online', () => {
            netStatus.textContent = '● Online Sync Ready';
            flushOfflineQueue();
        });
        window.addEventListener('offline', () => {
            netStatus.textContent = '● Offline (2G Queue Active)';
        });

        askForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msg = promptInput.value.trim();
            if (!msg) return;

            appendBubble('student', msg);
            promptInput.value = '';

            const payload = {
                message: msg,
                pedagogy: selectedPedagogy,
                concept_id: document.getElementById('conceptId').value,
                lang: currentLang,
                client_sync_id: 'sync_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7)
            };

            if (!navigator.onLine) {
                const q = JSON.parse(localStorage.getItem(OFFLINE_KEY) || '[]');
                q.push(payload);
                localStorage.setItem(OFFLINE_KEY, JSON.stringify(q));
                appendBubble('tutor', 'Saved in 2G offline queue. Will sync automatically when connection returns.');
                return;
            }

            try {
                const data = await sendPayload(payload);
                appendBubble(
                    'tutor',
                    data.reply || data.error || 'No response',
                    data.source_citation ? `${data.source_citation} • Grounding: ${data.grounding_score} (${data.policy_decision})` : ''
                );

                if (data.xp_awarded > 0) {
                    const xpEl = document.getElementById('xpDisplay');
                    const curr = parseInt(xpEl.textContent.replace(/\D/g, ''), 10) || 0;
                    xpEl.textContent = `⚡ ${curr + data.xp_awarded} XP`;
                }

                if (data.trace) {
                    document.getElementById('trPolicy').textContent = data.trace.policy.toUpperCase();
                    document.getElementById('trGrounding').textContent = `${data.trace.grounding} / ${data.trace.threshold}`;
                    document.getElementById('trSource').textContent = data.trace.source_pointer;
                    document.getElementById('trSafety').textContent = data.trace.pii_redacted ? 'PII Redacted & Verified ✓' : 'Clean Input Verified ✓';
                }
            } catch (err) {
                const q = JSON.parse(localStorage.getItem(OFFLINE_KEY) || '[]');
                q.push(payload);
                localStorage.setItem(OFFLINE_KEY, JSON.stringify(q));
                appendBubble('tutor', 'Connection interrupted — queued locally for automatic 2G retry.');
            }
        });

        chatStream.scrollTop = chatStream.scrollHeight;
        flushOfflineQueue();
    </script>
</body>
</html>