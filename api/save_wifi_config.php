<?php

header('Content-Type: application/json');

session_start();
if (empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

require_once '../config/db.php';

$deviceId = trim($_POST['device_id'] ?? '');
$ssid     = trim($_POST['ssid']      ?? '');

if (empty($deviceId)) {
    echo json_encode(['success' => false, 'message' => 'device_id is required']);
    exit;
}
if (empty($ssid)) {
    echo json_encode(['success' => false, 'message' => 'ssid is required']);
    exit;
}

try {
    $db = getDB();

    // Check device exists
    $chk = $db->prepare('SELECT id FROM devices WHERE device_id = ? LIMIT 1');
    $chk->bind_param('s', $deviceId);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows === 0) {
        $chk->close();
        echo json_encode(['success' => false, 'message' => "Device '$deviceId' not registered."]);
        exit;
    }
    $chk->close();

    // use fixed known schema columns directly 
    $stmt = $db->prepare(
        'UPDATE devices
         SET status    = ?,
             wifi_ssid = ?,
             last_ping = NOW(),
             last_seen = NOW()
         WHERE device_id = ?'
    );
    $stmt->bind_param('sss', $status, $ssid, $deviceId);
    $status = 'online';
    $stmt->execute();
    $stmt->close();

    $db->close();
    echo json_encode([
        'success' => true,
        'message' => "Device $deviceId connected to '$ssid' and marked Online."
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}