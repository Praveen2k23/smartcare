<?php

header('Content-Type: application/json');
header('Cache-Control: no-store');

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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
$teacherId = !empty($_SESSION['teacher_id']) ? (int)$_SESSION['teacher_id'] : null;
session_write_close();

require_once '../config/db.php';

try {
    $db = getDB();

    if ($teacherId) {
        // Teacher only mark their own alerts as read

        $stmt = $db->prepare('UPDATE alerts SET is_read = 1 WHERE teacher_id = ? AND is_read = 0');
        $stmt->bind_param('i', $teacherId);
        $stmt->execute();
        $updated = $stmt->affected_rows;
        $stmt->close();

        $chk = $db->prepare('SELECT COUNT(*) FROM alerts WHERE teacher_id = ? AND is_read = 0');
        $chk->bind_param('i', $teacherId);
        $chk->execute(); $chk->bind_result($remaining); $chk->fetch(); $chk->close();
    } else {
        // Admin  mark all alerts as read
        $db->query('UPDATE alerts SET is_read = 1 WHERE is_read = 0');
        $updated   = $db->affected_rows;
        $remaining = 0;
    }

    $db->close();
    echo json_encode(['status' => 'ok', 'updated' => (int)$updated, 'remaining_unread' => (int)$remaining]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to mark alerts as read']);
}
