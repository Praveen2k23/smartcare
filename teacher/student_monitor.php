<?php
session_start();
if (empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    header('Location: teacher_login.php');
    exit;
}

require_once '../config/db.php';
$db = getDB();

$teacherId = (int)($_SESSION['teacher_id'] ?? 0);
$isAdmin   = !empty($_SESSION['admin_id']);

// Discover columns 
$colRes  = $db->query("SHOW COLUMNS FROM students");
$allCols = [];
while ($row = $colRes->fetch_assoc()) $allCols[] = strtolower($row['Field']);

$condCol = null;
foreach (['condition','conditions','diagnosis','disorder','medical_condition'] as $c)
    if (in_array($c, $allCols)) { $condCol = $c; break; }

$teacherCol = null;
foreach (['teacher_id','assigned_teacher_id','teacherId'] as $c)
    if (in_array($c, $allCols)) { $teacherCol = $c; break; }

$dobCol = null;
foreach (['date_of_birth','dob','birth_date','birthdate'] as $c)
    if (in_array($c, $allCols)) { $dobCol = $c; break; }

$devColRes = $db->query("SHOW COLUMNS FROM devices");
$devCols   = [];
while ($row = $devColRes->fetch_assoc()) $devCols[] = strtolower($row['Field']);
$hasDeviceStudentId = in_array('student_id', $devCols);
$hasDeviceStatus    = in_array('status', $devCols);

$hasAdhdCol   = in_array('condition_adhd',  $allCols);
$hasAutismCol = in_array('condition_autism', $allCols);

// ── Build SELECT ────
$selectParts = ['s.id', 's.first_name', 's.last_name', 's.gender'];
if ($dobCol)       $selectParts[] = "s.{$dobCol} AS date_of_birth";
if ($condCol)      $selectParts[] = "s.{$condCol} AS condition_val";
if ($hasAdhdCol)   $selectParts[] = 's.condition_adhd';
if ($hasAutismCol) $selectParts[] = 's.condition_autism';
$hasDeviceConn = in_array('is_connected', $devCols);
if ($hasDeviceStudentId) {
    $selectParts[] = 'd.device_id';
    if ($hasDeviceStatus) $selectParts[] = 'd.status AS device_status';
    if ($hasDeviceConn)   $selectParts[] = 'd.is_connected AS device_is_connected';
}
$selectSQL = implode(",\n               ", $selectParts);
$joinSQL   = $hasDeviceStudentId ? "LEFT JOIN devices d ON d.student_id = s.id" : "";

if ($isAdmin) {
    $stmt = $db->prepare("SELECT {$selectSQL} FROM students s {$joinSQL} ORDER BY s.first_name, s.last_name");
    $stmt->execute();
} elseif ($teacherCol) {
    $stmt = $db->prepare("SELECT {$selectSQL} FROM students s {$joinSQL} WHERE s.{$teacherCol} = ? ORDER BY s.first_name, s.last_name");
    $stmt->bind_param('i', $teacherId);
    $stmt->execute();
} else {
    $stmt = $db->prepare("SELECT {$selectSQL} FROM students s {$joinSQL} ORDER BY s.first_name, s.last_name");
    $stmt->execute();
}
$allStudents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Enrich students
$palette = ['#aaaaaa','#aaaaaa','#06b6d4','#f97316','#10b981','#ec4899','#f59e0b','#3b82f6'];

foreach ($allStudents as $idx => &$s) {
    $sid = (int)$s['id'];
    $s['name']     = trim($s['first_name'] . ' ' . $s['last_name']);
    $s['initials'] = strtoupper(substr($s['first_name'],0,1) . substr($s['last_name'],0,1));
    $s['color']    = $palette[$idx % count($palette)];

    $dob = $s['date_of_birth'] ?? null;
    $s['age'] = ($dob && $dob !== '0000-00-00')
        ? (int)date_diff(new DateTime($dob), new DateTime())->y : '?';

    if (!empty($s['condition_val'])) {
        $s['condition_display'] = ucwords(str_replace([',','_'], [', ',' '], $s['condition_val']));
    } else {
        $parts = [];
        if (!empty($s['condition_adhd']))  $parts[] = 'ADHD';
        if (!empty($s['condition_autism'])) $parts[] = 'Autism';
        $s['condition_display'] = $parts ? implode(' + ', $parts) : 'N/A';
        $s['condition_val'] = strtolower(implode(',', $parts));
    }

    // FIX: is_connected (set only when the teacher clicks Connect) is the
    // real gate — status alone can say 'active'/'online' purely from ESP32
    // heartbeats and must not be trusted on its own to show live data.
    $isConn = !empty($s['device_is_connected']);
    $s['status'] = $isConn ? 'active' : 'inactive';

    // Sensor readings today
    $r = $db->prepare("SELECT behavior, COUNT(*) AS cnt FROM sensor_readings WHERE student_id = ? AND DATE(recorded_at) = CURDATE() GROUP BY behavior");
    $r->bind_param('i', $sid); $r->execute();
    $bRows = $r->get_result()->fetch_all(MYSQLI_ASSOC); $r->close();

    $total = array_sum(array_column($bRows,'cnt'));
    $pos = $focused = 0;
    foreach ($bRows as $row) {
        if (in_array($row['behavior'],['calm','focused_play','self_regulation'])) $pos += $row['cnt'];
        if ($row['behavior'] === 'focused_play') $focused += $row['cnt'];
    }
    $s['activity'] = $total   > 0 ? round($total/60,1).'h'       : '0h';
    $s['positive'] = $total   > 0 ? round($pos/$total*100).'%'   : '—';
    // Focus: count/60 = minutes, display in minutes or hours
    if ($focused === 0) {
        $s['focus'] = '0m';
    } elseif ($focused < 60) {
        $s['focus'] = $focused . 'm';
    } else {
        $s['focus'] = round($focused/60, 1) . 'h';
    }

    $r = $db->prepare("SELECT COUNT(*) AS cnt FROM alerts WHERE student_id = ? AND DATE(created_at) = CURDATE()");
    $r->bind_param('i', $sid); $r->execute();
    $s['alerts'] = (int)$r->get_result()->fetch_assoc()['cnt'];
    $r->close();
}
unset($s);

