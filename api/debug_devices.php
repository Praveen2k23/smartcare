<?php
// tempory delete after fixing
header('Content-Type: application/json');
require_once '../config/db.php';

$db = getDB();
$res = $db->query("SELECT device_id, status, last_ping, last_seen, battery_pct, signal_strength,
                          TIMESTAMPDIFF(SECOND, last_ping, NOW()) AS secs_since_ping
                   FROM devices ORDER BY last_ping DESC");
$rows = [];
while ($r = $res->fetch_assoc()) $rows[] = $r;
$db->close();
echo json_encode(['now' => date('Y-m-d H:i:s'), 'devices' => $rows], JSON_PRETTY_PRINT);