<?php

session_start();
if (empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    header('Location: teacher_login.php');
    exit;
}

$badgeCount = 0;
if (!empty($_SESSION['teacher_id'])) {
    require_once '../config/db.php';
    $db = getDB();
    $r = $db->prepare('SELECT COUNT(*) AS cnt FROM alerts a JOIN students s ON s.id=a.student_id WHERE s.teacher_id=? AND DATE(a.created_at)=CURDATE()');
    $teacherId = (int)$_SESSION['teacher_id'];
    $r->bind_param('i', $teacherId);
    $r->execute();
    $badgeCount = (int)($r->get_result()->fetch_assoc()['cnt'] ?? 0);
    $r->close();
    $db->close();
}

$features = [
    ['icon' => 'cpu',        'title' => 'IoT Sensors',           'desc' => 'MPU6050 accelerometer and gyroscope embedded in educational toys for unobtrusive monitoring'],
    ['icon' => 'brain',      'title' => '5 Behavior Categories', 'desc' => 'Calm, Focused Play, Self-Regulation, Agitation, and Aggressive behavior classification'],
    ['icon' => 'clock',      'title' => 'Real-Time Monitoring',  'desc' => 'Continuous data collection with instant alerts for timely teacher intervention'],
    ['icon' => 'chart-line', 'title' => 'Analytics Dashboard',   'desc' => 'Comprehensive behavioral trends and progress tracking visualizations'],
    ['icon' => 'gamepad-2',  'title' => 'Game-Based Learning',   'desc' => 'Educational content delivery through interactive, engaging activities'],
    ['icon' => 'bell',       'title' => 'Automated Alerts',      'desc' => 'Instant notifications for teachers and caregivers for timely intervention'],
];

$steps = [
    ['number' => 1, 'title' => 'Sensor Data Collection',  'desc' => 'MPU6050 sensors embedded in educational toys continuously collect accelerometer and gyroscope data during natural play activities.'],
    ['number' => 2, 'title' => 'Behavior Classification', 'desc' => 'ESP32 microcontroller processes motion data in real-time using threshold-based algorithms to classify five behavioral types.'],
    ['number' => 3, 'title' => 'Cloud Processing',        'desc' => 'Data transmitted via WiFi to cloud server (PHP/MySQL backend) for storage and advanced analytics processing.'],
    ['number' => 4, 'title' => 'Dashboard Visualization', 'desc' => 'Teachers and caregivers access real-time behavioral data, trends, and automated alerts through responsive web dashboard.'],
];

$hardwareSpecs  = ['MPU6050 6-axis accelerometer/gyroscope', 'ESP32 microcontroller with WiFi', 'Temperature and pressure sensors', 'Rechargeable lithium battery', 'Child-safe 3D-printed enclosures'];
$softwareSpecs  = ['Arduino IDE for firmware development', 'PHP/MySQL backend infrastructure', 'RESTful APIs for data communication', 'Chart.js for data visualizations', 'Responsive HTML/CSS/JavaScript frontend'];
$researchPoints = [
    'Embedding sensors in toys to eliminate visible monitoring devices that alter natural behavior',
    'Providing continuous monitoring across multiple environments (classroom, home, therapy)',
    'Enabling real-time predictive analytics rather than reactive observation',
    'Integrating behavioral data with personalized educational content delivery',
];

$impactCards = [
    ['icon' => 'user-round',    'title' => 'For Children',  'desc' => 'Improved behavioral regulation, enhanced learning outcomes, and reduced challenging behaviors through timely interventions'],
    ['icon' => 'presentation',  'title' => 'For Educators', 'desc' => 'Objective behavioral data, reduced observation burden, and data-driven intervention strategies'],
    ['icon' => 'users',         'title' => 'For Caregivers', 'desc' => "Better understanding of child's patterns, proactive support, and continuous progress monitoring"],
];

$teamMembers = [
    ['initials' => 'PP', 'name' => 'Praveen Perera', 'id' => '22ug2-0569', 'role' => 'Software Engineer'],
    ['initials' => 'DS', 'name' => 'Dunal Sanketh',  'id' => '22ug2-0171', 'role' => 'Software Engineer'],
    ['initials' => 'LJ', 'name' => 'Lakshan Janith', 'id' => '22ug2-0588', 'role' => 'Software Engineer'],
];

