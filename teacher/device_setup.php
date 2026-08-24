<?php

session_start();
// Server-side API ping — works regardless of browser network
if (isset($_GET['action']) && $_GET['action'] === 'ping') {
    header('Content-Type: application/json');
    $apiUrl = 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/../api/receive_data.php';
    $reachable = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>3]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $reachable = in_array($code, [200, 400, 405]);
    }
    echo json_encode(['reachable'=>$reachable, 'api_url'=>$apiUrl]);
    exit;
}

if (empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    header('Location: teacher_login.php');
    exit;
}

$host = 'localhost';
$user = 'root';
$pass = '';
$name = 'smart_care';
foreach (['../config/db.php', '../config/config.php', 'config.php', '../db.php'] as $cf)
    if (file_exists($cf)) {
        @include_once $cf;
        break;
    }

if (function_exists('getDB')) {
    $db = getDB();
} else {
    $db = new mysqli($host, $user, $pass, $name);
    if ($db->connect_error)
        die('<p style="color:#ef4444;padding:20px">DB error: ' . htmlspecialchars($db->connect_error) . '</p>');
    $db->set_charset('utf8mb4');
}

function tblCols(mysqli $db, string $t): array
{
    $cols = [];
    $r = $db->query("SHOW TABLES LIKE '{$t}'");
    if (!$r || $r->num_rows === 0) return $cols;
    $cr = $db->query("SHOW COLUMNS FROM `{$t}`");
    while ($row = $cr->fetch_assoc()) $cols[] = strtolower($row['Field']);
    return $cols;
}
$devColsRaw = tblCols($db, 'devices');
if ($devColsRaw && !in_array('is_connected', $devColsRaw, true)) {
    // so the connect/disconnect flow below always has it to write to.
    @$db->query("ALTER TABLE devices ADD COLUMN is_connected TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
    @$db->query("UPDATE devices SET is_connected = 1 WHERE status = 'active' AND is_connected = 0");
}
$devCols   = tblCols($db, 'devices');
$stuCols   = tblCols($db, 'students');
$devExists = !empty($devCols);

$C = [
    'id'       => in_array('id',               $devCols) ? 'id'               : null,
    'dev_id'   => in_array('device_id',         $devCols) ? 'device_id'        : null,
    'status'   => in_array('status',            $devCols) ? 'status'           : null,
    'batt'     => in_array('battery_level',     $devCols) ? 'battery_level'    : (in_array('battery_pct',       $devCols) ? 'battery_pct'      : null),
    'seen'     => in_array('last_seen',         $devCols) ? 'last_seen'        : (in_array('last_ping',         $devCols) ? 'last_ping'        : null),
    'ip'       => in_array('ip_address',        $devCols) ? 'ip_address'       : null,
    'fw'       => in_array('firmware_version',  $devCols) ? 'firmware_version' : (in_array('firmware_ver',      $devCols) ? 'firmware_ver'     : null),
    'notes'    => in_array('notes',             $devCols) ? 'notes'            : null,
    'stu_id'   => in_array('student_id',        $devCols) ? 'student_id'       : null,
    'mac'      => in_array('mac_address',       $devCols) ? 'mac_address'      : null,
    'location' => in_array('location',          $devCols) ? 'location'         : null,
    'conn'     => in_array('is_connected',      $devCols) ? 'is_connected'     : null,
];
$S = [
    'pk'    => in_array('id',         $stuCols) ? 'id'         : null,
    'first' => in_array('first_name', $stuCols) ? 'first_name' : null,
    'last'  => in_array('last_name',  $stuCols) ? 'last_name'  : null,
];

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $devExists && $C['dev_id']) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_device') {
        $newId = trim($_POST['new_device_id'] ?? '');
        if (!$newId) {
            $error_msg = 'Device ID is required.';
        } else {
            $cols = [$C['dev_id']];
            $vals = [$newId];
            $types = 's';
            if ($C['status']) {
                $cols[] = $C['status'];
                $vals[] = 'inactive';
                $types .= 's';
            }
            $ph = implode(',', array_fill(0, count($cols), '?'));
            $cl = implode(',', array_map(fn($x) => "`{$x}`", $cols));
            $s  = $db->prepare("INSERT IGNORE INTO devices ({$cl}) VALUES ({$ph})");
            if ($s) {
                $s->bind_param($types, ...$vals);
                $s->execute() ? $success_msg = "Device {$newId} registered!"
                    : ($error_msg = 'Insert failed: ' . $db->error);
                $s->close();
            }
        }
    }

    if ($action === 'connect_device' && $C['status']) {
        $cdDevId = trim($_POST['device_id'] ?? '');
        if (!$cdDevId) {
            $error_msg = 'device_id is required.';
        } else {
            $chk = $db->prepare("SELECT `{$C['id']}` FROM devices WHERE `{$C['dev_id']}` = ? LIMIT 1");
            if ($chk) {
                $chk->bind_param('s', $cdDevId);
                $chk->execute();
                $chk->store_result();
                if ($chk->num_rows === 0) {
                    $error_msg = "Device '{$cdDevId}' is not registered.";
                } else {
                    $seenCol  = $C['seen'] ?? 'last_seen';
                    // FIX: is_connected is the actual gate receive_data.php checks —
                    // status='active' alone is not enough anymore. Both must be set
                    // together whenever the teacher clicks Connect.
                    $connSet  = $C['conn'] ? ",`{$C['conn']}`=1" : '';
                    $upd = $db->prepare(
                        "UPDATE devices SET `{$C['status']}`='active'{$connSet},`{$seenCol}`=NOW(),last_ping=NOW() WHERE `{$C['dev_id']}`=?"
                    );
                    if ($upd) {
                        $upd->bind_param('s', $cdDevId);
                        $upd->execute() ? $success_msg = "Device {$cdDevId} is now Active. Monitoring is live."
                            : ($error_msg = 'Update failed: ' . $db->error);
                        $upd->close();
                    }
                }
                $chk->close();
            }
        }
    }

    if ($action === 'disconnect_device' && $C['status']) {
        $dcDevId = trim($_POST['dc_device_id'] ?? '');
        if (!$dcDevId) {
            $error_msg = 'device_id is required.';
        } else {
            $seenSelect = $C['seen'] ? "`{$C['seen']}`" : 'NULL';
            $chk = $db->prepare("SELECT `{$C['id']}`, {$seenSelect} FROM devices WHERE `{$C['dev_id']}` = ? LIMIT 1");
            if ($chk) {
                $chk->bind_param('s', $dcDevId);
                $chk->execute();
                $chk->bind_result($rowId, $seenVal);
                $found = $chk->fetch();
                $chk->close();
                if (!$found) {
                    $error_msg = "Device '{$dcDevId}' is not registered.";
                } else {
                    // Drop back to 'online' if it has pinged in before, else 'inactive'
                    $newStatus = !empty($seenVal) ? 'online' : 'inactive';
                   
                    // receive_data.php from logging any further sensor readings/alerts.
                    $connSet   = $C['conn'] ? ",`{$C['conn']}`=0" : '';
                    $upd = $db->prepare("UPDATE devices SET `{$C['status']}`=?{$connSet} WHERE `{$C['dev_id']}`=?");
                    if ($upd) {
                        $upd->bind_param('ss', $newStatus, $dcDevId);
                        $upd->execute() ? $success_msg = "Device {$dcDevId} has been disconnected."
                            : ($error_msg = 'Disconnect failed: ' . $db->error);
                        $upd->close();
                    }
                }
            }
        }
    }

    if ($action === 'unassign_device' && $C['stu_id']) {
        $uaId = trim($_POST['ua_device_id'] ?? '');
        // unassigned device must not keep
        // pushing data anywhere.
        $connSet = $C['conn'] ? ",`{$C['conn']}`=0" : '';
        $u = $db->prepare(
            "UPDATE devices SET `{$C['stu_id']}`=NULL,`{$C['status']}`='inactive'{$connSet} WHERE `{$C['dev_id']}`=?"
        );
        if ($u) {
            $u->bind_param('s', $uaId);
            $u->execute() ? $success_msg = "Device {$uaId} unassigned."
                : ($error_msg = 'Unassign failed: ' . $db->error);
            $u->close();
        }
    }

    if ($action === 'delete_device') {
        $delId = trim($_POST['del_device_id'] ?? '');
        $d = $db->prepare("DELETE FROM devices WHERE `{$C['dev_id']}`=?");
        if ($d) {
            $d->bind_param('s', $delId);
            $d->execute() ? $success_msg = "Device {$delId} removed."
                : ($error_msg = 'Delete failed: ' . $db->error);
            $d->close();
        }
    }
}

$devices = [];
if ($devExists && $C['dev_id']) {
    $sel = ["d.`{$C['dev_id']}` AS device_id"];
    if ($C['status'])   $sel[] = "d.`{$C['status']}` AS status";
    if ($C['conn'])     $sel[] = "d.`{$C['conn']}` AS is_connected";
    if ($C['batt'])     $sel[] = "d.`{$C['batt']}` AS battery_level";
    if ($C['seen'])     $sel[] = "d.`{$C['seen']}` AS last_seen";
    if ($C['ip'])       $sel[] = "d.`{$C['ip']}` AS ip_address";
    if ($C['fw'])       $sel[] = "d.`{$C['fw']}` AS firmware_version";
    if ($C['notes'])    $sel[] = "d.`{$C['notes']}` AS notes";
    if ($C['mac'])      $sel[] = "d.`{$C['mac']}` AS mac_address";
    if ($C['location']) $sel[] = "d.`{$C['location']}` AS location";
    if ($C['stu_id'])   $sel[] = "d.`{$C['stu_id']}` AS student_id";
    if ($C['seen'])     $sel[] = "TIMESTAMPDIFF(MINUTE, d.`{$C['seen']}`, NOW()) AS mins_since_ping";
    $join = '';
    if ($C['stu_id'] && $S['pk'] && $S['first'] && $S['last']) {
        $sel[] = "CONCAT(s.`{$S['first']}`,' ',s.`{$S['last']}`) AS student_name";
        $join  = "LEFT JOIN students s ON s.`{$S['pk']}` = d.`{$C['stu_id']}`";
    }
    $res = $db->query("SELECT " . implode(',', $sel) . " FROM devices d {$join} ORDER BY d.`{$C['dev_id']}`");
    if ($res) $devices = $res->fetch_all(MYSQLI_ASSOC);
}
$db->close();

foreach ($devices as &$dev) {
    $minsAgo = isset($dev['mins_since_ping']) ? (int)$dev['mins_since_ping'] : null;
    if ($minsAgo !== null && $minsAgo > 2 && in_array(strtolower($dev['status'] ?? ''), ['online', 'active', 'low_battery'])) {
        $dev['status'] = 'offline';
    }
    // set only by the teacher clicking Connect

    $dev['is_connected'] = !empty($dev['is_connected']) && ($dev['status'] ?? '') !== 'offline';
}
unset($dev);

