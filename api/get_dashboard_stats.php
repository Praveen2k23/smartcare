<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['status'=>'error','message'=>'Method not allowed']);
    exit;
}

session_start();
if (empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['status'=>'error','message'=>'Unauthorized']);
    exit;
}
session_write_close();

require_once '../config/db.php';

$teacherId = !empty($_SESSION['teacher_id']) ? (int)$_SESSION['teacher_id'] : null;
$period    = in_array($_GET['period'] ?? '',['week','month','day']) ? $_GET['period'] : 'week';

$periodMap = [
    'day'   => ['INTERVAL 1 DAY',  'HOUR',  24],
    'week'  => ['INTERVAL 6 DAY',  'DAY',    7],
    'month' => ['INTERVAL 29 DAY', 'DAY',   30],
];
[$intervalSQL, $groupUnit, $points] = $periodMap[$period];

try {
    $db = getDB();

    // Teacher-scope 
    $tj = 'JOIN devices d2  ON d2.device_id = sr.device_id
           JOIN students s2 ON s2.id         = d2.student_id';
    $tw = $teacherId ? 'AND s2.teacher_id = ?' : '';

    // stat cards

    // Total students
    if ($teacherId) {
        $st = $db->prepare('SELECT COUNT(*) FROM students WHERE teacher_id=?');
        $st->bind_param('i',$teacherId);
    } else {
        $st = $db->prepare('SELECT COUNT(*) FROM students');
    }
    $st->execute(); $st->bind_result($totalStudents); $st->fetch(); $st->close();

    // New this month
    if ($teacherId) {
        $nm = $db->prepare('SELECT COUNT(*) FROM students WHERE teacher_id=? AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())');
        $nm->bind_param('i',$teacherId);
    } else {
        $nm = $db->prepare('SELECT COUNT(*) FROM students WHERE MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())');
    }
    $nm->execute(); $nm->bind_result($newThisMonth); $nm->fetch(); $nm->close();

    // Avg positive % today
    $pbSQL = "
        SELECT COALESCE(ROUND(AVG(sp),1),0) FROM (
            SELECT ROUND(SUM(sr.behavior IN('calm','focused_play','self_regulation'))*100.0/NULLIF(COUNT(*),0),1) AS sp
            FROM sensor_readings sr
            $tj
            WHERE DATE(sr.recorded_at)=CURDATE()
            $tw
            GROUP BY s2.id
        ) t";
    $pb = $db->prepare($pbSQL);
    if ($teacherId) $pb->bind_param('i',$teacherId);
    $pb->execute(); $pb->bind_result($avgPositiveToday); $pb->fetch(); $pb->close();

    // Avg positive % yesterday
    $pbYSQL = "
        SELECT COALESCE(ROUND(AVG(sp),1),0) FROM (
            SELECT ROUND(SUM(sr.behavior IN('calm','focused_play','self_regulation'))*100.0/NULLIF(COUNT(*),0),1) AS sp
            FROM sensor_readings sr
            $tj
            WHERE DATE(sr.recorded_at)=DATE_SUB(CURDATE(),INTERVAL 1 DAY)
            $tw
            GROUP BY s2.id
        ) t";
    $pbY = $db->prepare($pbYSQL);
    if ($teacherId) $pbY->bind_param('i',$teacherId);
    $pbY->execute(); $pbY->bind_result($avgPositiveYest); $pbY->fetch(); $pbY->close();

    // Total alerts today
    if ($teacherId) {
        $al = $db->prepare('SELECT COUNT(*) FROM alerts a JOIN students s ON s.id=a.student_id WHERE s.teacher_id=? AND DATE(a.created_at)=CURDATE()');
        $al->bind_param('i',$teacherId);
    } else {
        $al = $db->prepare('SELECT COUNT(*) FROM alerts WHERE DATE(created_at)=CURDATE()');
    }
    $al->execute(); $al->bind_result($totalAlertsToday); $al->fetch(); $al->close();

    // Unread alerts for notification badge
    if ($teacherId) {
        $unr = $db->prepare('SELECT COUNT(*) FROM alerts WHERE teacher_id=? AND is_read=0');
        $unr->bind_param('i',$teacherId);
    } else {
        $unr = $db->prepare('SELECT COUNT(*) FROM alerts WHERE is_read=0');
    }
    $unr->execute(); $unr->bind_result($unreadAlerts); $unr->fetch(); $unr->close();

    // Total alerts yesterday
    if ($teacherId) {
        $alY = $db->prepare('SELECT COUNT(*) FROM alerts a JOIN students s ON s.id=a.student_id WHERE s.teacher_id=? AND DATE(a.created_at)=DATE_SUB(CURDATE(),INTERVAL 1 DAY)');
        $alY->bind_param('i',$teacherId);
    } else {
        $alY = $db->prepare('SELECT COUNT(*) FROM alerts WHERE DATE(created_at)=DATE_SUB(CURDATE(),INTERVAL 1 DAY)');
    }
    $alY->execute(); $alY->bind_result($totalAlertsYest); $alY->fetch(); $alY->close();

    // Focus time today
    $ftSQL = "
        SELECT COALESCE(ROUND(AVG(student_focus_h),2),0) FROM (
            SELECT s2.id,
                   ROUND(SUM(sr.behavior='focused_play')/60.0, 2) AS student_focus_h
            FROM sensor_readings sr
            $tj
            WHERE DATE(sr.recorded_at)=CURDATE()
            $tw
            GROUP BY s2.id
        ) t";
    $ft = $db->prepare($ftSQL);
    if ($teacherId) $ft->bind_param('i',$teacherId);
    $ft->execute(); $ft->bind_result($avgFocusToday); $ft->fetch(); $ft->close();

    // Focus yesterday
    $ftYSQL = "
        SELECT COALESCE(ROUND(AVG(student_focus_h),2),0) FROM (
            SELECT s2.id,
                   ROUND(SUM(sr.behavior='focused_play')/60.0, 2) AS student_focus_h
            FROM sensor_readings sr
            $tj
            WHERE DATE(sr.recorded_at)=DATE_SUB(CURDATE(),INTERVAL 1 DAY)
            $tw
            GROUP BY s2.id
        ) t";
    $ftY = $db->prepare($ftYSQL);
    if ($teacherId) $ftY->bind_param('i',$teacherId);
    $ftY->execute(); $ftY->bind_result($avgFocusYest); $ftY->fetch(); $ftY->close();

    // device online count now includes status='active' as online
    if ($teacherId) {
        $dv = $db->prepare("SELECT COUNT(CASE WHEN d.status IN ('online','active') THEN 1 END) AS online,
                                   COUNT(CASE WHEN d.status='offline'     THEN 1 END) AS offline,
                                   COUNT(CASE WHEN d.status='low_battery' THEN 1 END) AS low_battery,
                                   COUNT(*) AS total
                            FROM devices d JOIN students s ON s.id=d.student_id WHERE s.teacher_id=?");
        $dv->bind_param('i',$teacherId);
    } else {
        $dv = $db->prepare("SELECT COUNT(CASE WHEN status IN ('online','active') THEN 1 END) AS online,
                                   COUNT(CASE WHEN status='offline' THEN 1 END) AS offline,
                                   COUNT(CASE WHEN status='low_battery' THEN 1 END) AS low_battery,
                                   COUNT(*) AS total FROM devices");
    }
    $dv->execute(); $devResult=$dv->get_result()->fetch_assoc(); $dv->close();

    // Behaviour breakdown today
    $bbSQL = "
        SELECT SUM(sr.behavior='calm')            AS calm,
               SUM(sr.behavior='focused_play')    AS focused_play,
               SUM(sr.behavior='self_regulation') AS self_regulation,
               SUM(sr.behavior='agitation')       AS agitation,
               SUM(sr.behavior='aggressive')      AS aggressive,
               COUNT(*) AS total
        FROM sensor_readings sr $tj
        WHERE DATE(sr.recorded_at)=CURDATE() $tw";
    $bb = $db->prepare($bbSQL);
    if ($teacherId) $bb->bind_param('i',$teacherId);
    $bb->execute(); $bbRow=$bb->get_result()->fetch_assoc(); $bb->close();

    $bbTotal = max(1,(int)($bbRow['total']??1));
    $behaviorBreakdown = [
        'calm'            => round(($bbRow['calm']??0)/$bbTotal*100,1),
        'focused_play'    => round(($bbRow['focused_play']??0)/$bbTotal*100,1),
        'self_regulation' => round(($bbRow['self_regulation']??0)/$bbTotal*100,1),
        'agitation'       => round(($bbRow['agitation']??0)/$bbTotal*100,1),
        'aggressive'      => round(($bbRow['aggressive']??0)/$bbTotal*100,1),
    ];

    // Trend chart
    if ($period === 'day') {
        $trendSQL = "
            SELECT DATE_FORMAT(sr.recorded_at,'%H:00') AS day_label,
                   ROUND(SUM(sr.behavior='calm')*100.0/NULLIF(COUNT(*),0),1)            AS calm,
                   ROUND(SUM(sr.behavior='focused_play')*100.0/NULLIF(COUNT(*),0),1)    AS focused_play,
                   ROUND(SUM(sr.behavior='self_regulation')*100.0/NULLIF(COUNT(*),0),1) AS self_regulation,
                   ROUND(SUM(sr.behavior='agitation')*100.0/NULLIF(COUNT(*),0),1)       AS agitation,
                   ROUND(SUM(sr.behavior='aggressive')*100.0/NULLIF(COUNT(*),0),1)      AS aggressive
            FROM sensor_readings sr $tj
            WHERE DATE(sr.recorded_at)=CURDATE() $tw
            GROUP BY HOUR(sr.recorded_at)
            ORDER BY HOUR(sr.recorded_at) ASC";
    } else {
        $trendSQL = "
            SELECT DATE(sr.recorded_at) AS day_label,
                   ROUND(SUM(sr.behavior='calm')*100.0/NULLIF(COUNT(*),0),1)            AS calm,
                   ROUND(SUM(sr.behavior='focused_play')*100.0/NULLIF(COUNT(*),0),1)    AS focused_play,
                   ROUND(SUM(sr.behavior='self_regulation')*100.0/NULLIF(COUNT(*),0),1) AS self_regulation,
                   ROUND(SUM(sr.behavior='agitation')*100.0/NULLIF(COUNT(*),0),1)       AS agitation,
                   ROUND(SUM(sr.behavior='aggressive')*100.0/NULLIF(COUNT(*),0),1)      AS aggressive
            FROM sensor_readings sr $tj
            WHERE sr.recorded_at >= DATE_SUB(CURDATE(), $intervalSQL) $tw
            GROUP BY DATE(sr.recorded_at)
            ORDER BY DATE(sr.recorded_at) ASC";
    }

    $tr = $db->prepare($trendSQL);
    if ($teacherId) $tr->bind_param('i',$teacherId);
    $tr->execute(); $trRes=$tr->get_result();

    $trendLabels=[];$trendCalm=[];$trendFocused=[];$trendSelfReg=[];$trendAgitation=[];$trendAggressive=[];
    while ($row=$trRes->fetch_assoc()) {
        if ($period==='day') {
            $trendLabels[] = $row['day_label'];
        } else {
            $trendLabels[] = date('D M j',strtotime($row['day_label']));
        }
        $trendCalm[]       = (float)($row['calm']??0);
        $trendFocused[]    = (float)($row['focused_play']??0);
        $trendSelfReg[]    = (float)($row['self_regulation']??0);
        $trendAgitation[]  = (float)($row['agitation']??0);
        $trendAggressive[] = (float)($row['aggressive']??0);
    }
    $tr->close();

    // Recent Alerts
    if ($teacherId) {
        $aSQL = 'SELECT a.severity,a.type,a.message,a.created_at,
                        CONCAT(s.first_name," ",s.last_name) AS student_name,
                        a.device_id,
                        TIMESTAMPDIFF(MINUTE,a.created_at,NOW()) AS mins_ago
                 FROM alerts a JOIN students s ON s.id=a.student_id
                 WHERE s.teacher_id=? ORDER BY a.created_at DESC LIMIT 5';
        $aS=$db->prepare($aSQL); $aS->bind_param('i',$teacherId);
    } else {
        $aSQL = 'SELECT a.severity,a.type,a.message,a.created_at,
                        CONCAT(s.first_name," ",s.last_name) AS student_name,
                        a.device_id,
                        TIMESTAMPDIFF(MINUTE,a.created_at,NOW()) AS mins_ago
                 FROM alerts a LEFT JOIN students s ON s.id=a.student_id
                 ORDER BY a.created_at DESC LIMIT 5';
        $aS=$db->prepare($aSQL);
    }
    $aS->execute(); $aRes=$aS->get_result();
    $alertClassMap=['aggressive_behavior'=>'danger','agitation'=>'warning','low_battery'=>'warning','device_offline'=>'warning','focus_achievement'=>'success'];
    $alertIconMap=['aggressive_behavior'=>'fa-exclamation-circle','agitation'=>'fa-exclamation-triangle','low_battery'=>'fa-battery-quarter','device_offline'=>'fa-wifi','focus_achievement'=>'fa-check-circle'];
    $recentAlerts=[];
    while ($ar=$aRes->fetch_assoc()) {
        $m=(int)$ar['mins_ago'];
        $timeAgo = $m<2?'Just now':($m<60?$m.' minutes ago':($m<120?'1 hour ago':round($m/60).' hours ago'));
        $recentAlerts[]=[
            'severity'     => $ar['severity'],
            'type'         => $ar['type'],
            'message'      => $ar['message'],
            'student_name' => $ar['student_name']??'Unknown',
            'device_id'    => $ar['device_id'],
            'css_class'    => $alertClassMap[$ar['type']]??'warning',
            'icon'         => $alertIconMap[$ar['type']]??'fa-bell',
            'time_ago'     => $timeAgo,
        ];
    }
    $aS->close();
    $db->close();

    // Trend arrows
    $positiveTrend = ($avgPositiveToday >= ($avgPositiveYest??0)) ? 'up' : 'down';
    $positiveDiff  = round(abs(($avgPositiveToday??0) - ($avgPositiveYest??0)),1);
    $alertTrend    = ($totalAlertsToday <= ($totalAlertsYest??0)) ? 'down' : 'up';
    $alertDiff     = abs(($totalAlertsToday??0) - ($totalAlertsYest??0));
    $focusTrend    = ($avgFocusToday >= ($avgFocusYest??0)) ? 'up' : 'down';
    $focusDiff     = round(abs(($avgFocusToday??0) - ($avgFocusYest??0)),2);

    echo json_encode([
        'status' => 'ok',
        'period' => $period,
        'stats'  => [
            'total_students'      => (int)($totalStudents??0),
            'new_this_month'      => (int)($newThisMonth??0),
            'avg_positive_pct'    => (float)($avgPositiveToday??0),
            'positive_trend'      => $positiveTrend,
            'positive_diff'       => $positiveDiff,
            'total_alerts_today'  => (int)($totalAlertsToday??0),
            'unread_alerts'       => (int)($unreadAlerts??0),
            'alert_trend'         => $alertTrend,
            'alert_diff'          => $alertDiff,
            'avg_focus_hours'     => (float)($avgFocusToday??0),
            'focus_trend'         => $focusTrend,
            'focus_diff'          => $focusDiff,
            'devices_online'      => (int)($devResult['online']??0),
            'devices_offline'     => (int)($devResult['offline']??0),
            'devices_low_battery' => (int)($devResult['low_battery']??0),
            'devices_total'       => (int)($devResult['total']??0),
        ],
        'behavior_breakdown' => $behaviorBreakdown,
        'trend_chart' => [
            'labels'          => $trendLabels,
            'calm'            => $trendCalm,
            'focused_play'    => $trendFocused,
            'self_regulation' => $trendSelfReg,
            'agitation'       => $trendAgitation,
            'aggressive'      => $trendAggressive,
        ],
        'recent_alerts' => $recentAlerts,
    ]);

} catch (RuntimeException $e) {
    http_response_code(500);
    echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
}