$supervisors = [
    ['name' => 'Mr. Prabath Samarasinghe', 'role' => 'Supervisor'],
    ['name' => 'Ms. Buddima Lakchani',     'role' => 'Co-Supervisor'],
];
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>About SMART CARE</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        ink: '#171918',
                        muted: '#70756f',
                        paper: '#f6f6f3',
                        surface: '#ffffff',
                        line: '#dedfd9',
                        darkBg: '#111311',
                        darkSurface: '#191c19',
                        darkLine: '#2d322d',
                        sage: '#647565',
                        sageDark: '#526152'
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        display: ['Manrope', 'sans-serif']
                    }
                }
            }
        };
    </script>

    <script>
        (() => {
            const saved =
                localStorage.getItem('sc_theme') ||
                localStorage.getItem('smartcare_theme');

            const dark =
                saved === 'dark' ||
                (!saved &&
                    window.matchMedia(
                        '(prefers-color-scheme: dark)'
                    ).matches);

            document.documentElement.classList.toggle(
                'dark',
                dark
            );

            document.documentElement.setAttribute(
                'data-theme',
                dark ? 'dark' : 'light'
            );
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap"
        rel="stylesheet"
    >

    <script src="https://unpkg.com/lucide@latest"></script>

    <style>
        html {
            color-scheme: light;
        }

        html.dark {
            color-scheme: dark;
        }

        body {
            margin: 0;
            min-width: 320px;
            font-family: 'Inter', sans-serif;
            background: #f6f6f3;
            color: #171918;
        }

        html.dark body {
            background: #111311;
            color: #ffffff;
        }

        .font-display {
            font-family: 'Manrope', sans-serif;
        }

        .about-main {
            min-height: calc(100vh - 72px);
            background: #f6f6f3;
        }

        html.dark .about-main {
            background: #111311;
        }

        .about-shell {
            width: 100%;
            max-width: 1180px;
            margin: 0 auto;
            padding: 28px 22px 60px;
        }

        .about-hero {
            position: relative;
            overflow: hidden;
            border-bottom: 1px solid #dedfd9;
            padding: 12px 0 42px;
        }

        html.dark .about-hero {
            border-color: #2d322d;
        }

        .about-hero-grid {
            position: absolute;
            top: 0;
            right: 0;
            width: 340px;
            height: 210px;
            opacity: .7;
            background-image:
                linear-gradient(rgba(100,117,101,.06) 1px, transparent 1px),
                linear-gradient(90deg, rgba(100,117,101,.06) 1px, transparent 1px);
            background-size: 26px 26px;
            mask-image: linear-gradient(
                90deg,
                transparent,
                black 45%,
                black
            );
            pointer-events: none;
        }

        html.dark .about-hero-grid {
            background-image:
                linear-gradient(rgba(255,255,255,.035) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.035) 1px, transparent 1px);
        }

        .content-card {
            border: 1px solid #dedfd9;
            border-radius: 18px;
            background: #ffffff;
        }

        html.dark .content-card {
            border-color: #2d322d;
            background: #191c19;
        }

        .content-card:hover {
            border-color: #c6cbc4;
        }

        html.dark .content-card:hover {
            border-color: #454b45;
        }

        .feature-card,
        .impact-card,
        .team-card,
        .step-card {
            transition:
                transform .18s ease,
                border-color .18s ease,
                background-color .18s ease;
        }

        .feature-card:hover,
        .impact-card:hover,
        .team-card:hover {
            transform: translateY(-2px);
            background: #fafaf8;
        }

        html.dark .feature-card:hover,
        html.dark .impact-card:hover,
        html.dark .team-card:hover {
            background: #1d211d;
        }

        .feature-icon,
        .impact-icon,
        .team-avatar,
        .step-number {
            background: #f2f3ef;
            color: #647565;
        }

        html.dark .feature-icon,
        html.dark .impact-icon,
        html.dark .team-avatar,
        html.dark .step-number {
            background: #111311;
            color: #91a493;
        }

        .section-label {
            color: #647565;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .18em;
            text-transform: uppercase;
        }

        html.dark .section-label {
            color: #91a493;
        }

        .section-title {
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.045em;
        }

        html.dark .section-title {
            color: #ffffff;
        }

        .body-copy {
            color: #70756f;
            font-size: 14px;
            line-height: 1.85;
        }

        html.dark .body-copy {
            color: #9aa19a;
        }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .feature-card {
            padding: 22px;
        }

        .feature-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            margin-bottom: 17px;
        }

        .feature-icon svg {
            width: 19px;
            height: 19px;
        }

        .feature-title,
        .impact-title,
        .team-title,
        .step-title {
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-weight: 700;
            letter-spacing: -.025em;
        }

        html.dark .feature-title,
        html.dark .impact-title,
        html.dark .team-title,
        html.dark .step-title {
            color: #ffffff;
        }

        .feature-title {
            font-size: 14px;
        }

        .feature-copy,
        .impact-copy,
        .team-role,
        .step-copy {
            color: #70756f;
            font-size: 12px;
            line-height: 1.7;
        }

        html.dark .feature-copy,
        html.dark .impact-copy,
        html.dark .team-role,
        html.dark .step-copy {
            color: #919991;
        }

        .process-list {
            display: flex;
            flex-direction: column;
        }

        .process-item {
            position: relative;
            display: grid;
            grid-template-columns: 48px minmax(0, 1fr);
            gap: 16px;
            padding: 20px 0;
        }

        .process-item + .process-item {
            border-top: 1px solid #dedfd9;
        }

        html.dark .process-item + .process-item {
            border-color: #2d322d;
        }

        .step-number {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            font-family: 'Manrope', sans-serif;
            font-size: 15px;
            font-weight: 800;
        }

        .step-title {
            font-size: 15px;
        }

        .step-copy {
            margin-top: 5px;
        }

        .spec-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 28px;
        }

        .spec-heading {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 12px;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 14px;
            font-weight: 700;
        }

        html.dark .spec-heading {
            color: #ffffff;
        }

        .spec-heading svg {
            width: 16px;
            height: 16px;
            color: #647565;
        }

        html.dark .spec-heading svg {
            color: #91a493;
        }

        .spec-list {
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .spec-list li {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 10px 0;
            border-bottom: 1px solid #eceee9;
            color: #70756f;
            font-size: 12px;
            line-height: 1.55;
        }

        html.dark .spec-list li {
            border-color: #252a25;
            color: #919991;
        }

        .spec-list li:last-child {
            border-bottom: 0;
        }

        .spec-list svg {
            width: 14px;
            height: 14px;
            margin-top: 1px;
            flex-shrink: 0;
            color: #647565;
        }

        html.dark .spec-list svg {
            color: #91a493;
        }

        .research-list {
            display: grid;
            gap: 8px;
            margin: 20px 0 0;
            padding: 0;
            list-style: none;
        }

        .research-list li {
            position: relative;
            padding: 13px 15px 13px 30px;
            border: 1px solid #dedfd9;
            border-radius: 11px;
            background: #fafaf8;
            color: #70756f;
            font-size: 12px;
            line-height: 1.6;
        }

        html.dark .research-list li {
            border-color: #2d322d;
            background: #111311;
            color: #919991;
        }

        .research-list li::before {
            content: '';
            position: absolute;
            top: 19px;
            left: 14px;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #647565;
        }

        html.dark .research-list li::before {
            background: #91a493;
        }

        .impact-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .impact-card {
            padding: 22px;
        }

        .impact-icon {
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            margin-bottom: 15px;
        }

        .impact-icon svg {
            width: 19px;
            height: 19px;
        }

        .impact-title {
            font-size: 14px;
        }

        .impact-copy {
            margin-top: 7px;
        }

        .team-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .team-card {
            padding: 22px;
        }

        .team-avatar {
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            font-family: 'Manrope', sans-serif;
            font-size: 14px;
            font-weight: 800;
        }

        .team-title {
            margin-top: 16px;
            font-size: 14px;
        }

        .team-id {
            margin-top: 4px;
            color: #8f978f;
            font-size: 10px;
            font-weight: 600;
        }

        .team-role {
            margin-top: 7px;
        }

        .supervisors-box {
            margin-top: 12px;
            padding: 18px;
            border: 1px solid #dedfd9;
            border-radius: 13px;
            background: #fafaf8;
        }

        html.dark .supervisors-box {
            border-color: #2d322d;
            background: #111311;
        }

        .supervisor-title {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0 0 10px;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 13px;
            font-weight: 700;
        }

        html.dark .supervisor-title {
            color: #ffffff;
        }

        .supervisor-title svg {
            width: 15px;
            height: 15px;
            color: #647565;
        }

        html.dark .supervisor-title svg {
            color: #91a493;
        }

        .supervisor-row {
            padding: 9px 0;
            color: #70756f;
            font-size: 12px;
            border-bottom: 1px solid #e6e9e4;
        }

        html.dark .supervisor-row {
            border-color: #252a25;
            color: #919991;
        }

        .supervisor-row:last-child {
            border-bottom: 0;
            padding-bottom: 0;
        }

        .supervisor-row strong {
            color: #171918;
        }

        html.dark .supervisor-row strong {
            color: #ffffff;
        }

        @media (max-width: 900px) {
            .feature-grid,
            .impact-grid,
            .team-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .spec-grid {
                grid-template-columns: 1fr;
                gap: 22px;
            }
        }

        @media (max-width: 640px) {
            .about-shell {
                padding: 18px 12px 40px;
            }

            .about-hero {
                padding-bottom: 30px;
            }

            .about-hero-grid {
                width: 220px;
                height: 150px;
                opacity: .45;
            }

            .feature-grid,
            .impact-grid,
            .team-grid {
                grid-template-columns: 1fr;
            }

            .content-card {
                border-radius: 15px;
            }

            .process-item {
                grid-template-columns: 40px minmax(0, 1fr);
                gap: 12px;
                padding: 16px 0;
            }

            .step-number {
                width: 38px;
                height: 38px;
            }
        }
    </style>
</head>

<body>

    <?php include 'navbar.php'; ?>

    <main class="about-main">

        <div class="about-shell">

            <section class="about-hero">

                <div class="about-hero-grid"></div>

                <div class="relative z-10 max-w-3xl">

                    <p class="section-label">
                        About Smart Care
                    </p>

                    <h1 class="mt-4 font-display text-[42px] font-extrabold leading-[1.02] tracking-[-0.055em] text-ink dark:text-white sm:text-[52px] lg:text-[60px]">
                        Technology that helps
                        <span class="text-sage dark:text-[#91a493]">
                            teachers understand.
                        </span>
                    </h1>

                    <p class="mt-6 max-w-2xl text-[14px] leading-7 text-muted dark:text-gray-400 sm:text-[15px]">
                        IoT-Based Adaptive Behavioral Monitoring System for Children with Special Needs.
                    </p>

                </div>

            </section>


            <section class="content-card mt-6 p-5 sm:p-7 lg:p-8">

                <div class="flex items-center gap-2">
                    <i
                        data-lucide="lightbulb"
                        class="h-4 w-4 text-sage dark:text-[#91a493]"
                    ></i>

                    <p class="section-label">
                        System overview
                    </p>
                </div>

                <h2 class="section-title mt-2">
                    What SMART CARE does
                </h2>

                <div class="body-copy mt-5 max-w-4xl">
                    <p class="m-0">
                        SMART CARE is an innovative IoT-based behavioral monitoring system designed specifically for children aged 6–12 with ADHD and Autism Spectrum Disorder. By embedding motion sensors (MPU6050) into educational toys, we transform playtime into therapeutic learning experiences while providing objective, real-time behavioral analytics.
                    </p>
                </div>

            </section>


            <section class="mt-8">

                <div class="mb-4">

                    <p class="section-label">
                        Platform
                    </p>

                    <h2 class="section-title mt-2">
                        Key features
                    </h2>

                </div>

                <div class="feature-grid">

                    <?php foreach ($features as $f): ?>

                        <article class="content-card feature-card">

                            <div class="feature-icon">
                                <i
                                    data-lucide="<?= $f['icon'] ?>"
                                ></i>
                            </div>

                            <h3 class="feature-title">
                                <?= $f['title'] ?>
                            </h3>

                            <p class="feature-copy mt-2">
                                <?= $f['desc'] ?>
                            </p>

                        </article>

                    <?php endforeach; ?>

                </div>

            </section>


            <section class="content-card mt-8 p-5 sm:p-7 lg:p-8">

                <div class="mb-2">

                    <p class="section-label">
                        Process
                    </p>

                    <h2 class="section-title mt-2">
                        How it works
                    </h2>

                </div>

                <div class="process-list mt-4">

                    <?php foreach ($steps as $step): ?>

                        <div class="process-item">

                            <div class="step-number">
                                <?= $step['number'] ?>
                            </div>

                            <div>

                                <h3 class="step-title">
                                    <?= $step['title'] ?>
                                </h3>

                                <p class="step-copy">
                                    <?= $step['desc'] ?>
                                </p>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </section>


            <section class="content-card mt-8 p-5 sm:p-7 lg:p-8">

                <div class="mb-6">

                    <p class="section-label">
                        Technology
                    </p>

                    <h2 class="section-title mt-2">
                        Technical specifications
                    </h2>

                </div>

                <div class="spec-grid">

                    <div>

                        <h3 class="spec-heading">
                            <i data-lucide="microchip"></i>
                            Hardware components
                        </h3>

                        <ul class="spec-list">

                            <?php foreach ($hardwareSpecs as $item): ?>

                                <li>
                                    <i data-lucide="check"></i>
                                    <span><?= htmlspecialchars($item) ?></span>
                                </li>

                            <?php endforeach; ?>

                        </ul>

                    </div>


                    <div>

                        <h3 class="spec-heading">
                            <i data-lucide="code-2"></i>
                            Software technologies
                        </h3>

                        <ul class="spec-list">

                            <?php foreach ($softwareSpecs as $item): ?>

                                <li>
                                    <i data-lucide="check"></i>
                                    <span><?= htmlspecialchars($item) ?></span>
                                </li>

                            <?php endforeach; ?>

                        </ul>

                    </div>

                </div>

            </section>


            <section class="content-card mt-8 p-5 sm:p-7 lg:p-8">

                <div>

                    <p class="section-label">
                        Research
                    </p>

                    <h2 class="section-title mt-2">
                        Research foundation
                    </h2>

                </div>

                <div class="body-copy mt-5 max-w-4xl">
                    <p class="m-0">
                        Our system is built on extensive research in behavioral monitoring for special needs children. Studies show that wearable and IoT-based systems achieve 84–90% accuracy in predicting behavioral escalation. SMART CARE advances this by
                    </p>
                </div>

                <ul class="research-list">

                    <?php foreach ($researchPoints as $pt): ?>

                        <li>
                            <?= htmlspecialchars($pt) ?>
                        </li>

                    <?php endforeach; ?>

                </ul>

            </section>


            <section class="mt-8">

                <div class="mb-4">

                    <p class="section-label">
                        Outcomes
                    </p>

                    <h2 class="section-title mt-2">
                        Expected impact
                    </h2>

                </div>

                <div class="impact-grid">

                    <?php foreach ($impactCards as $card): ?>

                        <article class="content-card impact-card">

                            <div class="impact-icon">
                                <i
                                    data-lucide="<?= $card['icon'] ?>"
                                ></i>
                            </div>

                            <h3 class="impact-title">
                                <?= $card['title'] ?>
                            </h3>

                            <p class="impact-copy">
                                <?= htmlspecialchars($card['desc']) ?>
                            </p>

                        </article>

                    <?php endforeach; ?>

                </div>

            </section>


            <section class="content-card mt-8 p-5 sm:p-7 lg:p-8">

                <div class="mb-6">

                    <p class="section-label">
                        Nexus Solutions
                    </p>

                    <h2 class="section-title mt-2">
                        Our team
                    </h2>

                </div>

                <div class="team-grid">

                    <?php foreach ($teamMembers as $m): ?>

                        <article class="content-card team-card">

                            <div class="team-avatar">
                                <?= $m['initials'] ?>
                            </div>

                            <h3 class="team-title">
                                <?= htmlspecialchars($m['name']) ?>
                            </h3>

                            <p class="team-id">
                                <?= $m['id'] ?>
                            </p>

                            <p class="team-role">
                                <?= htmlspecialchars($m['role']) ?>
                            </p>

                        </article>

                    <?php endforeach; ?>

                </div>

                <div class="supervisors-box">

                    <h3 class="supervisor-title">
                        <i data-lucide="user-round-cog"></i>
                        Supervised by
                    </h3>

                    <?php foreach ($supervisors as $sup): ?>

                        <div class="supervisor-row">

                            <strong>
                                <?= htmlspecialchars($sup['name']) ?>
                            </strong>

                            <span>
                                — <?= htmlspecialchars($sup['role']) ?>
                            </span>

                        </div>

                    <?php endforeach; ?>

                </div>

            </section>

        </div>

    </main>

    <script>
        if (window.lucide) {
            lucide.createIcons();
        }
    </script>

</body>
</html>