<?php
// ============================================================================
// DISHARI OS — LANDING & 4-ACT 3D SHATTERING STAGE (dishari_os)
// Developed by Zero Core
// ============================================================================
session_start();
$loggedInRole = $_SESSION['role'] ?? null;

$dashboardMap = [
    'student'  => 'student/dashboard.php',
    'teacher'  => 'teacher/dashboard.php',
    'employer' => 'employer/dashboard.php',
    'admin'    => 'admin/dashboard.php',
];
$activeDashboard = $loggedInRole ? ($dashboardMap[$loggedInRole] ?? 'student/dashboard.php') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dishari OS — Developed by Zero Core</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/home.css?v=7">
</head>
<body>

    <!-- Minimal Floating Navbar -->
    <header class="nav">
        <a href="index.php" class="brand">
            <span class="dot"></span>
            <span>DISHARI<strong>OS</strong></span>
        </a>

        <div class="nav-right">
            <button type="button" id="toggle2GLite" class="chip" title="Low Bandwidth Mode">2G: <b id="liteState">OFF</b></button>
            <button type="button" id="toggleLang" class="chip" data-lang="en">বাংলা</button>
            <?php if ($activeDashboard): ?>
                <a href="<?= htmlspecialchars($activeDashboard) ?>" class="btn-dark">Dashboard ↗</a>
            <?php else: ?>
                <a href="#portal-selector" class="link-plain js-choose-portal">Sign in</a>
                <a href="#portal-selector" class="btn-dark js-choose-portal">Get Started</a>
            <?php endif; ?>
        </div>
    </header>

    <!-- ====================================================================
         PINNED 4-ACT SCROLL STAGE: 3D SHATTERING MURAL + SCANNABLE STORY BEATS
    ===================================================================== -->
    <div id="scroll-stage">
        <div class="sticky-viewport">
            <canvas id="shatter-canvas"></canvas>

            <div class="progress-rail" aria-hidden="true">
                <span class="p-dot active" data-step="0" title="01 • NCTB Curriculum AI"></span>
                <span class="p-dot" data-step="1" title="02 • Zero Hallucinations"></span>
                <span class="p-dot" data-step="2" title="03 • Applied Mastery"></span>
                <span class="p-dot" data-step="3" title="04 • Verified Credentials"></span>
            </div>

            <!-- BEAT 1: HERO -->
            <section class="story-beat active" id="beat-1">
                <div class="beat-content">
                    <span class="kicker">01 / 04 • NCTB CURRICULUM AI</span>
                    <h1 data-en="Learn. Apply. Prove." data-bn="শিখুন। প্রয়োগ করুন। প্রমাণ করুন।">
                        Learn. Apply. Prove.
                    </h1>
                    <p data-en="Built for Bangladesh’s 9.4M secondary, madrasah, and polytechnic students—bridging rural classrooms to verified careers without private coaching."
                       data-bn="বাংলাদেশের ৯৪ লক্ষ মাধ্যমিক, মাদ্রাসা ও পলিটেকনিক শিক্ষার্থীদের জন্য নির্মিত—যা শ্রেণিকক্ষকে যাচাইকৃত কর্মসংস্থানের সাথে যুক্ত করে।">
                        Built for Bangladesh’s 9.4M secondary, madrasah, and polytechnic students—bridging rural classrooms to verified careers without private coaching.
                    </p>
                    <div class="mini-stats">
                        <div><strong>9.4M</strong><span>BD Students</span></div>
                        <div><strong>8</strong><span>Languages</span></div>
                        <div><strong>2G</strong><span>Offline Ready</span></div>
                    </div>
                    <div class="actions">
                        <a href="#portal-selector" class="btn-dark btn-lg js-choose-portal">Get Started ↗</a>
                        <a href="student/login.php?demo=1" class="btn-outline btn-lg">Instant Demo</a>
                    </div>
                </div>
                <div class="scroll-cue">
                    <span>Scroll to shatter &amp; explore</span>
                    <div class="line"></div>
                </div>
            </section>

            <!-- BEAT 2: ZERO HALLUCINATION AI TUTOR -->
            <section class="story-beat" id="beat-2">
                <div class="beat-content">
                    <span class="kicker">02 / 04 • ZERO HALLUCINATIONS</span>
                    <h2 data-en="Every answer cites your textbook." data-bn="প্রতিটি উত্তরে পাঠ্যবইয়ের নির্ভুল সূত্র।">
                        Every answer cites your textbook.
                    </h2>
                    <p data-en="Unlike generic chatbots that guess, Dishari’s deterministic policy engine retrieves exact NCTB & OpenStax chapters with a live grounding score."
                       data-bn="সাধারণ চ্যাটবটের মতো অনুমান না করে, দিশারী সরাসরি এনসিটিবি ও ওপেনস্ট্যাক্স পাঠ্যবইয়ের অধ্যায় উল্লেখ করে উত্তর দেয়।">
                        Unlike generic chatbots that guess, Dishari’s deterministic policy engine retrieves exact NCTB &amp; OpenStax chapters with a live grounding score.
                    </p>
                    <ul class="clean-bullets">
                        <li><strong>4 Pedagogy Modes:</strong> Socratic, Bloom Ladder, Feynman &amp; Scaffolding</li>
                        <li><strong>Snap-to-Solve:</strong> Spots the exact mistake line in handwritten math</li>
                        <li><strong>Safety Guard:</strong> Refuses out-of-scope guesses below threshold</li>
                    </ul>
                </div>
            </section>

            <!-- BEAT 3: CAREER NAVIGATOR & SKILLBRIDGE -->
            <section class="story-beat" id="beat-3">
                <div class="beat-content">
                    <span class="kicker">03 / 04 • APPLIED MASTERY</span>
                    <h2 data-en="From Bloom’s radar to real work tasks." data-bn="ব্লুমের দক্ষতা থেকে বাস্তব কর্মক্ষেত্রের প্রজেক্ট।">
                        From Bloom’s radar to real work tasks.
                    </h2>
                    <p data-en="Career Navigator maps your mastery in Math, Bio, Chemistry & ICT to real O*NET occupations and pinpoints your biggest skill gap."
                       data-bn="ক্যারিয়ার নেভিগেটর আপনার গণিত, বিজ্ঞান ও আইসিটি দক্ষতাকে বাস্তব পেশার সাথে যুক্ত করে।">
                        Career Navigator maps your mastery in Math, Bio, Chemistry &amp; ICT to real O*NET occupations and pinpoints your biggest skill gap.
                    </p>
                    <div class="tag-cloud">
                        <span>🧪 River-Water Testing</span>
                        <span>💳 Micro-Loan Math</span>
                        <span>🧬 Bioinformatics</span>
                        <span>🏥 Clinic Data Triage</span>
                    </div>
                </div>
            </section>

            <!-- BEAT 4: QR SKILL PASSPORT & MARKETPLACE -->
            <section class="story-beat" id="beat-4">
                <div class="beat-content">
                    <span class="kicker">04 / 04 • VERIFIED CREDENTIALS</span>
                    <h2 data-en="Mint a self-verifying QR Skill Passport." data-bn="অর্জন করুন কিউআর যাচাইকৃত স্কিল পাসপোর্ট।">
                        Mint a self-verifying QR Skill Passport.
                    </h2>
                    <p data-en="Pass a 3-question AI Viva to earn a SHA-256 tamper-proof passport. Employers search verified skills with your identity hidden until you approve."
                       data-bn="৩ প্রশ্নের এআই ভাইভা পাস করে অর্জন করুন ডিজিটাল স্কিল পাসপোর্ট। আপনার অনুমতি ছাড়া পরিচয় গোপন থাকে।">
                        Pass a 3-question AI Viva to earn a SHA-256 tamper-proof passport. Employers search verified skills with your identity hidden until you approve.
                    </p>
                    <div class="actions">
                        <a href="#portal-selector" class="btn-dark btn-lg js-choose-portal">Choose Portal ↗</a>
                        <a href="verify.php" class="btn-outline btn-lg">Verify a QR Code</a>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <!-- ====================================================================
         PORTAL SELECTOR STRIP (ALL 4 ROLES: STUDENT, TEACHER, EMPLOYER, ADMIN)
    ===================================================================== -->
    <section class="portal-strip" id="portal-selector">
        <div class="strip-inner">
            <div class="strip-head">
                <span class="kicker">CHOOSE YOUR PORTAL</span>
                <h3>Select the portal you want to sign in or register</h3>
            </div>
            <div class="portal-pills">
                <div class="p-card">
                    <strong>Student Portal</strong>
                    <span>AI Tutor, Snap-to-Solve, Bloom Radar &amp; QR Skill Passport</span>
                    <div class="p-links">
                        <a href="student/login.php" class="btn-dark btn-sm">Sign in ↗</a>
                        <a href="student/register.php" class="btn-outline btn-sm">Register</a>
                    </div>
                </div>

                <div class="p-card">
                    <strong>Teacher Portal</strong>
                    <span>NCTB CQ/MCQ Generator, Classroom Analytics &amp; Parent Notes</span>
                    <div class="p-links">
                        <a href="teacher/login.php" class="btn-dark btn-sm">Sign in ↗</a>
                        <a href="teacher/register.php" class="btn-outline btn-sm">Register</a>
                    </div>
                </div>

                <div class="p-card">
                    <strong>Employer Portal</strong>
                    <span>Consent-First Verified Talent Search &amp; SkillBridge Roles</span>
                    <div class="p-links">
                        <a href="employer/login.php" class="btn-dark btn-sm">Sign in ↗</a>
                        <a href="employer/register.php" class="btn-outline btn-sm">Register</a>
                    </div>
                </div>

                <div class="p-card">
                    <strong>Admin &amp; Governance</strong>
                    <span>NCTB/O*NET Registry, AI Guardrails &amp; Passport Integrity</span>
                    <div class="p-links">
                        <a href="admin/login.php" class="btn-dark btn-sm">Sign in ↗</a>
                        <a href="admin/register.php" class="btn-outline btn-sm">Register</a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Minimal Footer -->
    <footer class="footer">
        <span><strong>Dishari OS</strong> • দিশারী (LearnSphere AI)</span>
        <span>Developed by <strong>Zero Core</strong></span>
    </footer>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/ScrollTrigger.min.js"></script>
    <script src="assets/js/home-three.js?v=7"></script>
</body>
</html>