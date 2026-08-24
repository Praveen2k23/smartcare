<?php
// ESP32 posts sensor readings here every 5 seconds
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

require_once '../config/db.php';
require_once '../config/api_keys.php';


$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true) ?? [];
} else {
    $data = $_POST;
}

// Validate API key
$apiKey = trim($data['api_key'] ?? '');
if ($apiKey !== ESP32_API_KEY) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$deviceId = trim($data['device_id'] ?? '');
$behavior = trim($data['behavior']  ?? '');

// throwing to allowed behaviors
$allowedBehaviors = ['calm', 'focused_play', 'self_regulation', 'agitation', 'aggressive', 'throwing'];
$allowedSignals   = ['Excellent', 'Strong', 'Good', 'Medium', 'Weak', 'None'];

if (empty($deviceId)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'device_id is required']);
    exit;
}
if (!in_array($behavior, $allowedBehaviors, true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid behavior value']);
    exit;
}

$accelX      = (float)($data['accel_x']      ?? 0);
$accelY      = (float)($data['accel_y']      ?? 0);
$accelZ      = (float)($data['accel_z']      ?? 0);
$gyroX       = (float)($data['gyro_x']       ?? 0);
$gyroY       = (float)($data['gyro_y']       ?? 0);
$gyroZ       = (float)($data['gyro_z']       ?? 0);
$temperature = isset($data['temperature']) ? (float)$data['temperature'] : null;
$pressure    = isset($data['pressure'])    ? (float)$data['pressure']    : null;
$batteryPct  = max(0, min(100, (int)($data['battery_pct'] ?? 0)));
$signal      = in_array($data['signal_strength'] ?? '', $allowedSignals, true)
               ? $data['signal_strength'] : 'None';
$firmware    = substr(trim($data['firmware_ver'] ?? ''), 0, 20) ?: null;

try {
    $db = getDB();

    // device & get linked student id + its CURRENT is connected flag
    
    $devStmt = $db->prepare('SELECT id, student_id, is_connected FROM devices WHERE device_id = ?');
    $devStmt->bind_param('s', $deviceId);
    $devStmt->execute();
    $devStmt->bind_result($deviceRowId, $studentId, $isConnectedRaw);
    $devStmt->fetch();
    $devStmt->close();

    if (!$deviceRowId) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Device not registered']);
        exit;
    }

    // Behavior data and alerts must only start flowing to the dashboard AFTER
    $isConnected = ((int)$isConnectedRaw === 1);

    // Ensure studentId is either int or null 
    $studentId = $studentId ? (int)$studentId : null;

    // Live status label — reflects raw connectivity/battery, but only ever
    if ($isConnected) {
        $deviceStatus = ($batteryPct <= 20) ? 'low_battery' : 'active';
    } else {
        $deviceStatus = ($batteryPct <= 20) ? 'low_battery' : 'online';
    }

    // Update device live status

    $updateDevice = $db->prepare(
        'UPDATE devices
         SET status           = ?,
             battery_pct      = ?,
             battery_level    = ?,
             signal_strength  = ?,
             firmware_ver     = COALESCE(?, firmware_ver),
             firmware_version = COALESCE(?, firmware_version),
             last_ping        = NOW(),
             last_seen        = NOW()
         WHERE device_id = ?'
    );
    $updateDevice->bind_param('siissss',
        $deviceStatus, $batteryPct, $batteryPct,
        $signal, $firmware, $firmware, $deviceId
    );
    $updateDevice->execute();
    $updateDevice->close();

    // Insert sensor reading — only once the teacher has connected the device.
   
    if ($isConnected) {
        $insReading = $db->prepare(
            'INSERT INTO sensor_readings
                (device_id, student_id, accel_x, accel_y, accel_z,
                 gyro_x, gyro_y, gyro_z, temperature, pressure,
                 behavior, battery_pct, signal_strength)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insReading->bind_param(
            'siddddddddsis',
            $deviceId,
            $studentId,
            $accelX, $accelY, $accelZ,
            $gyroX,  $gyroY,  $gyroZ,
            $temperature, $pressure,
            $behavior, $batteryPct, $signal
        );
        $insReading->execute();
        $insReading->close();

        // Auto-generate alerts — also only once connected.
        if ($behavior === 'aggressive') {
            insertAlertIfNew($db, $deviceId, $studentId, 'high', 'aggressive_behavior',
                "Aggressive behavior detected — Device $deviceId");
        }
        if ($behavior === 'agitation') {
            insertAlertIfNew($db, $deviceId, $studentId, 'medium', 'agitation',
                "Agitation detected — Device $deviceId");
        }
        if ($batteryPct <= 20) {
            insertAlertIfNew($db, $deviceId, $studentId, 'low', 'low_battery',
                "Device $deviceId battery at {$batteryPct}% — please recharge");
        }
    }

    $db->close();
    echo json_encode([
        'status'      => 'ok',
        'connected'   => $isConnected,
        'recorded_at' => date('Y-m-d H:i:s'),
    ]);

} catch (RuntimeException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

function insertAlertIfNew(mysqli $db, string $deviceId, ?int $studentId,
                           string $severity, string $type, string $message): void
{
    // Dedup: same alert type on same device within 10 minutes
    $check = $db->prepare(
        'SELECT id FROM alerts
         WHERE device_id = ? AND type = ?
           AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
         LIMIT 1'
    );
    $check->bind_param('ss', $deviceId, $type);
    $check->execute();
    $check->store_result();
    $exists = $check->num_rows > 0;
    $check->close();
    if ($exists) return;

    // Get teacher_id from the student's record
    $teacherId = null;
    if ($studentId) {
        $tStmt = $db->prepare('SELECT teacher_id FROM students WHERE id = ? LIMIT 1');
        $tStmt->bind_param('i', $studentId);
        $tStmt->execute();
        $tStmt->bind_result($teacherId);
        $tStmt->fetch();
        $tStmt->close();
        $teacherId = $teacherId ? (int)$teacherId : null;
    }

    $ins = $db->prepare(
        'INSERT INTO alerts (device_id, student_id, teacher_id, severity, type, message)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $ins->bind_param('siisss', $deviceId, $studentId, $teacherId, $severity, $type, $message);
    $ins->execute();
    $ins->close();
}