// Filter counts 
$cntTotal  = count($allStudents);
$cntActive = count(array_filter($allStudents, fn($s) => $s['status']==='active'));
$cntAdhd   = count(array_filter($allStudents, fn($s) =>
    str_contains(strtolower($s['condition_val'] ?? ''), 'adhd') || !empty($s['condition_adhd'])));
$cntAutism = count(array_filter($allStudents, fn($s) =>
    str_contains(strtolower($s['condition_val'] ?? ''), 'autism') || !empty($s['condition_autism'])));

// Badge count 
$badgeCount = 0;
if ($teacherId) {
    $rBadge = $db->prepare('SELECT COUNT(*) AS cnt FROM alerts a JOIN students s ON s.id=a.student_id WHERE s.teacher_id=? AND DATE(a.created_at)=CURDATE()');
    $rBadge->bind_param('i', $teacherId); $rBadge->execute();
    $badgeCount = (int)($rBadge->get_result()->fetch_assoc()['cnt'] ?? 0);
    $rBadge->close();
}

// Selected student detai
$selected = $selBehaviors = $selAlerts = [];
$selWeekly = ['labels'=>[],'data'=>[]];

if (isset($_GET['student'])) {
    $selId = (int)$_GET['student'];
    foreach ($allStudents as $s) {
        if ((int)$s['id'] === $selId) { $selected = $s; break; }
    }

    if ($selected) {
        // Behaviour distribution today
        $r = $db->prepare("SELECT behavior, COUNT(*) AS cnt FROM sensor_readings WHERE student_id = ? AND DATE(recorded_at) = CURDATE() GROUP BY behavior");
        $r->bind_param('i',$selId); $r->execute();
        $bRows  = $r->get_result()->fetch_all(MYSQLI_ASSOC); $r->close();
        $bTotal = array_sum(array_column($bRows,'cnt'));

        foreach ([
            'calm'            => ['label'=>'Calm',           'color'=>'#6699cc','icon'=>'cloud'],
            'focused_play'    => ['label'=>'Focused Play',   'color'=>'#aaaaaa','icon'=>'target'],
            'self_regulation' => ['label'=>'Self-Regulation','color'=>'#06b6d4','icon'=>'scale'],
            'agitation'       => ['label'=>'Agitation',      'color'=>'#f97316','icon'=>'circle-alert'],
            'aggressive'      => ['label'=>'Aggressive',     'color'=>'#dc2626','icon'=>'zap'],
        ] as $key => $meta) {
            $cnt = 0;
            foreach ($bRows as $row) if ($row['behavior'] === $key) $cnt = (int)$row['cnt'];
            $pct = $bTotal > 0 ? round($cnt/$bTotal*100) : 0;
            $selBehaviors[] = array_merge($meta, ['pct'=>$pct,
                'time' => $cnt >= 60 ? floor($cnt/60).'h '.($cnt%60).'m' : $cnt.'m']);
        }

        // Recent alerts
        $r = $db->prepare("SELECT message,created_at FROM alerts WHERE student_id=? ORDER BY created_at DESC LIMIT 5");
        $r->bind_param('i',$selId); $r->execute();
        $selAlerts = $r->get_result()->fetch_all(MYSQLI_ASSOC); $r->close();

        // Weekly trend
        $r = $db->prepare("
            SELECT DATE(recorded_at) AS day, COUNT(*) AS total,
                   SUM(behavior IN ('calm','focused_play','self_regulation')) AS pos
            FROM   sensor_readings
            WHERE  student_id=? AND recorded_at>=CURDATE()-INTERVAL 6 DAY
            GROUP BY DATE(recorded_at) ORDER BY day ASC
        ");
        $r->bind_param('i',$selId); $r->execute();
        foreach ($r->get_result()->fetch_all(MYSQLI_ASSOC) as $wr) {
            $selWeekly['labels'][] = date('D', strtotime($wr['day']));
            $selWeekly['data'][]   = $wr['total']>0 ? round($wr['pos']/$wr['total']*100,1) : 0;
        }
        $r->close();
    }
}
$db->close();

function timeAgo(string $dt): string {
    $d = time() - strtotime($dt);
    if ($d < 60)    return 'Just now';
    if ($d < 3600)  return floor($d/60).'m ago';
    if ($d < 86400) return floor($d/3600).'h ago';
    return date('M d', strtotime($dt));
}
function alertCss(string $msg): string {
    $m = strtolower($msg);
    if (str_contains($m,'aggress')) return 'danger';
    if (str_contains($m,'focus') || str_contains($m,'achiev')) return 'success';
    return 'warning';
}
function alertIcon(string $msg): string {
    $m = strtolower($msg);
    if (str_contains($m,'aggress'))  return 'circle-alert';
    if (str_contains($m,'agitat'))   return 'triangle-alert';
    if (str_contains($m,'battery'))  return 'battery-low';
    if (str_contains($m,'offline'))  return 'wifi';
    if (str_contains($m,'focus') || str_contains($m,'achiev')) return 'circle-check';
    return 'bell';
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Monitor Students — SMART CARE</title>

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

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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

        .monitor-shell {
            width: 100%;
            max-width: 1320px;
            margin: 0 auto;
            padding: 24px 22px 48px;
        }

        .font-display {
            font-family: 'Manrope', sans-serif;
        }

        .page-intro {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 24px;
            margin-bottom: 20px;
        }

        .page-kicker {
            margin: 0 0 7px;
            color: #647565;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .18em;
            text-transform: uppercase;
        }

        html.dark .page-kicker {
            color: #91a493;
        }

        .page-title {
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 40px;
            font-weight: 800;
            line-height: 1.04;
            letter-spacing: -.055em;
        }

        html.dark .page-title {
            color: #fff;
        }

        .page-subtitle {
            max-width: 620px;
            margin: 10px 0 0;
            color: #70756f;
            font-size: 13px;
            line-height: 1.7;
        }

        html.dark .page-subtitle {
            color: #909890;
        }

        .section-card {
            border: 1px solid #dedfd9;
            border-radius: 18px;
            background: #fff;
        }

        html.dark .section-card {
            border-color: #2d322d;
            background: #191c19;
        }

        .search-section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 18px 20px;
            border-bottom: 1px solid #dedfd9;
        }

        html.dark .search-section-head {
            border-color: #2d322d;
        }

        .section-heading {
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

        html.dark .section-heading {
            color: #fff;
        }

        .section-heading svg {
            width: 16px;
            height: 16px;
            color: #647565;
        }

        html.dark .section-heading svg {
            color: #91a493;
        }

        .filter-actions {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px;
        }

        .action-btn-sm {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 34px;
            padding: 7px 11px;
            border: 1px solid #dedfd9;
            border-radius: 9px;
            background: #f6f6f3;
            color: #70756f;
            font-family: 'Inter', sans-serif;
            font-size: 10px;
            font-weight: 600;
            cursor: pointer;
            transition:
                border-color .18s ease,
                background .18s ease,
                color .18s ease;
        }

        .action-btn-sm svg {
            width: 13px;
            height: 13px;
        }

        .action-btn-sm:hover {
            border-color: #bcc2ba;
            color: #171918;
        }

        .action-btn-sm.active {
            border-color: #171918;
            background: #171918;
            color: #fff;
        }

        html.dark .action-btn-sm {
            border-color: #2d322d;
            background: #111311;
            color: #7f877f;
        }

        html.dark .action-btn-sm:hover {
            border-color: #454b45;
            color: #fff;
        }

        html.dark .action-btn-sm.active {
            border-color: #fff;
            background: #fff;
            color: #171918;
        }

        .search-area {
            padding: 15px 20px 20px;
        }

        .search-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
            height: 47px;
            border: 1px solid #dedfd9;
            border-radius: 12px;
            background: #f6f6f3;
        }

        html.dark .search-wrapper {
            border-color: #2d322d;
            background: #111311;
        }

        .search-icon {
            position: absolute;
            left: 15px;
            width: 16px;
            height: 16px;
            color: #8c948d;
            pointer-events: none;
        }

        .search-input {
            width: 100%;
            height: 100%;
            border: 0;
            outline: 0;
            padding: 0 44px 0 44px;
            background: transparent;
            color: #171918;
            font-family: 'Inter', sans-serif;
            font-size: 12px;
        }

        .search-input::placeholder {
            color: #9aa09a;
        }

        html.dark .search-input {
            color: #fff;
        }

        .clear-search {
            position: absolute;
            right: 8px;
            width: 31px;
            height: 31px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: #70756f;
            cursor: pointer;
        }

        .clear-search:hover {
            background: #e9ebe6;
            color: #171918;
        }

        html.dark .clear-search:hover {
            background: #222722;
            color: #fff;
        }

        .students-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            padding: 0 20px 20px;
        }

        .student-card {
            min-width: 0;
            overflow: hidden;
            border: 1px solid #dedfd9;
            border-radius: 16px;
            background: #fff;
            cursor: pointer;
            transition:
                transform .18s ease,
                border-color .18s ease,
                box-shadow .18s ease;
        }

        .student-card:hover {
            transform: translateY(-2px);
            border-color: #c5cac3;
            box-shadow: 0 8px 24px rgba(0,0,0,.045);
        }

        html.dark .student-card {
            border-color: #2d322d;
            background: #191c19;
        }

        html.dark .student-card:hover {
            border-color: #454b45;
            box-shadow: none;
        }

        .student-card-header {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 17px;
            border-bottom: 1px solid #e7e9e4;
        }

        html.dark .student-card-header {
            border-color: #252a25;
        }

        .student-card-avatar {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border-radius: 11px;
            background: #171918;
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: 12px;
            font-weight: 800;
        }

        html.dark .student-card-avatar {
            background: #fff;
            color: #171918;
        }

        .student-card-info {
            min-width: 0;
        }

        .student-card-info h3 {
            margin: 1px 0 0;
            overflow: hidden;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 14px;
            font-weight: 700;
            letter-spacing: -.02em;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark .student-card-info h3 {
            color: #fff;
        }

        .student-card-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            margin-top: 7px;
        }

        .meta-tag {
            display: inline-flex;
            align-items: center;
            max-width: 100%;
            padding: 4px 7px;
            border-radius: 7px;
            background: #f2f3ef;
            color: #7d857e;
            font-size: 9px;
            font-weight: 600;
        }

        html.dark .meta-tag {
            background: #111311;
            color: #7f877f;
        }

        .student-card-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 6px;
            padding: 12px 17px;
        }

        .mini-stat-card {
            padding: 10px;
            border: 1px solid #e5e8e3;
            border-radius: 10px;
            background: #fafaf8;
        }

        html.dark .mini-stat-card {
            border-color: #252a25;
            background: #111311;
        }

        .mini-stat-value {
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 16px;
            font-weight: 800;
            letter-spacing: -.03em;
        }

        html.dark .mini-stat-value {
            color: #fff;
        }

        .mini-stat-label {
            margin-top: 3px;
            color: #929991;
            font-size: 8px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .06em;
        }

        .student-card-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 11px 17px;
            border-top: 1px solid #e7e9e4;
            background: #fafaf8;
        }

        html.dark .student-card-footer {
            border-color: #252a25;
            background: #111311;
        }

        .student-status-indicator {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: #70756f;
            font-size: 9px;
            font-weight: 600;
        }

        html.dark .student-status-indicator {
            color: #8e968e;
        }

        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
        }

        .status-dot.active {
            background: #647565;
        }

        .status-dot.inactive {
            background: #9b706e;
        }

        .view-btn {
            padding: 7px 10px;
            border: 1px solid #dedfd9;
            border-radius: 8px;
            background: #fff;
            color: #171918;
            font-family: 'Inter', sans-serif;
            font-size: 9px;
            font-weight: 600;
            cursor: pointer;
        }

        .view-btn:hover {
            background: #f1f2ee;
        }

        html.dark .view-btn {
            border-color: #2d322d;
            background: #191c19;
            color: #fff;
        }

        html.dark .view-btn:hover {
            background: #222722;
        }

        .empty-box {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 220px;
            margin: 0 20px 20px;
            border: 1px dashed #cfd3cc;
            border-radius: 14px;
            background: #fafaf8;
            color: #8d958e;
            text-align: center;
        }

        html.dark .empty-box {
            border-color: #353b35;
            background: #111311;
            color: #747c74;
        }

        .empty-box svg {
            width: 28px;
            height: 28px;
            margin-bottom: 10px;
        }

        .empty-box p {
            margin: 0;
            font-size: 12px;
        }

        .no-results {
            display: none;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            min-height: 220px;
            padding: 20px;
            color: #7f877f;
            text-align: center;
        }

        .no-results svg {
            width: 28px;
            height: 28px;
            margin-bottom: 10px;
        }

        .no-results h3 {
            margin: 0;
            color: #171918;
            font-size: 13px;
            font-weight: 700;
        }

        html.dark .no-results h3 {
            color: #fff;
        }

        .no-results p {
            margin: 5px 0 0;
            font-size: 10px;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 16px;
            padding: 8px 11px;
            border: 1px solid #dedfd9;
            border-radius: 9px;
            background: #fff;
            color: #70756f;
            text-decoration: none;
            font-size: 10px;
            font-weight: 600;
        }

        .back-btn:hover {
            border-color: #bfc5be;
            color: #171918;
        }

        html.dark .back-btn {
            border-color: #2d322d;
            background: #191c19;
            color: #858d85;
        }

        html.dark .back-btn:hover {
            border-color: #454b45;
            color: #fff;
        }

        .profile-card-inner {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr);
            gap: 20px;
            padding: 21px;
        }

        .profile-left {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .profile-avatar-large {
            width: 66px;
            height: 66px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border-radius: 16px;
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: 20px;
            font-weight: 800;
        }

        .profile-info {
            min-width: 0;
        }

        .profile-info h2 {
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 22px;
            font-weight: 800;
            letter-spacing: -.04em;
        }

        html.dark .profile-info h2 {
            color: #fff;
        }

        .profile-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 6px 12px;
            margin-top: 8px;
        }

        .profile-meta span {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #7e867f;
            font-size: 9px;
        }

        .profile-meta svg {
            width: 12px;
            height: 12px;
            color: #647565;
        }

        html.dark .profile-meta svg {
            color: #91a493;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 10px;
            padding: 5px 8px;
            border-radius: 7px;
            font-size: 9px;
            font-weight: 700;
        }

        .status-badge.active {
            border: 1px solid #d7dfd7;
            background: #eef2ed;
            color: #647565;
        }

        .status-badge.inactive {
            border: 1px solid #e2d6d5;
            background: #f5efee;
            color: #876e6c;
        }

        html.dark .status-badge.active {
            border-color: #39453b;
            background: #202820;
            color: #91a493;
        }

        html.dark .status-badge.inactive {
            border-color: #473737;
            background: #291f1f;
            color: #b49393;
        }

        .quick-stats-row {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 8px;
        }

        .quick-stat-box {
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-height: 76px;
            padding: 13px;
            border: 1px solid #dedfd9;
            border-radius: 12px;
            background: #fafaf8;
        }

        html.dark .quick-stat-box {
            border-color: #2d322d;
            background: #111311;
        }

        .quick-stat-box .sv {
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 20px;
            font-weight: 800;
            letter-spacing: -.04em;
        }

        html.dark .quick-stat-box .sv {
            color: #fff;
        }

        .quick-stat-box .sl {
            margin-top: 4px;
            color: #8d958e;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .07em;
        }

        .device-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
            padding: 16px;
        }

        .device-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 13px;
            border: 1px solid #dedfd9;
            border-radius: 12px;
            background: #fafaf8;
        }

        html.dark .device-item {
            border-color: #2d322d;
            background: #111311;
        }

        .device-icon {
            width: 34px;
            height: 34px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border-radius: 9px;
            background: #f0f2ed;
            color: #647565;
        }

        html.dark .device-icon {
            background: #191c19;
            color: #91a493;
        }

        .device-icon svg {
            width: 15px;
            height: 15px;
        }

        .device-val {
            color: #171918;
            font-size: 11px;
            font-weight: 700;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark .device-val {
            color: #fff;
        }

        .device-lbl {
            margin-top: 3px;
            color: #8e968f;
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: .05em;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .behavior-circles {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            padding: 17px;
        }

        .behavior-circle-card {
            padding: 13px;
            border: 1px solid #dedfd9;
            border-radius: 13px;
            background: #fafaf8;
            text-align: center;
        }

        html.dark .behavior-circle-card {
            border-color: #2d322d;
            background: #111311;
        }

        .circle-wrap {
            position: relative;
            width: 116px;
            height: 116px;
            margin: 0 auto;
        }

        .circle-wrap svg {
            display: block;
        }

        .circle-value {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            font-weight: 800;
        }

        .circle-icon {
            width: 27px;
            height: 27px;
            margin: 10px auto 7px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: #f0f2ed;
            color: #647565;
        }

        html.dark .circle-icon {
            background: #191c19;
            color: #91a493;
        }

        .circle-icon svg {
            width: 14px;
            height: 14px;
        }

        .behavior-circle-card h4 {
            margin: 0;
            color: #171918;
            font-size: 11px;
            font-weight: 700;
        }

        html.dark .behavior-circle-card h4 {
            color: #fff;
        }

        .behavior-circle-card p {
            margin: 3px 0 0;
            color: #8d958e;
            font-size: 9px;
        }

        .detail-alert-list {
            max-height: 355px;
            overflow-y: auto;
            padding: 16px;
        }

        .detail-alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px;
            border: 1px solid #dedfd9;
            border-radius: 12px;
            background: #fff;
        }

        html.dark .detail-alert {
            border-color: #2d322d;
            background: #191c19;
        }

        .detail-alert + .detail-alert {
            margin-top: 8px;
        }

        .detail-alert-icon {
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border-radius: 9px;
            background: #f2f3ef;
            color: #647565;
        }

        html.dark .detail-alert-icon {
            background: #111311;
            color: #91a493;
        }

        .detail-alert-message {
            margin: 0 0 4px;
            color: #70756f;
            font-size: 11px;
            line-height: 1.5;
        }

        html.dark .detail-alert-message {
            color: #a0a79f;
        }

        .detail-alert-time {
            color: #9aa09a;
            font-size: 9px;
        }

        .weekly-chart-wrap {
            position: relative;
            height: 250px;
            padding: 18px 20px 20px;
        }

        .weekly-chart-note {
            color: #8d958e;
            font-size: 9px;
        }

        @media (max-width: 1050px) {
            .students-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .profile-card-inner {
                grid-template-columns: 1fr;
            }

            .device-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 760px) {
            .monitor-shell {
                padding: 16px 12px 38px;
            }

            .page-intro {
                align-items: flex-start;
                flex-direction: column;
                gap: 0;
                margin-bottom: 15px;
            }

            .page-title {
                font-size: 32px;
            }

            .page-subtitle {
                font-size: 12px;
            }

            .search-section-head {
                align-items: flex-start;
                flex-direction: column;
                padding: 16px;
            }

            .filter-actions {
                width: 100%;
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .action-btn-sm {
                justify-content: center;
            }

            .search-area {
                padding: 12px 16px 16px;
            }

            .students-grid {
                grid-template-columns: 1fr;
                padding: 0 16px 16px;
            }

            .student-card-footer {
                padding: 10px 14px;
            }

            .profile-card-inner {
                padding: 16px;
            }

            .profile-left {
                align-items: flex-start;
            }

            .profile-avatar-large {
                width: 56px;
                height: 56px;
                font-size: 17px;
            }

            .profile-info h2 {
                font-size: 19px;
            }

            .quick-stats-row {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .device-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                padding: 12px;
            }

            .detail-grid {
                grid-template-columns: 1fr;
            }

            .behavior-circles {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .weekly-chart-wrap {
                height: 220px;
                padding: 13px;
            }
        }

        @media (max-width: 460px) {
            .monitor-shell {
                padding: 10px 9px 28px;
            }

            .page-title {
                font-size: 28px;
            }

            .filter-actions {
                grid-template-columns: 1fr 1fr;
                gap: 5px;
            }

            .action-btn-sm {
                padding: 8px 7px;
                font-size: 9px;
            }

            .student-card-header {
                padding: 14px;
            }

            .student-card-stats {
                padding: 10px 14px;
            }

            .student-card-footer {
                padding: 9px 14px;
            }

            .student-card-meta {
                gap: 4px;
            }

            .meta-tag {
                font-size: 8px;
            }

            .profile-meta {
                flex-direction: column;
                align-items: flex-start;
                gap: 5px;
            }

            .quick-stat-box {
                min-height: 68px;
                padding: 10px;
            }

            .quick-stat-box .sv {
                font-size: 18px;
            }

            .device-grid {
                gap: 7px;
            }

            .device-item {
                padding: 10px;
            }

            .behavior-circles {
                gap: 7px;
                padding: 10px;
            }

            .behavior-circle-card {
                padding: 8px;
            }

            .circle-wrap {
                width: 100px;
                height: 100px;
            }

            .circle-wrap svg {
                width: 100px;
                height: 100px;
            }
        }
    </style>
</head>

<body>

    <?php include 'navbar.php'; ?>

    <main class="main-content">

        <div class="monitor-shell">

            <div class="page-intro">

                <div>
                    <p class="page-kicker">
                        Student monitoring
                    </p>

                    <h1 class="page-title">
                        Monitor Students
                    </h1>

                    <p class="page-subtitle">
                        Search and track individual student behavioral patterns.
                    </p>
                </div>

                <?php if (!$selected): ?>

                    <div class="rounded-xl border border-line bg-white px-4 py-3 dark:border-darkLine dark:bg-darkSurface">
                        <p class="text-[9px] font-bold uppercase tracking-[0.12em] text-muted dark:text-gray-600">
                            Students
                        </p>

                        <p class="mt-1 font-display text-[20px] font-bold tracking-[-0.03em] text-ink dark:text-white">
                            <?= $cntTotal ?>
                        </p>

                    </div>

                <?php endif; ?>

            </div>


            <div
                id="studentListSection"
                <?= $selected ? 'style="display:none"' : '' ?>
            >

                <section class="section-card">

                    <div class="search-section-head">

                        <h2 class="section-heading">
                            <i data-lucide="search"></i>
                            Search Students
                        </h2>

                        <div class="filter-actions">

                            <button
                                type="button"
                                class="action-btn-sm active"
                                onclick="filterStudents('all',this)"
                            >
                                <i data-lucide="users"></i>
                                All <?= $cntTotal ?>
                            </button>

                            <button
                                type="button"
                                class="action-btn-sm"
                                onclick="filterStudents('active',this)"
                            >
                                <i data-lucide="circle"></i>
                                Active <?= $cntActive ?>
                            </button>

                            <button
                                type="button"
                                class="action-btn-sm"
                                onclick="filterStudents('adhd',this)"
                            >
                                <i data-lucide="brain"></i>
                                ADHD <?= $cntAdhd ?>
                            </button>

                            <button
                                type="button"
                                class="action-btn-sm"
                                onclick="filterStudents('autism',this)"
                            >
                                <i data-lucide="puzzle"></i>
                                Autism <?= $cntAutism ?>
                            </button>

                        </div>

                    </div>

                    <div class="search-area">

                        <div class="search-wrapper">

                            <i
                                data-lucide="search"
                                class="search-icon"
                            ></i>

                            <input
                                type="text"
                                id="studentSearch"
                                class="search-input"
                                placeholder="Search by name, condition, device ID..."
                                oninput="liveSearch()"
                            >

                            <button
                                type="button"
                                class="clear-search"
                                id="clearSearch"
                                onclick="clearSearch()"
                                style="display:none"
                                aria-label="Clear search"
                            >
                                <i data-lucide="x"></i>
                            </button>

                        </div>

                    </div>


                    <?php if (empty($allStudents)): ?>

                        <div class="empty-box">

                            <i data-lucide="user-x"></i>

                            <p>
                                No students assigned to your account yet.
                            </p>

                        </div>

                    <?php else: ?>

                        <div
                            class="students-grid"
                            id="studentsGrid"
                        >

                            <?php foreach ($allStudents as $s): ?>

                                <div
                                    class="student-card"
                                    style="--student-color:<?= $s['color'] ?>"
                                    data-name="<?= strtolower(htmlspecialchars($s['name'])) ?>"
                                    data-condition="<?= strtolower(htmlspecialchars($s['condition_val']??'')) ?>"
                                    data-status="<?= $s['status'] ?>"
                                    data-device="<?= strtolower(htmlspecialchars($s['device_id']??'')) ?>"
                                    data-age="<?= $s['age'] ?>"
                                    onclick="location.href='student_monitor.php?student=<?= $s['id'] ?>'"
                                >

                                    <div class="student-card-header">

                                        <div class="student-card-avatar">
                                            <?= htmlspecialchars($s['initials']) ?>
                                        </div>

                                        <div class="student-card-info">

                                            <h3>
                                                <?= htmlspecialchars($s['name']) ?>
                                            </h3>

                                            <div class="student-card-meta">

                                                <span class="meta-tag">
                                                    <?= $s['age'] ?> yrs
                                                </span>

                                                <span class="meta-tag">
                                                    <?= htmlspecialchars($s['condition_display']) ?>
                                                </span>

                                                <?php if (!empty($s['device_id'])): ?>

                                                    <span class="meta-tag">
                                                        <?= htmlspecialchars($s['device_id']) ?>
                                                    </span>

                                                <?php endif; ?>

                                            </div>

                                        </div>

                                    </div>


                                    <div class="student-card-stats">

                                        <div class="mini-stat-card">

                                            <div
                                                class="mini-stat-value"
                                                style="color:<?= $s['color'] ?>"
                                            >
                                                <?= $s['activity'] ?>
                                            </div>

                                            <div class="mini-stat-label">
                                                Activity
                                            </div>

                                        </div>

                                        <div class="mini-stat-card">

                                            <div
                                                class="mini-stat-value"
                                                style="color:<?= $s['color'] ?>"
                                            >
                                                <?= $s['positive'] ?>
                                            </div>

                                            <div class="mini-stat-label">
                                                Positive
                                            </div>

                                        </div>

                                        <div class="mini-stat-card">

                                            <div
                                                class="mini-stat-value"
                                                style="color:<?= $s['color'] ?>"
                                            >
                                                <?= $s['alerts'] ?>
                                            </div>

                                            <div class="mini-stat-label">
                                                Alerts
                                            </div>

                                        </div>

                                    </div>


                                    <div class="student-card-footer">

                                        <div class="student-status-indicator">

                                            <span class="status-dot <?= $s['status'] ?>"></span>

                                            <?= $s['status'] === 'active'
                                                ? 'Active Now'
                                                : 'Inactive'
                                            ?>

                                        </div>

                                        <button
                                            type="button"
                                            class="view-btn"
                                            onclick="event.stopPropagation();location.href='student_monitor.php?student=<?= $s['id'] ?>'"
                                        >
                                            View Details
                                        </button>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>


                        <div
                            class="no-results"
                            id="noResults"
                        >
                            <i data-lucide="user-x"></i>

                            <h3>
                                No students found
                            </h3>

                            <p>
                                Try adjusting your search or filters.
                            </p>
                        </div>

                    <?php endif; ?>

                </section>

            </div>


            <?php if ($selected): ?>

                <div id="studentDetailsSection">

                    <a
                        href="student_monitor.php"
                        class="back-btn"
                    >
                        <i data-lucide="arrow-left"></i>
                        Back to Students
                    </a>


                    <section
                        class="section-card"
                        style="margin-bottom:18px"
                    >

                        <div class="profile-card-inner">

                            <div class="profile-left">

                                <div
                                    class="profile-avatar-large"
                                    style="background:<?= $selected['color'] ?>"
                                >
                                    <?= htmlspecialchars($selected['initials']) ?>
                                </div>

                                <div class="profile-info">

                                    <h2>
                                        <?= htmlspecialchars($selected['name']) ?>
                                    </h2>

                                    <div class="profile-meta">

                                        <span>
                                            <i data-lucide="cake"></i>
                                            <?= $selected['age'] ?> yrs
                                        </span>

                                        <span>
                                            <i data-lucide="brain"></i>
                                            <?= htmlspecialchars($selected['condition_display']) ?>
                                        </span>

                                        <?php if (!empty($selected['device_id'])): ?>

                                            <span>
                                                <i data-lucide="cpu"></i>
                                                <?= htmlspecialchars($selected['device_id']) ?>
                                            </span>

                                        <?php endif; ?>

                                        <span>
                                            <i data-lucide="venus-and-mars"></i>
                                            <?= ucfirst($selected['gender']??'—') ?>
                                        </span>

                                    </div>

                                    <div class="status-badge <?= $selected['status'] ?>">

                                        <i data-lucide="circle"></i>

                                        <?= $selected['status'] === 'active'
                                            ? 'Active Now'
                                            : 'Inactive'
                                        ?>

                                    </div>

                                </div>

                            </div>


                            <div class="quick-stats-row">

                                <?php foreach ([
                                    [$selected['activity'], "Today's Activity"],
                                    [$selected['positive'], 'Positive Behaviours'],
                                    [$selected['alerts'], 'Alerts Today'],
                                    [$selected['focus'], 'Focus Time'],
                                ] as [$v,$l]): ?>

                                    <div class="quick-stat-box">

                                        <div class="sv">
                                            <?= htmlspecialchars((string)$v) ?>
                                        </div>

                                        <div class="sl">
                                            <?= $l ?>
                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </div>

                    </section>


                    <section
                        class="section-card"
                        style="margin-bottom:18px"
                    >

                        <div class="section-card-head px-5 py-4 sm:px-6">

                            <h2 class="section-heading">
                                <i data-lucide="cpu"></i>
                                IoT Device Status
                            </h2>

                        </div>

                        <div class="device-grid">

                            <?php foreach ([
                                ['cpu', $selected['device_id']??'N/A', 'Device ID'],
                                ['wifi', ucfirst($selected['device_status']??'Unknown'), 'Connection'],
                                ['clock', $selected['activity'], 'Active Time Today'],
                                ['target', $selected['focus'], 'Focus Time Today'],
                            ] as [$icon,$val,$lbl]): ?>

                                <div class="device-item">

                                    <div class="device-icon">
                                        <i data-lucide="<?= $icon ?>"></i>
                                    </div>

                                    <div class="min-w-0">

                                        <div class="device-val">
                                            <?= htmlspecialchars((string)$val) ?>
                                        </div>

                                        <div class="device-lbl">
                                            <?= $lbl ?>
                                        </div>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </section>


                    <div class="detail-grid">

                        <section class="section-card">

                            <div class="search-section-head">

                                <h2 class="section-heading">
                                    <i data-lucide="chart-pie"></i>
                                    Behaviour Distribution Today
                                </h2>

                            </div>

                            <?php if (array_sum(array_column($selBehaviors,'pct')) === 0): ?>

                                <div class="empty-box">
                                    <i data-lucide="database"></i>
                                    <p>No sensor data recorded today.</p>
                                </div>

                            <?php else: ?>

                                <div class="behavior-circles">

                                    <?php
                                    $circum = 2 * M_PI * 50;
                                    foreach ($selBehaviors as $b):
                                        $offset = round(
                                            $circum * (1 - $b['pct'] / 100)
                                        );
                                    ?>

                                        <div class="behavior-circle-card">

                                            <div class="circle-wrap">

                                                <svg
                                                    width="116"
                                                    height="116"
                                                >

                                                    <circle
                                                        cx="58"
                                                        cy="58"
                                                        r="50"
                                                        fill="none"
                                                        stroke="#e5e8e3"
                                                        stroke-width="10"
                                                    />

                                                    <circle
                                                        cx="58"
                                                        cy="58"
                                                        r="50"
                                                        fill="none"
                                                        stroke="<?= $b['color'] ?>"
                                                        stroke-width="10"
                                                        stroke-dasharray="<?= round($circum) ?>"
                                                        stroke-dashoffset="<?= $offset ?>"
                                                        transform="rotate(-90 58 58)"
                                                        stroke-linecap="round"
                                                    />

                                                </svg>

                                                <div
                                                    class="circle-value"
                                                    style="color:<?= $b['color'] ?>"
                                                >
                                                    <?= $b['pct'] ?>%
                                                </div>

                                            </div>

                                            <div class="circle-icon">

                                                <i
                                                    data-lucide="<?= $b['icon'] ?>"
                                                ></i>

                                            </div>

                                            <h4>
                                                <?= $b['label'] ?>
                                            </h4>

                                            <p>
                                                <?= $b['time'] ?>
                                            </p>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            <?php endif; ?>

                        </section>


                        <section class="section-card">

                            <div class="search-section-head">

                                <h2 class="section-heading">
                                    <i data-lucide="bell"></i>
                                    Recent Alerts
                                </h2>

                            </div>

                            <div class="detail-alert-list">

                                <?php if (empty($selAlerts)): ?>

                                    <div class="empty-box" style="margin:0">
                                        <i data-lucide="circle-check"></i>
                                        <p>No recent alerts — doing great!</p>
                                    </div>

                                <?php else: ?>

                                    <?php foreach ($selAlerts as $al): ?>

                                        <div class="detail-alert">

                                            <div class="detail-alert-icon">

                                                <i
                                                    data-lucide="<?= alertIcon($al['message']) ?>"
                                                ></i>

                                            </div>

                                            <div class="min-w-0">

                                                <p class="detail-alert-message">
                                                    <?= htmlspecialchars($al['message']) ?>
                                                </p>

                                                <span class="detail-alert-time">
                                                    <?= timeAgo($al['created_at']) ?>
                                                </span>

                                            </div>

                                        </div>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </div>

                        </section>

                    </div>


                    <section class="section-card mt-5">

                        <div class="search-section-head">

                            <div>
                                <p class="page-kicker" style="margin-bottom:4px">
                                    Last 7 days
                                </p>

                                <h2 class="section-heading">
                                    <i data-lucide="chart-line"></i>
                                    Weekly Behaviour Trend
                                </h2>
                            </div>

                            <span class="weekly-chart-note">
                                Positive % — last 7 days
                            </span>

                        </div>


                        <?php if (empty($selWeekly['labels'])): ?>

                            <div class="empty-box" style="margin:20px">
                                <i data-lucide="chart-line"></i>
                                <p>No weekly data available yet.</p>
                            </div>

                        <?php else: ?>

                            <div class="weekly-chart-wrap">
                                <canvas id="weeklyChart"></canvas>
                            </div>

                        <?php endif; ?>

                    </section>

                </div>

            <?php endif; ?>

        </div>

    </main>


    <script>
        var curFilter = 'all';

        function liveSearch() {
            var input =
                document.getElementById('studentSearch');

            if (!input) return;

            var q =
                input.value.toLowerCase();

            var clear =
                document.getElementById('clearSearch');

            if (clear) {
                clear.style.display =
                    q ? 'flex' : 'none';
            }

            applyRules(q);
        }

        function clearSearch() {

            var input =
                document.getElementById('studentSearch');

            if (!input) return;

            input.value = '';

            var clear =
                document.getElementById('clearSearch');

            if (clear) {
                clear.style.display = 'none';
            }

            applyRules('');
        }

        function filterStudents(type, btn) {

            curFilter = type;

            document
                .querySelectorAll('.action-btn-sm')
                .forEach(function(button){
                    button.classList.remove('active');
                });

            if (btn) {
                btn.classList.add('active');
            }

            var input =
                document.getElementById('studentSearch');

            applyRules(
                input
                    ? input.value.toLowerCase()
                    : ''
            );
        }

        function applyRules(q) {

            var cards =
                document.querySelectorAll(
                    '#studentsGrid .student-card'
                );

            var visible = 0;

            cards.forEach(function(card){

                var matchQ =
                    !q ||
                    card.dataset.name.includes(q) ||
                    card.dataset.condition.includes(q) ||
                    card.dataset.device.includes(q) ||
                    String(card.dataset.age).includes(q);

                var matchFilter =
                    curFilter === 'all'
                        ? true
                        : curFilter === 'active'
                            ? card.dataset.status === 'active'
                            : curFilter === 'adhd'
                                ? card.dataset.condition.includes('adhd')
                                : curFilter === 'autism'
                                    ? card.dataset.condition.includes('autism')
                                    : true;

                var show =
                    matchQ &&
                    matchFilter;

                card.style.display =
                    show ? '' : 'none';

                if (show) {
                    visible++;
                }

            });

            var noResults =
                document.getElementById('noResults');

            if (noResults) {
                noResults.style.display =
                    visible === 0
                        ? 'flex'
                        : 'none';
            }
        }
    </script>


    <?php if ($selected && !empty($selWeekly['labels'])): ?>

        <script>
            document.addEventListener(
                'DOMContentLoaded',
                function(){

                    var canvas =
                        document.getElementById(
                            'weeklyChart'
                        );

                    if (!canvas) return;

                    var isDark =
                        (
                            localStorage.getItem('sc_theme') ||
                            document.documentElement.getAttribute('data-theme') ||
                            'light'
                        ) === 'dark';

                    var tickColor =
                        isDark
                            ? '#848d84'
                            : '#70756f';

                    var gridColor =
                        isDark
                            ? 'rgba(255,255,255,.06)'
                            : 'rgba(100,117,101,.10)';

                    var color =
                        '<?= $selected['color'] ?>';

                    window.studentWeeklyChart =
                        new Chart(
                            canvas.getContext('2d'),
                            {
                                type: 'line',

                                data: {
                                    labels:
                                        <?= json_encode($selWeekly['labels']) ?>,

                                    datasets: [{
                                        label:
                                            'Positive Behaviour %',

                                        data:
                                            <?= json_encode($selWeekly['data']) ?>,

                                        borderColor:
                                            color,

                                        backgroundColor:
                                            color + '18',

                                        fill: true,

                                        tension: .38,

                                        pointRadius: 4,

                                        pointHoverRadius: 5,

                                        pointBackgroundColor:
                                            color,

                                        pointBorderColor:
                                            isDark
                                                ? '#191c19'
                                                : '#ffffff',

                                        pointBorderWidth:
                                            2,

                                        borderWidth: 2
                                    }]
                                },

                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,

                                    interaction: {
                                        intersect: false,
                                        mode: 'index'
                                    },

                                    scales: {

                                        y: {
                                            min: 0,
                                            max: 100,

                                            ticks: {
                                                color:
                                                    tickColor,

                                                callback:
                                                    function(value){
                                                        return value + '%';
                                                    },

                                                font: {
                                                    size: 10
                                                }
                                            },

                                            grid: {
                                                color:
                                                    gridColor
                                            }
                                        },

                                        x: {

                                            ticks: {
                                                color:
                                                    tickColor,

                                                font: {
                                                    size: 10
                                                }
                                            },

                                            grid: {
                                                color:
                                                    gridColor
                                            }
                                        }

                                    },

                                    plugins: {

                                        legend: {
                                            display: false
                                        },

                                        tooltip: {
                                            backgroundColor:
                                                isDark
                                                    ? '#191c19'
                                                    : '#ffffff',

                                            titleColor:
                                                isDark
                                                    ? '#ffffff'
                                                    : '#171918',

                                            bodyColor:
                                                tickColor,

                                            borderColor:
                                                isDark
                                                    ? '#2d322d'
                                                    : '#dedfd9',

                                            borderWidth: 1
                                        }

                                    }
                                }
                            }
                        );


                    window.updateStudentChartTheme =
                        function(theme){

                            if (
                                !window.studentWeeklyChart
                            ) {
                                return;
                            }

                            var dark =
                                theme === 'dark';

                            var chart =
                                window.studentWeeklyChart;

                            var tick =
                                dark
                                    ? '#848d84'
                                    : '#70756f';

                            var grid =
                                dark
                                    ? 'rgba(255,255,255,.06)'
                                    : 'rgba(100,117,101,.10)';

                            chart.options.scales.y.ticks.color =
                                tick;

                            chart.options.scales.x.ticks.color =
                                tick;

                            chart.options.scales.y.grid.color =
                                grid;

                            chart.options.scales.x.grid.color =
                                grid;

                            chart.options.plugins.tooltip.backgroundColor =
                                dark
                                    ? '#191c19'
                                    : '#ffffff';

                            chart.options.plugins.tooltip.titleColor =
                                dark
                                    ? '#ffffff'
                                    : '#171918';

                            chart.options.plugins.tooltip.bodyColor =
                                tick;

                            chart.options.plugins.tooltip.borderColor =
                                dark
                                    ? '#2d322d'
                                    : '#dedfd9';

                            chart.options.datasets =
                                chart.options.datasets || {};

                            chart.update('none');
                        };

                }
            );
        </script>

    <?php endif; ?>


    <script>
        document.addEventListener(
            'DOMContentLoaded',
            function(){

                if (window.lucide) {
                    lucide.createIcons();
                }

                var theme =
                    document.documentElement.getAttribute(
                        'data-theme'
                    ) || 'light';

                if (
                    typeof window.updateStudentChartTheme ===
                    'function'
                ) {
                    window.updateStudentChartTheme(
                        theme
                    );
                }

            }
        );
    </script>

</body>
</html>