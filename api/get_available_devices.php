<?php

header('Content-Type: application/json');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

session_start();
if (empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once '../config/db.php';

try {
    $db = getDB();

    // Check devices table exists
    $check = $db->query("SHOW TABLES LIKE 'devices'");
    if (!$check || $check->num_rows === 0) {
        echo json_encode(['devices' => []]);
        exit;
    }

    // Get all unassigned devices 
    $sql = "SELECT device_id, toy_type, status, battery_pct, firmware_ver
            FROM devices
            WHERE (student_id IS NULL OR student_id = 0)
            ORDER BY device_id ASC";

    $result  = $db->query($sql);
    $devices = [];

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $devices[] = [
                'device_id'    => $row['device_id'],
                'toy_type'     => $row['toy_type']    ?? '',
                'status'       => $row['status']      ?? 'inactive',
                'battery_pct'  => (int)($row['battery_pct'] ?? 0),
                'firmware_ver' => $row['firmware_ver'] ?? '',
            ];
        }
    }

    $db->close();
    echo json_encode(['devices' => $devices]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage(), 'devices' => []]);
}