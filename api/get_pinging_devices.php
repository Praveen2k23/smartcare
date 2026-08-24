<?php
// Returns device IDs that have pinged the server within the last 2 minutes.
header('Content-Type: application/json');
header('Cache-Control: no-store');

session_start();
if (empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}
session_write_close();

require_once '../config/db.php';

try {
    $db = getDB();

    // Fetch all devices pinging within last 2 minutes (online or active),
    $stmt = $db->prepare(
        "SELECT d.device_id,
                d.status,
                d.is_connected,
                d.battery_pct,
                d.signal_strength,
                d.last_ping,
                TIMESTAMPDIFF(SECOND, d.last_ping, NOW()) AS secs_ago,
                CONCAT(s.first_name, ' ', s.last_name)    AS student_name
         FROM devices d
         LEFT JOIN students s ON s.id = d.student_id
         WHERE d.last_ping >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
         ORDER BY d.last_ping DESC"
    );
    $stmt->execute();
    $res = $stmt->get_result();

    $devices = [];
    while ($row = $res->fetch_assoc()) {
        $devices[] = [
            'device_id'       => $row['device_id'],
            'status'          => $row['status'],
            'is_connected'    => !empty($row['is_connected']),
            'battery_pct'     => (int)($row['battery_pct'] ?? 0),
            'signal_strength' => $row['signal_strength'] ?? 'Unknown',
            'secs_ago'        => (int)$row['secs_ago'],
            'student_name'    => $row['student_name'] ? trim($row['student_name']) : null,
        ];
    }
    $stmt->close();
    $db->close();

    echo json_encode(['success' => true, 'devices' => $devices, 'count' => count($devices)]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}