<?php

session_start();
if (empty($_SESSION['admin_id'])) {
  header('Location: admin_login.php');
  exit;
}

require_once '../config/db.php';
$db = getDB();

$adminName = htmlspecialchars($_SESSION['admin_name'] ?? $_SESSION['admin_email'] ?? 'Admin');
$initials  = strtoupper(substr(trim($adminName), 0, 2));

// Dashboard Stats 
$totalStudents = (int)$db->query('SELECT COUNT(*) FROM students')->fetch_row()[0];
$newStudents   = (int)$db->query("SELECT COUNT(*) FROM students WHERE MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")->fetch_row()[0];
$totalTeachers = (int)$db->query('SELECT COUNT(*) FROM teachers')->fetch_row()[0];
$activeDevices = (int)$db->query("SELECT COUNT(*) FROM devices WHERE status IN ('online','low_battery','active')")->fetch_row()[0];
$totalDevices  = (int)$db->query('SELECT COUNT(*) FROM devices')->fetch_row()[0];
$deviceOnlinePct = $totalDevices > 0 ? round($activeDevices / $totalDevices * 100) : 0;
$alertsToday  = (int)$db->query("SELECT COUNT(*) FROM alerts WHERE DATE(created_at)=CURDATE()")->fetch_row()[0];
$alertsYest   = (int)$db->query("SELECT COUNT(*) FROM alerts WHERE DATE(created_at)=CURDATE()-INTERVAL 1 DAY")->fetch_row()[0];
$alertDiff    = abs($alertsToday - $alertsYest);
$alertTrend   = ($alertsToday <= $alertsYest) ? 'positive' : 'negative';

// Behavior Distribution 
$behaviorMap = ['calm' => 0, 'focused_play' => 0, 'self_regulation' => 0, 'agitation' => 0, 'aggressive' => 0];
$bRes = $db->query("SELECT behavior,COUNT(*) AS cnt FROM sensor_readings WHERE DATE(recorded_at)=CURDATE() GROUP BY behavior");
$totalReadings = 0;
$rawCounts = [];
if ($bRes) while ($row = $bRes->fetch_assoc()) {
  $rawCounts[$row['behavior']] = (int)$row['cnt'];
  $totalReadings += (int)$row['cnt'];
}
foreach ($behaviorMap as $key => &$val)
  $val = $totalReadings > 0 ? round(($rawCounts[$key] ?? 0) / $totalReadings * 100, 1) : 0;
unset($val);

// Weekly Trend
$weeklyLabels = [];
$weeklyData = [];
$wRes = $db->query("SELECT DATE(recorded_at) AS day,COUNT(*) AS total,SUM(behavior IN ('calm','focused_play','self_regulation')) AS positive_count FROM sensor_readings WHERE recorded_at>=CURDATE()-INTERVAL 6 DAY GROUP BY DATE(recorded_at) ORDER BY day ASC");
if ($wRes) while ($row = $wRes->fetch_assoc()) {
  $weeklyLabels[] = date('D', strtotime($row['day']));
  $weeklyData[] = $row['total'] > 0 ? round($row['positive_count'] / $row['total'] * 100, 1) : 0;
}

// Recent Alerts 
$alertRes = $db->query("SELECT a.message,a.severity,a.created_at,CONCAT(s.first_name,' ',s.last_name) AS student_name FROM alerts a JOIN students s ON s.id=a.student_id ORDER BY a.created_at DESC LIMIT 6");
$recentAlerts = $alertRes ? $alertRes->fetch_all(MYSQLI_ASSOC) : [];

// Dashboard Devices Table (8 rows) 
$devRes = $db->query("SELECT d.device_id,d.status,d.battery_pct,CONCAT(s.first_name,' ',s.last_name) AS student_name FROM devices d LEFT JOIN students s ON s.id=d.student_id ORDER BY d.device_id LIMIT 8");
$deviceRows = $devRes ? $devRes->fetch_all(MYSQLI_ASSOC) : [];

