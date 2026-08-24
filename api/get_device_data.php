<?php


header('Content-Type: application/json');
header('Cache-Control: no-store');

// Only allow GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

// Session guard 
session_start();
if (empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

// Without this every poll monitor.js every 3 s + script.js every 30s holds

session_write_close();

require_once '../config/db.php';

$scope     = trim($_GET['scope']      ?? 'students');
$teacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : null;
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : null;

// If teacher is logged in always scope to their own students
if (!empty($_SESSION['teacher_id'])) {
    $teacherId = (int)$_SESSION['teacher_id'];
}

try {
    $db = getDB();

    // Colour palette for student cards 
    $colours = [
        'linear-gradient(135deg,#9D4EDD,#FF6B9D)',
        'linear-gradient(135deg,#06D6A0,#4CC9F0)',
        'linear-gradient(135deg,#FF8C42,#FFC947)',
        'linear-gradient(135deg,#667eea,#764ba2)',
        'linear-gradient(135deg,#10b981,#06d6a0)',
        'linear-gradient(135deg,#f59e0b,#ff8c42)',
        'linear-gradient(135deg,#8b5cf6,#c77dff)',
        'linear-gradient(135deg,#06b6d4,#3b82f6)',
    ];

   
    // students full list with live device data 
   
    if ($scope === 'students') {

        $sql = <<<'SQL'
            SELECT
                s.id,
                s.first_name,
                s.last_name,
                s.date_of_birth,
                s.gender,
                s.condition_adhd,
                s.condition_autism,

                d.device_id,
                d.toy_type,
                d.is_connected,
                -- Auto-downgrade to 'offline' 
                CASE
                    WHEN d.last_ping IS NULL                               THEN 'offline'
                    WHEN TIMESTAMPDIFF(SECOND, d.last_ping, NOW()) > 120
                         AND d.status != 'offline'                         THEN 'offline'
                    ELSE d.status
                END AS device_status,
                d.battery_pct,
                d.signal_strength,
                d.last_ping,
                d.firmware_ver,

                -- CURDATE()
                -- idx_recorded. DATE(col)=CURDATE() wraps the column and forces a full scan.
                ROUND(
                    COUNT(CASE WHEN sr.recorded_at >= CURDATE() THEN 1 END) * 5 / 60
                , 1) AS today_activity_hours,

                ROUND(
                    SUM(CASE
                        WHEN sr.recorded_at >= CURDATE()
                         AND sr.behavior IN ('calm','focused_play','self_regulation')
                        THEN 1 ELSE 0
                    END) * 100.0 /
                    NULLIF(COUNT(CASE WHEN sr.recorded_at >= CURDATE() THEN 1 END), 0)
                , 1) AS positive_behavior_pct,

                (SELECT COUNT(*) FROM alerts a
                 WHERE a.student_id = s.id
                   AND a.created_at >= CURDATE()) AS alerts_today,

                ROUND(
                    SUM(CASE
                        WHEN sr.recorded_at >= CURDATE()
                         AND sr.behavior IN ('calm','focused_play')
                        THEN 1 ELSE 0
                    END) * 5 / 60
                , 1) AS focus_time_hours,

                -- subquery running once per student row.
                -- Replaced with a derived-table JOIN so MySQL resolves it in one pas
                lb.behavior AS latest_behavior,

                SUM(CASE WHEN sr.recorded_at>=CURDATE() AND sr.behavior='calm'            THEN 1 ELSE 0 END) AS cnt_calm,
                SUM(CASE WHEN sr.recorded_at>=CURDATE() AND sr.behavior='focused_play'    THEN 1 ELSE 0 END) AS cnt_focused_play,
                SUM(CASE WHEN sr.recorded_at>=CURDATE() AND sr.behavior='self_regulation' THEN 1 ELSE 0 END) AS cnt_self_regulation,
                SUM(CASE WHEN sr.recorded_at>=CURDATE() AND sr.behavior='agitation'       THEN 1 ELSE 0 END) AS cnt_agitation,
                SUM(CASE WHEN sr.recorded_at>=CURDATE() AND sr.behavior='aggressive'      THEN 1 ELSE 0 END) AS cnt_aggressive,
                SUM(CASE WHEN sr.recorded_at>=CURDATE() AND sr.behavior='throwing'        THEN 1 ELSE 0 END) AS cnt_throwing

            FROM students s
            LEFT JOIN devices d ON d.student_id = s.id

            -- Derive the latest behavior per device in a single pass instead of N subqueries
            LEFT JOIN (
                SELECT r.device_id, r.behavior
                FROM   sensor_readings r
                INNER JOIN (
                    SELECT device_id, MAX(recorded_at) AS max_ts
                    FROM   sensor_readings
                    GROUP  BY device_id
                ) latest ON latest.device_id = r.device_id
                        AND latest.max_ts     = r.recorded_at
            ) lb ON lb.device_id = d.device_id

            LEFT JOIN sensor_readings sr ON sr.device_id = d.device_id
SQL;

        $params = [];
        $types  = '';
        $where  = [];

        if ($teacherId) {
            $where[]  = 's.teacher_id = ?';
            $types   .= 'i';
            $params[] = $teacherId;
        }
        if ($studentId) {
            $where[]  = 's.id = ?';
            $types   .= 'i';
            $params[] = $studentId;
        }

        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' GROUP BY s.id, d.id ORDER BY s.first_name ASC';

        $stmt = $db->prepare($sql);
        if ($params) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();

        $students = [];
        $index    = 0;
        while ($row = $result->fetch_assoc()) {

            // Build condition string
            $conditions = [];
            if ($row['condition_adhd'])   $conditions[] = 'ADHD';
            if ($row['condition_autism']) $conditions[] = 'Autism';
            $conditionStr = implode(' + ', $conditions) ?: 'Unknown';

            // Age from date of birth
            $dob = new DateTime($row['date_of_birth'] ?? 'now');
            $age = $dob->diff(new DateTime())->y;

            // Uptime time since last_ping
            $uptime = '—';
            if ($row['last_ping'] && $row['device_status'] === 'online') {
                $diff    = (new DateTime())->diff(new DateTime($row['last_ping']));
                $uptime  = ($diff->h > 0 ? $diff->h . 'h ' : '') . $diff->i . 'm';
            }

            // dashboard must only ever show Active Now / live data for
            // a device the teacher has actually clicked Connect on. status alone
            $isConnected = !empty($row['is_connected']);
            $jsStatus    = ($isConnected && ($row['device_status'] ?? 'offline') !== 'offline')
                ? 'active'
                : 'inactive';

            $students[] = [
                'id'               => (int)$row['id'],
                'name'             => $row['first_name'] . ' ' . $row['last_name'],
                'initials'         => strtoupper(substr($row['first_name'],0,1) . substr($row['last_name'],0,1)),
                'age'              => $age,
                'condition'        => $conditionStr,
                'device'           => $row['device_id'] ? 'Device #' . ltrim(str_replace('DEV','',$row['device_id']),'0') : '—',
                'device_id'        => $row['device_id'] ?? '—',
                'toy_type'         => $row['toy_type']  ?? '—',
                'status'           => $jsStatus,
                'color'            => $colours[$index % count($colours)],
                'todayActivity'    => ($row['today_activity_hours'] ?? 0) . 'h',
                'positiveBehavior' => (float)($row['positive_behavior_pct'] ?? 0),
                'alertsToday'      => (int)($row['alerts_today'] ?? 0),
                'battery'          => (int)($row['battery_pct']  ?? 0),
                'signal'           => $row['signal_strength'] ?? 'None',
                'focusTime'        => ($row['focus_time_hours'] ?? 0) . 'h',
                'uptime'           => $uptime,
                'latestBehavior'   => $row['latest_behavior'] ?? 'calm',
                'firmwareVer'      => $row['firmware_ver']   ?? '—',
                'lastPing'         => $row['last_ping']      ?? null,
                'deviceStatus'     => $row['device_status']  ?? 'offline',
                'behaviorBreakdown'=> [
                    'calm'            => (int)($row['cnt_calm']            ?? 0),
                    'focused_play'    => (int)($row['cnt_focused_play']    ?? 0),
                    'self_regulation' => (int)($row['cnt_self_regulation'] ?? 0),
                    'agitation'       => (int)($row['cnt_agitation']       ?? 0),
                    'aggressive'      => (int)($row['cnt_aggressive']      ?? 0),
                    'throwing'        => (int)($row['cnt_throwing']        ?? 0),
                ],
            ];
            $index++;
        }
        $stmt->close();
        $db->close();

        echo json_encode(['status' => 'ok', 'data' => $students]);
        exit;
    }

   
    // devices  — admin IoT devices table
   
    if ($scope === 'devices') {

        $sql = '
            SELECT
                d.device_id,
                d.toy_type,
                d.status,
                d.is_connected,
                d.battery_pct,
                d.signal_strength,
                d.firmware_ver,
                d.last_ping,
                CONCAT(s.first_name, " ", s.last_name) AS student_name,
                TIMESTAMPDIFF(MINUTE, d.last_ping, NOW()) AS mins_since_ping
            FROM devices d
            LEFT JOIN students s ON s.id = d.student_id
            ORDER BY d.device_id ASC
        ';

        $result  = $db->query($sql);
        $devices = [];
        while ($row = $result->fetch_assoc()) {
            $minsAgo = (int)($row['mins_since_ping'] ?? 9999);
            if ($minsAgo < 2)       $lastSeen = 'Just now';
            elseif ($minsAgo < 60)  $lastSeen = $minsAgo . ' min ago';
            else                    $lastSeen = round($minsAgo / 60, 1) . 'h ago';

            $devices[] = [
                'device_id'      => $row['device_id'],
                'student_name'   => $row['student_name'] ?? 'Unassigned',
                'toy_type'       => $row['toy_type']     ?? '—',
                'status'         => $row['status'],
                'is_connected'   => !empty($row['is_connected']),
                'battery_pct'    => (int)$row['battery_pct'],
                'signal'         => $row['signal_strength'],
                'firmware_ver'   => $row['firmware_ver'] ?? '—',
                'last_seen'      => $lastSeen,
                // FIX: include mins_since_ping so JS applyDeviceUpdates() can
                // auto-mark devices offline when no ping received > 2 min
                'mins_since_ping' => $minsAgo,
            ];
        }
        $db->close();

        echo json_encode(['status' => 'ok', 'data' => $devices]);
        exit;
    }

   
    // alerts  — recent unread alerts for nav badge + alert list
   
    if ($scope === 'alerts') {

        $sql = '
            SELECT
                a.id,
                a.severity,
                a.type,
                a.message,
                a.is_read,
                a.created_at,
                CONCAT(s.first_name, " ", s.last_name) AS student_name,
                a.device_id,
                TIMESTAMPDIFF(MINUTE, a.created_at, NOW()) AS mins_ago
            FROM alerts a
            LEFT JOIN students s ON s.id = a.student_id
        ';

        $where  = [];
        $params = [];
        $types  = '';

        if ($teacherId) {
            $where[]  = 'a.teacher_id = ?';
            $types   .= 'i';
            $params[] = $teacherId;
        }

        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY a.created_at DESC LIMIT 20';

        $stmt = $db->prepare($sql);
        if ($params) $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result  = $stmt->get_result();

        $alerts = [];
        while ($row = $result->fetch_assoc()) {
            $m = (int)$row['mins_ago'];
            if ($m < 2)       $timeAgo = 'Just now';
            elseif ($m < 60)  $timeAgo = $m . ' minutes ago';
            elseif ($m < 120) $timeAgo = '1 hour ago';
            else              $timeAgo = round($m/60) . ' hours ago';

            $alerts[] = [
                'id'           => (int)$row['id'],
                'severity'     => $row['severity'],
                'type'         => $row['type'],
                'message'      => $row['message'],
                'student_name' => $row['student_name'] ?? 'Unknown',
                'device_id'    => $row['device_id'],
                'is_read'      => (bool)$row['is_read'],
                'time_ago'     => $timeAgo,
                'created_at'   => $row['created_at'],
            ];
        }
        $stmt->close();

        // Unread count reflects ALL unread alerts 
        if ($teacherId) {
            $uStmt = $db->prepare('SELECT COUNT(*) FROM alerts WHERE teacher_id = ? AND is_read = 0');
            $uStmt->bind_param('i', $teacherId);
        } else {
            $uStmt = $db->prepare('SELECT COUNT(*) FROM alerts WHERE is_read = 0');
        }
        $uStmt->execute();
        $uStmt->bind_result($unreadCnt);
        $uStmt->fetch();
        $uStmt->close();
        $db->close();

        echo json_encode([
            'status'     => 'ok',
            'unread'     => (int)$unreadCnt,
            'data'       => $alerts,
        ]);
        exit;
    }

   
    // stats dashboard stat cards
   
    if ($scope === 'stats') {

        // Total students
        $stStmt = $db->prepare('SELECT COUNT(*) FROM students WHERE teacher_id = ?');
        $stStmt->bind_param('i', $teacherId);
        $stStmt->execute();
        $stStmt->bind_result($totalStudents);
        $stStmt->fetch();
        $stStmt->close();

        // Average positive behavior % today across all teacher's students
        $pbSql = <<<'SQL'
            SELECT ROUND(
                SUM(CASE WHEN sr.behavior IN ('calm','focused_play','self_regulation') THEN 1 ELSE 0 END)
                * 100.0 / NULLIF(COUNT(sr.id), 0)
            , 1)
            FROM sensor_readings sr
            JOIN devices  d ON d.device_id  = sr.device_id
            JOIN students s ON s.id         = d.student_id
            WHERE s.teacher_id = ?
              AND DATE(sr.recorded_at) = CURDATE()
SQL;
        $pbStmt = $db->prepare($pbSql);
        $pbStmt->bind_param('i', $teacherId);
        $pbStmt->execute();
        $pbStmt->bind_result($avgPositive);
        $pbStmt->fetch();
        $pbStmt->close();

        // Total alerts today
        $alSql = '
            SELECT COUNT(*) FROM alerts a
            JOIN students s ON s.id = a.student_id
            WHERE s.teacher_id = ? AND DATE(a.created_at) = CURDATE()
        ';
        $alStmt = $db->prepare($alSql);
        $alStmt->bind_param('i', $teacherId);
        $alStmt->execute();
        $alStmt->bind_result($totalAlerts);
        $alStmt->fetch();
        $alStmt->close();

        // Average focus time today (hours)
        $ftSql = <<<'SQL'
            SELECT ROUND(
                SUM(CASE WHEN sr.behavior IN ('calm','focused_play') THEN 1 ELSE 0 END) * 5 / 60
                / NULLIF(COUNT(DISTINCT s.id), 0)
            , 1)
            FROM sensor_readings sr
            JOIN devices  d ON d.device_id = sr.device_id
            JOIN students s ON s.id        = d.student_id
            WHERE s.teacher_id = ?
              AND DATE(sr.recorded_at) = CURDATE()
SQL;
        $ftStmt = $db->prepare($ftSql);
        $ftStmt->bind_param('i', $teacherId);
        $ftStmt->execute();
        $ftStmt->bind_result($avgFocus);
        $ftStmt->fetch();
        $ftStmt->close();

        $db->close();

        echo json_encode([
            'status' => 'ok',
            'data'   => [
                'total_students'     => (int)($totalStudents ?? 0),
                'avg_positive_pct'   => (float)($avgPositive ?? 0),
                'total_alerts_today' => (int)($totalAlerts   ?? 0),
                'avg_focus_hours'    => (float)($avgFocus    ?? 0),
            ],
        ]);
        exit;
    }


    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Unknown scope parameter']);
    $db->close();

} catch (RuntimeException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}