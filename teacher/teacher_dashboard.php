<?php
session_start();
if (empty($_SESSION['teacher_id'])) {
    header('Location: teacher_login.php');
    exit;
}

require_once '../config/db.php';

$teacherEmail = htmlspecialchars($_SESSION['teacher_email'] ?? 'Teacher');
$teacherId    = (int)$_SESSION['teacher_id'];
$db           = getDB();

// Stat cards 

// Total students
$r = $db->prepare('SELECT COUNT(*) AS cnt FROM students WHERE teacher_id = ?');
$r->bind_param('i', $teacherId); $r->execute();
$totalStudents = (int)($r->get_result()->fetch_assoc()['cnt'] ?? 0);
$r->close();

// New this month
$r = $db->prepare('SELECT COUNT(*) AS cnt FROM students
    WHERE teacher_id = ? AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())');
$r->bind_param('i', $teacherId); $r->execute();
$newThisMonth = (int)($r->get_result()->fetch_assoc()['cnt'] ?? 0);
$r->close();

// Avg positive % today — per student average
$r = $db->prepare("
    SELECT COALESCE(ROUND(
        AVG(student_pos)
    , 1), 0) AS avg_pos
    FROM (
        SELECT s.id,
               ROUND(SUM(sr.behavior IN ('calm','focused_play','self_regulation')) * 100.0 / NULLIF(COUNT(*),0), 1) AS student_pos
        FROM sensor_readings sr
        JOIN devices d ON d.device_id = sr.device_id
        JOIN students s ON s.id = d.student_id
        WHERE s.teacher_id = ? AND DATE(sr.recorded_at) = CURDATE()
        GROUP BY s.id
    ) t
");
$r->bind_param('i', $teacherId); $r->execute();
$avgPositive = (float)($r->get_result()->fetch_assoc()['avg_pos'] ?? 0);
$r->close();

// Avg positive % yesterday
$r = $db->prepare("
    SELECT COALESCE(ROUND(AVG(student_pos), 1), 0) AS avg_pos
    FROM (
        SELECT s.id,
               ROUND(SUM(sr.behavior IN ('calm','focused_play','self_regulation')) * 100.0 / NULLIF(COUNT(*),0), 1) AS student_pos
        FROM sensor_readings sr
        JOIN devices d ON d.device_id = sr.device_id
        JOIN students s ON s.id = d.student_id
        WHERE s.teacher_id = ? AND DATE(sr.recorded_at) = CURDATE() - INTERVAL 1 DAY
        GROUP BY s.id
    ) t
");
$r->bind_param('i', $teacherId); $r->execute();
$avgPositiveYest = (float)($r->get_result()->fetch_assoc()['avg_pos'] ?? 0);
$r->close();

$positiveDiff  = round(abs($avgPositive - $avgPositiveYest), 1);
$positiveTrend = $avgPositive >= $avgPositiveYest ? 'positive' : 'negative';

// Total alerts today
$r = $db->prepare('
    SELECT COUNT(*) AS cnt FROM alerts a
    JOIN students s ON s.id = a.student_id
    WHERE s.teacher_id = ? AND DATE(a.created_at) = CURDATE()
');
$r->bind_param('i', $teacherId); $r->execute();
$alertsToday = (int)($r->get_result()->fetch_assoc()['cnt'] ?? 0);
$r->close();

// Alerts yesterday
$r = $db->prepare('
    SELECT COUNT(*) AS cnt FROM alerts a
    JOIN students s ON s.id = a.student_id
    WHERE s.teacher_id = ? AND DATE(a.created_at) = CURDATE() - INTERVAL 1 DAY
');
$r->bind_param('i', $teacherId); $r->execute();
$alertsYest = (int)($r->get_result()->fetch_assoc()['cnt'] ?? 0);
$r->close();
$alertDiff  = abs($alertsToday - $alertsYest);
$alertTrend = $alertsToday <= $alertsYest ? 'positive' : 'negative';

// Avg focus time today — per student, in minutes then convert to hours
// Assumes each sensor reading row = 1 reading interval (~5 seconds or 1 minute, use count/60 for minutes)
$r = $db->prepare("
    SELECT COALESCE(ROUND(
        AVG(student_focus_min)
    , 1), 0) AS avg_focus
    FROM (
        SELECT s.id,
               ROUND(SUM(sr.behavior = 'focused_play') / 60.0, 2) AS student_focus_min
        FROM sensor_readings sr
        JOIN devices d ON d.device_id = sr.device_id
        JOIN students s ON s.id = d.student_id
        WHERE s.teacher_id = ? AND DATE(sr.recorded_at) = CURDATE()
        GROUP BY s.id
    ) t
");
$r->bind_param('i', $teacherId); $r->execute();
$avgFocus = (float)($r->get_result()->fetch_assoc()['avg_focus'] ?? 0);
$r->close();

// Avg focus yesterday
$r = $db->prepare("
    SELECT COALESCE(ROUND(AVG(student_focus_min), 1), 0) AS avg_focus
    FROM (
        SELECT s.id,
               ROUND(SUM(sr.behavior = 'focused_play') / 60.0, 2) AS student_focus_min
        FROM sensor_readings sr
        JOIN devices d ON d.device_id = sr.device_id
        JOIN students s ON s.id = d.student_id
        WHERE s.teacher_id = ? AND DATE(sr.recorded_at) = CURDATE() - INTERVAL 1 DAY
        GROUP BY s.id
    ) t
");
$r->bind_param('i', $teacherId); $r->execute();
$avgFocusYest = (float)($r->get_result()->fetch_assoc()['avg_focus'] ?? 0);
$r->close();
$focusDiff  = round(abs($avgFocus - $avgFocusYest), 1);
$focusTrend = $avgFocus >= $avgFocusYest ? 'positive' : 'negative';

// Format focus display
function formatFocusDisplay(float $hours): string {
    if ($hours <= 0) return '—';
    if ($hours < 1)  return round($hours * 60) . 'm';
    return number_format($hours, 1) . 'h';
}

// Behavior distribution today
$r = $db->prepare("
    SELECT sr.behavior,
           COUNT(*) AS cnt,
           ROUND(COUNT(*) * 100.0 / NULLIF(SUM(COUNT(*)) OVER(), 0), 1) AS pct
    FROM sensor_readings sr
    JOIN devices d ON d.device_id = sr.device_id
    JOIN students s ON s.id = d.student_id
    WHERE s.teacher_id = ? AND DATE(sr.recorded_at) = CURDATE()
    GROUP BY sr.behavior
");
$r->bind_param('i', $teacherId); $r->execute();
$res = $r->get_result();
$behaviorDist = ['calm'=>0,'focused_play'=>0,'self_regulation'=>0,'agitation'=>0,'aggressive'=>0];
while ($row = $res->fetch_assoc()) {
    if (array_key_exists($row['behavior'], $behaviorDist))
        $behaviorDist[$row['behavior']] = (float)$row['pct'];
}
$r->close();

// Recent alerts (last 5)
$r = $db->prepare('
    SELECT a.message, a.created_at,
           CONCAT(s.first_name," ",s.last_name) AS student_name
    FROM alerts a
    JOIN students s ON s.id = a.student_id
    WHERE s.teacher_id = ?
    ORDER BY a.created_at DESC
    LIMIT 5
');
$r->bind_param('i', $teacherId); $r->execute();
$alertRows = $r->get_result()->fetch_all(MYSQLI_ASSOC);
$r->close();

$badgeCount = $alertsToday;

// Online devices
$r = $db->prepare("
    SELECT COUNT(*) AS cnt FROM devices d
    JOIN students s ON s.id = d.student_id
    WHERE s.teacher_id = ? AND d.status IN ('online','low_battery')
");
$r->bind_param('i', $teacherId); $r->execute();
$devicesOnline = (int)($r->get_result()->fetch_assoc()['cnt'] ?? 0);
$r->close();

$db->close();

function alertCssFromMsg(string $msg): string {
    $msg = strtolower($msg);
    if (str_contains($msg, 'aggress'))  return 'danger';
    if (str_contains($msg, 'agitat'))   return 'warning';
    if (str_contains($msg, 'battery'))  return 'warning';
    if (str_contains($msg, 'offline'))  return 'warning';
    if (str_contains($msg, 'focus') || str_contains($msg, 'achiev')) return 'success';
    return 'warning';
}
function alertIconFromMsg(string $msg): string {
    $msg = strtolower($msg);
    if (str_contains($msg, 'aggress'))  return 'circle-alert';
    if (str_contains($msg, 'agitat'))   return 'triangle-alert';
    if (str_contains($msg, 'battery'))  return 'battery-low';
    if (str_contains($msg, 'offline'))  return 'wifi-off';
    if (str_contains($msg, 'focus') || str_contains($msg, 'achiev')) return 'circle-check';
    return 'bell';
}
function timeAgo(string $dt): string {
    $diff = time() - strtotime($dt);
    if ($diff < 60)    return 'Just now';
    if ($diff < 3600)  return floor($diff/60) . 'm ago';
    if ($diff < 86400) return floor($diff/3600) . 'h ago';
    return date('M d', strtotime($dt));
}
function trendHtml(string $trend, string $text): string {
    $icon = $trend === 'positive' ? 'fa-arrow-up' : 'fa-arrow-down';
    return "<div class=\"stat-change $trend\"><i class=\"fas $icon\"></i><span>$text</span></div>";
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>SMART CARE — Teacher Dashboard</title>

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

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
    >

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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
            color: #fff;
        }

        .main-content {
            min-height: calc(100vh - 72px);
            background: #f6f6f3;
        }

        html.dark .main-content {
            background: #111311;
        }

        .dashboard-shell {
            width: 100%;
            max-width: 1320px;
            margin: 0 auto;
            padding: 24px 22px 44px;
        }

        .font-display {
            font-family: 'Manrope', sans-serif;
        }

        .dashboard-card {
            border: 1px solid #dedfd9;
            border-radius: 18px;
            background: #fff;
        }

        html.dark .dashboard-card {
            border-color: #2d322d;
            background: #191c19;
        }

        .hero-card {
            position: relative;
            overflow: hidden;
            border: 1px solid #dedfd9;
            border-radius: 22px;
            background: #fff;
        }

        html.dark .hero-card {
            border-color: #2d322d;
            background: #191c19;
        }

        .hero-grid {
            background-image:
                linear-gradient(rgba(100,117,101,.065) 1px, transparent 1px),
                linear-gradient(90deg, rgba(100,117,101,.065) 1px, transparent 1px);
            background-size: 28px 28px;
        }

        html.dark .hero-grid {
            background-image:
                linear-gradient(rgba(255,255,255,.035) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.035) 1px, transparent 1px);
        }

        .stat-card {
            transition:
                transform .18s ease,
                border-color .18s ease,
                box-shadow .18s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            border-color: #c4c9c2;
            box-shadow: 0 8px 24px rgba(0,0,0,.045);
        }

        html.dark .stat-card:hover {
            border-color: #454b45;
            box-shadow: none;
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            background: #f2f3ef;
            color: #647565;
        }

        html.dark .stat-icon {
            background: #111311;
            color: #91a493;
        }

        .stat-change {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 10px;
            font-weight: 600;
        }

        .stat-change.positive {
            color: #647565;
        }

        .stat-change.negative {
            color: #846b6b;
        }

        html.dark .stat-change.positive {
            color: #91a493;
        }

        html.dark .stat-change.negative {
            color: #b39393;
        }

        .section-card {
            border: 1px solid #dedfd9;
            border-radius: 18px;
            background: #fff;
            overflow: hidden;
        }

        html.dark .section-card {
            border-color: #2d322d;
            background: #191c19;
        }

        .section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            padding: 19px 20px;
            border-bottom: 1px solid #dedfd9;
        }

        html.dark .section-head {
            border-color: #2d322d;
        }

        .section-kicker {
            margin: 0 0 5px;
            color: #647565;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .16em;
            text-transform: uppercase;
        }

        html.dark .section-kicker {
            color: #91a493;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 18px;
            font-weight: 700;
            letter-spacing: -.035em;
        }

        html.dark .section-title {
            color: #fff;
        }

        .section-title svg {
            width: 16px;
            height: 16px;
            color: #647565;
        }

        html.dark .section-title svg {
            color: #91a493;
        }

        .time-filter {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 4px;
            border: 1px solid #dedfd9;
            border-radius: 11px;
            background: #f6f6f3;
        }

        html.dark .time-filter {
            border-color: #2d322d;
            background: #111311;
        }

        .filter-btn {
            border: 1px solid transparent;
            border-radius: 8px;
            padding: 7px 12px;
            background: transparent;
            color: #70756f;
            font-family: 'Inter', sans-serif;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
        }

        .filter-btn:hover {
            color: #171918;
        }

        .filter-btn.active {
            border-color: #171918;
            background: #171918;
            color: #fff;
        }

        html.dark .filter-btn {
            color: #7f877f;
        }

        html.dark .filter-btn:hover {
            color: #fff;
        }

        html.dark .filter-btn.active {
            border-color: #fff;
            background: #fff;
            color: #171918;
        }

        .chart-container {
            position: relative;
            width: 100%;
            height: 340px;
            padding: 20px;
        }

        .chart-container canvas {
            width: 100% !important;
            height: 100% !important;
        }

        .behavior-list,
        .alerts-list {
            display: flex;
            flex-direction: column;
            gap: 9px;
            padding: 16px;
        }

        .behavior-item {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr) auto;
            align-items: center;
            gap: 11px;
            padding: 12px;
            border: 1px solid #dedfd9;
            border-radius: 13px;
            background: #fff;
            transition:
                border-color .18s ease,
                background .18s ease;
        }

        .behavior-item:hover {
            border-color: #c5cac3;
            background: #fafaf8;
        }

        html.dark .behavior-item {
            border-color: #2d322d;
            background: #191c19;
        }

        html.dark .behavior-item:hover {
            border-color: #454b45;
            background: #1e221e;
        }

        .behavior-icon {
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            color: #fff;
        }

        .behavior-details {
            min-width: 0;
        }

        .behavior-details h4 {
            margin: 0;
            color: #171918;
            font-size: 12px;
            font-weight: 700;
        }

        html.dark .behavior-details h4 {
            color: #fff;
        }

        .behavior-details p {
            margin: 3px 0 0;
            color: #8c948d;
            font-size: 10px;
        }

        .behavior-progress {
            width: 100%;
            height: 6px;
            margin-top: 9px;
            overflow: hidden;
            border-radius: 999px;
            background: #e9ebe6;
        }

        html.dark .behavior-progress {
            background: #292e29;
        }

        .progress-bar {
            height: 100%;
            border-radius: 999px;
            transition: width .45s ease;
        }

        .behavior-percentage {
            align-self: center;
            color: #171918;
            font-size: 11px;
            font-weight: 700;
        }

        html.dark .behavior-percentage {
            color: #fff;
        }

        .alert-card {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            padding: 12px;
            border: 1px solid #dedfd9;
            border-radius: 13px;
            background: #fff;
            transition:
                border-color .18s ease,
                background .18s ease;
        }

        .alert-card:hover {
            border-color: #c5cac3;
            background: #fafaf8;
        }

        html.dark .alert-card {
            border-color: #2d322d;
            background: #191c19;
        }

        html.dark .alert-card:hover {
            border-color: #454b45;
            background: #1e221e;
        }

        .alert-icon {
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border-radius: 10px;
            background: #f2f3ef;
            color: #647565;
        }

        html.dark .alert-icon {
            background: #111311;
            color: #91a493;
        }

        .alert-content {
            min-width: 0;
            flex: 1;
        }

        .alert-content h4 {
            margin: 0;
            overflow: hidden;
            color: #171918;
            font-size: 12px;
            font-weight: 700;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark .alert-content h4 {
            color: #fff;
        }

        .alert-content p {
            margin: 4px 0 0;
            color: #70756f;
            font-size: 10px;
            line-height: 1.5;
        }

        html.dark .alert-content p {
            color: #9aa19a;
        }

        .alert-time {
            display: block;
            margin-top: 5px;
            color: #9ca39c;
            font-size: 9px;
        }

        .action-card {
            display: block;
            min-width: 0;
            padding: 16px;
            text-decoration: none;
            transition:
                transform .18s ease,
                border-color .18s ease,
                background .18s ease;
        }

        .action-card:hover {
            transform: translateY(-2px);
            border-color: #c5cac3;
            background: #fafaf8;
        }

        html.dark .action-card:hover {
            border-color: #454b45;
            background: #1e221e;
        }

        .action-icon {
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: #f2f3ef;
            color: #647565;
        }

        html.dark .action-icon {
            background: #111311;
            color: #91a493;
        }

        .quick-actions-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 10px;
            margin-top: 13px;
        }

        .empty-state {
            padding: 34px 16px;
            text-align: center;
        }

        .empty-state-icon {
            width: 40px;
            height: 40px;
            margin: 0 auto 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            background: #f2f3ef;
            color: #647565;
        }

        html.dark .empty-state-icon {
            background: #111311;
            color: #91a493;
        }

        .empty-state p {
            margin: 0;
            color: #171918;
            font-size: 12px;
            font-weight: 700;
        }

        html.dark .empty-state p {
            color: #fff;
        }

        .empty-state span {
            display: block;
            margin-top: 4px;
            color: #8c948d;
            font-size: 10px;
        }

        @media (max-width: 1100px) {
            .dashboard-shell {
                padding: 18px 16px 34px;
            }

            .quick-actions-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 760px) {
            .dashboard-shell {
                padding: 12px;
            }

            .hero-card {
                border-radius: 17px;
            }

            .hero-copy {
                padding: 22px 18px !important;
            }

            .hero-title {
                font-size: 33px !important;
            }

            .hero-side {
                border-top: 1px solid #dedfd9;
                border-left: 0 !important;
                padding: 14px 18px !important;
            }

            html.dark .hero-side {
                border-color: #2d322d;
            }

            .stat-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                gap: 10px !important;
            }

            .stat-card {
                padding: 14px !important;
                border-radius: 15px !important;
            }

            .stat-value {
                font-size: 25px !important;
            }

            .section-head {
                flex-direction: column;
                align-items: flex-start;
                padding: 16px;
            }

            .time-filter {
                width: 100%;
            }

            .filter-btn {
                flex: 1;
            }

            .chart-container {
                height: 270px;
                padding: 13px;
            }

            .two-column-grid {
                grid-template-columns: 1fr !important;
            }

            .quick-actions-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 460px) {
            .dashboard-shell {
                padding: 9px;
            }

            .hero-card {
                border-radius: 15px;
            }

            .hero-copy {
                padding: 19px 16px !important;
            }

            .hero-title {
                font-size: 29px !important;
                line-height: 1.08 !important;
            }

            .hero-subtitle {
                font-size: 12px !important;
                line-height: 1.6 !important;
            }

            .stat-grid {
                gap: 8px !important;
            }

            .stat-card {
                min-height: 125px;
                padding: 13px !important;
            }

            .stat-label {
                font-size: 9px !important;
            }

            .stat-value {
                font-size: 24px !important;
            }

            .stat-change {
                font-size: 9px !important;
            }

            .section-card {
                border-radius: 15px;
            }

            .behavior-list,
            .alerts-list {
                padding: 10px;
            }

            .behavior-item {
                grid-template-columns: auto minmax(0, 1fr) auto;
                padding: 10px;
            }

            .behavior-icon,
            .alert-icon {
                width: 34px;
                height: 34px;
            }

            .action-card {
                padding: 13px;
            }

            .quick-actions-grid {
                gap: 8px;
            }

            .chart-container {
                height: 245px;
            }
        }
    </style>
</head>

<body>

    <?php include 'navbar.php'; ?>

    <main class="main-content">

        <div class="dashboard-shell">

            <section class="hero-card">

                <div class="absolute inset-y-0 right-0 hidden w-[40%] hero-grid lg:block"></div>

                <div class="relative z-10 grid grid-cols-1 lg:grid-cols-[1fr_auto]">

                    <div class="hero-copy px-7 py-8 sm:px-9 sm:py-9 lg:px-11 lg:py-10">

                        <div class="flex flex-wrap items-center gap-2">

                            <span class="text-[9px] font-bold uppercase tracking-[0.18em] text-sage dark:text-[#91a493]">
                                Teacher dashboard
                            </span>

                            <?php if ($devicesOnline > 0): ?>

                                <span class="inline-flex items-center gap-1.5 text-[10px] font-semibold text-sage dark:text-[#91a493]">
                                    <span class="h-1.5 w-1.5 rounded-full bg-sage dark:bg-[#91a493]"></span>
                                    <?= $devicesOnline ?>
                                    device<?= $devicesOnline > 1 ? 's' : '' ?>
                                    online
                                </span>

                            <?php endif; ?>

                        </div>

                        <h1 class="hero-title mt-4 max-w-3xl font-display text-[50px] font-extrabold leading-[1.02] tracking-[-0.055em] text-ink dark:text-white">
                            Welcome back,
                            <span class="text-sage dark:text-[#91a493]">
                                <?= htmlspecialchars(explode('@', $teacherEmail)[0]) ?>
                            </span>
                        </h1>

                        <p class="hero-subtitle mt-5 max-w-2xl text-[15px] leading-7 text-muted dark:text-gray-400">
                            A clear overview of your students, classroom behavior, alerts, and connected devices.
                        </p>

                        <p class="mt-3 text-[10px] text-muted dark:text-gray-600">
                            Last updated:
                            <span id="lastUpdated">just now</span>
                        </p>

                    </div>

                    <div class="hero-side flex items-end border-l border-line px-7 py-7 dark:border-darkLine">

                        <div class="rounded-xl border border-line bg-paper px-4 py-3 dark:border-darkLine dark:bg-darkBg">

                            <div class="flex items-center gap-2">

                                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-white text-sage dark:bg-darkSurface dark:text-[#91a493]">
                                    <i data-lucide="presentation" class="h-4 w-4"></i>
                                </div>

                                <div>
                                    <p class="text-[9px] font-bold uppercase tracking-[0.12em] text-muted dark:text-gray-600">
                                        Account
                                    </p>

                                    <p class="mt-0.5 text-[12px] font-bold text-ink dark:text-white">
                                        Teacher
                                    </p>
                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </section>


            <section class="stat-grid mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">

                <div class="dashboard-card stat-card p-5">

                    <div class="flex items-start justify-between gap-4">

                        <div class="min-w-0">

                            <p class="stat-label text-[10px] font-bold uppercase tracking-[0.13em] text-muted dark:text-gray-500">
                                Total students
                            </p>

                            <div
                                id="statTotalStudents"
                                class="stat-value mt-3 font-display text-[31px] font-bold tracking-[-0.045em] text-ink dark:text-white"
                            >
                                <?= $totalStudents ?>
                            </div>

                            <div
                                id="statNewThisMonth"
                                class="stat-change positive mt-2"
                            >
                                <i class="fas fa-arrow-up text-[9px]"></i>
                                <span><?= $newThisMonth ?> new this month</span>
                            </div>

                        </div>

                        <div class="stat-icon">
                            <i data-lucide="users" class="h-5 w-5"></i>
                        </div>

                    </div>

                </div>


                <div class="dashboard-card stat-card p-5">

                    <div class="flex items-start justify-between gap-4">

                        <div class="min-w-0">

                            <p class="stat-label text-[10px] font-bold uppercase tracking-[0.13em] text-muted dark:text-gray-500">
                                Positive behavior
                            </p>

                            <div
                                id="statPositivePct"
                                class="stat-value mt-3 font-display text-[31px] font-bold tracking-[-0.045em] text-ink dark:text-white"
                            >
                                <?= $avgPositive > 0 ? $avgPositive . '%' : '—' ?>
                            </div>

                            <div id="statPositiveTrend" class="mt-2">
                                <?= trendHtml(
                                    $positiveTrend,
                                    ($positiveTrend === 'positive' ? '+' : '-') . $positiveDiff . '% vs yesterday'
                                ) ?>
                            </div>

                        </div>

                        <div class="stat-icon">
                            <i data-lucide="heart" class="h-5 w-5"></i>
                        </div>

                    </div>

                </div>


                <div class="dashboard-card stat-card p-5">

                    <div class="flex items-start justify-between gap-4">

                        <div class="min-w-0">

                            <p class="stat-label text-[10px] font-bold uppercase tracking-[0.13em] text-muted dark:text-gray-500">
                                Alerts today
                            </p>

                            <div
                                id="statAlertsToday"
                                class="stat-value mt-3 font-display text-[31px] font-bold tracking-[-0.045em] text-ink dark:text-white"
                            >
                                <?= $alertsToday ?>
                            </div>

                            <div id="statAlertsTrend" class="mt-2">
                                <?= trendHtml(
                                    $alertTrend,
                                    ($alertTrend === 'positive' ? '-' : '+') . $alertDiff . ' vs yesterday'
                                ) ?>
                            </div>

                        </div>

                        <div class="stat-icon">
                            <i data-lucide="triangle-alert" class="h-5 w-5"></i>
                        </div>

                    </div>

                </div>


                <div class="dashboard-card stat-card p-5">

                    <div class="flex items-start justify-between gap-4">

                        <div class="min-w-0">

                            <p class="stat-label text-[10px] font-bold uppercase tracking-[0.13em] text-muted dark:text-gray-500">
                                Avg focus time
                            </p>

                            <div
                                id="statFocusTime"
                                class="stat-value mt-3 font-display text-[31px] font-bold tracking-[-0.045em] text-ink dark:text-white"
                            >
                                <?= formatFocusDisplay($avgFocus) ?>
                            </div>

                            <div id="statFocusTrend" class="mt-2">
                                <?= trendHtml(
                                    $focusTrend,
                                    ($focusTrend === 'positive' ? '+' : '-') . $focusDiff . 'h vs yesterday'
                                ) ?>
                            </div>

                        </div>

                        <div class="stat-icon">
                            <i data-lucide="clock" class="h-5 w-5"></i>
                        </div>

                    </div>

                </div>

            </section>


            <section class="section-card mt-5">

                <div class="section-head">

                    <div>
                        <p class="section-kicker">
                            Classroom overview
                        </p>

                        <h2 class="section-title">
                            <i data-lucide="chart-line"></i>
                            Class Behavioral Trends
                        </h2>
                    </div>

                    <div class="time-filter">

                        <button
                            type="button"
                            class="filter-btn"
                            data-period="day"
                        >
                            Today
                        </button>

                        <button
                            type="button"
                            class="filter-btn active"
                            data-period="week"
                        >
                            Week
                        </button>

                        <button
                            type="button"
                            class="filter-btn"
                            data-period="month"
                        >
                            Month
                        </button>

                    </div>

                </div>

                <div class="chart-container">
                    <canvas id="behaviorChart"></canvas>
                </div>

            </section>


            <div class="two-column-grid mt-5 grid grid-cols-1 gap-5 xl:grid-cols-2">

                <section class="section-card">

                    <div class="section-head">

                        <div>
                            <p class="section-kicker">
                                Today
                            </p>

                            <h2 class="section-title">
                                <i data-lucide="chart-pie"></i>
                                Behavior Distribution
                            </h2>
                        </div>

                    </div>

                    <div class="behavior-list">

                        <?php

                        $behaviorMeta = [
                            'calm' => [
                                'icon' => 'cloud',
                                'color' => '#647565',
                                'label' => 'Calm',
                                'desc' => 'Relaxed state',
                                'idSuffix' => 'Calm'
                            ],
                            'focused_play' => [
                                'icon' => 'target',
                                'color' => '#536254',
                                'label' => 'Focused Play',
                                'desc' => 'Engaged learning',
                                'idSuffix' => 'Focused'
                            ],
                            'self_regulation' => [
                                'icon' => 'scale',
                                'color' => '#718275',
                                'label' => 'Self-Regulation',
                                'desc' => 'Adaptive behavior',
                                'idSuffix' => 'SelfReg'
                            ],
                            'agitation' => [
                                'icon' => 'circle-alert',
                                'color' => '#8a7860',
                                'label' => 'Agitation',
                                'desc' => 'Elevated activity',
                                'idSuffix' => 'Agitation'
                            ],
                            'aggressive' => [
                                'icon' => 'zap',
                                'color' => '#7a5e5e',
                                'label' => 'Aggressive',
                                'desc' => 'Requires intervention',
                                'idSuffix' => 'Aggressive'
                            ],
                        ];

                        foreach ($behaviorMeta as $key => $meta):

                            $pct = $behaviorDist[$key];

                        ?>

                            <div class="behavior-item">

                                <div
                                    class="behavior-icon"
                                    style="background:<?= $meta['color'] ?>"
                                >
                                    <i
                                        data-lucide="<?= $meta['icon'] ?>"
                                        class="h-4 w-4"
                                    ></i>
                                </div>

                                <div class="behavior-details">

                                    <div class="flex items-center justify-between gap-3">

                                        <div class="min-w-0">

                                            <h4>
                                                <?= $meta['label'] ?>
                                            </h4>

                                            <p>
                                                <?= $meta['desc'] ?>
                                            </p>

                                        </div>

                                        <div
                                            id="pct<?= $meta['idSuffix'] ?>"
                                            class="behavior-percentage"
                                        >
                                            <?= $pct ?>%
                                        </div>

                                    </div>

                                    <div class="behavior-progress">

                                        <div
                                            class="progress-bar"
                                            id="progress<?= $meta['idSuffix'] ?>"
                                            style="
                                                width:<?= $pct ?>%;
                                                background:<?= $meta['color'] ?>
                                            "
                                        ></div>

                                    </div>

                                </div>

                                <i
                                    data-lucide="chevron-right"
                                    class="hidden h-4 w-4 text-muted dark:text-gray-600 sm:block"
                                ></i>

                            </div>

                        <?php endforeach; ?>

                        <?php if (array_sum($behaviorDist) === 0.0): ?>

                            <div class="empty-state">

                                <div class="empty-state-icon">
                                    <i data-lucide="radio" class="h-5 w-5"></i>
                                </div>

                                <p>No sensor data yet for today.</p>
                                <span>Behavior data will appear here when readings are available.</span>

                            </div>

                        <?php endif; ?>

                    </div>

                </section>


                <section class="section-card">

                    <div class="section-head">

                        <div>
                            <p class="section-kicker">
                                Activity
                            </p>

                            <h2 class="section-title">
                                <i data-lucide="bell"></i>
                                Recent Alerts
                            </h2>
                        </div>

                        <?php if ($badgeCount > 0): ?>

                            <span class="rounded-lg border border-line bg-paper px-2.5 py-1 text-[10px] font-semibold text-muted dark:border-darkLine dark:bg-darkBg dark:text-gray-400">
                                <?= $badgeCount ?> today
                            </span>

                        <?php endif; ?>

                    </div>

                    <div class="alerts-list">

                        <?php if (empty($alertRows)): ?>

                            <div class="empty-state">

                                <div class="empty-state-icon">
                                    <i data-lucide="circle-check" class="h-5 w-5"></i>
                                </div>

                                <p>No alerts today</p>
                                <span>All students are doing great.</span>

                            </div>

                        <?php else: ?>

                            <?php foreach ($alertRows as $alert): ?>

                                <?php
                                    $css = alertCssFromMsg($alert['message']);
                                    $icon = alertIconFromMsg($alert['message']);
                                ?>

                                <div class="alert-card">

                                    <div class="alert-icon">
                                        <i
                                            data-lucide="<?= $icon ?>"
                                            class="h-4 w-4"
                                        ></i>
                                    </div>

                                    <div class="alert-content">

                                        <h4>
                                            <?= htmlspecialchars($alert['student_name']) ?>
                                        </h4>

                                        <p>
                                            <?= htmlspecialchars($alert['message']) ?>
                                        </p>

                                        <span class="alert-time">
                                            <?= timeAgo($alert['created_at']) ?>
                                        </span>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </div>

                </section>

            </div>


            <section class="mt-5">

                <div>
                    <p class="section-kicker">
                        Shortcuts
                    </p>

                    <h2 class="section-title">
                        <i data-lucide="zap"></i>
                        Quick Actions
                    </h2>
                </div>

                <div class="quick-actions-grid">

                    <a
                        href="student_monitor.php"
                        class="dashboard-card action-card group"
                    >

                        <div class="flex items-center justify-between">

                            <div class="action-icon">
                                <i data-lucide="search" class="h-4 w-4"></i>
                            </div>

                            <i
                                data-lucide="arrow-up-right"
                                class="h-4 w-4 text-muted transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 dark:text-gray-600"
                            ></i>

                        </div>

                        <h3 class="mt-5 text-[13px] font-semibold text-ink dark:text-white">
                            Monitor Students
                        </h3>

                        <p class="mt-1.5 text-[11px] leading-5 text-muted dark:text-gray-500">
                            Search and track individual progress.
                        </p>

                    </a>


                    <a
                        href="learning_activities.php"
                        class="dashboard-card action-card group"
                    >

                        <div class="flex items-center justify-between">

                            <div class="action-icon">
                                <i data-lucide="list-checks" class="h-4 w-4"></i>
                            </div>

                            <i
                                data-lucide="arrow-up-right"
                                class="h-4 w-4 text-muted transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 dark:text-gray-600"
                            ></i>

                        </div>

                        <h3 class="mt-5 text-[13px] font-semibold text-ink dark:text-white">
                            Learning Activities
                        </h3>

                        <p class="mt-1.5 text-[11px] leading-5 text-muted dark:text-gray-500">
                            Assign therapeutic tasks.
                        </p>

                    </a>


                    <a
                        href="device_setup.php"
                        class="dashboard-card action-card group"
                    >

                        <div class="flex items-center justify-between">

                            <div class="action-icon">
                                <i data-lucide="wifi" class="h-4 w-4"></i>
                            </div>

                            <i
                                data-lucide="arrow-up-right"
                                class="h-4 w-4 text-muted transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 dark:text-gray-600"
                            ></i>

                        </div>

                        <h3 class="mt-5 text-[13px] font-semibold text-ink dark:text-white">
                            Device Setup
                        </h3>

                        <p class="mt-1.5 text-[11px] leading-5 text-muted dark:text-gray-500">
                            Register and provision ESP32 devices.
                        </p>

                    </a>


                    <a
                        href="add-student.php"
                        class="dashboard-card action-card group"
                    >

                        <div class="flex items-center justify-between">

                            <div class="action-icon">
                                <i data-lucide="user-plus" class="h-4 w-4"></i>
                            </div>

                            <i
                                data-lucide="arrow-up-right"
                                class="h-4 w-4 text-muted transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 dark:text-gray-600"
                            ></i>

                        </div>

                        <h3 class="mt-5 text-[13px] font-semibold text-ink dark:text-white">
                            Add Student
                        </h3>

                        <p class="mt-1.5 text-[11px] leading-5 text-muted dark:text-gray-500">
                            Register a new student profile.
                        </p>

                    </a>


                    <a
                        href="about.php"
                        class="dashboard-card action-card group"
                    >

                        <div class="flex items-center justify-between">

                            <div class="action-icon">
                                <i data-lucide="info" class="h-4 w-4"></i>
                            </div>

                            <i
                                data-lucide="arrow-up-right"
                                class="h-4 w-4 text-muted transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 dark:text-gray-600"
                            ></i>

                        </div>

                        <h3 class="mt-5 text-[13px] font-semibold text-ink dark:text-white">
                            System Info
                        </h3>

                        <p class="mt-1.5 text-[11px] leading-5 text-muted dark:text-gray-500">
                            Learn about SMART CARE.
                        </p>

                    </a>

                </div>

            </section>

        </div>

    </main>

    <script>
        window.updateChartTheme = function(theme) {

            if (
                typeof Chart === 'undefined' ||
                !window.behaviorChart
            ) {
                return;
            }

            var dark = theme === 'dark';

            var textColor =
                dark
                    ? '#808980'
                    : '#70756f';

            var gridColor =
                dark
                    ? '#252a25'
                    : '#e8ebe5';

            var chart =
                window.behaviorChart;

            if (chart.options.plugins) {

                if (chart.options.plugins.legend) {
                    chart.options.plugins.legend.labels.color =
                        textColor;
                }

                if (chart.options.plugins.tooltip) {
                    chart.options.plugins.tooltip.backgroundColor =
                        dark
                            ? '#191c19'
                            : '#ffffff';

                    chart.options.plugins.tooltip.titleColor =
                        dark
                            ? '#ffffff'
                            : '#171918';

                    chart.options.plugins.tooltip.bodyColor =
                        textColor;

                    chart.options.plugins.tooltip.borderColor =
                        dark
                            ? '#2d322d'
                            : '#dedfd9';

                    chart.options.plugins.tooltip.borderWidth = 1;
                }

            }

            if (chart.options.scales) {

                if (chart.options.scales.x) {

                    chart.options.scales.x.ticks.color =
                        textColor;

                    chart.options.scales.x.grid.color =
                        gridColor;

                }

                if (chart.options.scales.y) {

                    chart.options.scales.y.ticks.color =
                        textColor;

                    chart.options.scales.y.grid.color =
                        gridColor;

                }

            }

            chart.update('none');
        };


        document.addEventListener(
            'DOMContentLoaded',
            function(){

                if (window.lucide) {
                    lucide.createIcons();
                }

                var buttons =
                    document.querySelectorAll(
                        '.time-filter .filter-btn'
                    );

                buttons.forEach(function(button){

                    button.addEventListener(
                        'click',
                        function(){

                            buttons.forEach(
                                function(item){
                                    item.classList.remove(
                                        'active'
                                    );
                                }
                            );

                            button.classList.add(
                                'active'
                            );

                            var period =
                                button.getAttribute(
                                    'data-period'
                                );

                            window.currentChartPeriod =
                                period;

                            if (
                                typeof window.loadBehaviorChart ===
                                'function'
                            ) {
                                window.loadBehaviorChart(
                                    period
                                );

                                return;
                            }

                            if (
                                typeof window.updateBehaviorChart ===
                                'function'
                            ) {
                                window.updateBehaviorChart(
                                    period
                                );

                                return;
                            }

                            if (
                                typeof window.fetchBehaviorChart ===
                                'function'
                            ) {
                                window.fetchBehaviorChart(
                                    period
                                );

                                return;
                            }

                            document.dispatchEvent(
                                new CustomEvent(
                                    'smartcare:chart-period',
                                    {
                                        detail: {
                                            period: period
                                        }
                                    }
                                )
                            );

                        }
                    );

                });

                var initialTheme =
                    document.documentElement.getAttribute(
                        'data-theme'
                    ) || 'light';

                window.updateChartTheme(
                    initialTheme
                );

            }
        );
    </script>

    <script src="script.js"></script>

    <script>
        document.addEventListener(
            'DOMContentLoaded',
            function(){

                if (window.lucide) {
                    lucide.createIcons();
                }

                var savedPeriod =
                    window.currentChartPeriod || 'week';

                var activeButton =
                    document.querySelector(
                        '.filter-btn[data-period="' +
                        savedPeriod +
                        '"]'
                    );

                if (activeButton) {
                    document
                        .querySelectorAll('.filter-btn')
                        .forEach(function(button){
                            button.classList.remove(
                                'active'
                            );
                        });

                    activeButton.classList.add(
                        'active'
                    );
                }

            }
        );
    </script>

</body>
</html>