// all stdudent full list for Management section
$studRes = $db->query("
    SELECT s.id,s.first_name,s.last_name,s.gender,s.condition_adhd,s.condition_autism,
           s.created_at,t.full_name AS teacher_name,
           COALESCE(d.device_id,'—') AS device_id,
           COALESCE(d.status,'no_device') AS device_status
    FROM students s
    LEFT JOIN teachers t ON t.id=s.teacher_id
    LEFT JOIN devices  d ON d.student_id=s.id
    ORDER BY s.created_at DESC
");
$allStudents = $studRes ? $studRes->fetch_all(MYSQLI_ASSOC) : [];

// all teachers full list
$teachRes = $db->query("
    SELECT t.id,t.full_name,t.email,t.created_at,
           COUNT(DISTINCT s.id) AS student_count,
           COUNT(DISTINCT d.id) AS device_count
    FROM teachers t
    LEFT JOIN students s ON s.teacher_id=t.id
    LEFT JOIN devices  d ON d.student_id=s.id
    GROUP BY t.id
    ORDER BY t.created_at DESC
");
$allTeachers = $teachRes ? $teachRes->fetch_all(MYSQLI_ASSOC) : [];

// all iot devices  (full list) 
$iotRes = $db->query("
    SELECT d.device_id,d.toy_type,d.status,d.battery_pct,d.signal_strength,
           d.firmware_ver,d.last_ping,d.registered_at,
           CONCAT(s.first_name,' ',s.last_name) AS student_name,
           t.full_name AS teacher_name
    FROM devices d
    LEFT JOIN students s ON s.id=d.student_id
    LEFT JOIN teachers t ON t.id=s.teacher_id
    ORDER BY d.registered_at DESC
");
$allDevices = $iotRes ? $iotRes->fetch_all(MYSQLI_ASSOC) : [];


// Per-teacher positive behavior % (bar chart)
$analTeachRes = $db->query("
    SELECT t.full_name,
           ROUND(AVG(CASE WHEN sr.behavior IN ('calm','focused_play','self_regulation') THEN 100.0 ELSE 0 END),1) AS positive_pct,
           COUNT(sr.id) AS reading_count
    FROM teachers t
    LEFT JOIN students s ON s.teacher_id=t.id
    LEFT JOIN devices  d ON d.student_id=s.id
    LEFT JOIN sensor_readings sr ON sr.device_id=d.device_id AND DATE(sr.recorded_at)>=CURDATE()-INTERVAL 6 DAY
    GROUP BY t.id
    ORDER BY positive_pct DESC
    LIMIT 10
");
$analTeachers = $analTeachRes ? $analTeachRes->fetch_all(MYSQLI_ASSOC) : [];

// Alert severity counts (last 30 days)
$analAlertRes = $db->query("SELECT severity,COUNT(*) AS cnt FROM alerts WHERE created_at>=CURDATE()-INTERVAL 30 DAY GROUP BY severity");
$alertSev = ['low' => 0, 'medium' => 0, 'high' => 0];
if ($analAlertRes) while ($r = $analAlertRes->fetch_assoc()) $alertSev[$r['severity']] = (int)$r['cnt'];

// 30-day incident trend
$trendRes = $db->query("SELECT DATE(recorded_at) AS day, SUM(behavior IN ('agitation','aggressive')) AS incidents FROM sensor_readings WHERE recorded_at>=CURDATE()-INTERVAL 29 DAY GROUP BY DATE(recorded_at) ORDER BY day ASC");
$trendLabels = [];
$trendIncidents = [];
if ($trendRes) while ($r = $trendRes->fetch_assoc()) {
  $trendLabels[] = date('M j', strtotime($r['day']));
  $trendIncidents[] = (int)$r['incidents'];
}


// Teacher Activity Log
$actRes = $db->query("
    SELECT aa.id, aa.activity_name, aa.category, aa.status,
           aa.assigned_at, aa.completed_at,
           CONCAT(s.first_name,' ',s.last_name) AS student_name,
           t.full_name AS teacher_name
    FROM assigned_activities aa
    JOIN students s ON s.id  = aa.student_id
    JOIN teachers t ON t.id  = aa.teacher_id
    WHERE aa.status != 'removed'
    ORDER BY aa.assigned_at DESC
    LIMIT 100
");
$activityLog = $actRes ? $actRes->fetch_all(MYSQLI_ASSOC) : [];
$actTotalToday    = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE DATE(assigned_at)=CURDATE() AND status!='removed'")->fetch_row()[0];
$actCompletedToday = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE DATE(assigned_at)=CURDATE() AND status='completed'")->fetch_row()[0];
$actInProgress    = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE status='in_progress'")->fetch_row()[0];

// activities log
$actRes = $db->query("
    SELECT aa.id, aa.activity_name, aa.category, aa.status,
           aa.assigned_at, aa.completed_at,
           CONCAT(s.first_name,' ',s.last_name) AS student_name,
           t.full_name AS teacher_name
    FROM assigned_activities aa
    JOIN students s ON s.id = aa.student_id
    JOIN teachers t ON t.id = aa.teacher_id
    WHERE aa.status != 'removed'
    ORDER BY aa.assigned_at DESC
    LIMIT 200
");
$allActivities = $actRes ? $actRes->fetch_all(MYSQLI_ASSOC) : [];

$actTotal      = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE status!='removed'")->fetch_row()[0];
$actCompleted  = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE status='completed'")->fetch_row()[0];
$actInProgress = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE status='in_progress'")->fetch_row()[0];
$actPending    = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE status='assigned'")->fetch_row()[0];
$actToday      = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE DATE(assigned_at)=CURDATE() AND status!='removed'")->fetch_row()[0];
$actCompPct    = $actTotal > 0 ? round($actCompleted / $actTotal * 100) : 0;

$catRes = $db->query("SELECT category, COUNT(*) AS cnt FROM assigned_activities WHERE status!='removed' GROUP BY category");
$catCounts = ['adhd' => 0, 'autism' => 0, 'combined' => 0];
if ($catRes) while ($r = $catRes->fetch_assoc()) $catCounts[$r['category']] = (int)$r['cnt'];

$db->close();

function timeAgo(string $dt): string
{
  $d = time() - strtotime($dt);
  if ($d < 60) return 'Just now';
  if ($d < 3600) return floor($d / 60) . 'm ago';
  if ($d < 86400) return floor($d / 3600) . 'h ago';
  return date('M d', strtotime($dt));
}
function alertCss(string $msg): string
{
  $m = strtolower($msg);
  if (str_contains($m, 'aggress')) return 'danger';
  if (str_contains($m, 'agitat') || str_contains($m, 'battery') || str_contains($m, 'offline')) return 'warning';
  if (str_contains($m, 'focus') || str_contains($m, 'achiev')) return 'success';
  return 'warning';
}
function alertIcon(string $msg): string
{
  $m = strtolower($msg);
  if (str_contains($m, 'aggress')) return 'circle-alert';
  if (str_contains($m, 'agitat')) return 'triangle-alert';
  if (str_contains($m, 'battery')) return 'battery-low';
  if (str_contains($m, 'offline')) return 'wifi';
  if (str_contains($m, 'focus') || str_contains($m, 'achiev')) return 'circle-check';
  return 'bell';
}
function deviceBadge(string $status): string
{
  return match (strtolower($status)) {
    'online', 'active' => '<span class="badge success">Online</span>',
    'low_battery' => '<span class="badge warning">Low Battery</span>',
    'offline', 'inactive' => '<span class="badge danger">Offline</span>',
    default => '<span class="badge">Unknown</span>'
  };
}
function condBadge(array $s): string
{
  $out = [];
  if ($s['condition_adhd']) $out[] = '<span class="badge warning">ADHD</span>';
  if ($s['condition_autism']) $out[] = '<span class="badge info">ASD</span>';
  return $out ? implode(' ', $out) : '<span class="badge neutral">—</span>';
}
function teacherUrl(string $page): string
{
  if (!empty($_SESSION['teacher_id'])) return "../teacher/{$page}";
  return "../teacher/teacher_login.php?redirect=" . urlencode($page);
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>SMART CARE — Admin Dashboard</title>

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
                        sageLight: '#e8eee7',
                        sageDark: '#526254',
                        olive: '#7b8067',
                        warm: '#8a7860',
                        earth: '#806b5c',
                        danger: '#896864'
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
                localStorage.getItem('sc_theme') || 'light';

            const dark =
                saved === 'dark';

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

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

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

    <script>
        const ADMIN_NAME =
            <?= json_encode($adminName) ?>;

        const BEHAVIOR_LABELS = [
            'Calm',
            'Focused Play',
            'Self-Regulation',
            'Agitation',
            'Aggressive'
        ];

        const BEHAVIOR_DATA =
            <?= json_encode(array_values($behaviorMap)) ?>;

        const BEHAVIOR_COLORS = [
            '#718875',
            '#87936f',
            '#788d83',
            '#9a8065',
            '#8b6864'
        ];

        const WEEKLY_LABELS =
            <?= json_encode($weeklyLabels) ?>;

        const WEEKLY_DATA =
            <?= json_encode($weeklyData) ?>;

        const DB_BEHAVIOR =
            <?= json_encode(array_values($behaviorMap)) ?>;

        const DB_TREND_LABELS =
            <?= json_encode($weeklyLabels) ?>;

        const DB_TREND_POS =
            <?= json_encode($weeklyData) ?>;

        const DB_TREND_INC =
            <?= json_encode(array_fill(0, count($weeklyLabels), 0)) ?>;

        const DB_ALERT_SEV =
            <?= json_encode(array_values($alertSev)) ?>;

        const ANAL_TEACHER_LABELS =
            <?= json_encode(array_column($analTeachers, 'full_name')) ?>;

        const ANAL_TEACHER_POS =
            <?= json_encode(array_column($analTeachers, 'positive_pct')) ?>;

        const TREND_LABELS =
            <?= json_encode($trendLabels) ?>;

        const TREND_INCIDENTS =
            <?= json_encode($trendIncidents) ?>;

        const TEACHER_URLS = {
            dashboard:
                <?= json_encode(teacherUrl('teacher_dashboard.php')) ?>,

            monitor:
                <?= json_encode(teacherUrl('student_monitor.php')) ?>,

            activities:
                <?= json_encode(teacherUrl('learning_activities.php')) ?>,

            addStudent:
                <?= json_encode(teacherUrl('add-student.php')) ?>
        };
    </script>

    <style>

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
            color-scheme: light;
        }

        html.dark {
            color-scheme: dark;
        }

        body {
            margin: 0;
            min-width: 320px;
            background: #f6f6f3;
            color: #171918;
            font-family: 'Inter', sans-serif;
        }

        html.dark body {
            background: #111311;
            color: #ffffff;
        }

        .admin-nav {
            position: sticky;
            top: 0;
            z-index: 1000;
            height: 68px;
            border-bottom: 1px solid #dedfd9;
            background: rgba(255,255,255,.96);
        }

        html.dark .admin-nav {
            border-color: #2d322d;
            background: rgba(17,19,17,.97);
        }

        .admin-nav-inner {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            padding: 0 22px;
        }

        .brand {
            display: flex;
            align-items: center;
            min-width: 0;
            gap: 11px;
        }

        .brand-icon {
            width: 40px;
            height: 40px;
            flex: 0 0 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #171918;
            border-radius: 11px;
            background: #171918;
            color: #ffffff;
        }

        html.dark .brand-icon {
            border-color: #ffffff;
            background: #ffffff;
            color: #171918;
        }

        .brand-name {
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 15px;
            font-weight: 800;
            letter-spacing: -.025em;
        }

        html.dark .brand-name {
            color: #ffffff;
        }

        .brand-subtitle {
            margin-top: 1px;
            color: #848c85;
            font-size: 8px;
            font-weight: 700;
            letter-spacing: .13em;
            text-transform: uppercase;
        }

        .admin-label {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            color: #7d857e;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .admin-label svg {
            width: 14px;
            height: 14px;
            color: #647565;
        }

        html.dark .admin-label svg {
            color: #91a493;
        }

        .admin-nav-actions {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .nav-icon-button {
            width: 39px;
            height: 39px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #dedfd9;
            border-radius: 10px;
            background: #f7f8f5;
            color: #70756f;
            cursor: pointer;
            transition:
                border-color .18s ease,
                background .18s ease,
                color .18s ease;
        }

        .nav-icon-button:hover {
            border-color: #bcc4bb;
            background: #eef1ec;
            color: #171918;
        }

        html.dark .nav-icon-button {
            border-color: #2d322d;
            background: #191c19;
            color: #8d958d;
        }

        html.dark .nav-icon-button:hover {
            border-color: #4a514a;
            background: #202420;
            color: #ffffff;
        }

        .nav-icon-button svg {
            width: 16px;
            height: 16px;
        }

        .notification-holder {
            position: relative;
        }

        .notification-badge {
            position: absolute;
            top: -4px;
            right: -4px;
            min-width: 17px;
            height: 17px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 4px;
            border: 2px solid #ffffff;
            border-radius: 999px;
            background: #8a6662;
            color: #ffffff;
            font-size: 7px;
            font-weight: 800;
        }

        html.dark .notification-badge {
            border-color: #111311;
        }

        .user-block {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-left: 2px;
        }

        .user-avatar {
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: #171918;
            color: #ffffff;
            font-family: 'Manrope', sans-serif;
            font-size: 10px;
            font-weight: 800;
        }

        html.dark .user-avatar {
            background: #ffffff;
            color: #171918;
        }

        .user-name {
            color: #171918;
            font-size: 10px;
            font-weight: 700;
        }

        html.dark .user-name {
            color: #ffffff;
        }

        .user-role {
            margin-top: 2px;
            color: #8c948d;
            font-size: 8px;
        }

        .mobile-nav-button {
            display: none;
        }

        .notification-panel {
            position: fixed;
            top: 76px;
            right: 22px;
            z-index: 3000;
            width: min(360px, calc(100vw - 24px));
            overflow: hidden;
            border: 1px solid #dedfd9;
            border-radius: 15px;
            background: #ffffff;
            box-shadow: 0 18px 45px rgba(0,0,0,.12);
        }

        html.dark .notification-panel {
            border-color: #2d322d;
            background: #191c19;
            box-shadow: 0 18px 45px rgba(0,0,0,.35);
        }

        .notification-panel-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 16px;
            border-bottom: 1px solid #dedfd9;
        }

        html.dark .notification-panel-header {
            border-color: #2d322d;
        }

        .notification-panel-header strong {
            display: flex;
            align-items: center;
            gap: 7px;
            color: #171918;
            font-size: 11px;
        }

        html.dark .notification-panel-header strong {
            color: #ffffff;
        }

        .notification-panel-header strong svg {
            width: 14px;
            height: 14px;
            color: #647565;
        }

        .notification-close {
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 0;
            border-radius: 7px;
            background: transparent;
            color: #8a928b;
            cursor: pointer;
        }

        .notification-close:hover {
            background: #f0f2ed;
            color: #171918;
        }

        html.dark .notification-close:hover {
            background: #222722;
            color: #ffffff;
        }

        .notification-body {
            max-height: 360px;
            overflow-y: auto;
        }

        .notification-item {
            padding: 12px 16px;
            border-bottom: 1px solid #eceeea;
            border-left: 3px solid #9a8065;
        }

        html.dark .notification-item {
            border-color: #252a25;
        }

        .notification-item.success {
            border-left-color: #718875;
        }

        .notification-item.danger {
            border-left-color: #8a6662;
        }

        .notification-student {
            color: #171918;
            font-size: 10px;
            font-weight: 700;
        }

        html.dark .notification-student {
            color: #ffffff;
        }

        .notification-message {
            margin-top: 4px;
            overflow: hidden;
            color: #727a73;
            font-size: 9px;
            line-height: 1.5;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark .notification-message {
            color: #979f97;
        }

        .notification-time {
            margin-top: 4px;
            color: #9aa19a;
            font-size: 8px;
        }

        .notification-footer {
            padding: 11px 16px;
            text-align: center;
        }

        .notification-footer button {
            width: 100%;
            min-height: 34px;
            border: 1px solid #d9dfd8;
            border-radius: 8px;
            background: #f3f6f1;
            color: #647565;
            font-size: 9px;
            font-weight: 700;
            cursor: pointer;
        }

        html.dark .notification-footer button {
            border-color: #354035;
            background: #202820;
            color: #91a493;
        }

        .admin-layout {
            display: flex;
            min-height: calc(100vh - 68px);
        }

        .admin-sidebar {
            position: sticky;
            top: 68px;
            width: 235px;
            height: calc(100vh - 68px);
            flex: 0 0 235px;
            overflow-y: auto;
            padding: 18px 11px;
            border-right: 1px solid #dedfd9;
            background: #fafaf8;
        }

        html.dark .admin-sidebar {
            border-color: #2d322d;
            background: #161816;
        }

        .sidebar-section {
            margin-bottom: 8px;
        }

        .sidebar-label {
            margin: 0;
            padding: 10px 10px 6px;
            color: #9aa19a;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: .14em;
            text-transform: uppercase;
        }

        .sidebar-link {
            width: 100%;
            min-height: 40px;
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 8px 10px;
            border: 0;
            border-radius: 9px;
            background: transparent;
            color: #707870;
            font-family: 'Inter', sans-serif;
            font-size: 10px;
            font-weight: 700;
            text-align: left;
            cursor: pointer;
            transition:
                background .18s ease,
                color .18s ease;
        }

        .sidebar-link:hover {
            background: #eef1ec;
            color: #171918;
        }

        .sidebar-link.active {
            background: #e5ebe3;
            color: #536254;
        }

        html.dark .sidebar-link {
            color: #899189;
        }

        html.dark .sidebar-link:hover {
            background: #202420;
            color: #ffffff;
        }

        html.dark .sidebar-link.active {
            background: #263026;
            color: #a5b3a6;
        }

        .sidebar-link svg {
            width: 15px;
            height: 15px;
            flex: 0 0 15px;
        }

        .sidebar-link.danger {
            color: #8a6662;
        }

        .sidebar-link.danger:hover {
            background: #f4e9e7;
            color: #7b5955;
        }

        html.dark .sidebar-link.danger:hover {
            background: #291f1d;
            color: #b99790;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 12px;
            border-top: 1px solid #dedfd9;
        }

        html.dark .sidebar-bottom {
            border-color: #2d322d;
        }

        .admin-main {
            flex: 1;
            min-width: 0;
            overflow-x: hidden;
            padding: 26px;
        }

        .admin-section {
            display: block;
        }

        .admin-section.hidden {
            display: none;
        }

        .page-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 21px;
        }

        .page-header-left {
            min-width: 0;
        }

        .page-title {
            display: flex;
            align-items: center;
            gap: 9px;
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 30px;
            font-weight: 800;
            line-height: 1.05;
            letter-spacing: -.05em;
        }

        html.dark .page-title {
            color: #ffffff;
        }

        .page-title svg {
            width: 19px;
            height: 19px;
            color: #647565;
        }

        html.dark .page-title svg {
            color: #91a493;
        }

        .page-subtitle {
            max-width: 780px;
            margin: 8px 0 0;
            color: #707870;
            font-size: 12px;
            line-height: 1.65;
        }

        html.dark .page-subtitle {
            color: #929a92;
        }

        .live-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 7px;
            margin-top: 9px;
            color: #8c948d;
            font-size: 9px;
            font-weight: 600;
        }

        .live-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #718875;
            animation: livePulse 2s infinite;
        }

        @keyframes livePulse {
            0%,100% {
                opacity: 1;
            }

            50% {
                opacity: .4;
            }
        }

        .search-bar {
            position: relative;
            width: min(300px, 100%);
            height: 41px;
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 0 12px;
            border: 1px solid #dedfd9;
            border-radius: 10px;
            background: #ffffff;
        }

        html.dark .search-bar {
            border-color: #2d322d;
            background: #191c19;
        }

        .search-bar svg {
            width: 15px;
            height: 15px;
            flex: 0 0 15px;
            color: #8a928b;
        }

        .search-bar input {
            min-width: 0;
            flex: 1;
            border: 0;
            outline: 0;
            background: transparent;
            color: #171918;
            font-family: 'Inter', sans-serif;
            font-size: 10px;
        }

        .search-bar input::placeholder {
            color: #9ca39c;
        }

        html.dark .search-bar input {
            color: #ffffff;
        }

        .admin-stat-grid {
            display: grid;
            grid-template-columns: repeat(4,minmax(0,1fr));
            gap: 11px;
            margin-bottom: 20px;
        }

        .admin-stat-card {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 17px;
            border: 1px solid #dedfd9;
            border-radius: 15px;
            background: #ffffff;
        }

        html.dark .admin-stat-card {
            border-color: #2d322d;
            background: #191c19;
        }

        .admin-stat-card .stat-icon {
            width: 42px;
            height: 42px;
            flex: 0 0 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #d7dfd7;
            border-radius: 11px;
            background: #eef2ed;
            color: #647565;
        }

        html.dark .admin-stat-card .stat-icon {
            border-color: #354035;
            background: #202820;
            color: #91a493;
        }

        .admin-stat-card .stat-icon svg {
            width: 18px;
            height: 18px;
        }

        .stat-content {
            min-width: 0;
        }

        .stat-label {
            color: #8b938c;
            font-size: 8px;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        .stat-value {
            margin-top: 5px;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 26px;
            font-weight: 800;
            line-height: 1;
            letter-spacing: -.04em;
        }

        html.dark .stat-value {
            color: #ffffff;
        }

        .stat-footer {
            display: flex;
            align-items: center;
            gap: 4px;
            margin-top: 6px;
            font-size: 9px;
            font-weight: 700;
        }

        .stat-footer svg {
            width: 11px;
            height: 11px;
        }

        .stat-footer.positive {
            color: #6f8572;
        }

        .stat-footer.negative {
            color: #8b6965;
        }

        .stat-footer.neutral {
            color: #8b938c;
        }

        .admin-two-column {
            display: grid;
            grid-template-columns: repeat(2,minmax(0,1fr));
            gap: 16px;
            margin-bottom: 16px;
        }

        .section-card {
            margin-bottom: 16px;
            padding: 19px;
            border: 1px solid #dedfd9;
            border-radius: 16px;
            background: #ffffff;
        }

        html.dark .section-card {
            border-color: #2d322d;
            background: #191c19;
        }

        .section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 15px;
            font-weight: 800;
            letter-spacing: -.025em;
        }

        html.dark .section-title {
            color: #ffffff;
        }

        .section-title svg {
            width: 15px;
            height: 15px;
            color: #647565;
        }

        html.dark .section-title svg {
            color: #91a493;
        }

        .section-meta {
            color: #939b93;
            font-size: 9px;
        }

        .chart-container {
            position: relative;
            height: 250px;
        }

        .chart-container-tall {
            position: relative;
            height: 315px;
        }

        .alert-card {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 8px;
            padding: 11px 12px;
            border: 1px solid #e3e7e1;
            border-left-width: 3px;
            border-radius: 11px;
        }

        html.dark .alert-card {
            border-color: #2d322d;
        }

        .alert-card.danger {
            border-left-color: #8a6662;
            background: #f8f0ee;
        }

        .alert-card.warning {
            border-left-color: #9a8065;
            background: #f6f2ec;
        }

        .alert-card.success {
            border-left-color: #718875;
            background: #eff4ef;
        }

        html.dark .alert-card.danger {
            background: #291f1d;
        }

        html.dark .alert-card.warning {
            background: #29241e;
        }

        html.dark .alert-card.success {
            background: #202820;
        }

        .alert-icon {
            width: 31px;
            height: 31px;
            flex: 0 0 31px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: rgba(255,255,255,.7);
            color: #657268;
        }

        html.dark .alert-icon {
            background: #111311;
        }

        .alert-icon svg {
            width: 14px;
            height: 14px;
        }

        .alert-content {
            min-width: 0;
        }

        .alert-content h4 {
            margin: 0 0 3px;
            color: #171918;
            font-size: 10px;
            font-weight: 700;
        }

        html.dark .alert-content h4 {
            color: #ffffff;
        }

        .alert-content p {
            margin: 0;
            color: #707870;
            font-size: 9px;
            line-height: 1.5;
        }

        html.dark .alert-content p {
            color: #9aa19a;
        }

        .alert-time {
            display: block;
            margin-top: 4px;
            color: #9aa19a;
            font-size: 8px;
        }

        .data-table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10px;
        }

        .data-table th {
            padding: 10px 11px;
            border-bottom: 1px solid #e1e4df;
            color: #8a928b;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: .07em;
            text-align: left;
            text-transform: uppercase;
            white-space: nowrap;
        }

        html.dark .data-table th {
            border-color: #2d322d;
        }

        .data-table td {
            padding: 11px;
            border-bottom: 1px solid #edf0eb;
            color: #555e57;
            vertical-align: middle;
        }

        html.dark .data-table td {
            border-color: #252a25;
            color: #a0a79f;
        }

        .data-table tr:last-child td {
            border-bottom: 0;
        }

        .data-table tr:hover td {
            background: #fafbf9;
        }

        html.dark .data-table tr:hover td {
            background: #1d211d;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 7px;
            border: 1px solid transparent;
            border-radius: 999px;
            font-size: 8px;
            font-weight: 800;
            white-space: nowrap;
        }

        .badge.success {
            border-color: #d5e0d6;
            background: #edf2ed;
            color: #647565;
        }

        .badge.warning {
            border-color: #e4d8cc;
            background: #f5efea;
            color: #8a7561;
        }

        .badge.danger {
            border-color: #e2d6d3;
            background: #f5ecea;
            color: #876865;
        }

        .badge.info {
            border-color: #d7dfd7;
            background: #eff3ef;
            color: #667b6a;
        }

        .badge.neutral {
            border-color: #dfe2de;
            background: #f2f3f1;
            color: #7e867f;
        }

        .badge.purple {
            border-color: #dcded7;
            background: #f1f2ee;
            color: #6f786e;
        }

        html.dark .badge.success {
            border-color: #3a463c;
            background: #202820;
            color: #91a493;
        }

        html.dark .badge.warning {
            border-color: #4b4339;
            background: #29231e;
            color: #b4a18c;
        }

        html.dark .badge.danger {
            border-color: #473735;
            background: #291f1d;
            color: #b5958e;
        }

        html.dark .badge.info {
            border-color: #354035;
            background: #202620;
            color: #9caf9f;
        }

        html.dark .badge.neutral,
        html.dark .badge.purple {
            border-color: #343934;
            background: #111311;
            color: #8b938b;
        }

        .flex-cell {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
        }

        .student-avatar,
        .teacher-avatar {
            width: 33px;
            height: 33px;
            flex: 0 0 33px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            background: #171918;
            color: #ffffff;
            font-family: 'Manrope', sans-serif;
            font-size: 9px;
            font-weight: 800;
        }

        html.dark .student-avatar,
        html.dark .teacher-avatar {
            background: #ffffff;
            color: #171918;
        }

        .cell-sub {
            margin-top: 2px;
            color: #9aa19a;
            font-size: 8px;
        }

        .count-pill {
            display: inline-flex;
            align-items: center;
            padding: 4px 7px;
            border-radius: 999px;
            background: #edf2ed;
            color: #647565;
            font-size: 8px;
            font-weight: 800;
        }

        html.dark .count-pill {
            background: #202820;
            color: #91a493;
        }

        .action-cell {
            display: flex;
            align-items: center;
            gap: 5px;
            flex-wrap: wrap;
        }

        .btn-action {
            min-height: 27px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 8px;
            border: 1px solid transparent;
            border-radius: 7px;
            font-size: 8px;
            font-weight: 800;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        .btn-edit {
            border-color: #d7dfd7;
            background: #eff3ef;
            color: #647565;
        }

        .btn-edit:hover {
            background: #e5ebe3;
        }

        .btn-reset {
            border-color: #e4d9cd;
            background: #f6f0eb;
            color: #8a765f;
        }

        .btn-reset:hover {
            background: #eee5db;
        }

        .btn-delete,
        .btn-act-delete {
            border-color: #e2d6d3;
            background: #f7efed;
            color: #886762;
        }

        .btn-delete:hover,
        .btn-act-delete:hover {
            background: #f0e2df;
        }

        html.dark .btn-edit {
            border-color: #374338;
            background: #202820;
            color: #9cad9e;
        }

        html.dark .btn-reset {
            border-color: #4a4036;
            background: #29231d;
            color: #b29d84;
        }

        html.dark .btn-delete,
        html.dark .btn-act-delete {
            border-color: #473735;
            background: #291f1d;
            color: #b5958e;
        }

        .btn-act-delete {
            min-height: 29px;
            padding: 0 9px;
        }

        .devices-big-grid {
            display: grid;
            grid-template-columns: repeat(3,minmax(0,1fr));
            gap: 11px;
            margin-bottom: 16px;
        }

        .device-card {
            padding: 16px;
            border: 1px solid #dedfd9;
            border-radius: 15px;
            background: #fafaf8;
        }

        html.dark .device-card {
            border-color: #2d322d;
            background: #111311;
        }

        .device-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 11px;
        }

        .device-id {
            color: #536254;
            font-family: monospace;
            font-size: 11px;
            font-weight: 800;
        }

        html.dark .device-id {
            color: #a3b1a4;
        }

        .device-meta {
            margin-bottom: 10px;
            color: #7c847d;
            font-size: 9px;
            line-height: 1.6;
        }

        .device-meta span {
            display: block;
        }

        .device-stats {
            display: grid;
            grid-template-columns: repeat(4,minmax(0,1fr));
            gap: 5px;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #e4e7e2;
        }

        html.dark .device-stats {
            border-color: #252a25;
        }

        .device-stat-item {
            min-width: 0;
            text-align: center;
        }

        .device-stat-val {
            overflow: hidden;
            color: #536254;
            font-size: 11px;
            font-weight: 800;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark .device-stat-val {
            color: #a3b1a4;
        }

        .device-stat-lbl {
            margin-top: 3px;
            color: #9aa19a;
            font-size: 7px;
            font-weight: 700;
            letter-spacing: .05em;
            text-transform: uppercase;
        }

        .battery-bar {
            width: 46px;
            height: 5px;
            display: inline-block;
            overflow: hidden;
            margin-left: 5px;
            vertical-align: middle;
            border-radius: 99px;
            background: #e6e9e4;
        }

        html.dark .battery-bar {
            background: #2a2f2a;
        }

        .battery-fill {
            height: 100%;
            display: block;
            border-radius: 99px;
        }

        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(2,minmax(0,1fr));
            gap: 16px;
            margin-bottom: 16px;
        }

        .analytics-stat-row {
            display: grid;
            grid-template-columns: repeat(3,minmax(0,1fr));
            gap: 11px;
            margin-bottom: 16px;
        }

        .analytics-stat {
            padding: 17px;
            border: 1px solid #dedfd9;
            border-radius: 14px;
            background: #fafaf8;
            text-align: center;
        }

        html.dark .analytics-stat {
            border-color: #2d322d;
            background: #111311;
        }

        .analytics-stat-num {
            color: #647565;
            font-family: 'Manrope', sans-serif;
            font-size: 26px;
            font-weight: 800;
            letter-spacing: -.04em;
        }

        html.dark .analytics-stat-num {
            color: #91a493;
        }

        .analytics-stat-lbl {
            margin-top: 5px;
            color: #8d958d;
            font-size: 8px;
            font-weight: 700;
            letter-spacing: .06em;
            text-transform: uppercase;
        }

        .quick-actions-grid {
            display: grid;
            grid-template-columns: repeat(4,minmax(0,1fr));
            gap: 9px;
        }

        .action-card {
            width: 100%;
            min-width: 0;
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 14px;
            border: 1px solid #dedfd9;
            border-radius: 13px;
            background: #fafaf8;
            color: #171918;
            text-align: left;
            cursor: pointer;
            transition:
                transform .18s ease,
                border-color .18s ease,
                background .18s ease;
        }

        .action-card:hover {
            transform: translateY(-2px);
            border-color: #c1c8c0;
            background: #f4f6f2;
        }

        html.dark .action-card {
            border-color: #2d322d;
            background: #111311;
            color: #ffffff;
        }

        html.dark .action-card:hover {
            border-color: #454c45;
            background: #1c201c;
        }

        .action-icon {
            width: 40px;
            height: 40px;
            flex: 0 0 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #d7dfd7;
            border-radius: 10px;
            background: #edf2ed;
            color: #647565;
        }

        html.dark .action-icon {
            border-color: #354035;
            background: #202820;
            color: #91a493;
        }

        .action-icon svg {
            width: 17px;
            height: 17px;
        }

        .action-content {
            min-width: 0;
        }

        .action-content h3 {
            overflow: hidden;
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 10px;
            font-weight: 800;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark .action-content h3 {
            color: #ffffff;
        }

        .action-content p {
            margin: 4px 0 0;
            color: #8b938c;
            font-size: 8px;
            line-height: 1.45;
        }

        .empty-state {
            min-height: 160px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 30px 20px;
            color: #9aa19a;
            text-align: center;
        }

        .empty-state svg {
            width: 31px;
            height: 31px;
            margin-bottom: 11px;
            color: #c8cec7;
        }

        html.dark .empty-state svg {
            color: #4a514a;
        }

        .empty-state p {
            margin: 0;
            font-size: 10px;
            line-height: 1.6;
        }

        .admin-filter-row {
            display: flex;
            align-items: center;
            gap: 7px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .admin-filter-row select,
        .admin-filter-input {
            height: 39px;
            min-width: 140px;
            padding: 0 11px;
            border: 1px solid #dedfd9;
            border-radius: 9px;
            outline: none;
            background: #ffffff;
            color: #171918;
            font-family: 'Inter', sans-serif;
            font-size: 10px;
        }

        .admin-filter-input {
            flex: 1;
            min-width: 200px;
        }

        html.dark .admin-filter-row select,
        html.dark .admin-filter-input {
            border-color: #2d322d;
            background: #191c19;
            color: #ffffff;
        }

        .admin-filter-row select:focus,
        .admin-filter-input:focus {
            border-color: #8b998b;
        }

        .export-btn {
            height: 39px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 0 12px;
            border: 1px solid #171918;
            border-radius: 9px;
            background: #171918;
            color: #ffffff;
            font-size: 9px;
            font-weight: 700;
            cursor: pointer;
        }

        .export-btn:hover {
            border-color: #536254;
            background: #536254;
        }

        html.dark .export-btn {
            border-color: #ffffff;
            background: #ffffff;
            color: #171918;
        }

        .progress-track {
            height: 9px;
            overflow: hidden;
            border-radius: 999px;
            background: #e7eae5;
        }

        html.dark .progress-track {
            background: #2a2f2a;
        }

        .progress-bar {
            height: 100%;
            border-radius: 999px;
            background: #718875;
            transition: width .6s ease;
        }

        .category-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
        }

        .category-pill {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border: 1px solid #dce2db;
            border-radius: 8px;
            font-size: 8px;
            font-weight: 800;
        }

        .category-pill.adhd {
            border-color: #e1d5c7;
            background: #f5efe8;
            color: #896f55;
        }

        .category-pill.autism {
            border-color: #d4dfd8;
            background: #eef3ef;
            color: #64796b;
        }

        .category-pill.combined {
            border-color: #dfe1dc;
            background: #f2f3f0;
            color: #737b74;
        }

        html.dark .category-pill.adhd {
            border-color: #473d34;
            background: #29231e;
            color: #b7a188;
        }

        html.dark .category-pill.autism {
            border-color: #374239;
            background: #202820;
            color: #9caf9f;
        }

        html.dark .category-pill.combined {
            border-color: #363b36;
            background: #111311;
            color: #8b938b;
        }

        .modal-overlay {
            position: fixed;
            inset: 0;
            z-index: 5000;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            background: rgba(17,19,17,.54);
            opacity: 0;
            pointer-events: none;
            transition: opacity .2s ease;
        }

        .modal-overlay.open {
            opacity: 1;
            pointer-events: auto;
        }

        .modal-box {
            width: 100%;
            max-width: 540px;
            max-height: 90vh;
            overflow-y: auto;
            border: 1px solid #dedfd9;
            border-radius: 18px;
            background: #ffffff;
            box-shadow: 0 24px 60px rgba(0,0,0,.14);
            transform: translateY(15px);
            transition: transform .24s ease;
        }

        html.dark .modal-box {
            border-color: #2d322d;
            background: #191c19;
            box-shadow: 0 24px 60px rgba(0,0,0,.4);
        }

        .modal-overlay.open .modal-box {
            transform: translateY(0);
        }

        .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 17px 19px;
            border-bottom: 1px solid #e2e5e0;
        }

        html.dark .modal-header {
            border-color: #2d322d;
        }

        .modal-title {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 15px;
            font-weight: 800;
        }

        html.dark .modal-title {
            color: #ffffff;
        }

        .modal-title svg {
            width: 15px;
            height: 15px;
            color: #647565;
        }

        .modal-close {
            width: 31px;
            height: 31px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #dedfd9;
            border-radius: 8px;
            background: #f6f7f4;
            color: #7c847d;
            cursor: pointer;
        }

        .modal-close:hover {
            background: #f2e6e4;
            color: #866560;
        }

        html.dark .modal-close {
            border-color: #2d322d;
            background: #111311;
            color: #8b938b;
        }

        html.dark .modal-close:hover {
            background: #291f1d;
            color: #b7958e;
        }

        .modal-body {
            padding: 19px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2,minmax(0,1fr));
            gap: 12px;
        }

        .form-grid .full {
            grid-column: 1/-1;
        }

        .form-group {
            min-width: 0;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            color: #687068;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        html.dark .form-group label {
            color: #a8b0a8;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            min-height: 40px;
            padding: 9px 11px;
            border: 1px solid #dedfd9;
            border-radius: 9px;
            outline: none;
            background: #fafaf8;
            color: #171918;
            font-family: 'Inter', sans-serif;
            font-size: 10px;
        }

        .form-group textarea {
            min-height: 84px;
            resize: vertical;
            line-height: 1.5;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: #89978a;
            box-shadow: 0 0 0 3px rgba(100,117,101,.07);
        }

        html.dark .form-group input,
        html.dark .form-group select,
        html.dark .form-group textarea {
            border-color: #343a34;
            background: #111311;
            color: #ffffff;
        }

        html.dark .form-group input:focus,
        html.dark .form-group select:focus,
        html.dark .form-group textarea:focus {
            border-color: #697669;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 7px;
            padding: 14px 19px 18px;
            border-top: 1px solid #e2e5e0;
        }

        html.dark .modal-footer {
            border-color: #2d322d;
        }

        .btn-primary,
        .btn-secondary,
        .btn-danger-solid {
            min-height: 39px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 0 13px;
            border-radius: 9px;
            font-family: 'Inter', sans-serif;
            font-size: 9px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-primary {
            border: 1px solid #171918;
            background: #171918;
            color: #ffffff;
        }

        .btn-primary:hover {
            border-color: #536254;
            background: #536254;
        }

        .btn-secondary {
            border: 1px solid #dedfd9;
            background: #ffffff;
            color: #707870;
        }

        .btn-secondary:hover {
            border-color: #bcc4bb;
            background: #f3f5f1;
            color: #171918;
        }

        .btn-danger-solid {
            border: 1px solid #85625e;
            background: #85625e;
            color: #ffffff;
        }

        .btn-danger-solid:hover {
            background: #745651;
        }

        html.dark .btn-primary {
            border-color: #ffffff;
            background: #ffffff;
            color: #171918;
        }

        html.dark .btn-primary:hover {
            border-color: #dfe4df;
            background: #dfe4df;
        }

        html.dark .btn-secondary {
            border-color: #343a34;
            background: #191c19;
            color: #949c94;
        }

        html.dark .btn-secondary:hover {
            border-color: #4b524b;
            background: #202420;
            color: #ffffff;
        }

        .confirm-danger-text {
            margin-bottom: 14px;
            padding: 12px;
            border: 1px solid #e2d5d2;
            border-radius: 10px;
            background: #f8efed;
            color: #876c66;
            font-size: 10px;
            line-height: 1.6;
        }

        html.dark .confirm-danger-text {
            border-color: #473735;
            background: #291f1d;
            color: #b8968f;
        }

        .toast-popup {
            position: fixed;
            right: 18px;
            bottom: 18px;
            z-index: 10000;
            max-width: min(360px,calc(100vw - 36px));
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 11px 14px;
            border: 1px solid #dfe4df;
            border-radius: 10px;
            background: #ffffff;
            color: #171918;
            box-shadow: 0 14px 35px rgba(0,0,0,.09);
            font-size: 10px;
            font-weight: 700;
            opacity: 0;
            transform: translateY(8px);
            pointer-events: none;
            transition:
                opacity .25s ease,
                transform .25s ease;
        }

        .toast-popup.show {
            opacity: 1;
            transform: translateY(0);
        }

        .toast-popup.success i {
            color: #718875;
        }

        .toast-popup.error i {
            color: #896864;
        }

        html.dark .toast-popup {
            border-color: #2d322d;
            background: #191c19;
            color: #ffffff;
            box-shadow: 0 14px 35px rgba(0,0,0,.35);
        }

        .redirect-toast {
            position: fixed;
            left: 50%;
            bottom: 20px;
            z-index: 9999;
            display: none;
            align-items: center;
            gap: 8px;
            padding: 11px 15px;
            border: 1px solid #dedfd9;
            border-radius: 10px;
            background: #ffffff;
            color: #171918;
            font-size: 10px;
            font-weight: 700;
            box-shadow: 0 12px 30px rgba(0,0,0,.1);
            transform: translateX(-50%);
        }

        .redirect-toast.show {
            display: flex;
        }

        html.dark .redirect-toast {
            border-color: #2d322d;
            background: #191c19;
            color: #ffffff;
        }

        .mobile-drawer {
            position: fixed;
            inset: 0;
            z-index: 4000;
            display: none;
        }

        .mobile-drawer.open {
            display: block;
        }

        .mobile-drawer-backdrop {
            position: absolute;
            inset: 0;
            background: rgba(17,19,17,.45);
        }

        .mobile-drawer-panel {
            position: absolute;
            top: 0;
            right: 0;
            width: min(290px,85vw);
            height: 100%;
            overflow-y: auto;
            padding: 18px;
            border-left: 1px solid #dedfd9;
            background: #ffffff;
            box-shadow: -18px 0 45px rgba(0,0,0,.13);
            transform: translateX(100%);
            transition: transform .25s ease;
        }

        .mobile-drawer.open .mobile-drawer-panel {
            transform: translateX(0);
        }

        html.dark .mobile-drawer-panel {
            border-color: #2d322d;
            background: #161816;
        }

        .mobile-drawer-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 15px;
        }

        .mobile-drawer-title {
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 15px;
            font-weight: 800;
        }

        html.dark .mobile-drawer-title {
            color: #ffffff;
        }

        .mobile-close {
            width: 34px;
            height: 34px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #dedfd9;
            border-radius: 9px;
            background: #f6f7f4;
            color: #707870;
        }

        html.dark .mobile-close {
            border-color: #2d322d;
            background: #191c19;
            color: #8b938b;
        }

        .mobile-menu-section {
            margin-bottom: 10px;
        }

        .mobile-menu-label {
            margin: 0 0 6px;
            color: #9aa19a;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: .13em;
            text-transform: uppercase;
        }

        .mobile-menu-button {
            width: 100%;
            min-height: 42px;
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 9px 10px;
            border: 0;
            border-radius: 9px;
            background: transparent;
            color: #707870;
            font-size: 10px;
            font-weight: 700;
            text-align: left;
        }

        .mobile-menu-button:hover,
        .mobile-menu-button.active {
            background: #e8eee7;
            color: #536254;
        }

        html.dark .mobile-menu-button {
            color: #8b938b;
        }

        html.dark .mobile-menu-button:hover,
        html.dark .mobile-menu-button.active {
            background: #263026;
            color: #a5b3a6;
        }

        .mobile-menu-button svg {
            width: 15px;
            height: 15px;
        }

        @media (max-width:1100px) {

            .admin-stat-grid {
                grid-template-columns: repeat(2,minmax(0,1fr));
            }

            .devices-big-grid {
                grid-template-columns: repeat(2,minmax(0,1fr));
            }

            .quick-actions-grid {
                grid-template-columns: repeat(2,minmax(0,1fr));
            }

        }

        @media (max-width:900px) {

            .admin-sidebar {
                display: none;
            }

            .admin-main {
                padding: 20px 16px 40px;
            }

            .mobile-nav-button {
                display: flex;
            }

            .admin-label {
                display: none;
            }

            .admin-two-column,
            .analytics-grid {
                grid-template-columns: 1fr;
            }

        }

        @media (max-width:700px) {

            .admin-nav-inner {
                padding: 0 12px;
                gap: 8px;
            }

            .brand-subtitle,
            .user-block > div:last-child {
                display: none;
            }

            .brand-name {
                font-size: 14px;
            }

            .admin-nav-actions {
                margin-left: auto;
            }

            .admin-main {
                padding: 16px 11px 30px;
            }

            .page-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 11px;
            }

            .page-title {
                font-size: 27px;
            }

            .page-subtitle {
                font-size: 11px;
            }

            .search-bar {
                width: 100%;
            }

            .admin-stat-grid {
                grid-template-columns: repeat(2,minmax(0,1fr));
                gap: 8px;
            }

            .admin-stat-card {
                padding: 13px;
                gap: 9px;
                border-radius: 12px;
            }

            .admin-stat-card .stat-icon {
                width: 36px;
                height: 36px;
                flex-basis: 36px;
                border-radius: 9px;
            }

            .admin-stat-card .stat-icon svg {
                width: 16px;
                height: 16px;
            }

            .stat-value {
                font-size: 21px;
            }

            .stat-label {
                font-size: 7px;
            }

            .stat-footer {
                font-size: 8px;
            }

            .section-card {
                padding: 14px;
                border-radius: 14px;
            }

            .devices-big-grid {
                grid-template-columns: 1fr;
            }

            .analytics-stat-row {
                grid-template-columns: 1fr;
            }

            .quick-actions-grid {
                grid-template-columns: 1fr;
            }

            .chart-container {
                height: 225px;
            }

            .chart-container-tall {
                height: 260px;
            }

            .data-table {
                min-width: 720px;
            }

            .admin-filter-row {
                flex-direction: column;
                align-items: stretch;
            }

            .admin-filter-row select,
            .admin-filter-input,
            .export-btn {
                width: 100%;
            }

            .modal-box {
                max-height: calc(100vh - 20px);
                border-radius: 15px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-grid .full {
                grid-column: auto;
            }

            .modal-footer {
                flex-direction: column-reverse;
            }

            .btn-primary,
            .btn-secondary,
            .btn-danger-solid {
                width: 100%;
            }

            .notification-panel {
                top: 72px;
                right: 8px;
            }

        }

        @media (max-width:430px) {

            .brand-icon {
                width: 37px;
                height: 37px;
                flex-basis: 37px;
            }

            .nav-icon-button {
                width: 36px;
                height: 36px;
            }

            .user-avatar {
                width: 32px;
                height: 32px;
            }

            .admin-main {
                padding: 12px 8px 26px;
            }

            .page-title {
                font-size: 25px;
            }

            .admin-stat-grid {
                gap: 7px;
            }

            .admin-stat-card {
                padding: 11px;
            }

            .admin-stat-card .stat-icon {
                width: 32px;
                height: 32px;
                flex-basis: 32px;
            }

            .stat-value {
                font-size: 19px;
            }

            .stat-footer {
                display: none;
            }

            .section-header {
                align-items: flex-start;
                flex-direction: column;
            }

        }


        @media (max-width:700px) {

            body {
                overflow-x: hidden;
            }

            .admin-nav {
                height: 62px;
            }

            .admin-nav-inner {
                min-width: 0;
            }

            .brand {
                flex: 1 1 auto;
                min-width: 0;
            }

            .brand > div:last-child {
                min-width: 0;
            }

            .brand-name {
                max-width: 150px;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .admin-nav-actions {
                flex: 0 0 auto;
            }

            .notification-panel {
                left: 8px;
                right: 8px;
                width: auto;
                max-width: none;
                top: 68px;
            }

            .admin-layout {
                min-height: calc(100vh - 62px);
            }

            .admin-main {
                width: 100%;
                min-width: 0;
                padding: 14px 10px 30px;
            }

            .page-header,
            .page-header-left {
                width: 100%;
                min-width: 0;
            }

            .page-title {
                max-width: 100%;
                font-size: clamp(24px, 7vw, 29px);
                line-height: 1.08;
            }

            .page-subtitle {
                max-width: 100%;
                font-size: 10px;
                line-height: 1.55;
            }

            .section-card {
                width: 100%;
                min-width: 0;
                overflow: hidden;
                padding: 13px;
            }

            .section-header {
                width: 100%;
                min-width: 0;
            }

            .section-title {
                min-width: 0;
                font-size: 14px;
            }

            .section-title span,
            .section-meta {
                min-width: 0;
            }

            .chart-container,
            .chart-container-tall {
                width: 100%;
                max-width: 100%;
            }

            .data-table-wrapper {
                width: 100%;
                overflow: visible;
            }

            .data-table {
                width: 100%;
                min-width: 0 !important;
                border-collapse: separate;
                border-spacing: 0;
                font-size: 10px;
            }

            .data-table thead {
                display: none;
            }

            .data-table,
            .data-table tbody,
            .data-table tr,
            .data-table td {
                display: block;
                width: 100%;
            }

            .data-table tbody tr {
                margin: 0 0 10px;
                padding: 9px 10px;
                border: 1px solid #e1e5df;
                border-radius: 12px;
                background: #fbfcfa;
            }

            .data-table tbody tr:last-child {
                margin-bottom: 0;
            }

            html.dark .data-table tbody tr {
                border-color: #2d322d;
                background: #141714;
            }

            .data-table tbody tr:hover td {
                background: transparent;
            }

            .data-table td {
                position: relative;
                display: flex;
                align-items: flex-start;
                justify-content: space-between;
                gap: 12px;
                min-width: 0;
                padding: 8px 0;
                border-bottom: 1px solid #edf0eb;
                text-align: right;
                overflow-wrap: anywhere;
            }

            html.dark .data-table td {
                border-color: #252a25;
            }

            .data-table td:last-child {
                border-bottom: 0;
            }

            .data-table td::before {
                content: attr(data-label);
                flex: 0 0 38%;
                max-width: 38%;
                color: #8b938c;
                font-size: 7px;
                font-weight: 800;
                letter-spacing: .07em;
                line-height: 1.4;
                text-align: left;
                text-transform: uppercase;
            }

            html.dark .data-table td::before {
                color: #8f9790;
            }

            .data-table td[colspan] {
                display: block;
                text-align: center;
                border-bottom: 0;
            }

            .data-table td[colspan]::before {
                display: none;
            }

            .data-table td .flex-cell,
            .data-table td .action-cell,
            .data-table td .badge,
            .data-table td .count-pill {
                margin-left: auto;
                max-width: 62%;
            }

            .data-table td .flex-cell {
                justify-content: flex-end;
            }

            .data-table td .action-cell {
                justify-content: flex-end;
            }

            .data-table td .action-cell .btn-action,
            .data-table td .action-cell .btn-act-delete {
                min-height: 32px;
                padding: 0 10px;
            }

            .data-table td .empty-state {
                width: 100%;
                min-height: 130px;
                margin: 0;
            }

            .admin-filter-row {
                width: 100%;
                gap: 8px;
            }

            .admin-filter-row > * {
                min-width: 0;
                width: 100%;
            }

            .quick-actions-grid,
            .admin-stat-grid,
            .devices-big-grid,
            .analytics-stat-row {
                width: 100%;
            }

            .admin-stat-card {
                min-width: 0;
            }

            .stat-content {
                min-width: 0;
            }

            .stat-value,
            .stat-label,
            .stat-footer {
                overflow-wrap: anywhere;
            }

            .mobile-drawer-panel {
                width: min(320px, 88vw);
            }

        }

        @media (max-width:430px) {

            .admin-main {
                padding: 11px 8px 24px;
            }

            .admin-nav-inner {
                padding: 0 9px;
            }

            .page-title {
                font-size: 24px;
            }

            .admin-stat-grid {
                grid-template-columns: 1fr 1fr;
                gap: 7px;
            }

            .admin-stat-card {
                padding: 10px;
                gap: 8px;
            }

            .admin-stat-card .stat-icon {
                width: 31px;
                height: 31px;
                flex-basis: 31px;
            }

            .stat-value {
                font-size: 18px;
            }

            .data-table tbody tr {
                padding: 8px 9px;
                border-radius: 11px;
            }

            .data-table td {
                gap: 9px;
            }

            .data-table td::before {
                flex-basis: 34%;
                max-width: 34%;
                font-size: 6.5px;
            }

            .data-table td .flex-cell,
            .data-table td .action-cell,
            .data-table td .badge,
            .data-table td .count-pill {
                max-width: 66%;
            }

        }

    </style>

</head>

<body>

    <nav class="admin-nav">

        <div class="admin-nav-inner">

            <div class="brand">

                <div class="brand-icon">
                    <i data-lucide="brain"></i>
                </div>

                <div>
                    <div class="brand-name">
                        SMART CARE
                    </div>

                    <div class="brand-subtitle">
                        IoT Behavioral Monitoring
                    </div>
                </div>

            </div>


            <div class="admin-label">

           

            </div>


            <div class="admin-nav-actions">

                <button
                    class="nav-icon-button mobile-nav-button"
                    id="mobileAdminMenuBtn"
                    title="Open menu"
                >
                    <i data-lucide="menu"></i>
                </button>


                <button
                    class="nav-icon-button"
                    id="themeToggleBtn"
                    title="Switch to Dark Mode"
                >
                    <i data-lucide="moon"></i>
                </button>


                <div class="notification-holder">

                    <button
                        class="nav-icon-button"
                        id="adminNotifBtn"
                        onclick="toggleAdminNotifPanel()"
                        title="Notifications"
                    >
                        <i data-lucide="bell"></i>

                        <span
                            class="notification-badge"
                            id="adminNotifBadge"
                            style="<?= $alertsToday > 0 ? '' : 'display:none' ?>"
                        >
                            <?= $alertsToday > 99
                                ? '99+'
                                : $alertsToday
                            ?>
                        </span>

                    </button>

                </div>


                <div class="user-block">

                    <div class="user-avatar">
                        <?= $initials ?>
                    </div>

                    <div>

                        <div class="user-name">
                            <?= $adminName ?>
                        </div>

                        <div class="user-role">
                            System Administrator
                        </div>

                    </div>

                </div>

            </div>

        </div>

    </nav>


    <div
        id="adminNotifPanel"
        class="notification-panel"
        style="display:none"
    >

        <div class="notification-panel-header">

            <strong>

                <i data-lucide="bell"></i>

                Recent Alerts

            </strong>

            <div class="flex items-center gap-2">

                <span class="section-meta">
                    <?= $alertsToday ?> today
                </span>

                <button
                    class="notification-close"
                    onclick="closeAdminNotifPanel()"
                >
                    <i data-lucide="x"></i>
                </button>

            </div>

        </div>


        <div class="notification-body">

            <?php if (empty($recentAlerts)): ?>

                <div class="empty-state">

                    <i data-lucide="bell-off"></i>

                    <p>
                        No alerts today
                    </p>

                </div>

            <?php else: ?>

                <?php foreach ($recentAlerts as $al):

                    $css =
                        alertCss(
                            $al['message']
                        );

                ?>

                    <div class="notification-item <?= $css ?>">

                        <div class="notification-student">

                            <?= htmlspecialchars(
                                $al['student_name']
                            ) ?>

                        </div>

                        <div class="notification-message">

                            <?= htmlspecialchars(
                                $al['message']
                            ) ?>

                        </div>

                        <div class="notification-time">

                            <?= timeAgo(
                                $al['created_at']
                            ) ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>


        <div class="notification-footer">

            <button
                onclick="showSection('analytics');closeAdminNotifPanel()"
            >
                View Analytics →

            </button>

        </div>

    </div>


    <div
        class="redirect-toast"
        id="redirectToast"
    >

        <i data-lucide="log-in"></i>

        <span>
            Please log in as a teacher to access that page.
        </span>

    </div>


    <div class="admin-layout">


        <aside class="admin-sidebar">

            <div class="sidebar-section">

                <p class="sidebar-label">
                    Overview
                </p>

                <button
                    class="sidebar-link active"
                    data-section="dashboard"
                >
                    <i data-lucide="layout-dashboard"></i>
                    <span>Admin Dashboard</span>
                </button>

            </div>


            <div class="sidebar-section">

                <p class="sidebar-label">
                    Teacher Pages
                </p>

                <button
                    class="sidebar-link"
                    data-teacher="dashboard"
                >
                    <i data-lucide="presentation"></i>
                    <span>Teacher Dashboard</span>
                </button>

                <button
                    class="sidebar-link"
                    data-teacher="monitor"
                >
                    <i data-lucide="search"></i>
                    <span>Student Monitor</span>
                </button>

                <button
                    class="sidebar-link"
                    data-teacher="activities"
                >
                    <i data-lucide="list-checks"></i>
                    <span>Learning Activities</span>
                </button>

                <button
                    class="sidebar-link"
                    data-teacher="addStudent"
                >
                    <i data-lucide="user-plus"></i>
                    <span>Add Student</span>
                </button>

            </div>


            <div class="sidebar-section">

                <p class="sidebar-label">
                    Management
                </p>

                <button
                    class="sidebar-link"
                    data-section="students"
                >
                    <i data-lucide="users"></i>
                    <span>All Students</span>
                </button>

                <button
                    class="sidebar-link"
                    data-section="teachers"
                >
                    <i data-lucide="user-round"></i>
                    <span>All Teachers</span>
                </button>

                <button
                    class="sidebar-link"
                    data-section="devices"
                >
                    <i data-lucide="cpu"></i>
                    <span>IoT Devices</span>
                </button>

                <button
                    class="sidebar-link"
                    data-section="analytics"
                >
                    <i data-lucide="chart-line"></i>
                    <span>Behavior Analytics</span>
                </button>

                <button
                    class="sidebar-link"
                    data-section="activities"
                >
                    <i data-lucide="list-checks"></i>
                    <span>Activities Log</span>
                </button>

            </div>


            <div class="sidebar-section sidebar-bottom">

                <button
                    class="sidebar-link danger"
                    id="btnLogout"
                >
                    <i data-lucide="log-out"></i>
                    <span>Logout</span>
                </button>

            </div>

        </aside>


        <main class="admin-main">


            <section
                class="admin-section"
                id="section-dashboard"
            >

                <div class="page-header">

                    <div class="page-header-left">

                        <h1 class="page-title">
                            <i data-lucide="layout-dashboard"></i>
                            Admin Dashboard
                        </h1>

                        <p class="page-subtitle">
                            System-wide overview of students, teachers, devices, and behavioral analytics.
                        </p>

                        <div class="live-row">

                            <span class="live-dot"></span>

                            <span>
                                Live · auto-refreshes every 30s
                            </span>

                            <span>·</span>

                            <span>
                                Last updated:
                                <span id="adminLastUpdated">
                                    just now
                                </span>
                            </span>

                        </div>

                    </div>

                </div>


                <div class="admin-stat-grid">


                    <div class="admin-stat-card">

                        <div class="stat-icon">
                            <i data-lucide="users"></i>
                        </div>

                        <div class="stat-content">

                            <div class="stat-label">
                                Total Students
                            </div>

                            <div
                                class="stat-value"
                                id="adminStatStudents"
                            >
                                <?= $totalStudents ?>
                            </div>

                            <div
                                class="stat-footer positive"
                                id="adminStatStudentsFooter"
                            >
                                <i data-lucide="arrow-up"></i>
                                <span>
                                    <?= $newStudents ?> this month
                                </span>
                            </div>

                        </div>

                    </div>


                    <div class="admin-stat-card">

                        <div class="stat-icon">
                            <i data-lucide="user-round"></i>
                        </div>

                        <div class="stat-content">

                            <div class="stat-label">
                                Total Teachers
                            </div>

                            <div
                                class="stat-value"
                                id="adminStatTeachers"
                            >
                                <?= $totalTeachers ?>
                            </div>

                            <div class="stat-footer neutral">

                                <i data-lucide="minus"></i>

                                <span>
                                    Stable
                                </span>

                            </div>

                        </div>

                    </div>


                    <div class="admin-stat-card">

                        <div class="stat-icon">
                            <i data-lucide="cpu"></i>
                        </div>

                        <div class="stat-content">

                            <div class="stat-label">
                                Active Devices
                            </div>

                            <div
                                class="stat-value"
                                id="adminStatDevices"
                            >
                                <?= $activeDevices ?>
                            </div>

                            <div
                                class="stat-footer positive"
                                id="adminStatDevicesFooter"
                            >

                                <i data-lucide="signal"></i>

                                <span>
                                    <?= $deviceOnlinePct ?>% online
                                </span>

                            </div>

                        </div>

                    </div>


                    <div class="admin-stat-card">

                        <div class="stat-icon">
                            <i data-lucide="bell"></i>
                        </div>

                        <div class="stat-content">

                            <div class="stat-label">
                                Alerts Today
                            </div>

                            <div
                                class="stat-value"
                                id="adminStatAlerts"
                            >
                                <?= $alertsToday ?>
                            </div>

                            <div
                                class="stat-footer <?= $alertTrend ?>"
                                id="adminStatAlertsFooter"
                            >

                                <i
                                    data-lucide="arrow-<?= $alertTrend === 'positive' ? 'down' : 'up' ?>"
                                ></i>

                                <span>
                                    <?= $alertDiff ?> vs yesterday
                                </span>

                            </div>

                        </div>

                    </div>


                </div>


                <div class="admin-two-column">


                    <section class="section-card">

                        <div class="section-header">

                            <h2 class="section-title">

                                <i data-lucide="chart-pie"></i>

                                Behavior Distribution

                            </h2>

                            <span class="section-meta">
                                Today, system-wide
                            </span>

                        </div>

                        <div class="chart-container">
                            <canvas id="adminBehaviorChart"></canvas>
                        </div>

                    </section>


                    <section class="section-card">

                        <div class="section-header">

                            <h2 class="section-title">

                                <i data-lucide="activity"></i>

                                Weekly Trend

                            </h2>

                            <span class="section-meta">
                                Positive % · last 7 days
                            </span>

                        </div>

                        <div class="chart-container">
                            <canvas id="adminWeeklyChart"></canvas>
                        </div>

                    </section>


                </div>


                <div class="admin-two-column">


                    <section class="section-card">

                        <div class="section-header">

                            <h2 class="section-title">
                                <i data-lucide="triangle-alert"></i>
                                Recent Alerts
                            </h2>

                            <?php if ($alertsToday > 0): ?>

                                <span class="badge danger">
                                    <?= $alertsToday ?> today
                                </span>

                            <?php endif; ?>

                        </div>


                        <div
                            style="
                                max-height:340px;
                                overflow-y:auto
                            "
                        >

                            <?php if (empty($recentAlerts)): ?>

                                <div class="empty-state">

                                    <i
                                        data-lucide="circle-check"
                                        style="color:#718875"
                                    ></i>

                                    <p>
                                        No alerts today — system running smoothly!
                                    </p>

                                </div>

                            <?php else: ?>

                                <?php foreach ($recentAlerts as $a):

                                    $css =
                                        alertCss(
                                            $a['message']
                                        );

                                    $icon =
                                        alertIcon(
                                            $a['message']
                                        );

                                ?>

                                    <div
                                        class="alert-card <?= $css ?>"
                                    >

                                        <div class="alert-icon">
                                            <i
                                                data-lucide="<?= $icon ?>"
                                            ></i>
                                        </div>

                                        <div class="alert-content">

                                            <h4>
                                                <?= htmlspecialchars(
                                                    $a['student_name']
                                                ) ?>
                                            </h4>

                                            <p>
                                                <?= htmlspecialchars(
                                                    $a['message']
                                                ) ?>
                                            </p>

                                            <span class="alert-time">
                                                <?= timeAgo(
                                                    $a['created_at']
                                                ) ?>
                                            </span>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </div>

                    </section>


                    <section class="section-card">

                        <div class="section-header">

                            <h2 class="section-title">

                                <i data-lucide="cpu"></i>

                                Device Overview

                            </h2>

                        </div>


                        <div class="data-table-wrapper">

                            <table class="data-table">

                                <thead>

                                    <tr>
                                        <th>Device ID</th>
                                        <th>Student</th>
                                        <th>Status</th>
                                    </tr>

                                </thead>

                                <tbody>

                                    <?php if (empty($deviceRows)): ?>

                                        <tr>

                                            <td
                                                colspan="3"
                                                class="empty-state"
                                            >
                                                No devices yet
                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($deviceRows as $dev): ?>

                                            <tr>

                                                <td>
                                                    <span
                                                        style="
                                                            font-family:monospace;
                                                            font-weight:800;
                                                            color:#647565
                                                        "
                                                    >
                                                        <?= htmlspecialchars(
                                                            $dev['device_id']
                                                        ) ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <?= htmlspecialchars(
                                                        $dev['student_name'] ?? '—'
                                                    ) ?>
                                                </td>

                                                <td>
                                                    <?= deviceBadge(
                                                        $dev['status']
                                                    ) ?>
                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>

                    </section>


                </div>


                <section class="section-card">

                    <div class="section-header">

                        <h2 class="section-title">
                            <i data-lucide="zap"></i>
                            Quick Actions
                        </h2>

                    </div>


                    <div class="quick-actions-grid">


                        <button
                            class="action-card"
                            data-teacher="dashboard"
                        >

                            <div class="action-icon">
                                <i data-lucide="presentation"></i>
                            </div>

                            <div class="action-content">

                                <h3>
                                    Teacher Dashboard
                                </h3>

                                <p>
                                    View class-level summary.
                                </p>

                            </div>

                        </button>


                        <button
                            class="action-card"
                            data-teacher="monitor"
                        >

                            <div class="action-icon">
                                <i data-lucide="search"></i>
                            </div>

                            <div class="action-content">

                                <h3>
                                    Student Monitor
                                </h3>

                                <p>
                                    Real-time monitoring.
                                </p>

                            </div>

                        </button>


                        <button
                            class="action-card"
                            data-teacher="activities"
                        >

                            <div class="action-icon">
                                <i data-lucide="list-checks"></i>
                            </div>

                            <div class="action-content">

                                <h3>
                                    Learning Activities
                                </h3>

                                <p>
                                    Assign therapeutic activities.
                                </p>

                            </div>

                        </button>


                        <button
                            class="action-card"
                            data-teacher="addStudent"
                        >

                            <div class="action-icon">
                                <i data-lucide="user-plus"></i>
                            </div>

                            <div class="action-content">

                                <h3>
                                    Register Student
                                </h3>

                                <p>
                                    Onboard a new student.
                                </p>

                            </div>

                        </button>


                    </div>

                </section>


            </section>


            <section
                class="admin-section hidden"
                id="section-students"
            >

                <div class="page-header">

                    <div class="page-header-left">

                        <h1 class="page-title">

                            <i data-lucide="users"></i>

                            All Students

                        </h1>

                        <p class="page-subtitle">
                            Complete student registry across all teachers.
                            <?= count($allStudents) ?> total.
                        </p>

                    </div>

                    <div class="search-bar">

                        <i data-lucide="search"></i>

                        <input
                            type="text"
                            id="studentSearch"
                            placeholder="Search by name, teacher, device…"
                            oninput="filterTable('studentTableBody', this.value, [0,1,2,4])"
                        >

                    </div>

                </div>


                <section class="section-card">

                    <div class="data-table-wrapper">

                        <table class="data-table">

                            <thead>

                                <tr>
                                    <th>Student</th>
                                    <th>Gender</th>
                                    <th>Conditions</th>
                                    <th>Teacher</th>
                                    <th>Device</th>
                                    <th>Device Status</th>
                                    <th>Registered</th>
                                    <th>Actions</th>
                                </tr>

                            </thead>

                            <tbody id="studentTableBody">

                                <?php if (empty($allStudents)): ?>

                                    <tr>

                                        <td colspan="8">

                                            <div class="empty-state">

                                                <i data-lucide="users"></i>

                                                <p>
                                                    No students registered yet.
                                                </p>

                                            </div>

                                        </td>

                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($allStudents as $s):

                                        $initS =
                                            strtoupper(
                                                substr(
                                                    $s['first_name'],
                                                    0,
                                                    1
                                                ) .
                                                substr(
                                                    $s['last_name'],
                                                    0,
                                                    1
                                                )
                                            );

                                    ?>

                                        <tr>

                                            <td>

                                                <div class="flex-cell">

                                                    <div class="student-avatar">
                                                        <?= $initS ?>
                                                    </div>

                                                    <div>

                                                        <div
                                                            style="
                                                                color:#171918;
                                                                font-weight:700
                                                            "
                                                            class="dark:text-white"
                                                        >

                                                            <?= htmlspecialchars(
                                                                $s['first_name'] .
                                                                ' ' .
                                                                $s['last_name']
                                                            ) ?>

                                                        </div>

                                                        <div class="cell-sub">
                                                            ID #<?= $s['id'] ?>
                                                        </div>

                                                    </div>

                                                </div>

                                            </td>


                                            <td>

                                                <span
                                                    class="badge <?= $s['gender'] === 'male'
                                                        ? 'info'
                                                        : (
                                                            $s['gender'] === 'female'
                                                                ? 'purple'
                                                                : 'neutral'
                                                        )
                                                    ?>"
                                                >

                                                    <?= ucfirst(
                                                        $s['gender']
                                                    ) ?>

                                                </span>

                                            </td>


                                            <td>
                                                <?= condBadge($s) ?>
                                            </td>


                                            <td>

                                                <?= htmlspecialchars(
                                                    $s['teacher_name'] ?? '—'
                                                ) ?>

                                            </td>


                                            <td>

                                                <span
                                                    style="
                                                        font-family:monospace;
                                                        font-weight:800;
                                                        color:#647565
                                                    "
                                                >
                                                    <?= htmlspecialchars(
                                                        $s['device_id']
                                                    ) ?>
                                                </span>

                                            </td>


                                            <td>

                                                <?= $s['device_id'] === '—'
                                                    ? '<span class="badge neutral">No Device</span>'
                                                    : deviceBadge(
                                                        $s['device_status']
                                                    )
                                                ?>

                                            </td>


                                            <td>

                                                <span class="cell-sub">

                                                    <?= date(
                                                        'M d, Y',
                                                        strtotime(
                                                            $s['created_at']
                                                        )
                                                    ) ?>

                                                </span>

                                            </td>


                                            <td>

                                                <div class="action-cell">

                                                    <button
                                                        class="btn-action btn-edit"
                                                        onclick="openEditStudent(<?= $s['id'] ?>)"
                                                    >
                                                        Edit
                                                    </button>

                                                    <button
                                                        class="btn-action btn-delete"
                                                        onclick="openDeleteStudent(
                                                            <?= $s['id'] ?>,
                                                            '<?= htmlspecialchars(
                                                                addslashes(
                                                                    $s['first_name'] .
                                                                    ' ' .
                                                                    $s['last_name']
                                                                )
                                                            ) ?>'
                                                        )"
                                                    >
                                                        Del
                                                    </button>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </section>

            </section>


            <section
                class="admin-section hidden"
                id="section-teachers"
            >

                <div class="page-header">

                    <div class="page-header-left">

                        <h1 class="page-title">

                            <i data-lucide="user-round"></i>

                            All Teachers

                        </h1>

                        <p class="page-subtitle">
                            All registered teacher accounts.
                            <?= count($allTeachers) ?> total.
                        </p>

                    </div>

                    <div class="search-bar">

                        <i data-lucide="search"></i>

                        <input
                            type="text"
                            id="teacherSearch"
                            placeholder="Search by name or email…"
                            oninput="filterTable('teacherTableBody', this.value, [0,1])"
                        >

                    </div>

                </div>


                <section class="section-card">

                    <div class="data-table-wrapper">

                        <table class="data-table">

                            <thead>

                                <tr>
                                    <th>Teacher</th>
                                    <th>Email</th>
                                    <th>Students</th>
                                    <th>Devices</th>
                                    <th>Joined</th>
                                    <th>Actions</th>
                                </tr>

                            </thead>

                            <tbody id="teacherTableBody">

                                <?php if (empty($allTeachers)): ?>

                                    <tr>

                                        <td colspan="6">

                                            <div class="empty-state">

                                                <i data-lucide="user-round"></i>

                                                <p>
                                                    No teachers registered yet.
                                                </p>

                                            </div>

                                        </td>

                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($allTeachers as $t):

                                        $initT =
                                            strtoupper(
                                                substr(
                                                    $t['full_name'] ?? 'T',
                                                    0,
                                                    2
                                                )
                                            );

                                    ?>

                                        <tr>

                                            <td>

                                                <div class="flex-cell">

                                                    <div class="teacher-avatar">
                                                        <?= $initT ?>
                                                    </div>

                                                    <div>

                                                        <div
                                                            style="
                                                                color:#171918;
                                                                font-weight:700
                                                            "
                                                            class="dark:text-white"
                                                        >

                                                            <?= htmlspecialchars(
                                                                $t['full_name'] ?? '—'
                                                            ) ?>

                                                        </div>

                                                        <div class="cell-sub">
                                                            ID #<?= $t['id'] ?>
                                                        </div>

                                                    </div>

                                                </div>

                                            </td>


                                            <td>

                                                <?= htmlspecialchars(
                                                    $t['email']
                                                ) ?>

                                            </td>


                                            <td>

                                                <span class="count-pill">
                                                    <?= $t['student_count'] ?>
                                                    students
                                                </span>

                                            </td>


                                            <td>

                                                <span class="badge info">

                                                    <?= $t['device_count'] ?>
                                                    devices

                                                </span>

                                            </td>


                                            <td>

                                                <span class="cell-sub">

                                                    <?= date(
                                                        'M d, Y',
                                                        strtotime(
                                                            $t['created_at']
                                                        )
                                                    ) ?>

                                                </span>

                                            </td>


                                            <td>

                                                <div class="action-cell">

                                                    <button
                                                        class="btn-action btn-edit"
                                                        onclick="openEditTeacher(<?= $t['id'] ?>)"
                                                    >
                                                        Edit
                                                    </button>

                                                    <button
                                                        class="btn-action btn-reset"
                                                        onclick="openResetTeacher(
                                                            <?= $t['id'] ?>,
                                                            '<?= htmlspecialchars(
                                                                addslashes(
                                                                    $t['full_name']
                                                                )
                                                            ) ?>'
                                                        )"
                                                    >
                                                        Reset
                                                    </button>

                                                    <button
                                                        class="btn-action btn-delete"
                                                        onclick="openDeleteTeacher(
                                                            <?= $t['id'] ?>,
                                                            '<?= htmlspecialchars(
                                                                addslashes(
                                                                    $t['full_name']
                                                                )
                                                            ) ?>'
                                                        )"
                                                    >
                                                        Del
                                                    </button>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </section>

            </section>


            <section
                class="admin-section hidden"
                id="section-devices"
            >

                <div class="page-header">

                    <div class="page-header-left">

                        <h1 class="page-title">

                            <i data-lucide="cpu"></i>

                            IoT Devices

                        </h1>

                        <p class="page-subtitle">

                            All registered smart toys and sensors.
                            <?= count($allDevices) ?> devices total.

                        </p>

                    </div>

                    <div class="search-bar">

                        <i data-lucide="search"></i>

                        <input
                            type="text"
                            id="deviceSearch"
                            placeholder="Search device ID or student…"
                            oninput="filterTable('deviceTableBody', this.value, [0,1,2])"
                        >

                    </div>

                </div>


                <?php if (empty($allDevices)): ?>

                    <section class="section-card">

                        <div class="empty-state">

                            <i data-lucide="cpu"></i>

                            <p>
                                No devices registered yet.
                                Register a device from Teacher Dashboard →
                                Device Setup.
                            </p>

                        </div>

                    </section>

                <?php else: ?>


                    <div class="devices-big-grid">

                        <?php foreach ($allDevices as $dev):

                            $batColor =
                                $dev['battery_pct'] > 50
                                    ? '#718875'
                                    : (
                                        $dev['battery_pct'] > 20
                                            ? '#9a8065'
                                            : '#896864'
                                    );

                        ?>

                            <div class="device-card">

                                <div class="device-card-header">

                                    <span class="device-id">
                                        <?= htmlspecialchars(
                                            $dev['device_id']
                                        ) ?>
                                    </span>

                                    <?= deviceBadge(
                                        $dev['status']
                                    ) ?>

                                </div>


                                <div class="device-meta">

                                    <span>
                                        <?= htmlspecialchars(
                                            $dev['student_name'] ??
                                            'Unassigned'
                                        ) ?>
                                    </span>

                                    <span>
                                        <?= htmlspecialchars(
                                            $dev['teacher_name'] ??
                                            '—'
                                        ) ?>
                                    </span>

                                    <span>
                                        <?= htmlspecialchars(
                                            $dev['toy_type'] ??
                                            'Unknown Type'
                                        ) ?>
                                    </span>

                                </div>


                                <div class="device-stats">

                                    <div class="device-stat-item">

                                        <div
                                            class="device-stat-val"
                                            style="color:<?= $batColor ?>"
                                        >
                                            <?= $dev['battery_pct'] ?>%
                                        </div>

                                        <div class="device-stat-lbl">
                                            Battery
                                        </div>

                                    </div>


                                    <div class="device-stat-item">

                                        <div
                                            class="device-stat-val"
                                            style="color:#718875"
                                        >
                                            <?= htmlspecialchars(
                                                $dev['signal_strength'] ??
                                                '—'
                                            ) ?>
                                        </div>

                                        <div class="device-stat-lbl">
                                            Signal
                                        </div>

                                    </div>


                                    <div class="device-stat-item">

                                        <div class="device-stat-val">

                                            <?= htmlspecialchars(
                                                $dev['firmware_ver'] ??
                                                '—'
                                            ) ?>

                                        </div>

                                        <div class="device-stat-lbl">
                                            Firmware
                                        </div>

                                    </div>


                                    <div class="device-stat-item">

                                        <div
                                            class="device-stat-val"
                                            style="font-size:9px"
                                        >
                                            <?= $dev['last_ping']
                                                ? timeAgo(
                                                    $dev['last_ping']
                                                )
                                                : 'Never'
                                            ?>
                                        </div>

                                        <div class="device-stat-lbl">
                                            Last Ping
                                        </div>

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>


                    <section class="section-card">

                        <div class="section-header">

                            <h2 class="section-title">

                                <i data-lucide="table"></i>

                                Device Table

                            </h2>

                        </div>


                        <div class="data-table-wrapper">

                            <table class="data-table">

                                <thead>

                                    <tr>

                                        <th>Device ID</th>
                                        <th>Student</th>
                                        <th>Teacher</th>
                                        <th>Status</th>
                                        <th>Battery</th>
                                        <th>Signal</th>
                                        <th>Last Ping</th>
                                        <th>Registered</th>
                                        <th>Actions</th>

                                    </tr>

                                </thead>

                                <tbody id="deviceTableBody">

                                    <?php foreach ($allDevices as $dev):

                                        $batColor =
                                            $dev['battery_pct'] > 50
                                                ? '#718875'
                                                : (
                                                    $dev['battery_pct'] > 20
                                                        ? '#9a8065'
                                                        : '#896864'
                                                );

                                    ?>

                                        <tr>

                                            <td>

                                                <span
                                                    style="
                                                        color:#647565;
                                                        font-family:monospace;
                                                        font-weight:800
                                                    "
                                                >
                                                    <?= htmlspecialchars(
                                                        $dev['device_id']
                                                    ) ?>
                                                </span>

                                            </td>


                                            <td>

                                                <?= htmlspecialchars(
                                                    $dev['student_name'] ??
                                                    'Unassigned'
                                                ) ?>

                                            </td>


                                            <td>

                                                <?= htmlspecialchars(
                                                    $dev['teacher_name'] ??
                                                    '—'
                                                ) ?>

                                            </td>


                                            <td>

                                                <?= deviceBadge(
                                                    $dev['status']
                                                ) ?>

                                            </td>


                                            <td>

                                                <span
                                                    style="
                                                        color:<?= $batColor ?>;
                                                        font-weight:800
                                                    "
                                                >
                                                    <?= $dev['battery_pct'] ?>%
                                                </span>

                                                <span class="battery-bar">

                                                    <span
                                                        class="battery-fill"
                                                        style="
                                                            width:<?= $dev['battery_pct'] ?>%;
                                                            background:<?= $batColor ?>
                                                        "
                                                    ></span>

                                                </span>

                                            </td>


                                            <td>

                                                <span class="badge info">

                                                    <?= htmlspecialchars(
                                                        $dev['signal_strength'] ??
                                                        '—'
                                                    ) ?>

                                                </span>

                                            </td>


                                            <td>

                                                <span class="cell-sub">

                                                    <?= $dev['last_ping']
                                                        ? timeAgo(
                                                            $dev['last_ping']
                                                        )
                                                        : 'Never'
                                                    ?>

                                                </span>

                                            </td>


                                            <td>

                                                <span class="cell-sub">

                                                    <?= date(
                                                        'M d, Y',
                                                        strtotime(
                                                            $dev['registered_at']
                                                        )
                                                    ) ?>

                                                </span>

                                            </td>


                                            <td>

                                                <div class="action-cell">

                                                    <button
                                                        class="btn-action btn-edit"
                                                        onclick="openEditDevice(
                                                            '<?= htmlspecialchars(
                                                                addslashes(
                                                                    $dev['device_id']
                                                                )
                                                            ) ?>'
                                                        )"
                                                    >
                                                        Edit
                                                    </button>

                                                    <button
                                                        class="btn-action btn-delete"
                                                        onclick="openDeleteDevice(
                                                            '<?= htmlspecialchars(
                                                                addslashes(
                                                                    $dev['device_id']
                                                                )
                                                            ) ?>'
                                                        )"
                                                    >
                                                        Del
                                                    </button>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    </section>

                <?php endif; ?>

            </section>


            <section
                class="admin-section hidden"
                id="section-analytics"
            >

                <div class="page-header">

                    <div class="page-header-left">

                        <h1 class="page-title">

                            <i data-lucide="chart-line"></i>

                            Behavior Analytics

                        </h1>

                        <p class="page-subtitle">
                            System-wide behavior reports, trends, and alerts analysis.
                        </p>

                    </div>

                </div>


                <div class="analytics-stat-row">

                    <div class="analytics-stat">

                        <div
                            class="analytics-stat-num"
                            style="color:#718875"
                        >
                            <?= array_sum(
                                array_slice(
                                    array_values(
                                        $behaviorMap
                                    ),
                                    0,
                                    3
                                )
                            ) ?>%
                        </div>

                        <div class="analytics-stat-lbl">
                            Positive Behaviors Today
                        </div>

                    </div>


                    <div class="analytics-stat">

                        <div
                            class="analytics-stat-num"
                            style="color:#9a8065"
                        >
                            <?= $alertSev['medium'] + $alertSev['high'] ?>
                        </div>

                        <div class="analytics-stat-lbl">
                            Incidents · Last 30 Days
                        </div>

                    </div>


                    <div class="analytics-stat">

                        <div
                            class="analytics-stat-num"
                            style="color:#647565"
                        >
                            <?= $totalReadings ?>
                        </div>

                        <div class="analytics-stat-lbl">
                            Sensor Readings Today
                        </div>

                    </div>

                </div>


                <div class="analytics-grid">


                    <section class="section-card">

                        <div class="section-header">

                            <h2 class="section-title">
                                <i data-lucide="chart-pie"></i>
                                Today's Behavior Breakdown
                            </h2>

                        </div>

                        <div class="chart-container-tall">
                            <canvas id="analyticsBehaviorChart"></canvas>
                        </div>

                    </section>


                    <section class="section-card">

                        <div class="section-header">

                            <h2 class="section-title">
                                <i data-lucide="circle-alert"></i>
                                Alert Severity · 30 Days
                            </h2>

                        </div>

                        <div class="chart-container-tall">
                            <canvas id="analyticsAlertChart"></canvas>
                        </div>

                    </section>


                </div>


                <?php if (!empty($analTeachers)): ?>

                    <section class="section-card">

                        <div class="section-header">

                            <h2 class="section-title">

                                <i data-lucide="presentation"></i>

                                Per-Teacher Positive Behavior · 7 Days

                            </h2>

                        </div>

                        <div class="chart-container-tall">
                            <canvas id="analyticsTeacherChart"></canvas>
                        </div>

                    </section>

                <?php endif; ?>


                <section class="section-card">

                    <div class="section-header">

                        <h2 class="section-title">

                            <i data-lucide="activity"></i>

                            30-Day Incident Trend

                        </h2>

                        <span class="section-meta">
                            Agitation + Aggressive readings per day
                        </span>

                    </div>


                    <div class="chart-container-tall">

                        <?php if (empty($trendLabels)): ?>

                            <div class="empty-state">

                                <i data-lucide="chart-area"></i>

                                <p>
                                    No sensor data in last 30 days.
                                </p>

                            </div>

                        <?php else: ?>

                            <canvas id="analyticsTrendChart"></canvas>

                        <?php endif; ?>

                    </div>

                </section>


                <section class="section-card">

                    <div class="section-header">

                        <h2 class="section-title">

                            <i data-lucide="table"></i>

                            Behavior Distribution Summary

                        </h2>

                        <span class="section-meta">
                            Today's sensor readings
                        </span>

                    </div>


                    <div class="data-table-wrapper">

                        <table class="data-table">

                            <thead>

                                <tr>
                                    <th>Behavior</th>
                                    <th>Percentage</th>
                                    <th>Count</th>
                                    <th>Visual</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php

                                $colors = [
                                    'calm' => '#718875',
                                    'focused_play' => '#87936f',
                                    'self_regulation' => '#788d83',
                                    'agitation' => '#9a8065',
                                    'aggressive' => '#8b6864'
                                ];

                                $labels = [
                                    'calm' => 'Calm',
                                    'focused_play' => 'Focused Play',
                                    'self_regulation' => 'Self-Regulation',
                                    'agitation' => 'Agitation',
                                    'aggressive' => 'Aggressive'
                                ];

                                foreach (
                                    $behaviorMap
                                    as $key => $pct
                                ):

                                    $count =
                                        $rawCounts[$key] ??
                                        0;

                                    $col =
                                        $colors[$key];

                                ?>

                                    <tr>

                                        <td>
                                            <strong>
                                                <?= $labels[$key] ?>
                                            </strong>
                                        </td>

                                        <td
                                            style="
                                                color:<?= $col ?>;
                                                font-weight:800
                                            "
                                        >
                                            <?= $pct ?>%
                                        </td>

                                        <td>
                                            <?= $count ?>
                                            readings
                                        </td>

                                        <td>

                                            <div
                                                class="progress-track"
                                                style="
                                                    width:200px;
                                                    max-width:100%
                                                "
                                            >

                                                <div
                                                    class="progress-bar"
                                                    style="
                                                        width:<?= $pct ?>%;
                                                        background:<?= $col ?>
                                                    "
                                                ></div>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                </section>


            </section>


            <section
                class="admin-section hidden"
                id="section-activities"
            >

                <div class="page-header">

                    <div class="page-header-left">

                        <h1 class="page-title">

                            <i data-lucide="list-checks"></i>

                            Activities Log

                        </h1>

                        <p class="page-subtitle">
                            All learning activities assigned by teachers — track progress across all students.
                        </p>

                    </div>

                </div>


                <div class="admin-stat-grid">


                    <div class="admin-stat-card">

                        <div class="stat-icon">
                            <i data-lucide="clipboard-list"></i>
                        </div>

                        <div>

                            <div class="stat-label">
                                Total Assigned
                            </div>

                            <div class="stat-value">
                                <?= $actTotal ?>
                            </div>

                            <div class="stat-footer neutral">
                                <i data-lucide="calendar"></i>
                                <?= $actToday ?> today
                            </div>

                        </div>

                    </div>


                    <div class="admin-stat-card">

                        <div class="stat-icon">
                            <i data-lucide="circle-check"></i>
                        </div>

                        <div>

                            <div class="stat-label">
                                Completed
                            </div>

                            <div class="stat-value">
                                <?= $actCompleted ?>
                            </div>

                            <div class="stat-footer positive">
                                <i data-lucide="arrow-up"></i>
                                <?= $actCompPct ?>% rate
                            </div>

                        </div>

                    </div>


                    <div class="admin-stat-card">

                        <div class="stat-icon">
                            <i data-lucide="loader-circle"></i>
                        </div>

                        <div>

                            <div class="stat-label">
                                In Progress
                            </div>

                            <div class="stat-value">
                                <?= $actInProgress ?>
                            </div>

                            <div class="stat-footer neutral">
                                Currently active
                            </div>

                        </div>

                    </div>


                    <div class="admin-stat-card">

                        <div class="stat-icon">
                            <i data-lucide="clock"></i>
                        </div>

                        <div>

                            <div class="stat-label">
                                Pending
                            </div>

                            <div class="stat-value">
                                <?= $actPending ?>
                            </div>

                            <div class="stat-footer neutral">
                                Not started
                            </div>

                        </div>

                    </div>


                </div>


                <section class="section-card">

                    <div class="section-header">

                        <div>

                            <h2 class="section-title">
                                <i data-lucide="chart-bar"></i>
                                Overall Completion
                            </h2>

                        </div>

                        <strong
                            style="
                                color:#718875;
                                font-family:'Manrope',sans-serif;
                                font-size:22px
                            "
                        >
                            <?= $actCompPct ?>%
                        </strong>

                    </div>


                    <div class="progress-track">

                        <div
                            class="progress-bar"
                            style="
                                width:<?= $actCompPct ?>%
                            "
                        ></div>

                    </div>


                    <div
                        style="
                            display:flex;
                            gap:15px;
                            flex-wrap:wrap;
                            margin-top:13px;
                            margin-bottom:12px
                        "
                    >

                        <span class="section-meta">
                            Pending: <?= $actPending ?>
                        </span>

                        <span class="section-meta">
                            In Progress: <?= $actInProgress ?>
                        </span>

                        <span class="section-meta">
                            Completed: <?= $actCompleted ?>
                        </span>

                    </div>


                    <div class="category-pills">

                        <span class="category-pill adhd">
                            ADHD: <?= $catCounts['adhd'] ?>
                        </span>

                        <span class="category-pill autism">
                            Autism: <?= $catCounts['autism'] ?>
                        </span>

                        <span class="category-pill combined">
                            Combined: <?= $catCounts['combined'] ?>
                        </span>

                    </div>

                </section>


                <div class="admin-filter-row">

                    <select
                        id="actFilterStatus"
                        onchange="filterActLog()"
                    >

                        <option value="all">
                            All Statuses
                        </option>

                        <option value="assigned">
                            Assigned
                        </option>

                        <option value="in_progress">
                            In Progress
                        </option>

                        <option value="completed">
                            Completed
                        </option>

                    </select>


                    <select
                        id="actFilterCat"
                        onchange="filterActLog()"
                    >

                        <option value="all">
                            All Categories
                        </option>

                        <option value="adhd">
                            ADHD
                        </option>

                        <option value="autism">
                            Autism
                        </option>

                        <option value="combined">
                            Combined
                        </option>

                    </select>


                    <input
                        type="text"
                        id="actSearch"
                        class="admin-filter-input"
                        placeholder="Search activity or student..."
                        oninput="filterActLog()"
                    >


                    <button
                        onclick="exportActCSV()"
                        class="export-btn"
                    >

                        <i data-lucide="download"></i>

                        Export CSV

                    </button>

                </div>


                <section class="section-card">

                    <div class="data-table-wrapper">

                        <table
                            class="data-table"
                            id="actLogTable"
                        >

                            <thead>

                                <tr>
                                    <th>#</th>
                                    <th>Activity</th>
                                    <th>Student</th>
                                    <th>Teacher</th>
                                    <th>Category</th>
                                    <th>Status</th>
                                    <th>Assigned</th>
                                    <th>Completed</th>
                                    <th>Action</th>
                                </tr>

                            </thead>

                            <tbody id="actLogBody">

                                <?php if (empty($allActivities)): ?>

                                    <tr>

                                        <td
                                            colspan="9"
                                            style="
                                                text-align:center;
                                                padding:48px
                                            "
                                        >

                                            <div class="empty-state">

                                                <i data-lucide="clipboard-list"></i>

                                                <p>
                                                    No activities assigned yet
                                                </p>

                                            </div>

                                        </td>

                                    </tr>

                                <?php else: ?>

                                    <?php foreach (
                                        $allActivities
                                        as $i => $act
                                    ):

                                        $sc =
                                            match (
                                                $act['status']
                                            ) {

                                                'completed'
                                                    => '#718875',

                                                'in_progress'
                                                    => '#9a8065',

                                                default
                                                    => '#7d877f'

                                            };


                                        $cc =
                                            match (
                                                $act['category']
                                            ) {

                                                'adhd'
                                                    => '#896f55',

                                                'autism'
                                                    => '#64796b',

                                                default
                                                    => '#747b74'

                                            };


                                        $sl =
                                            match (
                                                $act['status']
                                            ) {

                                                'completed'
                                                    => 'Completed',

                                                'in_progress'
                                                    => 'In Progress',

                                                default
                                                    => 'Assigned'

                                            };

                                    ?>

                                        <tr
                                            id="actrow-<?= $act['id'] ?>"
                                            data-status="<?= $act['status'] ?>"
                                            data-cat="<?= $act['category'] ?>"
                                            data-name="<?= strtolower(
                                                htmlspecialchars(
                                                    $act['activity_name']
                                                )
                                            ) ?>"
                                            data-student="<?= strtolower(
                                                htmlspecialchars(
                                                    $act['student_name']
                                                )
                                            ) ?>"
                                        >

                                            <td>
                                                <?= $i + 1 ?>
                                            </td>


                                            <td>

                                                <strong
                                                    style="
                                                        color:#171918
                                                    "
                                                    class="dark:text-white"
                                                >

                                                    <?= htmlspecialchars(
                                                        $act['activity_name']
                                                    ) ?>

                                                </strong>

                                            </td>


                                            <td>

                                                <?= htmlspecialchars(
                                                    $act['student_name']
                                                ) ?>

                                            </td>


                                            <td>

                                                <?= htmlspecialchars(
                                                    $act['teacher_name']
                                                ) ?>

                                            </td>


                                            <td>

                                                <span
                                                    class="badge"
                                                    style="
                                                        border-color:<?= $cc ?>44;
                                                        background:<?= $cc ?>18;
                                                        color:<?= $cc ?>
                                                    "
                                                >
                                                    <?= ucfirst(
                                                        $act['category']
                                                    ) ?>
                                                </span>

                                            </td>


                                            <td>

                                                <span
                                                    class="badge"
                                                    style="
                                                        border-color:<?= $sc ?>44;
                                                        background:<?= $sc ?>18;
                                                        color:<?= $sc ?>
                                                    "
                                                >
                                                    <?= $sl ?>
                                                </span>

                                            </td>


                                            <td>

                                                <span class="cell-sub">

                                                    <?= date(
                                                        'M d, H:i',
                                                        strtotime(
                                                            $act['assigned_at']
                                                        )
                                                    ) ?>

                                                </span>

                                            </td>


                                            <td>

                                                <span class="cell-sub">

                                                    <?= $act['completed_at']
                                                        ? date(
                                                            'M d, H:i',
                                                            strtotime(
                                                                $act['completed_at']
                                                            )
                                                        )
                                                        : '—'
                                                    ?>

                                                </span>

                                            </td>


                                            <td>

                                                <button
                                                    onclick="adminDeleteActivity(
                                                        <?= $act['id'] ?>
                                                    )"
                                                    class="btn-act-delete"
                                                >
                                                    Delete
                                                </button>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </section>


            </section>


        </main>

    </div>


    <div
        class="mobile-drawer"
        id="mobileAdminDrawer"
    >

        <div
            class="mobile-drawer-backdrop"
            onclick="closeMobileAdminMenu()"
        ></div>

        <div class="mobile-drawer-panel">

            <div class="mobile-drawer-header">

                <div class="mobile-drawer-title">
                    Admin Menu
                </div>

                <button
                    class="mobile-close"
                    onclick="closeMobileAdminMenu()"
                >
                    <i data-lucide="x"></i>
                </button>

            </div>


            <div class="mobile-menu-section">

                <p class="mobile-menu-label">
                    Overview
                </p>

                <button
                    class="mobile-menu-button active"
                    data-mobile-section="dashboard"
                >
                    <i data-lucide="layout-dashboard"></i>
                    Admin Dashboard
                </button>

            </div>


            <div class="mobile-menu-section">

                <p class="mobile-menu-label">
                    Teacher Pages
                </p>

                <button
                    class="mobile-menu-button"
                    data-mobile-teacher="dashboard"
                >
                    <i data-lucide="presentation"></i>
                    Teacher Dashboard
                </button>

                <button
                    class="mobile-menu-button"
                    data-mobile-teacher="monitor"
                >
                    <i data-lucide="search"></i>
                    Student Monitor
                </button>

                <button
                    class="mobile-menu-button"
                    data-mobile-teacher="activities"
                >
                    <i data-lucide="list-checks"></i>
                    Learning Activities
                </button>

                <button
                    class="mobile-menu-button"
                    data-mobile-teacher="addStudent"
                >
                    <i data-lucide="user-plus"></i>
                    Add Student
                </button>

            </div>


            <div class="mobile-menu-section">

                <p class="mobile-menu-label">
                    Management
                </p>

                <button
                    class="mobile-menu-button"
                    data-mobile-section="students"
                >
                    <i data-lucide="users"></i>
                    All Students
                </button>

                <button
                    class="mobile-menu-button"
                    data-mobile-section="teachers"
                >
                    <i data-lucide="user-round"></i>
                    All Teachers
                </button>

                <button
                    class="mobile-menu-button"
                    data-mobile-section="devices"
                >
                    <i data-lucide="cpu"></i>
                    IoT Devices
                </button>

                <button
                    class="mobile-menu-button"
                    data-mobile-section="analytics"
                >
                    <i data-lucide="chart-line"></i>
                    Behavior Analytics
                </button>

                <button
                    class="mobile-menu-button"
                    data-mobile-section="activities"
                >
                    <i data-lucide="list-checks"></i>
                    Activities Log
                </button>

            </div>


            <div class="mobile-menu-section">

                <button
                    class="mobile-menu-button"
                    id="mobileLogoutButton"
                    style="color:#8a6662"
                >
                    <i data-lucide="log-out"></i>
                    Logout
                </button>

            </div>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="modalEditStudent"
    >

        <div class="modal-box">

            <div class="modal-header">

                <div class="modal-title">

                    <i data-lucide="square-pen"></i>

                    Edit Student

                </div>

                <button
                    class="modal-close"
                    onclick="closeModal('modalEditStudent')"
                >
                    <i data-lucide="x"></i>
                </button>

            </div>


            <div class="modal-body">

                <input
                    type="hidden"
                    id="editStudentId"
                >


                <div class="form-grid">

                    <div class="form-group">

                        <label>
                            First Name *
                        </label>

                        <input
                            type="text"
                            id="editStudentFirst"
                            placeholder="First name"
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Last Name *
                        </label>

                        <input
                            type="text"
                            id="editStudentLast"
                            placeholder="Last name"
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Gender
                        </label>

                        <select id="editStudentGender">

                            <option value="male">
                                Male
                            </option>

                            <option value="female">
                                Female
                            </option>

                            <option value="other">
                                Other
                            </option>

                        </select>

                    </div>


                    <div class="form-group">

                        <label>
                            Assigned Teacher
                        </label>

                        <select id="editStudentTeacher">

                            <option value="">
                                Loading…
                            </option>

                        </select>

                    </div>


                    <div class="form-group full">

                        <label>
                            Conditions
                        </label>

                        <div
                            style="
                                display:flex;
                                flex-wrap:wrap;
                                gap:14px
                            "
                        >

                            <label
                                style="
                                    display:flex;
                                    align-items:center;
                                    gap:7px;
                                    margin:0;
                                    text-transform:none;
                                    letter-spacing:0
                                "
                            >

                                <input
                                    type="checkbox"
                                    id="editStudentADHD"
                                    style="
                                        width:auto;
                                        min-height:0
                                    "
                                >

                                ADHD

                            </label>


                            <label
                                style="
                                    display:flex;
                                    align-items:center;
                                    gap:7px;
                                    margin:0;
                                    text-transform:none;
                                    letter-spacing:0
                                "
                            >

                                <input
                                    type="checkbox"
                                    id="editStudentASD"
                                    style="
                                        width:auto;
                                        min-height:0
                                    "
                                >

                                Autism (ASD)

                            </label>

                        </div>

                    </div>


                    <div class="form-group">

                        <label>
                            Guardian Name
                        </label>

                        <input
                            type="text"
                            id="editStudentGuardian"
                            placeholder="Guardian full name"
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Guardian Phone
                        </label>

                        <input
                            type="text"
                            id="editStudentPhone"
                            placeholder="+94 77 000 0000"
                        >

                    </div>


                    <div class="form-group full">

                        <label>
                            Guardian Email
                        </label>

                        <input
                            type="email"
                            id="editStudentGuardianEmail"
                            placeholder="guardian@email.com"
                        >

                    </div>


                    <div class="form-group full">

                        <label>
                            Behavioral Notes
                        </label>

                        <textarea
                            id="editStudentNotes"
                            placeholder="Behavioral observations, triggers, calming strategies…"
                        ></textarea>

                    </div>

                </div>

            </div>


            <div class="modal-footer">

                <button
                    class="btn-secondary"
                    onclick="closeModal('modalEditStudent')"
                >
                    Cancel
                </button>

                <button
                    class="btn-primary"
                    id="btnSaveStudent"
                    onclick="saveStudent()"
                >
                    <i data-lucide="save"></i>
                    Save Changes
                </button>

            </div>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="modalDeleteStudent"
    >

        <div
            class="modal-box"
            style="max-width:420px"
        >

            <div class="modal-header">

                <div
                    class="modal-title"
                    style="color:#8a6662"
                >
                    Delete Student
                </div>

                <button
                    class="modal-close"
                    onclick="closeModal('modalDeleteStudent')"
                >
                    <i data-lucide="x"></i>
                </button>

            </div>


            <div class="modal-body">

                <div class="confirm-danger-text">

                    <i data-lucide="triangle-alert"></i>

                    This will permanently delete

                    <strong id="deleteStudentName"></strong>

                    and all their associated sensor readings and alerts.

                </div>

                <input
                    type="hidden"
                    id="deleteStudentId"
                >

                <p
                    style="
                        margin:0;
                        color:#8c948d;
                        font-size:10px
                    "
                >
                    This action cannot be undone.
                </p>

            </div>


            <div class="modal-footer">

                <button
                    class="btn-secondary"
                    onclick="closeModal('modalDeleteStudent')"
                >
                    Cancel
                </button>

                <button
                    class="btn-danger-solid"
                    onclick="confirmDeleteStudent()"
                >
                    Delete Student
                </button>

            </div>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="modalEditTeacher"
    >

        <div
            class="modal-box"
            style="max-width:440px"
        >

            <div class="modal-header">

                <div class="modal-title">

                    <i data-lucide="square-pen"></i>

                    Edit Teacher

                </div>

                <button
                    class="modal-close"
                    onclick="closeModal('modalEditTeacher')"
                >
                    <i data-lucide="x"></i>
                </button>

            </div>


            <div class="modal-body">

                <input
                    type="hidden"
                    id="editTeacherId"
                >


                <div class="form-grid">

                    <div class="form-group full">

                        <label>
                            Full Name *
                        </label>

                        <input
                            type="text"
                            id="editTeacherName"
                            placeholder="Teacher full name"
                        >

                    </div>


                    <div class="form-group full">

                        <label>
                            Email Address *
                        </label>

                        <input
                            type="email"
                            id="editTeacherEmail"
                            placeholder="teacher@school.lk"
                        >

                    </div>

                </div>

            </div>


            <div class="modal-footer">

                <button
                    class="btn-secondary"
                    onclick="closeModal('modalEditTeacher')"
                >
                    Cancel
                </button>

                <button
                    class="btn-primary"
                    onclick="saveTeacher()"
                >
                    <i data-lucide="save"></i>
                    Save Changes
                </button>

            </div>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="modalResetTeacher"
    >

        <div
            class="modal-box"
            style="max-width:420px"
        >

            <div class="modal-header">

                <div class="modal-title">
                    Reset Password
                </div>

                <button
                    class="modal-close"
                    onclick="closeModal('modalResetTeacher')"
                >
                    <i data-lucide="x"></i>
                </button>

            </div>


            <div class="modal-body">

                <input
                    type="hidden"
                    id="resetTeacherId"
                >

                <p
                    style="
                        margin:0 0 15px;
                        color:#8c948d;
                        font-size:10px;
                        line-height:1.6
                    "
                >

                    Set a new password for

                    <strong
                        id="resetTeacherName"
                        style="color:#171918"
                    ></strong>.

                    They can change it after logging in.

                </p>


                <div class="form-group">

                    <label>
                        New Password *
                    </label>

                    <input
                        type="password"
                        id="resetTeacherPass"
                        placeholder="Min. 8 characters"
                        autocomplete="new-password"
                    >

                </div>


                <div
                    class="form-group"
                    style="margin-top:12px"
                >

                    <label>
                        Confirm Password *
                    </label>

                    <input
                        type="password"
                        id="resetTeacherPassConfirm"
                        placeholder="Repeat new password"
                        autocomplete="new-password"
                    >

                </div>

            </div>


            <div class="modal-footer">

                <button
                    class="btn-secondary"
                    onclick="closeModal('modalResetTeacher')"
                >
                    Cancel
                </button>

                <button
                    class="btn-primary"
                    onclick="confirmResetTeacher()"
                >
                    Reset Password
                </button>

            </div>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="modalDeleteTeacher"
    >

        <div
            class="modal-box"
            style="max-width:420px"
        >

            <div class="modal-header">

                <div
                    class="modal-title"
                    style="color:#8a6662"
                >
                    Delete Teacher
                </div>

                <button
                    class="modal-close"
                    onclick="closeModal('modalDeleteTeacher')"
                >
                    <i data-lucide="x"></i>
                </button>

            </div>


            <div class="modal-body">

                <div class="confirm-danger-text">

                    <i data-lucide="triangle-alert"></i>

                    Deleting

                    <strong id="deleteTeacherName"></strong>

                    will also remove all their students, sensor readings,
                    and alerts from the system.

                </div>

                <input
                    type="hidden"
                    id="deleteTeacherId"
                >

                <p
                    style="
                        margin:0;
                        color:#8c948d;
                        font-size:10px
                    "
                >
                    This action cannot be undone.
                </p>

            </div>


            <div class="modal-footer">

                <button
                    class="btn-secondary"
                    onclick="closeModal('modalDeleteTeacher')"
                >
                    Cancel
                </button>

                <button
                    class="btn-danger-solid"
                    onclick="confirmDeleteTeacher()"
                >
                    Delete Teacher
                </button>

            </div>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="modalEditDevice"
    >

        <div
            class="modal-box"
            style="max-width:460px"
        >

            <div class="modal-header">

                <div class="modal-title">

                    <i data-lucide="cpu"></i>

                    Edit Device

                </div>

                <button
                    class="modal-close"
                    onclick="closeModal('modalEditDevice')"
                >
                    <i data-lucide="x"></i>
                </button>

            </div>


            <div class="modal-body">

                <input
                    type="hidden"
                    id="editDeviceId"
                >


                <div class="form-grid">

                    <div class="form-group full">

                        <label>
                            Device ID
                        </label>

                        <input
                            type="text"
                            id="editDeviceIdDisplay"
                            disabled
                            style="opacity:.5;cursor:not-allowed"
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Toy Type
                        </label>

                        <input
                            type="text"
                            id="editDeviceToyType"
                            placeholder="e.g. Educational Cube"
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Status
                        </label>

                        <select id="editDeviceStatus">

                            <option value="online">
                                Online
                            </option>

                            <option value="offline">
                                Offline
                            </option>

                            <option value="low_battery">
                                Low Battery
                            </option>

                        </select>

                    </div>


                    <div class="form-group full">

                        <label>
                            Assigned Student
                        </label>

                        <select id="editDeviceStudent">

                            <option value="">
                                Loading…
                            </option>

                        </select>

                    </div>


                    <div class="form-group full">

                        <label>
                            Firmware Version
                        </label>

                        <input
                            type="text"
                            id="editDeviceFirmware"
                            placeholder="e.g. 1.0.0"
                        >

                    </div>

                </div>

            </div>


            <div class="modal-footer">

                <button
                    class="btn-secondary"
                    onclick="closeModal('modalEditDevice')"
                >
                    Cancel
                </button>

                <button
                    class="btn-primary"
                    onclick="saveDevice()"
                >
                    <i data-lucide="save"></i>
                    Save Changes
                </button>

            </div>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="modalDeleteDevice"
    >

        <div
            class="modal-box"
            style="max-width:420px"
        >

            <div class="modal-header">

                <div
                    class="modal-title"
                    style="color:#8a6662"
                >
                    Delete Device
                </div>

                <button
                    class="modal-close"
                    onclick="closeModal('modalDeleteDevice')"
                >
                    <i data-lucide="x"></i>
                </button>

            </div>


            <div class="modal-body">

                <div class="confirm-danger-text">

                    <i data-lucide="triangle-alert"></i>

                    Permanently remove device

                    <strong id="deleteDeviceId"></strong>?

                    All linked sensor readings will also be deleted.

                </div>

                <p
                    style="
                        margin:0;
                        color:#8c948d;
                        font-size:10px
                    "
                >
                    This action cannot be undone.
                </p>

            </div>


            <div class="modal-footer">

                <button
                    class="btn-secondary"
                    onclick="closeModal('modalDeleteDevice')"
                >
                    Cancel
                </button>

                <button
                    class="btn-danger-solid"
                    onclick="confirmDeleteDevice()"
                >
                    Delete Device
                </button>

            </div>

        </div>

    </div>


    <div
        class="toast-popup"
        id="crudToast"
    ></div>


    <script>

        let analyticsInit =
            false;


        let chartsInitialized =
            false;


        function openModal(id) {

            const el =
                document.getElementById(
                    id
                );

            if (el) {
                el.classList.add(
                    'open'
                );
            }

        }


        function closeModal(id) {

            const el =
                document.getElementById(
                    id
                );

            if (el) {
                el.classList.remove(
                    'open'
                );
            }

        }


        document
            .querySelectorAll(
                '.modal-overlay'
            )
            .forEach(
                el => {

                    el.addEventListener(
                        'click',
                        e => {

                            if (
                                e.target ===
                                el
                            ) {
                                el.classList.remove(
                                    'open'
                                );
                            }

                        }
                    );

                }
            );


        function showToast(
            msg,
            type = 'success'
        ) {

            const t =
                document.getElementById(
                    'crudToast'
                );

            if (!t) {
                return;
            }

            t.textContent =
                '';

            const ic =
                document.createElement(
                    'i'
                );

            ic.setAttribute(
                'data-lucide',
                type === 'success'
                    ? 'circle-check'
                    : 'circle-x'
            );

            t.appendChild(
                ic
            );

            t.appendChild(
                document.createTextNode(
                    ' ' + msg
                )
            );

            t.className =
                `toast-popup ${type} show`;

            if (window.lucide) {
                lucide.createIcons();
            }

            setTimeout(
                () => {

                    t.classList.remove(
                        'show'
                    );

                },
                3400
            );

        }


        async function adminAction(
            data
        ) {

            const fd =
                new FormData();

            for (
                const [
                    k,
                    v
                ] of Object.entries(
                    data
                )
            ) {

                fd.append(
                    k,
                    v ?? ''
                );

            }


            const res =
                await fetch(
                    'admin_actions.php',
                    {
                        method: 'POST',
                        body: fd
                    }
                );


            return res.json();

        }


        function showSection(
            id
        ) {

            const sidebarLinks =
                document.querySelectorAll(
                    '.sidebar-link[data-section]'
                );

            const sections =
                document.querySelectorAll(
                    '.admin-section'
                );


            sidebarLinks.forEach(
                b => {

                    b.classList.toggle(
                        'active',
                        b.dataset.section === id
                    );

                }
            );


            sections.forEach(
                s => {

                    s.classList.toggle(
                        'hidden',
                        s.id !==
                        `section-${id}`
                    );

                }
            );


            if (
                id === 'analytics' &&
                !analyticsInit
            ) {

                analyticsInit =
                    true;

                initAnalyticsCharts();

            }


            closeMobileAdminMenu();

        }


        function goTeacher(
            key
        ) {

            const url =
                TEACHER_URLS[
                    key
                ];

            if (!url) {
                return;
            }


            if (
                url.includes(
                    'teacher_login.php'
                )
            ) {

                const t =
                    document.getElementById(
                        'redirectToast'
                    );

                if (t) {
                    t.classList.add(
                        'show'
                    );
                }


                setTimeout(
                    () => {

                        if (t) {
                            t.classList.remove(
                                'show'
                            );
                        }

                        window.location.href =
                            url;

                    },
                    1000
                );

            } else {

                window.location.href =
                    url;

            }

        }


        function openMobileAdminMenu() {

            const drawer =
                document.getElementById(
                    'mobileAdminDrawer'
                );

            if (drawer) {
                drawer.classList.add(
                    'open'
                );
            }

        }


        function closeMobileAdminMenu() {

            const drawer =
                document.getElementById(
                    'mobileAdminDrawer'
                );

            if (drawer) {
                drawer.classList.remove(
                    'open'
                );
            }

        }


        function markAdminNotifsRead() {

            const badgeNow =
                document.getElementById(
                    'adminNotifBadge'
                );

            if (badgeNow) {

                badgeNow.style.display =
                    'none';

            }


            fetch(
                '../api/mark_alerts_read.php',
                {
                    method: 'POST',
                    credentials: 'same-origin'
                }
            )
            .then(
                r => {

                    if (!r.ok) {

                        throw new Error(
                            'mark_alerts_read failed'
                        );

                    }

                    return r.json();

                }
            )
            .then(
                data => {

                    if (
                        data.status !==
                        'ok'
                    ) {

                        return;

                    }


                    const badge =
                        document.getElementById(
                            'adminNotifBadge'
                        );

                    const remaining =
                        data.remaining_unread ||
                        0;


                    if (badge) {

                        badge.textContent =
                            remaining > 0
                                ? (
                                    remaining > 99
                                        ? '99+'
                                        : remaining
                                )
                                : '';

                        badge.style.display =
                            remaining > 0
                                ? 'flex'
                                : 'none';

                    }

                }
            )
            .catch(
                () => {}
            );

        }


        window.toggleAdminNotifPanel =
            function() {

                const panel =
                    document.getElementById(
                        'adminNotifPanel'
                    );

                if (!panel) {
                    return;
                }


                const isOpen =
                    panel.style.display ===
                    'block';


                panel.style.display =
                    isOpen
                        ? 'none'
                        : 'block';


                if (!isOpen) {
                    markAdminNotifsRead();
                }

            };


        window.closeAdminNotifPanel =
            function() {

                const panel =
                    document.getElementById(
                        'adminNotifPanel'
                    );

                if (panel) {
                    panel.style.display =
                        'none';
                }

            };


        function filterTable(
            tbodyId,
            query,
            cols
        ) {

            const q =
                (
                    query ||
                    ''
                ).toLowerCase();


            document
                .querySelectorAll(
                    '#' +
                    tbodyId +
                    ' tr'
                )
                .forEach(
                    row => {

                        const cells =
                            row.querySelectorAll(
                                'td'
                            );


                        const match =
                            q === '' ||
                            [...cells].some(
                                (
                                    td,
                                    i
                                ) =>
                                    cols.includes(
                                        i
                                    ) &&
                                    td.textContent
                                        .toLowerCase()
                                        .includes(
                                            q
                                        )
                            );


                        row.style.display =
                            match
                                ? ''
                                : 'none';

                    }
                );

        }


        async function openEditStudent(
            id
        ) {

            document
                .getElementById(
                    'editStudentId'
                )
                .value =
                id;


            const tRes =
                await fetch(
                    'admin_actions.php?action=get_teachers_list'
                );

            const tJson =
                await tRes.json();


            const tSel =
                document.getElementById(
                    'editStudentTeacher'
                );


            tSel.innerHTML =
                '<option value="">— No Teacher —</option>';


            if (
                tJson.success
            ) {

                tJson.data.forEach(
                    t => {

                        tSel.innerHTML +=
                            `<option value="${t.id}">${t.full_name}</option>`;

                    }
                );

            }


            const res =
                await fetch(
                    `admin_actions.php?action=get_student&id=${id}`
                );


            const json =
                await res.json();


            if (!json.success) {

                showToast(
                    json.message,
                    'error'
                );

                return;

            }


            const s =
                json.data;


            document
                .getElementById(
                    'editStudentFirst'
                )
                .value =
                s.first_name ||
                '';


            document
                .getElementById(
                    'editStudentLast'
                )
                .value =
                s.last_name ||
                '';


            document
                .getElementById(
                    'editStudentGender'
                )
                .value =
                s.gender ||
                'other';


            document
                .getElementById(
                    'editStudentTeacher'
                )
                .value =
                s.teacher_id ||
                '';


            document
                .getElementById(
                    'editStudentADHD'
                )
                .checked =
                !!parseInt(
                    s.condition_adhd
                );


            document
                .getElementById(
                    'editStudentASD'
                )
                .checked =
                !!parseInt(
                    s.condition_autism
                );


            document
                .getElementById(
                    'editStudentGuardian'
                )
                .value =
                s.guardian_name ||
                '';


            document
                .getElementById(
                    'editStudentPhone'
                )
                .value =
                s.guardian_phone ||
                '';


            document
                .getElementById(
                    'editStudentGuardianEmail'
                )
                .value =
                s.guardian_email ||
                '';


            document
                .getElementById(
                    'editStudentNotes'
                )
                .value =
                s.behavioral_notes ||
                '';


            openModal(
                'modalEditStudent'
            );

        }


        async function saveStudent() {

            const btn =
                document.getElementById(
                    'btnSaveStudent'
                );


            btn.disabled =
                true;


            btn.innerHTML =
                'Saving…';


            const json =
                await adminAction(
                    {
                        action:
                            'edit_student',

                        id:
                            document.getElementById(
                                'editStudentId'
                            ).value,

                        first_name:
                            document.getElementById(
                                'editStudentFirst'
                            ).value,

                        last_name:
                            document.getElementById(
                                'editStudentLast'
                            ).value,

                        gender:
                            document.getElementById(
                                'editStudentGender'
                            ).value,

                        teacher_id:
                            document.getElementById(
                                'editStudentTeacher'
                            ).value,

                        condition_adhd:
                            document.getElementById(
                                'editStudentADHD'
                            ).checked
                                ? '1'
                                : '',

                        condition_autism:
                            document.getElementById(
                                'editStudentASD'
                            ).checked
                                ? '1'
                                : '',

                        guardian_name:
                            document.getElementById(
                                'editStudentGuardian'
                            ).value,

                        guardian_phone:
                            document.getElementById(
                                'editStudentPhone'
                            ).value,

                        guardian_email:
                            document.getElementById(
                                'editStudentGuardianEmail'
                            ).value,

                        behavioral_notes:
                            document.getElementById(
                                'editStudentNotes'
                            ).value
                    }
                );


            btn.disabled =
                false;


            btn.innerHTML =
                '<i data-lucide="save"></i> Save Changes';


            if (window.lucide) {
                lucide.createIcons();
            }


            if (json.success) {

                showToast(
                    json.message
                );

                closeModal(
                    'modalEditStudent'
                );


                setTimeout(
                    () =>
                        location.reload(),
                    1000
                );

            } else {

                showToast(
                    json.message,
                    'error'
                );

            }

        }


        function openDeleteStudent(
            id,
            name
        ) {

            document
                .getElementById(
                    'deleteStudentId'
                )
                .value =
                id;


            document
                .getElementById(
                    'deleteStudentName'
                )
                .textContent =
                name;


            openModal(
                'modalDeleteStudent'
            );

        }


        async function confirmDeleteStudent() {

            const json =
                await adminAction(
                    {
                        action:
                            'delete_student',

                        id:
                            document
                                .getElementById(
                                    'deleteStudentId'
                                )
                                .value
                    }
                );


            if (json.success) {

                showToast(
                    json.message
                );

                closeModal(
                    'modalDeleteStudent'
                );


                setTimeout(
                    () =>
                        location.reload(),
                    1000
                );

            } else {

                showToast(
                    json.message,
                    'error'
                );

            }

        }


        async function openEditTeacher(
            id
        ) {

            const res =
                await fetch(
                    `admin_actions.php?action=get_teacher&id=${id}`
                );


            const json =
                await res.json();


            if (!json.success) {

                showToast(
                    json.message,
                    'error'
                );

                return;

            }


            const t =
                json.data;


            document
                .getElementById(
                    'editTeacherId'
                )
                .value =
                t.id;


            document
                .getElementById(
                    'editTeacherName'
                )
                .value =
                t.full_name ||
                '';


            document
                .getElementById(
                    'editTeacherEmail'
                )
                .value =
                t.email ||
                '';


            openModal(
                'modalEditTeacher'
            );

        }


        async function saveTeacher() {

            const json =
                await adminAction(
                    {
                        action:
                            'edit_teacher',

                        id:
                            document
                                .getElementById(
                                    'editTeacherId'
                                )
                                .value,

                        full_name:
                            document
                                .getElementById(
                                    'editTeacherName'
                                )
                                .value,

                        email:
                            document
                                .getElementById(
                                    'editTeacherEmail'
                                )
                                .value
                    }
                );


            if (json.success) {

                showToast(
                    json.message
                );

                closeModal(
                    'modalEditTeacher'
                );


                setTimeout(
                    () =>
                        location.reload(),
                    1000
                );

            } else {

                showToast(
                    json.message,
                    'error'
                );

            }

        }


        function openResetTeacher(
            id,
            name
        ) {

            document
                .getElementById(
                    'resetTeacherId'
                )
                .value =
                id;


            document
                .getElementById(
                    'resetTeacherName'
                )
                .textContent =
                name;


            document
                .getElementById(
                    'resetTeacherPass'
                )
                .value =
                '';


            document
                .getElementById(
                    'resetTeacherPassConfirm'
                )
                .value =
                '';


            openModal(
                'modalResetTeacher'
            );

        }


        async function confirmResetTeacher() {

            const p1 =
                document
                    .getElementById(
                        'resetTeacherPass'
                    )
                    .value;


            const p2 =
                document
                    .getElementById(
                        'resetTeacherPassConfirm'
                    )
                    .value;


            if (
                p1.length < 8
            ) {

                showToast(
                    'Password must be at least 8 characters',
                    'error'
                );

                return;

            }


            if (
                p1 !== p2
            ) {

                showToast(
                    'Passwords do not match',
                    'error'
                );

                return;

            }


            const json =
                await adminAction(
                    {
                        action:
                            'reset_teacher_password',

                        id:
                            document
                                .getElementById(
                                    'resetTeacherId'
                                )
                                .value,

                        new_password:
                            p1
                    }
                );


            if (json.success) {

                showToast(
                    json.message
                );

                closeModal(
                    'modalResetTeacher'
                );

            } else {

                showToast(
                    json.message,
                    'error'
                );

            }

        }


        function openDeleteTeacher(
            id,
            name
        ) {

            document
                .getElementById(
                    'deleteTeacherId'
                )
                .value =
                id;


            document
                .getElementById(
                    'deleteTeacherName'
                )
                .textContent =
                name;


            openModal(
                'modalDeleteTeacher'
            );

        }


        async function confirmDeleteTeacher() {

            const json =
                await adminAction(
                    {
                        action:
                            'delete_teacher',

                        id:
                            document
                                .getElementById(
                                    'deleteTeacherId'
                                )
                                .value
                    }
                );


            if (json.success) {

                showToast(
                    json.message
                );

                closeModal(
                    'modalDeleteTeacher'
                );


                setTimeout(
                    () =>
                        location.reload(),
                    1000
                );

            } else {

                showToast(
                    json.message,
                    'error'
                );

            }

        }


        async function openEditDevice(
            deviceId
        ) {

            document
                .getElementById(
                    'editDeviceId'
                )
                .value =
                deviceId;


            document
                .getElementById(
                    'editDeviceIdDisplay'
                )
                .value =
                deviceId;


            const sRes =
                await fetch(
                    'admin_actions.php?action=get_students_list'
                );


            const sJson =
                await sRes.json();


            const sSel =
                document.getElementById(
                    'editDeviceStudent'
                );


            sSel.innerHTML =
                '<option value="">— Unassigned —</option>';


            if (
                sJson.success
            ) {

                sJson.data.forEach(
                    s => {

                        sSel.innerHTML +=
                            `<option value="${s.id}">${s.full_name}</option>`;

                    }
                );

            }


            const res =
                await fetch(
                    `admin_actions.php?action=get_device&device_id=${encodeURIComponent(deviceId)}`
                );


            const json =
                await res.json();


            if (!json.success) {

                showToast(
                    json.message,
                    'error'
                );

                return;

            }


            const d =
                json.data;


            document
                .getElementById(
                    'editDeviceToyType'
                )
                .value =
                d.toy_type ||
                '';


            document
                .getElementById(
                    'editDeviceStatus'
                )
                .value =
                d.status ||
                'offline';


            document
                .getElementById(
                    'editDeviceStudent'
                )
                .value =
                d.student_id ||
                '';


            document
                .getElementById(
                    'editDeviceFirmware'
                )
                .value =
                d.firmware_ver ||
                '';


            openModal(
                'modalEditDevice'
            );

        }


        async function saveDevice() {

            const json =
                await adminAction(
                    {
                        action:
                            'edit_device',

                        device_id:
                            document
                                .getElementById(
                                    'editDeviceId'
                                )
                                .value,

                        toy_type:
                            document
                                .getElementById(
                                    'editDeviceToyType'
                                )
                                .value,

                        status:
                            document
                                .getElementById(
                                    'editDeviceStatus'
                                )
                                .value,

                        student_id:
                            document
                                .getElementById(
                                    'editDeviceStudent'
                                )
                                .value,

                        firmware_ver:
                            document
                                .getElementById(
                                    'editDeviceFirmware'
                                )
                                .value
                    }
                );


            if (json.success) {

                showToast(
                    json.message
                );

                closeModal(
                    'modalEditDevice'
                );


                setTimeout(
                    () =>
                        location.reload(),
                    1000
                );

            } else {

                showToast(
                    json.message,
                    'error'
                );

            }

        }


        function openDeleteDevice(
            deviceId
        ) {

            const el =
                document.getElementById(
                    'deleteDeviceId'
                );


            el.textContent =
                deviceId;


            el.dataset.id =
                deviceId;


            openModal(
                'modalDeleteDevice'
            );

        }


        async function confirmDeleteDevice() {

            const deviceId =
                document.getElementById(
                    'deleteDeviceId'
                ).dataset.id;


            const json =
                await adminAction(
                    {
                        action:
                            'delete_device',

                        device_id:
                            deviceId
                    }
                );


            if (json.success) {

                showToast(
                    json.message
                );

                closeModal(
                    'modalDeleteDevice'
                );


                setTimeout(
                    () =>
                        location.reload(),
                    1000
                );

            } else {

                showToast(
                    json.message,
                    'error'
                );

            }

        }


        function filterActLog() {

            const status =
                document.getElementById(
                    'actFilterStatus'
                ).value;


            const cat =
                document.getElementById(
                    'actFilterCat'
                ).value;


            const search =
                document.getElementById(
                    'actSearch'
                ).value
                .toLowerCase()
                .trim();


            let n =
                1;


            document
                .querySelectorAll(
                    '#actLogBody tr[id^="actrow-"]'
                )
                .forEach(
                    row => {

                        const ok =
                            (
                                status ===
                                'all' ||
                                row.dataset.status ===
                                status
                            ) &&
                            (
                                cat ===
                                'all' ||
                                row.dataset.cat ===
                                cat
                            ) &&
                            (
                                !search ||
                                row.dataset.name.includes(
                                    search
                                ) ||
                                row.dataset.student.includes(
                                    search
                                )
                            );


                        row.style.display =
                            ok
                                ? ''
                                : 'none';


                        if (ok) {

                            const first =
                                row.querySelector(
                                    'td:first-child'
                                );

                            if (first) {
                                first.textContent =
                                    n++;
                            }

                        }

                    }
                );

        }


        async function adminDeleteActivity(
            id
        ) {

            if (
                !confirm(
                    'Delete this activity entry? This cannot be undone.'
                )
            ) {
                return;
            }


            const json =
                await adminAction(
                    {
                        action:
                            'delete_activity',

                        id:
                            id
                    }
                );


            if (json.success) {

                const row =
                    document.getElementById(
                        'actrow-' + id
                    );


                if (row) {

                    row.style.transition =
                        'opacity .35s, transform .35s';

                    row.style.opacity =
                        '0';

                    row.style.transform =
                        'translateX(20px)';


                    setTimeout(
                        () => {

                            row.remove();

                            filterActLog();

                        },
                        380
                    );

                }


                showToast(
                    json.message ||
                    'Activity deleted'
                );

            } else {

                showToast(
                    json.message ||
                    'Error deleting',
                    'error'
                );

            }

        }


        function exportActCSV() {

            const rows = [

                [
                    '#',
                    'Activity',
                    'Student',
                    'Teacher',
                    'Category',
                    'Status',
                    'Assigned',
                    'Completed'
                ]

            ];


            document
                .querySelectorAll(
                    '#actLogBody tr[id^="actrow-"]:not([style*="display: none"])'
                )
                .forEach(
                    (
                        row,
                        i
                    ) => {

                        const c =
                            row.querySelectorAll(
                                'td'
                            );


                        rows.push(
                            [
                                i + 1,
                                c[1].textContent.trim(),
                                c[2].textContent.trim(),
                                c[3].textContent.trim(),
                                c[4].textContent.trim(),
                                c[5].textContent.trim(),
                                c[6].textContent.trim(),
                                c[7].textContent.trim()
                            ]
                        );

                    }
                );


            const csv =
                rows
                    .map(
                        r =>
                            r
                                .map(
                                    c =>
                                        '"' +
                                        String(c)
                                            .replace(
                                                /"/g,
                                                '""'
                                            ) +
                                        '"'
                                )
                                .join(',')
                    )
                    .join('\n');


            const a =
                document.createElement(
                    'a'
                );


            a.href =
                'data:text/csv;charset=utf-8,' +
                encodeURIComponent(
                    csv
                );


            a.download =
                'activities_log_' +
                new Date()
                    .toISOString()
                    .slice(
                        0,
                        10
                    ) +
                '.csv';


            a.click();

        }


        function chartColors() {

            const dark =
                document.documentElement
                    .getAttribute(
                        'data-theme'
                    ) ===
                'dark';


            return {

                text:
                    dark
                        ? '#a0a79f'
                        : '#687068',

                grid:
                    dark
                        ? 'rgba(255,255,255,.06)'
                        : 'rgba(100,117,101,.10)',

                legend:
                    dark
                        ? '#e0e5df'
                        : '#465049'

            };

        }


        function createAdminDashboardCharts() {

            if (
                typeof Chart ===
                'undefined'
            ) {
                return;
            }


            const bCtx =
                document.getElementById(
                    'adminBehaviorChart'
                );


            if (
                bCtx &&
                !bCtx.dataset.ready
            ) {

                new Chart(
                    bCtx,
                    {
                        type: 'doughnut',

                        data: {

                            labels:
                                BEHAVIOR_LABELS,

                            datasets: [

                                {
                                    data:
                                        BEHAVIOR_DATA,

                                    backgroundColor:
                                        BEHAVIOR_COLORS,

                                    borderWidth:
                                        0,

                                    hoverOffset:
                                        5

                                }

                            ]

                        },

                        options: {

                            responsive:
                                true,

                            maintainAspectRatio:
                                false,

                            cutout:
                                '64%',

                            plugins: {

                                legend: {

                                    position:
                                        'bottom',

                                    labels: {

                                        color:
                                            chartColors()
                                                .legend,

                                        padding:
                                            14,

                                        boxWidth:
                                            9,

                                        boxHeight:
                                            9,

                                        font: {
                                            size: 9
                                        }

                                    }

                                }

                            }

                        }

                    }
                );


                bCtx.dataset.ready =
                    '1';

            }


            const wCtx =
                document.getElementById(
                    'adminWeeklyChart'
                );


            if (
                wCtx &&
                !wCtx.dataset.ready
            ) {

                const colors =
                    chartColors();


                new Chart(
                    wCtx,
                    {
                        type: 'line',

                        data: {

                            labels:
                                WEEKLY_LABELS.length
                                    ? WEEKLY_LABELS
                                    : [
                                        'Mon',
                                        'Tue',
                                        'Wed',
                                        'Thu',
                                        'Fri',
                                        'Sat',
                                        'Sun'
                                    ],

                            datasets: [

                                {
                                    label:
                                        'Positive Behaviour %',

                                    data:
                                        WEEKLY_DATA,

                                    borderColor:
                                        '#718875',

                                    backgroundColor:
                                        'rgba(113,136,117,.12)',

                                    fill:
                                        true,

                                    tension:
                                        .38,

                                    pointRadius:
                                        3,

                                    pointHoverRadius:
                                        5,

                                    pointBackgroundColor:
                                        '#718875',

                                    pointBorderWidth:
                                        0

                                }

                            ]

                        },

                        options: {

                            responsive:
                                true,

                            maintainAspectRatio:
                                false,

                            scales: {

                                y: {

                                    min:
                                        0,

                                    max:
                                        100,

                                    ticks: {

                                        color:
                                            colors.text,

                                        callback:
                                            v =>
                                                v + '%',

                                        font: {
                                            size: 9
                                        }

                                    },

                                    grid: {
                                        color:
                                            colors.grid
                                    }

                                },

                                x: {

                                    ticks: {

                                        color:
                                            colors.text,

                                        font: {
                                            size: 9
                                        }

                                    },

                                    grid: {
                                        color:
                                            colors.grid
                                    }

                                }

                            },

                            plugins: {

                                legend: {

                                    display:
                                        false

                                }

                            }

                        }

                    }
                );


                wCtx.dataset.ready =
                    '1';

            }

        }


        function initAnalyticsCharts() {

            if (
                typeof Chart ===
                'undefined'
            ) {
                return;
            }


            const colors =
                chartColors();


            const abCtx =
                document.getElementById(
                    'analyticsBehaviorChart'
                );


            if (
                abCtx &&
                !abCtx.dataset.ready
            ) {

                new Chart(
                    abCtx,
                    {
                        type: 'polarArea',

                        data: {

                            labels: [
                                'Calm',
                                'Focused Play',
                                'Self-Regulation',
                                'Agitation',
                                'Aggressive'
                            ],

                            datasets: [

                                {
                                    data:
                                        DB_BEHAVIOR,

                                    backgroundColor: [
                                        'rgba(113,136,117,.7)',
                                        'rgba(135,147,111,.7)',
                                        'rgba(120,141,131,.7)',
                                        'rgba(154,128,101,.7)',
                                        'rgba(139,104,100,.7)'
                                    ],

                                    borderColor:
                                        'rgba(255,255,255,.18)',

                                    borderWidth:
                                        1

                                }

                            ]

                        },

                        options: {

                            responsive:
                                true,

                            maintainAspectRatio:
                                false,

                            scales: {

                                r: {

                                    grid: {
                                        color:
                                            colors.grid
                                    },

                                    ticks: {
                                        color:
                                            colors.text
                                    }

                                }

                            },

                            plugins: {

                                legend: {

                                    position:
                                        'bottom',

                                    labels: {

                                        color:
                                            colors.legend,

                                        padding:
                                            12,

                                        boxWidth:
                                            9,

                                        font: {
                                            size: 9
                                        }

                                    }

                                }

                            }

                        }

                    }
                );


                abCtx.dataset.ready =
                    '1';

            }


            const aaCtx =
                document.getElementById(
                    'analyticsAlertChart'
                );


            if (
                aaCtx &&
                !aaCtx.dataset.ready
            ) {

                new Chart(
                    aaCtx,
                    {
                        type: 'doughnut',

                        data: {

                            labels: [
                                'Low',
                                'Medium',
                                'High'
                            ],

                            datasets: [

                                {
                                    data:
                                        DB_ALERT_SEV,

                                    backgroundColor: [
                                        '#718875',
                                        '#9a8065',
                                        '#8b6864'
                                    ],

                                    borderWidth:
                                        0

                                }

                            ]

                        },

                        options: {

                            responsive:
                                true,

                            maintainAspectRatio:
                                false,

                            cutout:
                                '60%',

                            plugins: {

                                legend: {

                                    position:
                                        'bottom',

                                    labels: {

                                        color:
                                            colors.legend,

                                        padding:
                                            12,

                                        boxWidth:
                                            9,

                                        font: {
                                            size: 9
                                        }

                                    }

                                }

                            }

                        }

                    }
                );


                aaCtx.dataset.ready =
                    '1';

            }


            const atCtx =
                document.getElementById(
                    'analyticsTeacherChart'
                );


            if (
                atCtx &&
                ANAL_TEACHER_LABELS.length &&
                !atCtx.dataset.ready
            ) {

                new Chart(
                    atCtx,
                    {
                        type: 'bar',

                        data: {

                            labels:
                                ANAL_TEACHER_LABELS,

                            datasets: [

                                {
                                    label:
                                        'Positive Behaviour %',

                                    data:
                                        ANAL_TEACHER_POS,

                                    backgroundColor:
                                        '#718875',

                                    borderRadius:
                                        5,

                                    borderSkipped:
                                        false

                                }

                            ]

                        },

                        options: {

                            responsive:
                                true,

                            maintainAspectRatio:
                                false,

                            scales: {

                                x: {

                                    ticks: {
                                        color:
                                            colors.text,

                                        font: {
                                            size: 9
                                        }

                                    },

                                    grid: {
                                        display:
                                            false
                                    }

                                },

                                y: {

                                    min:
                                        0,

                                    max:
                                        100,

                                    ticks: {

                                        color:
                                            colors.text,

                                        callback:
                                            v =>
                                                v + '%',

                                        font: {
                                            size: 9
                                        }

                                    },

                                    grid: {
                                        color:
                                            colors.grid
                                    }

                                }

                            },

                            plugins: {

                                legend: {
                                    display:
                                        false
                                }

                            }

                        }

                    }
                );


                atCtx.dataset.ready =
                    '1';

            }


            const tCtx =
                document.getElementById(
                    'analyticsTrendChart'
                );


            if (
                tCtx &&
                TREND_LABELS.length &&
                !tCtx.dataset.ready
            ) {

                new Chart(
                    tCtx,
                    {
                        type: 'line',

                        data: {

                            labels:
                                TREND_LABELS,

                            datasets: [

                                {
                                    label:
                                        'Incidents',

                                    data:
                                        TREND_INCIDENTS,

                                    borderColor:
                                        '#9a8065',

                                    backgroundColor:
                                        'rgba(154,128,101,.12)',

                                    fill:
                                        true,

                                    tension:
                                        .38,

                                    pointRadius:
                                        2.5,

                                    pointBackgroundColor:
                                        '#9a8065',

                                    pointBorderWidth:
                                        0

                                }

                            ]

                        },

                        options: {

                            responsive:
                                true,

                            maintainAspectRatio:
                                false,

                            scales: {

                                x: {

                                    ticks: {

                                        color:
                                            colors.text,

                                        font: {
                                            size: 8
                                        }

                                    },

                                    grid: {
                                        color:
                                            colors.grid
                                    }

                                },

                                y: {

                                    beginAtZero:
                                        true,

                                    ticks: {

                                        color:
                                            colors.text,

                                        font: {
                                            size: 8
                                        }

                                    },

                                    grid: {
                                        color:
                                            colors.grid
                                    }

                                }

                            },

                            plugins: {

                                legend: {

                                    labels: {

                                        color:
                                            colors.legend,

                                        font: {
                                            size: 9
                                        }

                                    }

                                }

                            }

                        }

                    }
                );


                tCtx.dataset.ready =
                    '1';

            }

        }


        function refreshChartTheme() {

            if (
                typeof Chart ===
                'undefined'
            ) {
                return;
            }


            const c =
                chartColors();


            Object
                .values(
                    Chart.instances
                )
                .forEach(
                    chart => {

                        if (!chart) {
                            return;
                        }


                        const scales =
                            chart.options
                                .scales ||
                            {};


                        ['x','y','r']
                            .forEach(
                                axis => {

                                    if (
                                        !scales[axis]
                                    ) {
                                        return;
                                    }


                                    if (
                                        scales[axis]
                                            .ticks
                                    ) {

                                        scales[axis]
                                            .ticks
                                            .color =
                                            c.text;

                                    }


                                    if (
                                        scales[axis]
                                            .grid
                                    ) {

                                        scales[axis]
                                            .grid
                                            .color =
                                            c.grid;

                                    }

                                }
                            );


                        if (
                            chart.options
                                .plugins
                                ?.legend
                                ?.labels
                        ) {

                            chart.options
                                .plugins
                                .legend
                                .labels
                                .color =
                                c.legend;

                        }


                        chart.update(
                            'none'
                        );

                    }
                );

        }


        function applyAdminTheme(
            theme
        ) {

            document.documentElement
                .setAttribute(
                    'data-theme',
                    theme
                );


            document.documentElement
                .classList
                .toggle(
                    'dark',
                    theme === 'dark'
                );


            localStorage.setItem(
                'sc_theme',
                theme
            );


            const btn =
                document.getElementById(
                    'themeToggleBtn'
                );


            if (!btn) {
                return;
            }


            btn.innerHTML =
                theme === 'dark'
                    ? '<i data-lucide="sun"></i>'
                    : '<i data-lucide="moon"></i>';


            btn.title =
                theme === 'dark'
                    ? 'Switch to Light Mode'
                    : 'Switch to Dark Mode';


            if (window.lucide) {
                lucide.createIcons();
            }


            refreshChartTheme();

        }


        document.addEventListener(
            'DOMContentLoaded',
            () => {

                document
                    .querySelectorAll(
                        '.sidebar-link[data-section]'
                    )
                    .forEach(
                        btn => {

                            btn.addEventListener(
                                'click',
                                () => {

                                    showSection(
                                        btn.dataset.section
                                    );

                                }
                            );

                        }
                    );


                document
                    .querySelectorAll(
                        '[data-teacher]'
                    )
                    .forEach(
                        el => {

                            el.addEventListener(
                                'click',
                                () =>
                                    goTeacher(
                                        el.dataset.teacher
                                    )
                            );

                        }
                    );


                document
                    .getElementById(
                        'btnLogout'
                    )
                    ?.addEventListener(
                        'click',
                        () => {

                            if (
                                confirm(
                                    'Are you sure you want to logout?'
                                )
                            ) {

                                window.location.href =
                                    'admin_logout.php';

                            }

                        }
                    );


                document
                    .getElementById(
                        'mobileAdminMenuBtn'
                    )
                    ?.addEventListener(
                        'click',
                        openMobileAdminMenu
                    );


                document
                    .getElementById(
                        'mobileLogoutButton'
                    )
                    ?.addEventListener(
                        'click',
                        () => {

                            if (
                                confirm(
                                    'Are you sure you want to logout?'
                                )
                            ) {

                                window.location.href =
                                    'admin_logout.php';

                            }

                        }
                    );


                document
                    .querySelectorAll(
                        '[data-mobile-section]'
                    )
                    .forEach(
                        btn => {

                            btn.addEventListener(
                                'click',
                                () => {

                                    showSection(
                                        btn.dataset.mobileSection
                                    );

                                    document
                                        .querySelectorAll(
                                            '[data-mobile-section]'
                                        )
                                        .forEach(
                                            x =>
                                                x.classList.remove(
                                                    'active'
                                                )
                                        );

                                    btn.classList.add(
                                        'active'
                                    );

                                }
                            );

                        }
                    );


                document
                    .querySelectorAll(
                        '[data-mobile-teacher]'
                    )
                    .forEach(
                        btn => {

                            btn.addEventListener(
                                'click',
                                () =>
                                    goTeacher(
                                        btn.dataset.mobileTeacher
                                    )
                            );

                        }
                    );


                document
                    .addEventListener(
                        'keydown',
                        e => {

                            if (
                                e.key ===
                                'Escape'
                            ) {

                                closeMobileAdminMenu();

                                document
                                    .querySelectorAll(
                                        '.modal-overlay.open'
                                    )
                                    .forEach(
                                        modal =>
                                            modal.classList.remove(
                                                'open'
                                            )
                                    );

                                closeAdminNotifPanel();

                            }

                        }
                    );


                document
                    .addEventListener(
                        'click',
                        e => {

                            const btn =
                                document.getElementById(
                                    'adminNotifBtn'
                                );

                            const panel =
                                document.getElementById(
                                    'adminNotifPanel'
                                );

                            if (
                                panel &&
                                btn &&
                                panel.style.display ===
                                    'block'
                            ) {

                                if (
                                    !panel.contains(
                                        e.target
                                    ) &&
                                    !btn.contains(
                                        e.target
                                    )
                                ) {

                                    panel.style.display =
                                        'none';

                                }

                            }

                        }
                    );


                const currentTheme =
                    localStorage.getItem(
                        'sc_theme'
                    ) ||
                    'light';


                applyAdminTheme(
                    currentTheme
                );


                document
                    .getElementById(
                        'themeToggleBtn'
                    )
                    ?.addEventListener(
                        'click',
                        () => {

                            const current =
                                localStorage.getItem(
                                    'sc_theme'
                                ) ||
                                'light';

                            applyAdminTheme(
                                current === 'dark'
                                    ? 'light'
                                    : 'dark'
                            );

                        }
                    );


                createAdminDashboardCharts();


                if (window.lucide) {
                    lucide.createIcons();
                }


                refreshBadge();


                setInterval(
                    refreshBadge,
                    20000
                );

            }
        );


        async function refreshBadge() {

            try {

                const res =
                    await fetch(
                        '../api/get_device_data.php?scope=alerts'
                    );


                const json =
                    await res.json();


                if (
                    json.status ===
                    'ok'
                ) {

                    const badge =
                        document.getElementById(
                            'adminNotifBadge'
                        );


                    if (badge) {

                        badge.textContent =
                            json.unread > 99
                                ? '99+'
                                : json.unread;


                        badge.style.display =
                            json.unread > 0
                                ? 'flex'
                                : 'none';

                    }

                }

            } catch (e) {}

        }

    </script>


    <script>

        function filterActivities() {

            const q =
                (
                    document.getElementById(
                        'actSearch'
                    )?.value ||
                    ''
                )
                .toLowerCase();


            const status =
                (
                    document.getElementById(
                        'actStatusFilter'
                    )?.value ||
                    ''
                );


            const cat =
                (
                    document.getElementById(
                        'actCatFilter'
                    )?.value ||
                    ''
                );


            document
                .querySelectorAll(
                    '#actTbody tr'
                )
                .forEach(
                    row => {

                        const rowStatus =
                            (
                                row.dataset.status ||
                                ''
                            );


                        const rowCat =
                            (
                                row.dataset.cat ||
                                ''
                            );


                        const rowText =
                            (
                                row.dataset.search ||
                                row.textContent
                            )
                            .toLowerCase();


                        const match =
                            (!q ||
                                rowText.includes(
                                    q
                                )) &&
                            (!status ||
                                rowStatus ===
                                    status) &&
                            (!cat ||
                                rowCat ===
                                    cat);


                        row.style.display =
                            match
                                ? ''
                                : 'none';

                    }
                );

        }


        document.addEventListener(
            'DOMContentLoaded',
            () => {

                const status =
                    document.getElementById(
                        'actStatusFilter'
                    );


                const cat =
                    document.getElementById(
                        'actCatFilter'
                    );


                if (status) {
                    status.addEventListener(
                        'change',
                        filterActivities
                    );
                }


                if (cat) {
                    cat.addEventListener(
                        'change',
                        filterActivities
                    );
                }

            }
        );

    </script>



    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('.data-table').forEach(table => {
                const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
                table.querySelectorAll('tbody tr').forEach(row => {
                    Array.from(row.children).forEach((cell, index) => {
                        if (cell.tagName !== 'TD' || cell.hasAttribute('colspan')) return;
                        if (headers[index]) cell.setAttribute('data-label', headers[index]);
                    });
                });
            });
        });
    </script>

</body>
</html>