<?php
// Teacher clicks Disconnect on an active device to stop 
// Sets device status back to online

header('Content-Type: application/json');

session_start();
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

    // Confirm device is registered
    $chk = $db->prepare('SELECT id, status, last_seen FROM devices WHERE device_id = ? LIMIT 1');
    $chk->bind_param('s', $deviceId);
    $chk->execute();
    $chk->bind_result($rowId, $currentStatus, $lastSeen);
    $chk->fetch();
    $chk->close();

    if (!$rowId) {
        $db->close();
        echo json_encode(['success' => false, 'message' => "Device '$deviceId' is not registered."]);
        exit;
    }

    // If the device has actually pinged in before drop it back to online
  
    $newStatus = $lastSeen ? 'online' : 'inactive';

    $upd = $db->prepare('UPDATE devices SET status = ?, is_connected = 0 WHERE device_id = ?');
    $upd->bind_param('ss', $newStatus, $deviceId);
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
        'message'   => "Device $deviceId has been disconnected.",
        'device_id' => $deviceId,
        'status'    => $newStatus,
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