$total      = count($devices);
$active     = count(array_filter($devices, fn($d) => !empty($d['is_connected'])));
$offline    = count(array_filter($devices, fn($d) => in_array(strtolower($d['status'] ?? ''), ['offline', 'inactive'])));
$warning    = count(array_filter($devices, fn($d) => strtolower($d['status'] ?? '') === 'warning' || strtolower($d['status'] ?? '') === 'low_battery' || (int)($d['battery_level'] ?? 100) < 20));
$unassigned = count(array_filter($devices, fn($d) => empty($d['student_id'])));

function battColor(int $b): string
{
    return $b >= 60 ? '#10b981' : ($b >= 30 ? '#f97316' : '#ef4444');
}
function battIcon(int $b): string
{
    return $b >= 75 ? 'full' : ($b >= 50 ? 'three-quarters' : ($b >= 25 ? 'half' : 'quarter'));
}
function statusBadge(string $s, bool $isConnected = false): string
{
    return match (strtolower($s)) {
        'active'      => '<span class="badge badge-active"><i class="fas fa-circle" style="font-size:6px;vertical-align:middle;margin-right:3px"></i>Active</span>',
        'online'      => '<span class="badge badge-active"><i class="fas fa-circle" style="font-size:6px;vertical-align:middle;margin-right:3px"></i>Online</span>',
        // FIX: low_battery no longer falls through to the generic/inactive
        // badge — that made a still-connected device look disconnected the
        // instant its battery dipped below 20%.
        'low_battery' => $isConnected
            ? '<span class="badge badge-warning"><i class="fas fa-battery-quarter" style="font-size:9px;margin-right:3px"></i>Active · Low Battery</span>'
            : '<span class="badge badge-warning"><i class="fas fa-battery-quarter" style="font-size:9px;margin-right:3px"></i>Low Battery</span>',
        'inactive' => '<span class="badge badge-inactive"><i class="fas fa-circle" style="font-size:6px;vertical-align:middle;margin-right:3px"></i>Inactive</span>',
        'warning'  => '<span class="badge badge-warning"><i class="fas fa-exclamation-triangle" style="font-size:9px;margin-right:3px"></i>Warning</span>',
        'offline'  => '<span class="badge badge-offline"><i class="fas fa-times" style="font-size:9px;margin-right:3px"></i>Offline</span>',
        default    => '<span class="badge badge-inactive"><i class="fas fa-circle" style="font-size:6px;vertical-align:middle;margin-right:3px"></i>' . htmlspecialchars($s) . '</span>',
    };
}
function initials(string $n): string
{
    if (!$n) return '?';
    $p = array_filter(explode(' ', $n));
    return strtoupper(implode('', array_map(fn($w) => $w[0], array_slice($p, 0, 2))));
}
function humanTime(?string $dt, ?int $minsAgo): string
{
    if ($dt === null || $dt === 'Never') return 'Never';
    if ($minsAgo === null) {
        try {
            $minsAgo = (int)(new DateTime())->diff(new DateTime($dt))->days * 1440
                + (int)(new DateTime())->diff(new DateTime($dt))->h * 60
                + (int)(new DateTime())->diff(new DateTime($dt))->i;
        } catch (Exception $e) {
            return $dt;
        }
    }
    if ($minsAgo < 1)   return 'Just now';
    if ($minsAgo < 60)  return $minsAgo . ' min ago';
    if ($minsAgo < 1440) return round($minsAgo / 60, 1) . 'h ago';
    return round($minsAgo / 1440) . ' day(s) ago';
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

    <title>Device Setup — SMART CARE</title>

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
                        sageDark: '#526254',
                        warm: '#8a7860',
                        earth: '#806b5c'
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
                (
                    !saved &&
                    window.matchMedia(
                        '(prefers-color-scheme: dark)'
                    ).matches
                );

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

    <script src="https://unpkg.com/lucide@latest"></script>

    <style>

        html {
            color-scheme: light;
        }

        html.dark {
            color-scheme: dark;
        }

        * {
            box-sizing: border-box;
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
            color: #fff;
        }

        .main-content {
            min-height: calc(100vh - 72px);
            background: #f6f6f3;
        }

        html.dark .main-content {
            background: #111311;
        }

        .device-shell {
            width: 100%;
            max-width: 1320px;
            margin: 0 auto;
            padding: 24px 22px 48px;
        }

        .page-header {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 24px;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid #dedfd9;
        }

        html.dark .page-header {
            border-color: #2d322d;
        }

        .page-title {
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 42px;
            font-weight: 800;
            line-height: 1.02;
            letter-spacing: -.055em;
        }

        html.dark .page-title {
            color: #fff;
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

        .page-subtitle {
            margin: 8px 0 0;
            color: #70756f;
            font-size: 13px;
            line-height: 1.6;
        }

        html.dark .page-subtitle {
            color: #949c94;
        }

        .refresh-indicator {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            color: #8b938c;
            font-size: 10px;
            font-weight: 600;
            white-space: nowrap;
        }

        .refresh-dot {
            width: 7px;
            height: 7px;
            flex: 0 0 7px;
            border-radius: 50%;
            background: #647565;
            animation: pulseDot 2s infinite;
        }

        html.dark .refresh-dot {
            background: #91a493;
        }

        @keyframes pulseDot {
            0%,100% {
                opacity: 1;
                transform: scale(1);
            }

            50% {
                opacity: .45;
                transform: scale(.8);
            }
        }

        .info-banner {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 16px;
            padding: 15px 17px;
            border: 1px solid #dfe3dc;
            border-radius: 13px;
            background: #f4f7f2;
            color: #70756f;
            font-size: 11px;
            line-height: 1.65;
        }

        html.dark .info-banner {
            border-color: #2d322d;
            background: #191d19;
            color: #9aa29a;
        }

        .info-banner > i {
            flex: 0 0 auto;
            margin-top: 2px;
            color: #647565;
            font-size: 17px;
        }

        html.dark .info-banner > i {
            color: #91a493;
        }

        .info-banner strong {
            color: #171918;
        }

        html.dark .info-banner strong {
            color: #fff;
        }

        .info-banner a {
            color: #647565;
            font-weight: 700;
            text-decoration: none;
        }

        html.dark .info-banner a {
            color: #91a493;
        }

        .info-banner a:hover {
            text-decoration: underline;
        }

        .page-alert {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
            padding: 12px 15px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 600;
        }

        .page-alert.success {
            border: 1px solid #d7e1d7;
            background: #eff4ef;
            color: #607163;
        }

        .page-alert.error {
            border: 1px solid #e3d6d3;
            background: #f8f0ee;
            color: #846b65;
        }

        html.dark .page-alert.success {
            border-color: #39453b;
            background: #202820;
            color: #a2b0a3;
        }

        html.dark .page-alert.error {
            border-color: #473735;
            background: #291f1d;
            color: #b89a92;
        }

        .db-warn {
            margin-bottom: 14px;
            padding: 13px 15px;
            border: 1px solid #e2d3cb;
            border-radius: 10px;
            background: #f8f1ed;
            color: #8a7066;
            font-size: 11px;
            font-weight: 600;
        }

        html.dark .db-warn {
            border-color: #493a35;
            background: #291f1b;
            color: #b69a8f;
        }

        .stats-row {
            display: grid;
            grid-template-columns: repeat(5,minmax(0,1fr));
            gap: 10px;
            margin-bottom: 18px;
        }

        .stat-card {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 0;
            padding: 15px;
            border: 1px solid #dedfd9;
            border-radius: 14px;
            background: #fff;
            transition:
                transform .18s ease,
                border-color .18s ease,
                box-shadow .18s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            border-color: #c5cac3;
            box-shadow: 0 7px 22px rgba(0,0,0,.04);
        }

        html.dark .stat-card {
            border-color: #2d322d;
            background: #191c19;
        }

        html.dark .stat-card:hover {
            border-color: #454b45;
            box-shadow: none;
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            flex: 0 0 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            background: #f1f3ee;
            color: #647565;
        }

        html.dark .stat-icon {
            background: #111311;
            color: #91a493;
        }

        .stat-icon svg {
            width: 18px;
            height: 18px;
        }

        .stat-val {
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 24px;
            font-weight: 800;
            line-height: 1;
            letter-spacing: -.04em;
        }

        html.dark .stat-val {
            color: #fff;
        }

        .stat-lbl {
            margin-top: 4px;
            color: #8c948d;
            font-size: 8px;
            font-weight: 700;
            line-height: 1.3;
            letter-spacing: .07em;
            text-transform: uppercase;
        }

        /* TOOLBAR */

        .toolbar {
            display: grid;
            grid-template-columns: minmax(260px,1fr) auto auto;
            align-items: center;
            gap: 8px;
            margin-bottom: 14px;
        }

        .search-box {
            position: relative;
            width: 100%;
            min-width: 0;
        }

        .search-box input {
            display: block;
            width: 100%;
            height: 42px;
            margin: 0;
            padding: 0 14px 0 42px;
            border: 1px solid #dedfd9;
            border-radius: 10px;
            outline: none;
            background: #fff;
            color: #171918;
            font-family: 'Inter',sans-serif;
            font-size: 11px;
            line-height: 42px;
        }

        .search-box input::placeholder {
            color: #9ba19b;
        }

        .search-box input:focus {
            border-color: #8b998b;
            box-shadow: 0 0 0 3px rgba(100,117,101,.08);
        }

        html.dark .search-box input {
            border-color: #2d322d;
            background: #191c19;
            color: #fff;
        }

        html.dark .search-box input:focus {
            border-color: #697669;
            box-shadow: 0 0 0 3px rgba(145,164,147,.07);
        }

        .search-box > i,
        .search-box > svg {
            position: absolute !important;
            left: 14px !important;
            top: 50% !important;
            width: 16px !important;
            height: 16px !important;
            margin: 0 !important;
            transform: translateY(-50%) !important;
            color: #7f887f !important;
            pointer-events: none !important;
            z-index: 2;
        }

        .filter-btns {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 6px;
            flex-wrap: nowrap;
        }

        .filter-btn {
            height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            padding: 0 13px;
            border: 1px solid #dedfd9;
            border-radius: 10px;
            background: #fff;
            color: #737c74;
            font-family: 'Inter',sans-serif;
            font-size: 9px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
            transition:
                border-color .18s ease,
                background .18s ease,
                color .18s ease;
        }

        .filter-btn:hover {
            border-color: #bdc4bc;
            background: #f5f7f3;
            color: #171918;
        }

        .filter-btn.active {
            border-color: #171918;
            background: #171918;
            color: #fff;
        }

        html.dark .filter-btn {
            border-color: #2d322d;
            background: #191c19;
            color: #818981;
        }

        html.dark .filter-btn:hover {
            border-color: #4b524b;
            background: #202420;
            color: #fff;
        }

        html.dark .filter-btn.active {
            border-color: #fff;
            background: #fff;
            color: #171918;
        }

        .btn-register {
            height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            flex: 0 0 auto;
            padding: 0 15px;
            border: 1px solid #171918;
            border-radius: 10px;
            background: #171918;
            color: #fff;
            font-family: 'Inter',sans-serif;
            font-size: 10px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-register:hover {
            border-color: #536254;
            background: #536254;
        }

        .btn-register svg {
            width: 15px;
            height: 15px;
        }

        html.dark .btn-register {
            border-color: #fff;
            background: #fff;
            color: #171918;
        }

        html.dark .btn-register:hover {
            border-color: #dfe4df;
            background: #dfe4df;
        }

        /* DEVICE GRID */

        .device-grid {
            display: grid;
            grid-template-columns: repeat(3,minmax(0,1fr));
            gap: 12px;
        }

        .device-card {
            position: relative;
            min-width: 0;
            overflow: hidden;
            padding: 17px;
            border: 1px solid #dedfd9;
            border-top-width: 3px;
            border-radius: 16px;
            background: #fff;
            transition:
                transform .18s ease,
                border-color .18s ease,
                box-shadow .18s ease,
                opacity .18s ease;
        }

        .device-card:hover {
            transform: translateY(-2px);
            border-color: #c4cac3;
            box-shadow: 0 9px 26px rgba(0,0,0,.045);
        }

        html.dark .device-card {
            border-color: #2d322d;
            background: #191c19;
        }

        html.dark .device-card:hover {
            border-color: #454b45;
            box-shadow: none;
        }

        .device-card.status-active,
        .device-card.status-online {
            border-top-color: #738b77;
        }

        .device-card.status-warning {
            border-top-color: #9a846a;
        }

        .device-card.status-offline,
        .device-card.status-inactive {
            border-top-color: #a38a86;
            opacity: .93;
        }

        .device-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 12px;
        }

        .device-id-badge {
            min-width: 0;
            max-width: 100%;
            display: inline-flex;
            align-items: center;
            overflow: hidden;
            padding: 6px 9px;
            border: 1px solid #dfe3dd;
            border-radius: 8px;
            background: #f5f7f3;
            color: #344036 !important;
            font-family: 'Manrope',sans-serif;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .04em;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark .device-id-badge {
            border-color: #343a34 !important;
            background: #111311 !important;
            color: #d9e0d9 !important;
        }

        .device-actions {
            display: flex;
            align-items: center;
            gap: 5px;
            flex-shrink: 0;
        }

        .icon-btn {
            width: 31px;
            height: 31px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #dedfd9;
            border-radius: 8px;
            background: #fff;
            color: #737b74;
            cursor: pointer;
        }

        .icon-btn:hover {
            border-color: #bcc4bb;
            color: #171918;
            background: #f5f7f3;
        }

        .icon-btn.warn:hover {
            border-color: #9c866c;
            color: #8a765f;
        }

        .icon-btn.danger:hover {
            border-color: #b08b86;
            color: #8a6662;
        }

        html.dark .icon-btn {
            border-color: #2d322d;
            background: #111311;
            color: #858e85;
        }

        html.dark .icon-btn:hover {
            border-color: #4d554d;
            background: #202420;
            color: #fff;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            padding: 4px 7px;
            border-radius: 999px;
            font-size: 8px;
            font-weight: 800;
        }

        .badge-active {
            border: 1px solid #d6e1d7;
            background: #edf2ed;
            color: #647565;
        }

        .badge-warning {
            border: 1px solid #e4d8cc;
            background: #f5efea;
            color: #8a7561;
        }

        .badge-inactive,
        .badge-offline {
            border: 1px solid #e0dedc;
            background: #f3f2f0;
            color: #7f827f;
        }

        html.dark .badge-active {
            border-color: #3a463c;
            background: #202820;
            color: #91a493;
        }

        html.dark .badge-warning {
            border-color: #4c4339;
            background: #29231d;
            color: #b4a28f;
        }

        html.dark .badge-inactive,
        html.dark .badge-offline {
            border-color: #343834;
            background: #111311;
            color: #858d85;
        }

        .device-type-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 12px;
            padding: 6px 9px;
            border: 1px solid #dbe1da;
            border-radius: 8px;
            background: #f3f6f1;
            color: #647565;
            font-size: 8px;
            font-weight: 700;
        }

        html.dark .device-type-chip {
            border-color: #343b34;
            background: #111511;
            color: #91a493;
        }

        .assigned-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            padding: 10px;
            border: 1px solid #e2e6e0;
            border-radius: 10px;
            background: #f7f8f5;
        }

        html.dark .assigned-row {
            border-color: #2b312b;
            background: #111311;
        }

        .dev-avatar {
            width: 35px;
            height: 35px;
            flex: 0 0 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            background: #e8eee7;
            color: #647565;
            font-family: 'Manrope',sans-serif;
            font-size: 10px;
            font-weight: 800;
        }

        html.dark .dev-avatar {
            background: #202820;
            color: #91a493;
        }

        .assigned-name {
            color: #171918;
            font-size: 11px;
            font-weight: 700;
        }

        html.dark .assigned-name {
            color: #fff;
        }

        .assigned-sub {
            margin-top: 2px;
            color: #919991;
            font-size: 8px;
        }

        .unassigned-tag {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 7px;
            border-radius: 7px;
            background: #f1f2ef;
            color: #7d857e !important;
            font-size: 8px;
            font-weight: 700;
        }

        html.dark .unassigned-tag {
            background: #111311;
            color: #8d958d !important;
        }

        .device-card > div > a {
            color: #647565 !important;
            font-size: 9px !important;
            font-weight: 700 !important;
            text-decoration: none !important;
        }

        html.dark .device-card > div > a {
            color: #91a493 !important;
        }

        .battery-row {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 11px;
        }

        .battery-bar-wrap {
            flex: 1;
            height: 6px;
            overflow: hidden;
            border-radius: 999px;
            background: #e6e9e4;
        }

        html.dark .battery-bar-wrap {
            background: #292e29;
        }

        .battery-bar {
            height: 100%;
            border-radius: 999px;
            transition: width .5s ease;
        }

        .battery-pct {
            min-width: 31px;
            text-align: right;
            font-size: 9px;
            font-weight: 800;
        }

        .device-meta {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 9px;
            margin-top: 9px;
        }

        .meta-item {
            min-width: 0;
            overflow: hidden;
            color: #6f7770;
            font-size: 9px;
            line-height: 1.4;
        }

        html.dark .meta-item {
            color: #969e96;
        }

        .meta-item strong {
            display: block;
            margin-bottom: 3px;
            overflow: hidden;
            color: #919991;
            font-size: 8px;
            font-weight: 700;
            letter-spacing: .06em;
            text-overflow: ellipsis;
            text-transform: uppercase;
            white-space: nowrap;
        }

        html.dark .meta-item strong {
            color: #727b72;
        }

        .btn-wifi-card {
            width: 100%;
            min-height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            margin-top: 14px;
            padding: 0 12px;
            border: 1px solid #171918;
            border-radius: 9px;
            background: #171918;
            color: #fff;
            font-family: 'Inter',sans-serif;
            font-size: 9px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-wifi-card:hover {
            background: #536254 !important;
            border-color: #536254;
        }

        .btn-wifi-card:disabled {
            cursor: default;
        }

        html.dark .btn-wifi-card {
            border-color: #fff;
            background: #fff;
            color: #171918;
        }

        html.dark .btn-wifi-card:hover {
            border-color: #dfe4df !important;
            background: #dfe4df !important;
        }

        .empty-state {
            grid-column: 1/-1;
            min-height: 250px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 30px 20px;
            border: 1px dashed #cfd5cd;
            border-radius: 14px;
            background: #fafaf8;
            color: #8c948d;
            text-align: center;
        }

        html.dark .empty-state {
            border-color: #353b35;
            background: #111311;
        }

        .empty-state i {
            margin-bottom: 11px;
            font-size: 30px;
            opacity: .45;
        }

        .empty-state h3 {
            margin: 0;
            color: #171918;
            font-family: 'Manrope',sans-serif;
            font-size: 14px;
            font-weight: 700;
        }

        html.dark .empty-state h3 {
            color: #fff;
        }

        .empty-state p {
            max-width: 420px;
            margin: 6px 0 0;
            color: #8b938c;
            font-size: 10px;
            line-height: 1.6;
        }

        /* MODALS */

        .modal-overlay {
            position: fixed;
            inset: 0;
            z-index: 10000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 18px;
            background: rgba(17,19,17,.48);
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-box {
            width: 100%;
            max-width: 500px;
            max-height: calc(100vh - 36px);
            overflow-y: auto;
            padding: 23px;
            border: 1px solid #dedfd9;
            border-radius: 18px;
            background: #fff;
            box-shadow: 0 22px 55px rgba(0,0,0,.14);
            animation: modalSlideUp .22s ease;
        }

        html.dark .modal-box {
            border-color: #2d322d;
            background: #191c19;
            box-shadow: 0 22px 55px rgba(0,0,0,.38);
        }

        @keyframes modalSlideUp {
            from {
                opacity: 0;
                transform: translateY(16px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-title {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #171918;
            font-family: 'Manrope',sans-serif;
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -.035em;
        }

        html.dark .modal-title {
            color: #fff;
        }

        .modal-title svg {
            width: 17px;
            height: 17px;
            color: #647565;
        }

        html.dark .modal-title svg {
            color: #91a493;
        }

        .modal-subtitle {
            margin: 7px 0 18px;
            color: #7c847d;
            font-size: 10px;
            line-height: 1.65;
        }

        html.dark .modal-subtitle {
            color: #939b93;
        }

        .modal-subtitle strong {
            color: #171918;
        }

        html.dark .modal-subtitle strong {
            color: #fff;
        }

        .modal-subtitle code {
            padding: 2px 5px;
            border-radius: 4px;
            background: #f0f2ed;
            color: #647565;
            font-family: monospace;
            font-size: 9px;
        }

        html.dark .modal-subtitle code {
            background: #111311;
            color: #91a493;
        }

        .form-group-modal {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin-bottom: 13px;
        }

        .form-label-modal {
            color: #5f675f;
            font-size: 10px;
            font-weight: 700;
        }

        html.dark .form-label-modal {
            color: #b3bbb3;
        }

        .form-input-modal {
            width: 100%;
            height: 42px;
            padding: 0 12px;
            border: 1px solid #dedfd9;
            border-radius: 9px;
            outline: none;
            background: #fafaf8;
            color: #171918;
            font-family: 'Inter',sans-serif;
            font-size: 11px;
        }

        html.dark .form-input-modal {
            border-color: #343a34;
            background: #111311;
            color: #fff;
        }

        .form-hint {
            color: #8d958d;
            font-size: 9px;
            line-height: 1.5;
        }

        .modal-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 17px;
        }

        .btn-cancel,
        .btn-save,
        .btn-danger-solid {
            min-height: 39px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 0 13px;
            border-radius: 9px;
            font-family: 'Inter',sans-serif;
            font-size: 10px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-cancel {
            border: 1px solid #dedfd9;
            background: #fff;
            color: #70756f;
        }

        .btn-cancel:hover {
            border-color: #bbc2ba;
            background: #f5f7f3;
            color: #171918;
        }

        html.dark .btn-cancel {
            border-color: #343a34;
            background: #191c19;
            color: #929a92;
        }

        .btn-save {
            border: 1px solid #171918;
            background: #171918;
            color: #fff;
        }

        .btn-save:hover {
            border-color: #536254;
            background: #536254;
        }

        html.dark .btn-save {
            border-color: #fff;
            background: #fff;
            color: #171918;
        }

        .btn-danger-solid {
            border: 1px solid #7d605b;
            background: #7d605b;
            color: #fff;
        }

        .confirm-icon-box {
            width: 52px;
            height: 52px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            border-radius: 14px;
        }

        .confirm-icon-box.orange {
            background: #f2ece6;
            color: #8a765f;
        }

        .confirm-icon-box.red {
            background: #f2e9e7;
            color: #8a6662;
        }

        html.dark .confirm-icon-box.orange {
            background: #29231e;
            color: #b49e89;
        }

        html.dark .confirm-icon-box.red {
            background: #291f1d;
            color: #b59690;
        }

        .network-list {
            max-height: 260px;
            margin-bottom: 15px;
            overflow-y: auto;
            border: 1px solid #dedfd9;
            border-radius: 12px;
        }

        html.dark .network-list {
            border-color: #2d322d;
        }

        .network-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px 13px;
            border-bottom: 1px solid #e7e9e4;
            border-left: 3px solid transparent;
            cursor: pointer;
            transition:
                background .15s ease,
                border-left-color .15s ease,
                transform .12s ease;
        }

        .network-row:last-child {
            border-bottom: 0;
        }

        .network-row:hover {
            background: #f6f8f4;
            border-left-color: #b6c0b5;
        }

        .network-row.selected {
            background: #edf2ed;
            border-left-color: #647565;
        }

        html.dark .network-row {
            border-color: #252a25;
        }

        html.dark .network-row:hover {
            background: #202420;
            border-left-color: #667267;
        }

        html.dark .network-row.selected {
            background: #222a22;
            border-left-color: #91a493;
        }

        .net-left {
            min-width: 0;
            flex: 1;
        }

        .net-name {
            overflow: hidden;
            color: #171918;
            font-size: 11px;
            font-weight: 700;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark .net-name {
            color: #fff;
        }

        .btn-select {
            min-width: 66px;
            height: 31px;
            padding: 0 9px;
            border: 1px solid #bfc7be;
            border-radius: 8px;
            background: transparent;
            color: #647565;
            font-family: 'Inter',sans-serif;
            font-size: 9px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-select:hover,
        .btn-select.selected {
            border-color: #647565;
            background: #647565;
            color: #fff;
        }

        html.dark .btn-select {
            border-color: #566156;
            color: #a2b1a4;
        }

        html.dark .btn-select:hover,
        html.dark .btn-select.selected {
            border-color: #91a493;
            background: #91a493;
            color: #171918;
        }

        .wifi-status {
            display: none;
            margin-bottom: 12px;
            padding: 9px 11px;
            border-radius: 8px;
            font-size: 10px;
            line-height: 1.5;
        }

        .wifi-status.info {
            display: block;
            border: 1px solid #dedfd9;
            background: #f3f4f1;
            color: #70756f;
        }

        .wifi-status.success {
            display: block;
            border: 1px solid #d7e2d7;
            background: #edf3ed;
            color: #647565;
        }

        .wifi-status.error {
            display: block;
            border: 1px solid #e2d5d2;
            background: #f7eeeb;
            color: #876b65;
        }

        html.dark .wifi-status.info {
            border-color: #2d322d;
            background: #111311;
            color: #919991;
        }

        html.dark .wifi-status.success {
            border-color: #374238;
            background: #202820;
            color: #91a493;
        }

        html.dark .wifi-status.error {
            border-color: #473735;
            background: #291f1d;
            color: #b79890;
        }

        .toast-container {
            position: fixed;
            top: 82px;
            right: 16px;
            z-index: 20000;
            display: flex;
            flex-direction: column;
            gap: 7px;
            max-width: min(360px,calc(100vw - 32px));
        }

        .toast {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 11px 13px;
            border: 1px solid #dedfd9;
            border-radius: 10px;
            background: #fff;
            color: #171918;
            box-shadow: 0 12px 30px rgba(0,0,0,.09);
            font-size: 10px;
            font-weight: 700;
        }

        html.dark .toast {
            border-color: #2d322d;
            background: #191c19;
            color: #fff;
            box-shadow: 0 12px 30px rgba(0,0,0,.3);
        }

        .toast.success i {
            color: #647565;
        }

        .toast.error i {
            color: #8a6964;
        }

        @media (max-width:1150px) {

            .stats-row {
                grid-template-columns: repeat(3,minmax(0,1fr));
            }

            .toolbar {
                grid-template-columns: minmax(240px,1fr) auto;
            }

            .filter-btns {
                grid-column: 2;
            }

            .btn-register {
                grid-column: 2;
                justify-self: end;
            }

            .device-grid {
                grid-template-columns: repeat(2,minmax(0,1fr));
            }

        }

        @media (max-width:760px) {

            .device-shell {
                padding: 16px 12px 38px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
                gap: 10px;
            }

            .page-title {
                font-size: 33px;
            }

            .page-subtitle {
                font-size: 12px;
            }

            .stats-row {
                grid-template-columns: repeat(2,minmax(0,1fr));
            }

            .toolbar {
                display: flex;
                flex-direction: column;
                align-items: stretch;
                gap: 8px;
            }

            .search-box {
                width: 100%;
            }

            .filter-btns {
                width: 100%;
                display: grid;
                grid-template-columns: repeat(5,minmax(0,1fr));
                gap: 5px;
            }

            .filter-btn {
                width: 100%;
                min-width: 0;
                padding: 0 5px;
                font-size: 8px;
            }

            .btn-register {
                width: 100%;
            }

            .device-grid {
                grid-template-columns: 1fr;
            }

        }

        @media (max-width:500px) {

            .filter-btns {
                grid-template-columns: repeat(2,minmax(0,1fr));
            }

            .filter-btn:last-child {
                grid-column: 1 / -1;
            }

            .device-card {
                padding: 14px;
            }

            .device-meta {
                grid-template-columns: 1fr;
            }

            .modal-box {
                padding: 18px;
                border-radius: 15px;
            }

            .modal-actions {
                flex-direction: column-reverse;
            }

            .btn-cancel,
            .btn-save,
            .btn-danger-solid {
                width: 100%;
            }

        }

        @media (max-width:430px) {

            .device-shell {
                padding: 10px 9px 28px;
            }

            .page-title {
                font-size: 29px;
            }

            .stat-card {
                padding: 12px;
                gap: 8px;
            }

            .stat-icon {
                width: 35px;
                height: 35px;
                flex-basis: 35px;
            }

            .stat-val {
                font-size: 20px;
            }

            .stat-lbl {
                font-size: 7px;
            }

            .info-banner {
                padding: 12px;
            }

        }

    </style>

</head>

<body>

    <div
        class="toast-container"
        id="toastContainer"
    ></div>

    <?php include 'navbar.php'; ?>

    <main class="main-content">

        <div class="device-shell">

            <div class="page-header">

                <div>

                    <p class="page-kicker">
                        Hardware management
                    </p>

                    <h1 class="page-title">
                        Device Setup
                    </h1>

                    <p class="page-subtitle">
                        Register and monitor ESP32 smart toy devices.
                    </p>

                </div>

                <div
                    class="refresh-indicator"
                    id="refreshIndicator"
                >

                    <span class="refresh-dot"></span>

                    <span>
                        Live · refreshing in
                        <strong id="refreshCountdown">10</strong>s
                    </span>

                </div>

            </div>


            <div class="info-banner">

                <i class="fas fa-info-circle"></i>

                <div>

                    <strong>How it works:</strong>
                    Power on the ESP32 and it connects automatically.

                    <br><br>

                    <strong>First time?</strong>
                    Register the device ID, then assign it to a student in

                    <a href="add-student.php">
                        Add Student
                        <i
                            class="fas fa-arrow-right"
                            style="font-size:8px"
                        ></i>
                    </a>

                </div>

            </div>


            <?php if (!$devExists): ?>

                <div class="db-warn">

                    <i class="fas fa-exclamation-triangle"></i>

                    The
                    <strong>devices</strong>
                    table was not found. Run the database migration first.

                </div>

            <?php endif; ?>


            <?php if ($success_msg): ?>

                <div class="page-alert success">

                    <i class="fas fa-check-circle"></i>

                    <?= htmlspecialchars($success_msg) ?>

                </div>

            <?php endif; ?>


            <?php if ($error_msg): ?>

                <div class="page-alert error">

                    <i class="fas fa-exclamation-circle"></i>

                    <?= htmlspecialchars($error_msg) ?>

                </div>

            <?php endif; ?>


            <div class="stats-row">

                <div class="stat-card">
                    <div class="stat-icon">
                        <i data-lucide="cpu"></i>
                    </div>

                    <div>
                        <div
                            class="stat-val"
                            id="statTotal"
                        >
                            <?= $total ?>
                        </div>

                        <div class="stat-lbl">
                            Total Devices
                        </div>
                    </div>
                </div>


                <div class="stat-card">
                    <div class="stat-icon">
                        <i data-lucide="wifi"></i>
                    </div>

                    <div>
                        <div
                            class="stat-val"
                            id="statActive"
                        >
                            <?= $active ?>
                        </div>

                        <div class="stat-lbl">
                            Active / Online
                        </div>
                    </div>
                </div>


                <div class="stat-card">
                    <div class="stat-icon">
                        <i data-lucide="battery-low"></i>
                    </div>

                    <div>
                        <div
                            class="stat-val"
                            id="statWarning"
                        >
                            <?= $warning ?>
                        </div>

                        <div class="stat-lbl">
                            Low Battery / Warning
                        </div>
                    </div>
                </div>


                <div class="stat-card">
                    <div class="stat-icon">
                        <i data-lucide="unplug"></i>
                    </div>

                    <div>
                        <div
                            class="stat-val"
                            id="statOffline"
                        >
                            <?= $offline ?>
                        </div>

                        <div class="stat-lbl">
                            Offline / Inactive
                        </div>
                    </div>
                </div>


                <div class="stat-card">
                    <div class="stat-icon">
                        <i data-lucide="link-2-off"></i>
                    </div>

                    <div>
                        <div
                            class="stat-val"
                            id="statUnassigned"
                        >
                            <?= $unassigned ?>
                        </div>

                        <div class="stat-lbl">
                            Unassigned
                        </div>
                    </div>
                </div>

            </div>


            <div class="toolbar">

                <div class="search-box">

                    <i data-lucide="search"></i>

                    <input
                        type="text"
                        id="devSearch"
                        placeholder="Search device ID, student..."
                        oninput="filterDevices()"
                    >

                </div>


                <div class="filter-btns">

                    <button
                        class="filter-btn active"
                        onclick="setFilter(this,'all')"
                    >
                        All
                    </button>

                    <button
                        class="filter-btn"
                        onclick="setFilter(this,'active')"
                    >
                        Active
                    </button>

                    <button
                        class="filter-btn"
                        onclick="setFilter(this,'warning')"
                    >
                        Warning
                    </button>

                    <button
                        class="filter-btn"
                        onclick="setFilter(this,'offline inactive')"
                    >
                        Offline
                    </button>

                    <button
                        class="filter-btn"
                        onclick="setFilter(this,'unassigned')"
                    >
                        Unassigned
                    </button>

                </div>


                <?php if ($devExists): ?>

                    <button
                        class="btn-register"
                        onclick="openAddModal()"
                    >
                        <i data-lucide="plus"></i>
                        Register Device
                    </button>

                <?php endif; ?>

            </div>


            <div
                class="device-grid"
                id="deviceGrid"
            >

                <?php if (empty($devices)): ?>

                    <div class="empty-state">

                        <i class="fas fa-microchip"></i>

                        <h3>
                            <?= $devExists
                                ? 'No devices registered yet'
                                : 'Database table missing'
                            ?>
                        </h3>

                        <p>
                            <?= $devExists
                                ? 'Click <strong>Register Device</strong> to add your first ESP32 smart toy.'
                                : 'Create the <strong>devices</strong> table in your database.'
                            ?>
                        </p>

                    </div>

                <?php else: ?>

                    <?php foreach ($devices as $dev):

                        $devId =
                            $dev['device_id'] ?? '—';

                        $status =
                            strtolower(
                                $dev['status'] ??
                                'inactive'
                            );

                        $batt =
                            (int)(
                                $dev['battery_level'] ??
                                0
                            );

                        $lastSn =
                            $dev['last_seen'] ??
                            null;

                        $minsAgo =
                            isset(
                                $dev['mins_since_ping']
                            )
                                ? (int)
                                    $dev['mins_since_ping']
                                : null;

                        $lastSnHuman =
                            humanTime(
                                $lastSn,
                                $minsAgo
                            );

                        $ip =
                            $dev['ip_address'] ??
                            '—';

                        $fw =
                            $dev['firmware_version'] ??
                            '—';

                        $notes =
                            $dev['notes'] ??
                            '';

                        $mac =
                            $dev['mac_address'] ??
                            '—';

                        $loc =
                            $dev['location'] ??
                            '';

                        $stuName =
                            $dev['student_name'] ??
                            '';

                        $stuId =
                            $dev['student_id'] ??
                            '';

                        $bc =
                            battColor($batt);

                        $isAssigned =
                            !empty($stuId);

                        $isConnected =
                            !empty(
                                $dev['is_connected']
                            );

                    ?>

                        <div
                            class="device-card status-<?= htmlspecialchars($status) ?><?= $isConnected ? ' is-connected' : '' ?>"
                            data-device-id="<?= htmlspecialchars($devId) ?>"
                            data-status="<?= htmlspecialchars($status) ?>"
                            data-connected="<?= $isConnected ? '1' : '0' ?>"
                            data-assigned="<?= $isAssigned ? 'yes' : 'no' ?>"
                            data-search="<?= strtolower(htmlspecialchars($devId . ' ' . ($stuName ?: '') . ' ' . $loc)) ?>"
                        >

                            <div class="device-header">

                                <div class="device-id-badge">

                                    <i
                                        class="fas fa-microchip"
                                        style="margin-right:6px;opacity:.6"
                                    ></i>

                                    <?= htmlspecialchars($devId) ?>

                                </div>


                                <div
                                    style="
                                        display:flex;
                                        align-items:center;
                                        gap:6px
                                    "
                                >

                                    <span class="badge-wrap">
                                        <?= statusBadge($status, $isConnected) ?>
                                    </span>

                                    <div class="device-actions">

                                        <?php if ($isConnected): ?>

                                            <button
                                                class="icon-btn warn"
                                                title="Disconnect"
                                                onclick="confirmDisconnect('<?= htmlspecialchars(addslashes($devId)) ?>')"
                                            >
                                                <i class="fas fa-plug-circle-xmark"></i>
                                            </button>

                                        <?php endif; ?>


                                        <?php if ($isAssigned && $C['stu_id']): ?>

                                            <button
                                                class="icon-btn warn"
                                                title="Unassign"
                                                onclick="confirmUnassign('<?= htmlspecialchars(addslashes($devId)) ?>','<?= htmlspecialchars(addslashes($stuName)) ?>')"
                                            >
                                                <i class="fas fa-user-minus"></i>
                                            </button>

                                        <?php endif; ?>


                                        <button
                                            class="icon-btn danger"
                                            title="Delete"
                                            onclick="confirmDelete('<?= htmlspecialchars(addslashes($devId)) ?>')"
                                        >
                                            <i class="fas fa-trash"></i>
                                        </button>

                                    </div>

                                </div>

                            </div>


                            <div class="device-type-chip">

                                <i class="fas fa-puzzle-piece"></i>

                                ESP32 Smart Educational Toy · MPU6050

                            </div>


                            <?php if ($isAssigned && $stuName): ?>

                                <div class="assigned-row">

                                    <div class="dev-avatar">
                                        <?= initials($stuName) ?>
                                    </div>

                                    <div>

                                        <div class="assigned-name">
                                            <?= htmlspecialchars($stuName) ?>
                                        </div>

                                        <div class="assigned-sub">
                                            Assigned student
                                        </div>

                                    </div>

                                </div>

                            <?php else: ?>

                                <div style="margin-bottom:12px">

                                    <span class="unassigned-tag">

                                        <i class="fas fa-link-slash"></i>

                                        Not assigned to any student

                                    </span>

                                    <a
                                        href="add-student.php"
                                        style="margin-left:8px"
                                    >
                                        Assign
                                        <i
                                            class="fas fa-arrow-right"
                                            style="font-size:8px"
                                        ></i>
                                    </a>

                                </div>

                            <?php endif; ?>


                            <?php if ($C['batt']): ?>

                                <div class="battery-row">

                                    <i
                                        class="fas fa-battery-<?= battIcon($batt) ?>"
                                        style="
                                            color:<?= $bc ?>;
                                            font-size:15px
                                        "
                                    ></i>

                                    <div class="battery-bar-wrap">

                                        <div
                                            class="battery-bar"
                                            style="
                                                width:<?= $batt ?>%;
                                                background:<?= $bc ?>
                                            "
                                        ></div>

                                    </div>

                                    <span
                                        class="battery-pct"
                                        style="color:<?= $bc ?>"
                                    >
                                        <?= $batt ?>%
                                    </span>

                                </div>

                            <?php endif; ?>


                            <div class="device-meta">

                                <?php if ($C['seen']): ?>

                                    <div class="meta-item">

                                        <strong>
                                            <i
                                                class="fas fa-clock"
                                                style="margin-right:3px"
                                            ></i>
                                            Last Seen
                                        </strong>

                                        <span class="last-seen-val">
                                            <?= htmlspecialchars($lastSnHuman) ?>
                                        </span>

                                    </div>

                                <?php endif; ?>


                                <?php if ($C['ip']): ?>

                                    <div class="meta-item">

                                        <strong>
                                            <i
                                                class="fas fa-network-wired"
                                                style="margin-right:3px"
                                            ></i>
                                            IP
                                        </strong>

                                        <?= htmlspecialchars($ip) ?>

                                    </div>

                                <?php endif; ?>


                                <?php if ($C['fw']): ?>

                                    <div class="meta-item">

                                        <strong>
                                            <i
                                                class="fas fa-code-branch"
                                                style="margin-right:3px"
                                            ></i>
                                            Firmware
                                        </strong>

                                        <?= htmlspecialchars($fw) ?>

                                    </div>

                                <?php endif; ?>


                                <?php if ($C['mac'] && $mac !== ''): ?>

                                    <div class="meta-item">

                                        <strong>
                                            <i
                                                class="fas fa-fingerprint"
                                                style="margin-right:3px"
                                            ></i>
                                            MAC
                                        </strong>

                                        <?= htmlspecialchars($mac) ?>

                                    </div>

                                <?php endif; ?>


                                <?php if ($loc): ?>

                                    <div
                                        class="meta-item"
                                        style="grid-column:1/-1"
                                    >

                                        <strong>
                                            <i
                                                class="fas fa-map-marker-alt"
                                                style="margin-right:3px"
                                            ></i>
                                            Location
                                        </strong>

                                        <?= htmlspecialchars($loc) ?>

                                    </div>

                                <?php endif; ?>


                                <?php if ($notes): ?>

                                    <div
                                        class="meta-item"
                                        style="grid-column:1/-1"
                                    >

                                        <strong>
                                            <i
                                                class="fas fa-sticky-note"
                                                style="margin-right:3px"
                                            ></i>
                                            Notes
                                        </strong>

                                        <?= htmlspecialchars($notes) ?>

                                    </div>

                                <?php endif; ?>

                            </div>


                            <?php if ($isConnected): ?>

                                <button
                                    class="btn-wifi-card"
                                    id="connect-btn-<?= htmlspecialchars($devId, ENT_QUOTES) ?>"
                                    disabled
                                >

                                    <i data-lucide="circle-check"></i>

                                    Connected

                                </button>

                            <?php elseif (in_array($status, ['online','active','low_battery','warning'])): ?>

                                <button
                                    class="btn-wifi-card"
                                    id="connect-btn-<?= htmlspecialchars($devId, ENT_QUOTES) ?>"
                                    onclick="activateDevice('<?= htmlspecialchars($devId, ENT_QUOTES) ?>', this)"
                                >

                                    <i data-lucide="plug"></i>

                                    Connect

                                </button>

                            <?php else: ?>

                                <button
                                    class="btn-wifi-card"
                                    id="connect-btn-<?= htmlspecialchars($devId, ENT_QUOTES) ?>"
                                    onclick="openPingModal('<?= htmlspecialchars($devId, ENT_QUOTES) ?>')"
                                    style="background:#737d73"
                                >

                                    <i data-lucide="radio"></i>

                                    Scan for Device

                                </button>

                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </div>

    </main>


    <div
        class="modal-overlay"
        id="addModal"
    >

        <div class="modal-box">

            <div class="modal-title">

                <i data-lucide="plus-circle"></i>

                Register New Device

            </div>

            <p class="modal-subtitle">

                Only the
                <strong>Device ID</strong>
                is required. It must exactly match the
                <code>DEVICE_ID</code>
                constant in the Arduino
                <code>.ino</code>
                file.

                <br><br>

                Example:
                <code>DEV001</code>

            </p>

            <form
                method="POST"
                action="device_setup.php"
            >

                <input
                    type="hidden"
                    name="action"
                    value="add_device"
                >

                <div class="form-group-modal">

                    <label class="form-label-modal">
                        Device ID
                        <span style="color:#876966">*</span>
                    </label>

                    <input
                        type="text"
                        name="new_device_id"
                        class="form-input-modal"
                        placeholder="e.g. DEV001"
                        required
                        autofocus
                    >

                    <span class="form-hint">
                        Open the Arduino Serial Monitor. The Device ID is printed on first boot.
                    </span>

                </div>

                <div class="modal-actions">

                    <button
                        type="button"
                        class="btn-cancel"
                        onclick="closeModal('addModal')"
                    >
                        <i data-lucide="x"></i>
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="btn-save"
                    >
                        <i data-lucide="save"></i>
                        Register
                    </button>

                </div>

            </form>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="unassignModal"
    >

        <div
            class="modal-box"
            style="max-width:390px;text-align:center"
        >

            <div class="confirm-icon-box orange">
                <i class="fas fa-user-minus"></i>
            </div>

            <h3
                style="
                    margin:0 0 7px;
                    font-family:'Manrope',sans-serif;
                    font-size:19px;
                    font-weight:800
                "
            >
                Unassign Device?
            </h3>

            <p
                style="
                    margin:0;
                    color:#7c847d;
                    font-size:11px;
                    line-height:1.6
                "
            >
                Remove

                <strong
                    id="unassignStudentLabel"
                    style="color:#8a765f"
                ></strong>

                from device

                <strong
                    id="unassignDevLabel"
                    style="color:#647565"
                ></strong>?
            </p>

            <form
                method="POST"
                action="device_setup.php"
            >

                <input
                    type="hidden"
                    name="action"
                    value="unassign_device"
                >

                <input
                    type="hidden"
                    name="ua_device_id"
                    id="unassignDevId"
                >

                <div
                    class="modal-actions"
                    style="justify-content:center"
                >

                    <button
                        type="button"
                        class="btn-cancel"
                        onclick="closeModal('unassignModal')"
                    >
                        <i data-lucide="x"></i>
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="btn-save"
                    >
                        <i class="fas fa-user-minus"></i>
                        Unassign
                    </button>

                </div>

            </form>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="disconnectModal"
    >

        <div
            class="modal-box"
            style="max-width:390px;text-align:center"
        >

            <div class="confirm-icon-box orange">
                <i class="fas fa-plug-circle-xmark"></i>
            </div>

            <h3
                style="
                    margin:0 0 7px;
                    font-family:'Manrope',sans-serif;
                    font-size:19px;
                    font-weight:800
                "
            >
                Disconnect Device?
            </h3>

            <p
                style="
                    margin:0;
                    color:#7c847d;
                    font-size:11px;
                    line-height:1.6
                "
            >
                Stop live monitoring for

                <strong
                    id="disconnectDevLabel"
                    style="color:#647565"
                ></strong>?

                The assigned student stays linked.
            </p>

            <form
                method="POST"
                action="device_setup.php"
            >

                <input
                    type="hidden"
                    name="action"
                    value="disconnect_device"
                >

                <input
                    type="hidden"
                    name="dc_device_id"
                    id="disconnectDevId"
                >

                <div
                    class="modal-actions"
                    style="justify-content:center"
                >

                    <button
                        type="button"
                        class="btn-cancel"
                        onclick="closeModal('disconnectModal')"
                    >
                        <i data-lucide="x"></i>
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="btn-save"
                    >
                        <i class="fas fa-plug-circle-xmark"></i>
                        Disconnect
                    </button>

                </div>

            </form>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="deleteModal"
    >

        <div
            class="modal-box"
            style="max-width:390px;text-align:center"
        >

            <div class="confirm-icon-box red">
                <i class="fas fa-trash"></i>
            </div>

            <h3
                style="
                    margin:0 0 7px;
                    font-family:'Manrope',sans-serif;
                    font-size:19px;
                    font-weight:800
                "
            >
                Delete Device?
            </h3>

            <p
                style="
                    margin:0;
                    color:#7c847d;
                    font-size:11px
                "
            >
                Permanently remove

                <strong
                    id="deleteDevLabel"
                    style="color:#8a6662"
                ></strong>?
            </p>

            <form
                method="POST"
                action="device_setup.php"
            >

                <input
                    type="hidden"
                    name="action"
                    value="delete_device"
                >

                <input
                    type="hidden"
                    name="del_device_id"
                    id="deleteDevId"
                >

                <div
                    class="modal-actions"
                    style="justify-content:center"
                >

                    <button
                        type="button"
                        class="btn-cancel"
                        onclick="closeModal('deleteModal')"
                    >
                        <i data-lucide="x"></i>
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="btn-danger-solid"
                    >
                        <i class="fas fa-trash"></i>
                        Delete
                    </button>

                </div>

            </form>

        </div>

    </div>


    <div
        class="modal-overlay"
        id="pingModal"
    >

        <div
            class="modal-box"
            style="max-width:540px"
        >

            <div class="modal-title">

                <i data-lucide="radio"></i>

                Available Devices

            </div>

            <p class="modal-subtitle">

                Devices currently pinging the server.

                Select one to activate monitoring for

                <strong id="pingModalCardId"></strong>.

            </p>


            <div
                id="pingModalStatus"
                class="wifi-status"
            ></div>


            <div
                id="pingDeviceList"
                class="network-list"
                style="min-height:80px"
            >

                <div
                    style="
                        padding:32px;
                        text-align:center;
                        color:#8d958d;
                        font-size:10px
                    "
                >

                    <i
                        class="fas fa-circle-notch fa-spin"
                        style="
                            font-size:22px;
                            display:block;
                            margin-bottom:10px;
                            opacity:.4
                        "
                    ></i>

                    Loading available devices…

                </div>

            </div>


            <div class="modal-actions">

                <button
                    class="btn-cancel"
                    onclick="closeModal('pingModal')"
                >
                    <i data-lucide="x"></i>
                    Cancel
                </button>

                <button
                    class="btn-save"
                    id="pingConnectBtn"
                    onclick="confirmPingConnect()"
                    disabled
                >
                    <i data-lucide="plug"></i>

                    <span id="pingConnectLabel">
                        Connect
                    </span>

                </button>

            </div>

        </div>

    </div>


    <script>

        const notifBtn =
            document.getElementById('notifBtn');

        const notifPanel =
            document.getElementById('notifPanel');

        if (notifBtn) {

            notifBtn.addEventListener(
                'click',
                function(e) {

                    e.stopPropagation();

                    if (notifPanel) {
                        notifPanel.classList.toggle('open');
                    }

                }
            );

        }

        document.addEventListener(
            'click',
            function(e) {

                if (
                    notifPanel &&
                    !notifPanel.contains(e.target) &&
                    e.target !== notifBtn
                ) {

                    notifPanel.classList.remove('open');

                }

            }
        );


        let activeFilter = 'all';


        function setFilter(btn,f) {

            activeFilter = f;

            document
                .querySelectorAll('.filter-btn')
                .forEach(
                    b =>
                        b.classList.remove('active')
                );

            btn.classList.add('active');

            filterDevices();

        }


        function filterDevices() {

            const input =
                document.getElementById(
                    'devSearch'
                );

            const q =
                input
                    ? input.value.toLowerCase()
                    : '';


            document
                .querySelectorAll('.device-card')
                .forEach(
                    card => {

                        const matchQ =
                            !q ||
                            card.dataset.search.includes(q);


                        const matchF =
                            activeFilter === 'all'
                                ? true
                                : activeFilter === 'unassigned'
                                    ? card.dataset.assigned === 'no'
                                    : activeFilter === 'active'
                                        ? card.dataset.connected === '1'
                                        : activeFilter === 'warning'
                                            ? (
                                                activeFilter
                                                    .split(' ')
                                                    .includes(
                                                        card.dataset.status
                                                    ) ||
                                                card.dataset.status ===
                                                    'low_battery'
                                            )
                                            : activeFilter
                                                .split(' ')
                                                .includes(
                                                    card.dataset.status
                                                );


                        card.style.display =
                            matchQ && matchF
                                ? ''
                                : 'none';

                    }
                );

        }


        function closeModal(id) {

            const el =
                document.getElementById(id);

            if (el) {
                el.classList.remove('active');
            }

        }


        function openAddModal() {

            document
                .getElementById(
                    'addModal'
                )
                .classList.add('active');

        }


        function confirmDelete(id) {

            document
                .getElementById(
                    'deleteDevLabel'
                )
                .textContent = id;

            document
                .getElementById(
                    'deleteDevId'
                )
                .value = id;

            document
                .getElementById(
                    'deleteModal'
                )
                .classList.add('active');

        }


        function confirmDisconnect(id) {

            document
                .getElementById(
                    'disconnectDevLabel'
                )
                .textContent = id;

            document
                .getElementById(
                    'disconnectDevId'
                )
                .value = id;

            document
                .getElementById(
                    'disconnectModal'
                )
                .classList.add('active');

        }


        function confirmUnassign(id,name) {

            document
                .getElementById(
                    'unassignDevLabel'
                )
                .textContent = id;

            document
                .getElementById(
                    'unassignStudentLabel'
                )
                .textContent = name;

            document
                .getElementById(
                    'unassignDevId'
                )
                .value = id;

            document
                .getElementById(
                    'unassignModal'
                )
                .classList.add('active');

        }


        document
            .querySelectorAll(
                '.modal-overlay'
            )
            .forEach(
                o => {

                    o.addEventListener(
                        'click',
                        e => {

                            if (e.target === o) {
                                o.classList.remove(
                                    'active'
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

            const c =
                document.getElementById(
                    'toastContainer'
                );

            const t =
                document.createElement(
                    'div'
                );

            t.className =
                'toast ' + type;

            t.innerHTML =
                `<i class="fas fa-${
                    type === 'success'
                        ? 'check-circle'
                        : 'exclamation-circle'
                }"></i> ${msg}`;

            c.appendChild(t);

            setTimeout(
                () => {

                    t.style.opacity = '0';

                    t.style.transform =
                        'translateY(-5px)';

                    t.style.transition =
                        'opacity .25s ease,transform .25s ease';

                    setTimeout(
                        () => t.remove(),
                        260
                    );

                },
                3500
            );

        }


        document
            .querySelectorAll(
                '.page-alert'
            )
            .forEach(
                el => {

                    setTimeout(
                        () => {

                            el.style.transition =
                                'opacity .5s';

                            el.style.opacity =
                                '0';

                            setTimeout(
                                () => el.remove(),
                                500
                            );

                        },
                        4000
                    );

                }
            );


        let _refreshInterval = null;
        let _countdown = 10;


        function startLiveRefresh() {

            updateCountdown();

            _refreshInterval =
                setInterval(
                    () => {

                        _countdown--;

                        const el =
                            document.getElementById(
                                'refreshCountdown'
                            );

                        if (el) {
                            el.textContent =
                                _countdown;
                        }

                        if (_countdown <= 0) {

                            _countdown = 10;

                            fetchDeviceUpdates();

                        }

                    },
                    1000
                );

        }


        function updateCountdown() {

            const el =
                document.getElementById(
                    'refreshCountdown'
                );

            if (el) {
                el.textContent =
                    _countdown;
            }

        }


        function fetchDeviceUpdates() {

            fetch(
                '../api/get_device_data.php?scope=devices'
            )
            .then(
                r => r.json()
            )
            .then(
                json => {

                    if (
                        json.status !== 'ok' ||
                        !json.data
                    ) {
                        return;
                    }

                    applyDeviceUpdates(
                        json.data
                    );

                }
            )
            .catch(
                () => {}
            );

        }


        function applyDeviceUpdates(
            devices
        ) {

            let active = 0;
            let offline = 0;
            let warning = 0;
            let unassigned = 0;


            devices.forEach(
                dev => {

                    const card =
                        document.querySelector(
                            `.device-card[data-device-id="${CSS.escape(dev.device_id)}"]`
                        );

                    if (!card) {
                        return;
                    }


                    let status =
                        (
                            dev.status ||
                            'offline'
                        ).toLowerCase();


                    if (
                        dev.mins_since_ping > 2 &&
                        status !== 'offline'
                    ) {
                        status = 'offline';
                    }


                    const isConnected =
                        !!dev.is_connected &&
                        status !== 'offline';


                    card.className =
                        card.className
                            .replace(
                                /status-\S+/g,
                                ''
                            )
                            .replace(
                                /\bis-connected\b/g,
                                ''
                            )
                            .trim();


                    card.classList.add(
                        'status-' + status
                    );


                    if (isConnected) {
                        card.classList.add(
                            'is-connected'
                        );
                    }


                    card.dataset.status =
                        status;

                    card.dataset.connected =
                        isConnected
                            ? '1'
                            : '0';


                    const badgeWrap =
                        card.querySelector(
                            '.badge-wrap'
                        );

                    if (badgeWrap) {
                        badgeWrap.innerHTML =
                            statusBadgeJS(
                                status,
                                isConnected
                            );
                    }


                    const lsEl =
                        card.querySelector(
                            '.last-seen-val'
                        );

                    if (lsEl) {
                        lsEl.textContent =
                            humanTimeJS(
                                dev.mins_since_ping
                            );
                    }


                    const batt =
                        parseInt(
                            dev.battery_pct
                        ) || 0;


                    const bar =
                        card.querySelector(
                            '.battery-bar'
                        );

                    const pct =
                        card.querySelector(
                            '.battery-pct'
                        );

                    const ico =
                        card.querySelector(
                            '.fa-battery-full,.fa-battery-three-quarters,.fa-battery-half,.fa-battery-quarter'
                        );


                    if (bar) {

                        const bc =
                            batt >= 60
                                ? '#718b77'
                                : batt >= 30
                                    ? '#9a846a'
                                    : '#98726d';


                        bar.style.width =
                            batt + '%';

                        bar.style.background =
                            bc;


                        if (pct) {

                            pct.textContent =
                                batt + '%';

                            pct.style.color =
                                bc;

                        }


                        if (ico) {
                            ico.style.color =
                                bc;
                        }

                    }


                    if (isConnected) {
                        active++;
                    }
                    else if (
                        status === 'offline' ||
                        status === 'inactive'
                    ) {
                        offline++;
                    }


                    if (
                        batt < 20 ||
                        status === 'warning' ||
                        status === 'low_battery'
                    ) {
                        warning++;
                    }


                    if (
                        card.dataset.assigned === 'no'
                    ) {
                        unassigned++;
                    }

                }
            );


            const activeEl =
                document.getElementById(
                    'statActive'
                );

            const offlineEl =
                document.getElementById(
                    'statOffline'
                );

            const warningEl =
                document.getElementById(
                    'statWarning'
                );

            const unassignedEl =
                document.getElementById(
                    'statUnassigned'
                );


            if (activeEl) {
                activeEl.textContent =
                    active;
            }

            if (offlineEl) {
                offlineEl.textContent =
                    offline;
            }

            if (warningEl) {
                warningEl.textContent =
                    warning;
            }

            if (unassignedEl) {
                unassignedEl.textContent =
                    unassigned;
            }


            updateConnectButtons(
                devices
            );

            filterDevices();

        }


        function statusBadgeJS(
            s,
            isConnected
        ) {

            const icon =
                s === 'warning' ||
                s === 'low_battery'

                    ? '<i class="fas fa-exclamation-triangle" style="font-size:8px;margin-right:3px"></i>'

                    : s === 'offline'

                        ? '<i class="fas fa-times" style="font-size:8px;margin-right:3px"></i>'

                        : '<i class="fas fa-circle" style="font-size:6px;vertical-align:middle;margin-right:3px"></i>';


            if (
                s === 'low_battery'
            ) {

                return isConnected
                    ? `<span class="badge badge-warning">${icon}Active · Low Battery</span>`
                    : `<span class="badge badge-warning">${icon}Low Battery</span>`;

            }


            const map = {

                active:
                    `<span class="badge badge-active">${icon}Active</span>`,

                online:
                    `<span class="badge badge-active">${icon}Online</span>`,

                inactive:
                    `<span class="badge badge-inactive">${icon}Inactive</span>`,

                warning:
                    `<span class="badge badge-warning">${icon}Warning</span>`,

                offline:
                    `<span class="badge badge-offline">${icon}Offline</span>`

            };


            return (
                map[s] ||
                `<span class="badge badge-inactive">${icon}${s}</span>`
            );

        }


        function humanTimeJS(
            minsAgo
        ) {

            if (
                minsAgo === null ||
                minsAgo === undefined
            ) {
                return 'Never';
            }


            minsAgo =
                parseInt(minsAgo);


            if (
                isNaN(minsAgo)
            ) {
                return 'Never';
            }


            if (minsAgo < 1) {
                return 'Just now';
            }


            if (minsAgo < 60) {
                return minsAgo +
                    ' min ago';
            }


            if (minsAgo < 1440) {
                return (
                    Math.round(
                        minsAgo / 60 * 10
                    ) / 10
                ) + 'h ago';
            }


            return (
                Math.round(
                    minsAgo / 1440
                )
            ) + ' day(s) ago';

        }


        startLiveRefresh();


        let _pingTargetCardId = null;
        let _pingSelectedId = null;


        function openPingModal(
            cardDeviceId
        ) {

            _pingTargetCardId =
                cardDeviceId;

            _pingSelectedId =
                null;


            document
                .getElementById(
                    'pingModalCardId'
                )
                .textContent =
                cardDeviceId;


            document
                .getElementById(
                    'pingConnectBtn'
                )
                .disabled = true;


            document
                .getElementById(
                    'pingConnectLabel'
                )
                .textContent =
                'Connect';


            setPingStatus(
                '',
                ''
            );


            document
                .getElementById(
                    'pingDeviceList'
                )
                .innerHTML =
                '<div style="padding:32px;text-align:center;color:#8d958d;font-size:10px">' +
                    '<i class="fas fa-circle-notch fa-spin" style="font-size:22px;display:block;margin-bottom:10px;opacity:.4"></i>' +
                    'Loading available devices…' +
                '</div>';


            document
                .getElementById(
                    'pingModal'
                )
                .classList.add(
                    'active'
                );


            fetchPingingDevices();

        }


        function setPingStatus(
            msg,
            type
        ) {

            const el =
                document.getElementById(
                    'pingModalStatus'
                );

            el.className =
                'wifi-status' +
                (
                    type
                        ? ' ' + type
                        : ''
                );

            el.innerHTML =
                msg;

        }


        function fetchPingingDevices() {

            fetch(
                '../api/get_pinging_devices.php'
            )
            .then(
                r => r.json()
            )
            .then(
                data => {

                    if (!data.success) {

                        setPingStatus(
                            '<i class="fas fa-exclamation-triangle"></i> ' +
                            (
                                data.message ||
                                'Failed to load devices.'
                            ),
                            'error'
                        );

                        document
                            .getElementById(
                                'pingDeviceList'
                            )
                            .innerHTML =
                                '<div style="padding:28px;text-align:center;color:#8d958d;font-size:10px">Could not load device list.</div>';

                        return;
                    }

                    renderPingDevices(
                        data.devices
                    );

                }
            )
            .catch(
                () => {

                    setPingStatus(
                        '<i class="fas fa-exclamation-triangle"></i> Could not reach server.',
                        'error'
                    );

                    document
                        .getElementById(
                            'pingDeviceList'
                        )
                        .innerHTML =
                            '<div style="padding:28px;text-align:center;color:#8d958d;font-size:10px">Server unreachable.</div>';

                }
            );

        }


        function signalIcon(
            sig
        ) {

            const map = {

                Excellent:{
                    color:'#708c76'
                },

                Strong:{
                    color:'#708c76'
                },

                Good:{
                    color:'#9a846a'
                },

                Medium:{
                    color:'#9a846a'
                },

                Weak:{
                    color:'#98726d'
                },

                None:{
                    color:'#9aa19a'
                }

            };


            const s =
                map[sig] ||
                map.None;


            return `
                <i
                    class="fas fa-wifi"
                    style="
                        color:${s.color};
                        font-size:13px
                    "
                ></i>
            `;

        }


        function battIcon(
            pct
        ) {

            const color =
                pct > 50
                    ? '#718b77'
                    : pct > 20
                        ? '#9a846a'
                        : '#98726d';


            return `
                <span
                    style="
                        font-size:9px;
                        color:${color}
                    "
                >
                    <i class="fas fa-battery-half"></i>
                    ${pct}%
                </span>
            `;

        }


        function secsAgoText(
            s
        ) {

            if (s < 5) {
                return 'Just now';
            }

            if (s < 60) {
                return s + 's ago';
            }

            return (
                Math.round(
                    s / 60
                )
            ) + 'm ago';

        }


        function renderPingDevices(
            devices
        ) {

            const list =
                document.getElementById(
                    'pingDeviceList'
                );


            if (
                !devices ||
                devices.length === 0
            ) {

                list.innerHTML =
                    '<div style="padding:32px;text-align:center;color:#8d958d;font-size:10px">' +
                        '<i data-lucide="radio" style="width:30px;height:30px;display:block;margin:0 auto 12px;opacity:.2"></i>' +
                        '<strong style="color:#667067">No devices detected</strong><br>' +
                        '<span style="font-size:9px">Power on the ESP32 and wait a few seconds, then try again.</span>' +
                        '<br><br>' +
                        '<button class="btn-save" style="padding:8px 15px;font-size:10px" onclick="fetchPingingDevices()">' +
                            '<i data-lucide="refresh-cw"></i> Refresh' +
                        '</button>' +
                    '</div>';


                if (window.lucide) {
                    lucide.createIcons();
                }

                return;

            }


            list.innerHTML =
                devices.map(
                    (
                        d,
                        i
                    ) => {

                        const safe =
                            d.device_id.replace(
                                /'/g,
                                "\\'"
                            );


                        const isThis =
                            d.device_id ===
                            _pingTargetCardId;


                        const stuTag =
                            d.student_name
                                ? `
                                    <span
                                        style="
                                            font-size:9px;
                                            color:#8b938c;
                                            margin-top:2px;
                                            display:block
                                        "
                                    >
                                        <i
                                            class="fas fa-user"
                                            style="
                                                margin-right:3px;
                                                opacity:.6
                                            "
                                        ></i>
                                        ${d.student_name}
                                    </span>
                                `
                                : `
                                    <span
                                        style="
                                            font-size:9px;
                                            color:#8b938c;
                                            margin-top:2px;
                                            display:block
                                        "
                                    >
                                        Unassigned
                                    </span>
                                `;


                        const activeBadge =
                            d.is_connected
                                ? `
                                    <span class="badge badge-active">
                                        Connected
                                    </span>
                                `
                                : '';


                        return `

                            <div
                                class="network-row${isThis ? ' selected' : ''}"
                                id="pingrow-${i}"
                                data-device="${safe}"
                                data-idx="${i}"
                            >

                                <div
                                    class="net-left"
                                    style="
                                        display:flex;
                                        flex-direction:column;
                                        align-items:flex-start;
                                        gap:2px
                                    "
                                >

                                    <div
                                        style="
                                            display:flex;
                                            align-items:center;
                                            gap:7px
                                        "
                                    >

                                        <span class="net-name">

                                            <i
                                                class="fas fa-microchip"
                                                style="margin-right:4px;opacity:.6"
                                            ></i>

                                            ${d.device_id}

                                        </span>

                                        ${activeBadge}

                                    </div>

                                    ${stuTag}

                                </div>


                                <div
                                    style="
                                        display:flex;
                                        align-items:center;
                                        gap:8px;
                                        flex-shrink:0
                                    "
                                >

                                    ${signalIcon(d.signal_strength)}

                                    ${battIcon(d.battery_pct)}

                                    <span
                                        style="
                                            font-size:9px;
                                            color:#8b938c
                                        "
                                    >
                                        ${secsAgoText(d.secs_ago)}
                                    </span>

                                    <button
                                        class="btn-select${isThis ? ' selected' : ''}"
                                        id="selbtn-${i}"
                                        type="button"
                                    >
                                        ${
                                            isThis
                                                ? 'Selected'
                                                : 'Select'
                                        }
                                    </button>

                                </div>

                            </div>

                        `;

                    }
                ).join('');


            list
                .querySelectorAll(
                    '.network-row'
                )
                .forEach(
                    row => {

                        row.addEventListener(
                            'click',
                            function() {

                                selectPingDevice(
                                    this.dataset.device,
                                    parseInt(
                                        this.dataset.idx
                                    )
                                );

                            }
                        );

                    }
                );


            const matchIdx =
                devices.findIndex(
                    d =>
                        d.device_id ===
                        _pingTargetCardId
                );


            if (matchIdx !== -1) {

                selectPingDevice(
                    _pingTargetCardId,
                    matchIdx
                );

            }


            setPingStatus(
                `<i class="fas fa-check-circle"></i> ${devices.length} device${devices.length > 1 ? 's' : ''} found online. Select one and click Connect.`,
                'success'
            );

        }


        function selectPingDevice(
            deviceId,
            idx
        ) {

            _pingSelectedId =
                deviceId;


            document
                .querySelectorAll(
                    '#pingDeviceList .network-row'
                )
                .forEach(
                    r =>
                        r.classList.remove(
                            'selected'
                        )
                );


            document
                .querySelectorAll(
                    '#pingDeviceList .btn-select'
                )
                .forEach(
                    b => {

                        b.textContent =
                            'Select';

                        b.classList.remove(
                            'selected'
                        );

                    }
                );


            const row =
                document.getElementById(
                    'pingrow-' + idx
                );


            if (row) {

                row.classList.add(
                    'selected'
                );

                row.style.transform =
                    'scale(.99)';

                setTimeout(
                    () =>
                        row.style.transform =
                            '',
                    120
                );

            }


            const btn =
                document.getElementById(
                    'selbtn-' + idx
                );


            if (btn) {

                btn.innerHTML =
                    '<i class="fas fa-check" style="margin-right:4px"></i>Selected';

                btn.classList.add(
                    'selected'
                );

            }


            document
                .getElementById(
                    'pingConnectBtn'
                )
                .disabled = false;


            document
                .getElementById(
                    'pingConnectLabel'
                )
                .textContent =
                'Connect ' +
                deviceId;

        }


        function confirmPingConnect() {

            if (!_pingSelectedId) {
                return;
            }


            document
                .getElementById(
                    'pingConnectBtn'
                )
                .disabled = true;


            document
                .getElementById(
                    'pingConnectLabel'
                )
                .textContent =
                'Connecting…';


            setPingStatus(
                '<i class="fas fa-circle-notch fa-spin"></i> Activating device <strong>' +
                _pingSelectedId +
                '</strong>…',
                'info'
            );


            const body =
                new FormData();


            body.append(
                'device_id',
                _pingSelectedId
            );


            fetch(
                '../api/activate_device.php',
                {
                    method:'POST',
                    body
                }
            )
            .then(
                r => r.json()
            )
            .then(
                data => {

                    if (data.success) {

                        setPingStatus(
                            '<i class="fas fa-check-circle"></i> Device <strong>' +
                            _pingSelectedId +
                            '</strong> is now Active. Monitoring is live!',
                            'success'
                        );


                        document
                            .getElementById(
                                'pingConnectLabel'
                            )
                            .textContent =
                            'Connected';


                        const card =
                            document.querySelector(
                                `.device-card[data-device-id="${CSS.escape(_pingSelectedId)}"]`
                            );


                        if (card) {

                            card.className =
                                card.className
                                    .replace(
                                        /status-\S+/g,
                                        ''
                                    )
                                    .trim();


                            card.classList.add(
                                'status-active',
                                'is-connected'
                            );


                            card.dataset.status =
                                'active';

                            card.dataset.connected =
                                '1';


                            const badgeWrap =
                                card.querySelector(
                                    '.badge-wrap'
                                );


                            if (badgeWrap) {

                                badgeWrap.innerHTML =
                                    statusBadgeJS(
                                        'active',
                                        true
                                    );

                            }


                            const cardBtn =
                                document.getElementById(
                                    'connect-btn-' +
                                    _pingSelectedId
                                );


                            if (cardBtn) {

                                cardBtn.disabled =
                                    true;

                                cardBtn.innerHTML =
                                    '<i data-lucide="circle-check"></i> Connected';

                                cardBtn.onclick =
                                    null;

                            }

                        }


                        const statActive =
                            document.getElementById(
                                'statActive'
                            );


                        if (statActive) {

                            statActive.textContent =
                                parseInt(
                                    statActive.textContent ||
                                    '0'
                                ) + 1;

                        }


                        if (window.lucide) {
                            lucide.createIcons();
                        }


                        showToast(
                            'Device ' +
                            _pingSelectedId +
                            ' is now Active. Monitoring is live!',
                            'success'
                        );


                        setTimeout(
                            () =>
                                closeModal(
                                    'pingModal'
                                ),
                            1800
                        );

                    }
                    else {

                        setPingStatus(
                            '<i class="fas fa-exclamation-triangle"></i> ' +
                            (
                                data.message ||
                                'Failed to activate.'
                            ),
                            'error'
                        );


                        document
                            .getElementById(
                                'pingConnectBtn'
                            )
                            .disabled = false;


                        document
                            .getElementById(
                                'pingConnectLabel'
                            )
                            .textContent =
                            'Connect ' +
                            _pingSelectedId;

                    }

                }
            )
            .catch(
                () => {

                    setPingStatus(
                        '<i class="fas fa-exclamation-triangle"></i> Could not reach server.',
                        'error'
                    );


                    document
                        .getElementById(
                            'pingConnectBtn'
                        )
                        .disabled = false;


                    document
                        .getElementById(
                            'pingConnectLabel'
                        )
                        .textContent =
                        'Connect ' +
                        _pingSelectedId;

                }
            );

        }


        function activateDevice(
            deviceId,
            btn
        ) {

            btn.disabled =
                true;


            btn.innerHTML =
                '<span style="display:inline-block;width:12px;height:12px;border:2px solid rgba(255,255,255,.35);border-top-color:#fff;border-radius:50%;animation:spin .65s linear infinite"></span> Connecting…';


            const body =
                new FormData();


            body.append(
                'device_id',
                deviceId
            );


            fetch(
                '../api/activate_device.php',
                {
                    method:'POST',
                    body
                }
            )
            .then(
                r => r.json()
            )
            .then(
                data => {

                    if (data.success) {

                        btn.innerHTML =
                            '<i data-lucide="circle-check"></i> Connected';

                        btn.disabled =
                            true;

                        btn.onclick =
                            null;


                        const card =
                            btn.closest(
                                '.device-card'
                            );


                        card.className =
                            card.className
                                .replace(
                                    /status-\S+/g,
                                    ''
                                )
                                .trim();


                        card.classList.add(
                            'status-active',
                            'is-connected'
                        );


                        card.dataset.status =
                            'active';

                        card.dataset.connected =
                            '1';


                        const badgeWrap =
                            card.querySelector(
                                '.badge-wrap'
                            );


                        if (badgeWrap) {

                            badgeWrap.innerHTML =
                                statusBadgeJS(
                                    'active',
                                    true
                                );

                        }


                        const statActive =
                            document.getElementById(
                                'statActive'
                            );


                        if (statActive) {

                            statActive.textContent =
                                parseInt(
                                    statActive.textContent ||
                                    '0'
                                ) + 1;

                        }


                        showToast(
                            'Device ' +
                            deviceId +
                            ' is now Active. Monitoring is live!',
                            'success'
                        );

                    }
                    else {

                        btn.disabled =
                            false;

                        btn.innerHTML =
                            '<i data-lucide="plug"></i> Connect';

                        showToast(
                            data.message ||
                            'Failed to activate device.',
                            'error'
                        );

                    }


                    if (window.lucide) {
                        lucide.createIcons();
                    }

                }
            )
            .catch(
                () => {

                    btn.disabled =
                        false;

                    btn.innerHTML =
                        '<i data-lucide="plug"></i> Connect';

                    showToast(
                        'Could not reach server. Check your connection.',
                        'error'
                    );

                    if (window.lucide) {
                        lucide.createIcons();
                    }

                }
            );

        }


        function updateConnectButtons(
            devices
        ) {

            devices.forEach(
                dev => {

                    const btn =
                        document.getElementById(
                            'connect-btn-' +
                            dev.device_id
                        );


                    if (!btn) {
                        return;
                    }


                    const card =
                        btn.closest(
                            '.device-card'
                        );


                    const status =
                        (
                            card &&
                            card.dataset.status
                        ) ||
                        'offline';


                    const isConnected =
                        !!dev.is_connected;


                    const isPinging =
                        [
                            'online',
                            'active',
                            'low_battery',
                            'warning'
                        ].includes(
                            status
                        );


                    if (isConnected) {

                        btn.disabled =
                            true;

                        btn.innerHTML =
                            '<i data-lucide="circle-check"></i> Connected';

                        btn.onclick =
                            null;

                        btn.style.background =
                            '';

                    }
                    else if (isPinging) {

                        btn.disabled =
                            false;

                        btn.innerHTML =
                            '<i data-lucide="plug"></i> Connect';

                        btn.style.background =
                            '';

                        btn.onclick =
                            function() {

                                activateDevice(
                                    dev.device_id,
                                    btn
                                );

                            };

                    }
                    else {

                        btn.disabled =
                            false;

                        btn.innerHTML =
                            '<i data-lucide="radio"></i> Scan for Device';

                        btn.style.background =
                            '#737d73';

                        btn.onclick =
                            function() {

                                openPingModal(
                                    dev.device_id
                                );

                            };

                    }

                }
            );


            if (window.lucide) {
                lucide.createIcons();
            }

        }


        document.addEventListener(
            'DOMContentLoaded',
            function() {

                if (window.lucide) {
                    lucide.createIcons();
                }

            }
        );

    </script>

</body>
</html>