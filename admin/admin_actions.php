<?php

session_start();
header('Content-Type: application/json');

// Auth guard
if (empty($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once '../config/db.php';
$db = getDB();

$action = $_POST['action'] ?? $_GET['action'] ?? '';


switch ($action) {

    // Students

    case 'get_student':
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) die(json_encode(['success'=>false,'message'=>'Invalid ID']));
        $stmt = $db->prepare("
            SELECT s.*, t.full_name AS teacher_name,
                   COALESCE(d.device_id,'') AS device_id
            FROM students s
            LEFT JOIN teachers t ON t.id = s.teacher_id
            LEFT JOIN devices  d ON d.student_id = s.id
            WHERE s.id = ?
        ");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            echo json_encode(['success'=>true,'data'=>$row]);
        } else {
            echo json_encode(['success'=>false,'message'=>'Student not found']);
        }
        break;

    case 'edit_student':
        $id               = (int)($_POST['id'] ?? 0);
        $first_name       = trim($_POST['first_name'] ?? '');
        $last_name        = trim($_POST['last_name']  ?? '');
        $gender           = $_POST['gender'] ?? 'other';
        $adhd             = isset($_POST['condition_adhd'])   ? 1 : 0;
        $autism           = isset($_POST['condition_autism'])  ? 1 : 0;
        $teacher_id       = (int)($_POST['teacher_id'] ?? 0);
        $guardian_name    = trim($_POST['guardian_name']    ?? '');
        $guardian_phone   = trim($_POST['guardian_phone']   ?? '');
        $guardian_email   = trim($_POST['guardian_email']   ?? '');
        $behavioral_notes = trim($_POST['behavioral_notes'] ?? '');

        if (!$id || !$first_name || !$last_name) {
            echo json_encode(['success'=>false,'message'=>'Required fields missing']);
            break;
        }
        if (!in_array($gender, ['male','female','other'])) {
            echo json_encode(['success'=>false,'message'=>'Invalid gender value']);
            break;
        }

        $stmt = $db->prepare("
            UPDATE students
            SET first_name=?, last_name=?, gender=?,
                condition_adhd=?, condition_autism=?,
                teacher_id=?, guardian_name=?,
                guardian_phone=?, guardian_email=?,
                behavioral_notes=?, updated_at=NOW()
            WHERE id=?
        ");
        $stmt->bind_param('sssiisssssi',
            $first_name, $last_name, $gender,
            $adhd, $autism,
            $teacher_id, $guardian_name,
            $guardian_phone, $guardian_email,
            $behavioral_notes, $id
        );
        if ($stmt->execute()) {
            echo json_encode(['success'=>true,'message'=>'Student updated successfully']);
        } else {
            echo json_encode(['success'=>false,'message'=>'DB error: '.$db->error]);
        }
        break;

    case 'delete_student':
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) { echo json_encode(['success'=>false,'message'=>'Invalid ID']); break; }
        $stmt = $db->prepare("DELETE FROM students WHERE id=?");
        $stmt->bind_param('i', $id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['success'=>true,'message'=>'Student deleted']);
        } else {
            echo json_encode(['success'=>false,'message'=>'Student not found or already deleted']);
        }
        break;

    // Teachers

    case 'get_teacher':
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) die(json_encode(['success'=>false,'message'=>'Invalid ID']));
        $stmt = $db->prepare("SELECT id, full_name, email, created_at FROM teachers WHERE id=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            echo json_encode(['success'=>true,'data'=>$row]);
        } else {
            echo json_encode(['success'=>false,'message'=>'Teacher not found']);
        }
        break;

    case 'edit_teacher':
        $id        = (int)($_POST['id'] ?? 0);
        $full_name = trim($_POST['full_name'] ?? '');
        $email     = trim($_POST['email']     ?? '');

        if (!$id || !$full_name || !$email) {
            echo json_encode(['success'=>false,'message'=>'Required fields missing']);
            break;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success'=>false,'message'=>'Invalid email address']);
            break;
        }
        $chk = $db->prepare("SELECT id FROM teachers WHERE email=? AND id!=?");
        $chk->bind_param('si', $email, $id);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            echo json_encode(['success'=>false,'message'=>'Email already in use by another teacher']);
            break;
        }

        $stmt = $db->prepare("UPDATE teachers SET full_name=?, email=? WHERE id=?");
        $stmt->bind_param('ssi', $full_name, $email, $id);
        if ($stmt->execute()) {
            echo json_encode(['success'=>true,'message'=>'Teacher updated successfully']);
        } else {
            echo json_encode(['success'=>false,'message'=>'DB error: '.$db->error]);
        }
        break;

    case 'delete_teacher':
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) { echo json_encode(['success'=>false,'message'=>'Invalid ID']); break; }
        $stmt = $db->prepare("DELETE FROM teachers WHERE id=?");
        $stmt->bind_param('i', $id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['success'=>true,'message'=>'Teacher and associated students deleted']);
        } else {
            echo json_encode(['success'=>false,'message'=>'Teacher not found or already deleted']);
        }
        break;

    case 'reset_teacher_password':
        $id      = (int)($_POST['id']           ?? 0);
        $newPass = trim($_POST['new_password']   ?? '');

        if (!$id || strlen($newPass) < 8) {
            echo json_encode(['success'=>false,'message'=>'Password must be at least 8 characters']);
            break;
        }
        $hashed = password_hash($newPass, PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE teachers SET password=? WHERE id=?");
        $stmt->bind_param('si', $hashed, $id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['success'=>true,'message'=>'Teacher password reset successfully']);
        } else {
            echo json_encode(['success'=>false,'message'=>'Teacher not found']);
        }
        break;

    // IoT DEVICES 

    case 'get_device':
        $device_id = trim($_GET['device_id'] ?? '');
        if (!$device_id) die(json_encode(['success'=>false,'message'=>'Invalid device ID']));
        $stmt = $db->prepare("
            SELECT d.*, s.id AS student_id,
                   CONCAT(s.first_name,' ',s.last_name) AS student_name
            FROM devices d
            LEFT JOIN students s ON s.id = d.student_id
            WHERE d.device_id = ?
        ");
        $stmt->bind_param('s', $device_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            echo json_encode(['success'=>true,'data'=>$row]);
        } else {
            echo json_encode(['success'=>false,'message'=>'Device not found']);
        }
        break;

    case 'edit_device':
        $device_id  = trim($_POST['device_id']   ?? '');
        $toy_type   = trim($_POST['toy_type']     ?? '');
        $status     = trim($_POST['status']       ?? 'offline');
        $student_id = (int)($_POST['student_id']  ?? 0) ?: null;
        $firmware   = trim($_POST['firmware_ver'] ?? '');

        if (!$device_id) { echo json_encode(['success'=>false,'message'=>'Device ID required']); break; }
        if (!in_array($status, ['online','offline','low_battery'])) {
            echo json_encode(['success'=>false,'message'=>'Invalid status']);
            break;
        }

        $stmt = $db->prepare("
            UPDATE devices
            SET toy_type=?, status=?, student_id=?, firmware_ver=?
            WHERE device_id=?
        ");
        $stmt->bind_param('ssiss', $toy_type, $status, $student_id, $firmware, $device_id);
        if ($stmt->execute()) {
            echo json_encode(['success'=>true,'message'=>'Device updated successfully']);
        } else {
            echo json_encode(['success'=>false,'message'=>'DB error: '.$db->error]);
        }
        break;

    case 'delete_device':
        $device_id = trim($_POST['device_id'] ?? '');
        if (!$device_id) { echo json_encode(['success'=>false,'message'=>'Invalid device ID']); break; }
        $stmt = $db->prepare("DELETE FROM devices WHERE device_id=?");
        $stmt->bind_param('s', $device_id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['success'=>true,'message'=>'Device deleted (sensor readings removed)']);
        } else {
            echo json_encode(['success'=>false,'message'=>'Device not found or already deleted']);
        }
        break;

    // Get teacher list for student edit dropdown
    case 'get_teachers_list':
        $res  = $db->query("SELECT id, full_name FROM teachers ORDER BY full_name ASC");
        $list = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        echo json_encode(['success'=>true,'data'=>$list]);
        break;

    // Get student list for device edit dropdown
    case 'get_students_list':
        $res  = $db->query("SELECT id, CONCAT(first_name,' ',last_name) AS full_name FROM students ORDER BY first_name ASC");
        $list = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        echo json_encode(['success'=>true,'data'=>$list]);
        break;

    // Activities log delete individual activity
    case 'delete_activity':
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) { echo json_encode(['success'=>false,'message'=>'Invalid ID']); break; }
        $stmt = $db->prepare("UPDATE assigned_activities SET status='removed' WHERE id=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            echo json_encode(['success'=>true,'message'=>'Activity removed']);
        } else {
            echo json_encode(['success'=>false,'message'=>'Activity not found or already removed']);
        }
        $stmt->close();
        break;

    // Activities log get live stats 
    case 'get_activity_stats':
        $total       = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE status!='removed'")->fetch_row()[0];
        $completed   = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE status='completed'")->fetch_row()[0];
        $in_progress = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE status='in_progress'")->fetch_row()[0];
        $pending     = (int)$db->query("SELECT COUNT(*) FROM assigned_activities WHERE status='assigned'")->fetch_row()[0];
        $comp_pct    = $total > 0 ? round($completed / $total * 100) : 0;
        echo json_encode([
            'success'     => true,
            'total'       => $total,
            'completed'   => $completed,
            'in_progress' => $in_progress,
            'pending'     => $pending,
            'comp_pct'    => $comp_pct,
        ]);
        break;

    default:
        echo json_encode(['success'=>false,'message'=>'Unknown action: '.$action]);
        break;
}

$db->close();