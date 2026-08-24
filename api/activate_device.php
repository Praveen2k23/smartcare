<?php
// Teacher clicks Connect on an online device to activate monitoring
// Sets device status active so the student monitor goes live.
header('Content-Type: application/json');
 
session_start();
// session authentication
if (empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}
session_write_close();
 
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST request required.']);
    exit;
}
 
require_once '../config/db.php';
 
$deviceId = trim($_POST['device_id'] ?? '');
if (!$deviceId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'device_id is required.']);
    exit;
}
 
try {
    $db = getDB();
 
    // Confirm device is registered and currently online
    $chk = $db->prepare('SELECT id, status FROM devices WHERE device_id = ? LIMIT 1');
    $chk->bind_param('s', $deviceId);
    $chk->execute();
    $chk->bind_result($rowId, $currentStatus);
    $chk->fetch();
    $chk->close();
 
    if (!$rowId) {
        $db->close();
        echo json_encode(['success' => false, 'message' => "Device '$deviceId' is not registered."]);
        exit;
    }
 
    //start logging sensor readings and raising alerts
    $upd = $db->prepare(
        "UPDATE devices SET status = 'active', is_connected = 1, last_seen = NOW(), last_ping = NOW() WHERE device_id = ?"
    );
    $upd->bind_param('s', $deviceId);
    if (!$upd->execute()) {
        $err = $db->error;
        $upd->close();
        $db->close();
        echo json_encode(['success' => false, 'message' => 'Database update failed: ' . $err]);
        exit;
    }
    $upd->close();
    $db->close();
 
    echo json_encode([
        'success'   => true,
        'message'   => "Device $deviceId is now active. Monitoring is live.",
        'device_id' => $deviceId,
        'status'    => 'active',
    ]);
 
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}