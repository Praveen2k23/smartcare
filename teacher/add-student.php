<?php
session_start();
if (empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    header('Location: teacher_login.php');
    exit;
}
require_once '../config/db.php';

$success_message = '';
$error_message   = '';
$teacherId = (int)($_SESSION['teacher_id'] ?? $_SESSION['admin_id'] ?? 0);

$db     = getDB();
$colRes = $db->query("SHOW COLUMNS FROM students");
$dbCols = [];
while ($row = $colRes->fetch_assoc()) $dbCols[] = strtolower($row['Field']);

// Detect columns
$condCol       = null; foreach (['condition','conditions','diagnosis','disorder','condition_type'] as $c) if (in_array($c,$dbCols)){$condCol=$c;break;}
$condAdhdCol   = in_array('condition_adhd',  $dbCols) ? 'condition_adhd'  : null;
$condAutismCol = in_array('condition_autism', $dbCols) ? 'condition_autism' : null;
$dobCol        = null; foreach (['date_of_birth','dob','birth_date','birthdate'] as $c) if (in_array($c,$dbCols)){$dobCol=$c;break;}
$teacherCol    = null; foreach (['teacher_id','assigned_teacher_id'] as $c) if (in_array($c,$dbCols)){$teacherCol=$c;break;}
$photoCol      = in_array('photo_path',  $dbCols) ? 'photo_path'  : null;
$devIdCol      = in_array('device_id',   $dbCols) ? 'device_id'   : null;
$medCol        = in_array('medications', $dbCols) ? 'medications' : null;
$allergyCol    = in_array('allergies',   $dbCols) ? 'allergies'   : null;
$snCol         = in_array('special_needs',$dbCols)? 'special_needs': null;
$gNameCol      = in_array('guardian_name',$dbCols)? 'guardian_name': null;
$relCol        = in_array('relationship', $dbCols) ? 'relationship' : null;
$gPhoneCol     = in_array('guardian_phone',$dbCols)?'guardian_phone':null;
$gEmailCol     = in_array('guardian_email',$dbCols)?'guardian_email':null;
$addrCol       = in_array('address',      $dbCols) ? 'address'     : null;
$ecCol         = in_array('emergency_contact',$dbCols)?'emergency_contact':null;
$ecNameCol     = in_array('emergency_contact_name',$dbCols)?'emergency_contact_name':null;
$bnCol         = in_array('behavioral_notes',$dbCols)?'behavioral_notes':null;
$goalsCol      = in_array('goals',        $dbCols) ? 'goals'       : null;
$diagDateCol   = in_array('diagnosis_date',$dbCols)?'diagnosis_date':null;
$emailNotCol   = in_array('email_notifications',$dbCols)?'email_notifications':null;
$smsNotCol     = in_array('sms_notifications',$dbCols)?'sms_notifications':null;
$pushNotCol    = in_array('push_notifications',$dbCols)?'push_notifications':null;

// Build recent students query
$recentSelect = ['id','first_name','last_name','gender','created_at'];
if ($dobCol)       $recentSelect[] = "{$dobCol} AS date_of_birth";
if ($condCol)      $recentSelect[] = "{$condCol} AS condition_val";
if ($condAdhdCol)  $recentSelect[] = 'condition_adhd';
if ($condAutismCol)$recentSelect[] = 'condition_autism';
if ($devIdCol)     $recentSelect[] = 'device_id';
if ($photoCol)     $recentSelect[] = 'photo_path';

$recentWhere = ''; $recentBindType = ''; $recentBindVal = null;
if ($teacherCol && !empty($_SESSION['teacher_id'])) {
    $recentWhere = "WHERE {$teacherCol} = ?";
    $recentBindType = 'i'; $recentBindVal = $teacherId;
}
$recentSQL = "SELECT ".implode(', ',$recentSelect)." FROM students {$recentWhere} ORDER BY created_at DESC LIMIT 5";

$recentStudents = [];
if ($recentBindVal !== null) {
    $stmt = $db->prepare($recentSQL); $stmt->bind_param($recentBindType,$recentBindVal); $stmt->execute();
    $recentStudents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
} else {
    $res = $db->query($recentSQL); if ($res) $recentStudents = $res->fetch_all(MYSQLI_ASSOC);
}

// Notification badge
$badgeCount = 0;
if ($teacherId) {
    $r = $db->prepare('SELECT COUNT(*) AS cnt FROM alerts a JOIN students s ON s.id=a.student_id WHERE s.teacher_id=? AND DATE(a.created_at)=CURDATE()');
    $r->bind_param('i',$teacherId); $r->execute();
    $badgeCount = (int)($r->get_result()->fetch_assoc()['cnt'] ?? 0); $r->close();
}

// Form submission
$newStudentName = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName   = trim($_POST['firstName']   ?? '');
    $lastName    = trim($_POST['lastName']    ?? '');
    $dob         = trim($_POST['dateOfBirth'] ?? '');
    $gender      = trim($_POST['gender']      ?? '');
    $conditions  = isset($_POST['condition']) ? (array)$_POST['condition'] : [];
    $condStr     = implode(',', array_map('strtolower',$conditions));
    $diagDate    = trim($_POST['diagnosisDate']        ?? '');
    $medications = trim($_POST['medications']          ?? '');
    $allergies   = trim($_POST['allergies']            ?? '');
    $specialNeeds= trim($_POST['specialNeeds']         ?? '');
    $guardianName= trim($_POST['guardianName']         ?? '');
    $relationship= trim($_POST['relationship']         ?? '');
    $guardianPhone=trim($_POST['guardianPhone']        ?? '');
    $guardianEmail=trim($_POST['guardianEmail']        ?? '');
    $address     = trim($_POST['address']              ?? '');
    $emergContact= trim($_POST['emergencyContact']     ?? '');
    $emergName   = trim($_POST['emergencyContactName'] ?? '');
    $deviceId    = trim($_POST['deviceId']             ?? '');
    $behavNotes  = trim($_POST['behavioralNotes']      ?? '');
    $goals       = trim($_POST['goals']                ?? '');
    $emailNot    = isset($_POST['emailNotifications'])  ? 1 : 0;
    $smsNot      = isset($_POST['smsNotifications'])    ? 1 : 0;
    $pushNot     = isset($_POST['pushNotifications'])   ? 1 : 0;

    if (!$firstName || !$lastName || !$dob || !$gender) {
        $error_message = 'Please fill in all required personal information fields.';
    } elseif (empty($conditions)) {
        $error_message = 'Please select at least one condition (ADHD or Autism).';
    } elseif (!$guardianName || !$relationship || !$guardianPhone || !$guardianEmail || !$address) {
        $error_message = 'Please fill in all required guardian information fields.';
    } elseif (!$deviceId) {
        $error_message = 'Please select a device to assign to this student.';
    } else {
        $photoPath = '';
        if (isset($_FILES['studentPhoto']) && $_FILES['studentPhoto']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = '../uploads/students/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $ext = strtolower(pathinfo($_FILES['studentPhoto']['name'],PATHINFO_EXTENSION));
            if (in_array($ext,['jpg','jpeg','png','webp','gif'])) {
                $photoName = uniqid('student_').'.'.$ext;
                if (move_uploaded_file($_FILES['studentPhoto']['tmp_name'],$uploadDir.$photoName))
                    $photoPath = 'uploads/students/'.$photoName;
            }
        }

        $cols=['first_name','last_name','gender']; $vals=[$firstName,$lastName,$gender]; $types='sss';
        if ($dobCol)        {$cols[]=$dobCol;        $vals[]=$dob;           $types.='s';}
        if ($condCol)       {$cols[]=$condCol;       $vals[]=$condStr;       $types.='s';}
        if ($condAdhdCol)   {$cols[]=$condAdhdCol;   $vals[]=in_array('adhd',$conditions)?1:0;   $types.='i';}
        if ($condAutismCol) {$cols[]=$condAutismCol; $vals[]=in_array('autism',$conditions)?1:0; $types.='i';}
        if ($diagDateCol)   {$cols[]=$diagDateCol;   $vals[]=$diagDate;      $types.='s';}
        if ($medCol)        {$cols[]=$medCol;        $vals[]=$medications;   $types.='s';}
        if ($allergyCol)    {$cols[]=$allergyCol;    $vals[]=$allergies;     $types.='s';}
        if ($snCol)         {$cols[]=$snCol;         $vals[]=$specialNeeds;  $types.='s';}
        if ($gNameCol)      {$cols[]=$gNameCol;      $vals[]=$guardianName;  $types.='s';}
        if ($relCol)        {$cols[]=$relCol;        $vals[]=$relationship;  $types.='s';}
        if ($gPhoneCol)     {$cols[]=$gPhoneCol;     $vals[]=$guardianPhone; $types.='s';}
        if ($gEmailCol)     {$cols[]=$gEmailCol;     $vals[]=$guardianEmail; $types.='s';}
        if ($addrCol)       {$cols[]=$addrCol;       $vals[]=$address;       $types.='s';}
        if ($ecCol)         {$cols[]=$ecCol;         $vals[]=$emergContact;  $types.='s';}
        if ($ecNameCol)     {$cols[]=$ecNameCol;     $vals[]=$emergName;     $types.='s';}
        if ($devIdCol)      {$cols[]=$devIdCol;      $vals[]=$deviceId;      $types.='s';}
        if ($bnCol)         {$cols[]=$bnCol;         $vals[]=$behavNotes;    $types.='s';}
        if ($goalsCol)      {$cols[]=$goalsCol;      $vals[]=$goals;         $types.='s';}
        if ($emailNotCol)   {$cols[]=$emailNotCol;   $vals[]=$emailNot;      $types.='i';}
        if ($smsNotCol)     {$cols[]=$smsNotCol;     $vals[]=$smsNot;        $types.='i';}
        if ($pushNotCol)    {$cols[]=$pushNotCol;    $vals[]=$pushNot;       $types.='i';}
        if ($photoCol && $photoPath){$cols[]=$photoCol;$vals[]=$photoPath;   $types.='s';}
        if ($teacherCol)    {$cols[]=$teacherCol;    $vals[]=$teacherId;     $types.='i';}

        $sql = "INSERT INTO students (".implode(',',$cols).") VALUES (".implode(',',array_fill(0,count($cols),'?')).")";
        $ins = $db->prepare($sql);
        if (!$ins) {
            $error_message = 'Database error: '.htmlspecialchars($db->error);
        } else {
            $ins->bind_param($types,...$vals);
            if ($ins->execute()) {
                $newId = $db->insert_id; $ins->close();
                // Link device to the student WITHOUT touching its connection status.
                // Status must only become 'active' when the teacher clicks Connect in
                // device_setup.php (or the ESP32 has actually pinged in as 'online').
                // Forcing status='active' here made new assignments show as "Connected"
                // even though the physical device had never sent any data.
                $devCheck = $db->query("SHOW TABLES LIKE 'devices'");
                if ($devCheck && $devCheck->num_rows > 0) {
                    $du = $db->prepare("UPDATE devices SET student_id=? WHERE device_id=?");
                    if ($du){$du->bind_param('is',$newId,$deviceId);$du->execute();$du->close();}
                }
                $newStudentName = "$firstName $lastName";
                $success_message = htmlspecialchars($newStudentName).' has been successfully added!';
                // Refresh recent list
                if ($recentBindVal !== null) {
                    $stmt = $db->prepare($recentSQL); $stmt->bind_param($recentBindType,$recentBindVal); $stmt->execute();
                    $recentStudents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
                } else {
                    $res = $db->query($recentSQL); if ($res) $recentStudents = $res->fetch_all(MYSQLI_ASSOC);
                }
            } else {
                $error_message = 'Failed to save student: '.htmlspecialchars($db->error);
                $ins->close();
            }
        }
    }
}

function calcAge(?string $dob): string {
    if (!$dob || $dob==='0000-00-00') return '?';
    return (string)(int)date_diff(new DateTime($dob),new DateTime())->y;
}
function displayCondition(string $val, int $adhd=0, int $autism=0): string {
    if ($val) return implode(' + ',array_map(fn($c)=>strtoupper(trim($c)),explode(',',$val)));
    $parts=[];if($adhd)$parts[]='ADHD';if($autism)$parts[]='Autism';return $parts?implode(' + ',$parts):'N/A';
}
function timeAgo(string $dt): string {
    $d=time()-strtotime($dt);
    if($d<60) return 'Just now';if($d<3600) return floor($d/60).'m ago';
    if($d<86400) return floor($d/3600).'h ago';return date('M d',strtotime($dt));
}
$db->close();
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>

    <meta charset="UTF-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Add Student — SMART CARE</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        ink: '#171918',
                        muted: '#70756f',
                        paper: '#f6f6f3',
                        surface: '#ffffff',
                        line: '#dedfd9',
                        darkBg: '#111311',
                        darkSurface: '#191c19',
                        darkLine: '#2d322d',
                        sage: '#647565',
                        sageDark: '#526254',
                        warm: '#8a7860',
                        earth: '#806b5c'
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        display: ['Manrope', 'sans-serif']
                    }
                }
            }
        };
    </script>

    <script>
        (() => {
            const saved =
                localStorage.getItem('sc_theme') ||
                localStorage.getItem('smartcare_theme');

            const dark =
                saved === 'dark' ||
                (!saved &&
                    window.matchMedia(
                        '(prefers-color-scheme: dark)'
                    ).matches);

            document.documentElement.classList.toggle(
                'dark',
                dark
            );

            document.documentElement.setAttribute(
                'data-theme',
                dark ? 'dark' : 'light'
            );
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
    >

    <script src="https://unpkg.com/lucide@latest"></script>

    <style>

        html {
            color-scheme: light;
        }

        html.dark {
            color-scheme: dark;
        }

        body {
            margin: 0;
            min-width: 320px;
            background: #f6f6f3;
            color: #171918;
            font-family: 'Inter', sans-serif;
        }

        html.dark body {
            background: #111311;
            color: #fff;
        }

        .main-content {
            min-height: calc(100vh - 72px);
            background: #f6f6f3;
        }

        html.dark .main-content {
            background: #111311;
        }

        .student-shell {
            width: 100%;
            max-width: 1180px;
            margin: 0 auto;
            padding: 26px 22px 50px;
        }

        .page-header {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 22px;
            padding-bottom: 20px;
            border-bottom: 1px solid #dedfd9;
        }

        html.dark .page-header {
            border-color: #2d322d;
        }

        .page-header-copy {
            min-width: 0;
        }

        .page-kicker {
            margin: 0 0 7px;
            color: #647565;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .18em;
            text-transform: uppercase;
        }

        html.dark .page-kicker {
            color: #91a493;
        }

        .page-title {
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 42px;
            font-weight: 800;
            line-height: 1.02;
            letter-spacing: -.055em;
        }

        html.dark .page-title {
            color: #fff;
        }

        .page-subtitle {
            max-width: 700px;
            margin: 9px 0 0;
            color: #70756f;
            font-size: 13px;
            line-height: 1.7;
        }

        html.dark .page-subtitle {
            color: #949c94;
        }

        .form-section {
            margin-bottom: 16px;
            padding: 22px;
            border: 1px solid #dedfd9;
            border-radius: 18px;
            background: #fff;
        }

        html.dark .form-section {
            border-color: #2d322d;
            background: #191c19;
        }

        .form-section-title {
            display: flex;
            align-items: center;
            gap: 9px;
            margin: 0 0 18px;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 17px;
            font-weight: 800;
            letter-spacing: -.035em;
        }

        html.dark .form-section-title {
            color: #fff;
        }

        .form-section-title i {
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            background: #f1f3ee;
            color: #647565;
            font-size: 13px;
        }

        html.dark .form-section-title i {
            background: #111311;
            color: #91a493;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0,1fr));
            gap: 15px;
        }

        .form-group {
            min-width: 0;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-label {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-bottom: 7px;
            color: #454b46;
            font-size: 10px;
            font-weight: 700;
        }

        html.dark .form-label {
            color: #bec5be !important;
        }

        .required {
            color: #8a6c61;
            font-weight: 800;
        }

        .form-input,
        .form-select,
        .form-textarea {
            width: 100%;
            box-sizing: border-box;
            border: 1px solid #d9dcd6;
            border-radius: 10px;
            outline: none;
            background: #fafaf8;
            color: #171918;
            font-family: 'Inter', sans-serif;
            font-size: 12px;
            transition:
                border-color .18s ease,
                background .18s ease,
                box-shadow .18s ease;
        }

        .form-input,
        .form-select {
            height: 43px;
            padding: 0 12px;
        }

        .form-textarea {
            min-height: 104px;
            padding: 11px 12px;
            resize: vertical;
            line-height: 1.6;
        }

        .form-input::placeholder,
        .form-textarea::placeholder {
            color: #9aa19a;
        }

        .form-input:focus,
        .form-select:focus,
        .form-textarea:focus {
            border-color: #8a978a;
            background: #fff;
            box-shadow: 0 0 0 3px rgba(100,117,101,.08);
        }

        html.dark .form-input,
        html.dark .form-select,
        html.dark .form-textarea {
            border-color: #343a34;
            background: #111311;
            color: #fff;
        }

        html.dark .form-input::placeholder,
        html.dark .form-textarea::placeholder {
            color: #626a62;
        }

        html.dark .form-input:focus,
        html.dark .form-select:focus,
        html.dark .form-textarea:focus {
            border-color: #697669;
            background: #171a17;
            box-shadow: 0 0 0 3px rgba(145,164,147,.07);
        }

        .checkbox-group {
            display: grid;
            grid-template-columns: repeat(2, minmax(0,1fr));
            gap: 9px;
        }

        .checkbox-label {
            position: relative;
            display: flex;
            align-items: center;
            gap: 10px;
            min-height: 46px;
            padding: 10px 12px;
            border: 1px solid #dedfd9;
            border-radius: 10px;
            background: #fafaf8;
            cursor: pointer;
            transition:
                border-color .18s ease,
                background .18s ease;
        }

        .checkbox-label:hover {
            border-color: #bdc4bc;
            background: #f6f7f4;
        }

        html.dark .checkbox-label {
            border-color: #2d322d !important;
            background: #111311 !important;
            color: #c2c9c2 !important;
        }

        html.dark .checkbox-label:hover {
            border-color: #4b524b !important;
            background: #191c19 !important;
        }

        .checkbox-label input {
            position: absolute;
            width: 1px;
            height: 1px;
            opacity: 0;
            pointer-events: none;
        }

        .checkbox-custom {
            width: 18px;
            height: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border: 1.5px solid #adb5ac;
            border-radius: 5px;
            background: #fff;
            transition:
                border-color .18s ease,
                background .18s ease;
        }

        .checkbox-custom::after {
            content: '';
            width: 8px;
            height: 4px;
            border-left: 2px solid #fff;
            border-bottom: 2px solid #fff;
            transform: rotate(-45deg) scale(0);
            transition: transform .14s ease;
        }

        .checkbox-label input:checked + .checkbox-custom {
            border-color: #647565;
            background: #647565;
        }

        .checkbox-label input:checked + .checkbox-custom::after {
            transform: rotate(-45deg) scale(1);
        }

        html.dark .checkbox-custom {
            border-color: #535b53 !important;
            background: #191c19 !important;
        }

        html.dark .checkbox-label input:checked + .checkbox-custom {
            border-color: #91a493 !important;
            background: #91a493 !important;
        }

        .checkbox-text {
            color: #3e453f;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.4;
        }

        html.dark .checkbox-text {
            color: #c2c9c2 !important;
        }

        .file-upload-wrapper {
            width: 100%;
        }

        .file-input {
            position: absolute;
            width: 1px;
            height: 1px;
            opacity: 0;
            pointer-events: none;
        }

        .file-upload-label {
            min-height: 132px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 18px;
            border: 1.5px dashed #cbd1c9;
            border-radius: 12px;
            background: #fafaf8;
            color: #7d857e;
            text-align: center;
            cursor: pointer;
            transition:
                border-color .18s ease,
                background .18s ease,
                color .18s ease;
        }

        .file-upload-label:hover {
            border-color: #899589;
            background: #f5f7f3;
            color: #536254;
        }

        html.dark .file-upload-label {
            border-color: #343a34 !important;
            background: #111311 !important;
            color: #828a82 !important;
        }

        html.dark .file-upload-label:hover {
            border-color: #596259 !important;
            background: #191c19 !important;
            color: #b6c2b7 !important;
        }

        .file-upload-label i {
            font-size: 22px;
            color: #647565;
        }

        html.dark .file-upload-label i {
            color: #91a493;
        }

        .file-upload-label span {
            font-size: 11px;
            font-weight: 700;
        }

        .file-upload-label small {
            color: #9ba29b;
            font-size: 9px;
        }

        .photo-preview {
            position: relative;
            width: 100%;
            min-height: 132px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border: 1px solid #dedfd9;
            border-radius: 12px;
            background: #f4f5f1;
        }

        html.dark .photo-preview {
            border-color: #2d322d;
            background: #111311;
        }

        .photo-preview img {
            width: 100%;
            max-height: 220px;
            object-fit: cover;
        }

        .remove-photo-btn {
            position: absolute;
            top: 9px;
            right: 9px;
            width: 31px;
            height: 31px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(255,255,255,.5);
            border-radius: 8px;
            background: rgba(23,25,24,.78);
            color: #fff;
            cursor: pointer;
        }

        .remove-photo-btn:hover {
            background: #171918;
        }

        .device-list-wrapper {
            overflow: hidden;
            border: 1px solid #dedfd9 !important;
            border-radius: 14px;
            background: #fff !important;
        }

        html.dark .device-list-wrapper {
            border-color: #2d322d !important;
            background: #191c19 !important;
        }

        .device-list-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 11px 14px;
            border-bottom: 1px solid #dedfd9 !important;
            background: #fafaf8 !important;
        }

        html.dark .device-list-header {
            border-color: #2d322d !important;
            background: #111311 !important;
        }

        .device-list-status {
            color: #7f877f !important;
            font-size: 10px !important;
        }

        .device-refresh-btn {
            width: 31px;
            height: 31px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #dedfd9 !important;
            border-radius: 8px;
            background: #fff !important;
            color: #70756f !important;
        }

        html.dark .device-refresh-btn {
            border-color: #2d322d !important;
            background: #191c19 !important;
            color: #899189 !important;
        }

        .device-list {
            display: grid !important;
            grid-template-columns: repeat(3, minmax(0,1fr)) !important;
            gap: 10px !important;
            padding: 14px !important;
            max-height: 310px;
            overflow-y: auto;
        }

        .device-card {
            padding: 14px !important;
            border: 1px solid #dedfd9 !important;
            border-radius: 11px !important;
            background: #fafaf8 !important;
        }

        .device-card:hover {
            border-color: #bdc5bc !important;
            background: #f5f7f3 !important;
            transform: translateY(-1px);
        }

        .device-card.selected {
            border-color: #647565 !important;
            background: #eef2ed !important;
            box-shadow: 0 0 0 3px rgba(100,117,101,.08) !important;
        }

        html.dark .device-card {
            border-color: #2d322d !important;
            background: #111311 !important;
        }

        html.dark .device-card:hover {
            border-color: #505950 !important;
            background: #191c19 !important;
        }

        html.dark .device-card.selected {
            border-color: #91a493 !important;
            background: #202620 !important;
            box-shadow: 0 0 0 3px rgba(145,164,147,.08) !important;
        }

        .device-card-id {
            color: #171918 !important;
            font-size: 12px !important;
            font-weight: 700;
        }

        html.dark .device-card-id {
            color: #fff !important;
        }

        .device-card-type {
            color: #858d86 !important;
            font-size: 9px !important;
        }

        .device-card-badge {
            background: #edf2ed !important;
            color: #647565 !important;
            border: 1px solid #d6e0d6 !important;
            font-size: 8px !important;
        }

        html.dark .device-card-badge {
            background: #202820 !important;
            color: #91a493 !important;
            border-color: #374238 !important;
        }

        .device-card-battery {
            color: #8c948d !important;
            font-size: 9px !important;
        }

        .device-selected-info {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 14px;
            border-top: 1px solid #dedfd9 !important;
            background: #f5f7f3 !important;
            color: #647565 !important;
            font-size: 10px !important;
        }

        html.dark .device-selected-info {
            border-color: #2d322d !important;
            background: #111311 !important;
            color: #91a493 !important;
        }

        .device-clear-btn {
            margin-left: auto;
            padding: 4px 9px;
            border: 1px solid #dedfd9;
            border-radius: 7px;
            background: transparent;
            color: #7d857e;
            font-size: 9px;
        }

        html.dark .device-clear-btn {
            border-color: #343a34;
            color: #8a928a;
        }

        .form-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 9px;
            margin-top: 5px;
            padding-top: 5px;
        }

        .btn-primary,
        .btn-secondary,
        .btn-outline {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: 42px;
            padding: 0 15px;
            border-radius: 9px;
            font-family: 'Inter', sans-serif;
            font-size: 10px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition:
                background .18s ease,
                border-color .18s ease,
                color .18s ease,
                transform .18s ease;
        }

        .btn-primary {
            border: 1px solid #171918;
            background: #171918;
            color: #fff;
        }

        .btn-primary:hover {
            border-color: #536254;
            background: #536254;
        }

        .btn-primary:active,
        .btn-secondary:active,
        .btn-outline:active {
            transform: scale(.99);
        }

        .btn-secondary,
        .btn-outline {
            border: 1px solid #dedfd9;
            background: #fff;
            color: #70756f;
        }

        .btn-secondary:hover,
        .btn-outline:hover {
            border-color: #bbc2ba;
            background: #f7f8f5;
            color: #171918;
        }

        html.dark .btn-primary {
            border-color: #fff;
            background: #fff;
            color: #171918;
        }

        html.dark .btn-primary:hover {
            border-color: #dfe4df;
            background: #dfe4df;
        }

        html.dark .btn-secondary,
        html.dark .btn-outline {
            border-color: #343a34;
            background: #191c19;
            color: #a1a9a1;
        }

        html.dark .btn-secondary:hover,
        html.dark .btn-outline:hover {
            border-color: #505850;
            background: #202420;
            color: #fff;
        }

        .section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin: 30px 0 13px;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -.035em;
        }

        html.dark .section-title {
            color: #fff;
        }

        .section-title svg {
            width: 16px;
            height: 16px;
            color: #647565;
        }

        html.dark .section-title svg {
            color: #91a493;
        }

        .section-header a {
            color: #647565 !important;
            font-size: 10px !important;
            font-weight: 700 !important;
        }

        html.dark .section-header a {
            color: #91a493 !important;
        }

        .recent-students-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .recent-student-card {
            display: grid;
            grid-template-columns: auto minmax(0,1fr) auto auto;
            align-items: center;
            gap: 12px;
            padding: 13px 15px;
            border: 1px solid #dedfd9 !important;
            border-radius: 13px;
            background: #fff !important;
            transition:
                border-color .18s ease,
                background .18s ease,
                transform .18s ease;
        }

        .recent-student-card:hover {
            border-color: #c2c8c0 !important;
            background: #fafaf8 !important;
            transform: translateY(-1px);
        }

        html.dark .recent-student-card {
            border-color: #2d322d !important;
            background: #191c19 !important;
        }

        html.dark .recent-student-card:hover {
            border-color: #454b45 !important;
            background: #1e221e !important;
        }

        .recent-student-avatar {
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: #171918;
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: 11px;
            font-weight: 800;
        }

        html.dark .recent-student-avatar {
            background: #fff;
            color: #171918;
        }

        .recent-student-info {
            min-width: 0;
        }

        .recent-student-info h4 {
            margin: 0;
            overflow: hidden;
            color: #171918 !important;
            font-size: 12px;
            font-weight: 700;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark .recent-student-info h4 {
            color: #fff !important;
        }

        .recent-student-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 12px;
            margin-top: 5px;
        }

        .recent-student-meta span {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            color: #8c948d;
            font-size: 9px;
        }

        .recent-student-time {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            color: #929a93;
            font-size: 9px;
            white-space: nowrap;
        }

        .recent-student-actions {
            display: flex;
            align-items: center;
        }

        .icon-btn {
            width: 34px;
            height: 34px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #dedfd9;
            border-radius: 8px;
            background: #fafaf8;
            color: #70756f;
            cursor: pointer;
        }

        .icon-btn:hover {
            border-color: #bac1b9;
            background: #f1f3ef;
            color: #171918;
        }

        html.dark .icon-btn {
            border-color: #2d322d;
            background: #111311;
            color: #889089;
        }

        html.dark .icon-btn:hover {
            border-color: #4a514a;
            background: #202420;
            color: #fff;
        }

        .empty-box {
            display: flex;
            min-height: 150px;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
            border: 1px dashed #ccd2ca;
            border-radius: 13px;
            background: #fafaf8;
            color: #8e968f;
            text-align: center;
        }

        html.dark .empty-box {
            border-color: #343a34;
            background: #111311;
        }

        .empty-box svg {
            width: 27px;
            height: 27px;
            opacity: .6;
        }

        .empty-box p {
            margin: 0;
            font-size: 11px;
        }

        .alert {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 16px;
            padding: 12px 15px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 600;
        }

        .alert-success {
            border: 1px solid #d6e2d7;
            background: #eef3ee;
            color: #5d705f;
        }

        .alert-error {
            border: 1px solid #e2d5d2;
            background: #f8efed;
            color: #856c67;
        }

        html.dark .alert-success {
            border-color: #374338;
            background: #202820;
            color: #a6b4a7;
        }

        html.dark .alert-error {
            border-color: #473735;
            background: #291f1d;
            color: #b99a92;
        }

        .success-modal {
            position: fixed;
            inset: 0;
            z-index: 5000;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .success-modal-overlay {
            position: absolute;
            inset: 0;
            background: rgba(17,19,17,.52);
        }

        .success-modal-content {
            position: relative;
            z-index: 1;
            width: min(520px, 100%);
            padding: 28px;
            border: 1px solid #dedfd9;
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 24px 60px rgba(0,0,0,.16);
        }

        html.dark .success-modal-content {
            border-color: #2d322d;
            background: #191c19;
            box-shadow: 0 24px 60px rgba(0,0,0,.4);
        }

        .success-icon {
            width: 52px;
            height: 52px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 14px;
            background: #edf2ed;
            color: #647565;
        }

        html.dark .success-icon {
            background: #202820;
            color: #91a493;
        }

        .success-modal-content h2 {
            margin: 18px 0 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 25px;
            font-weight: 800;
            letter-spacing: -.04em;
        }

        html.dark .success-modal-content h2 {
            color: #fff;
        }

        .success-modal-content > p {
            margin: 7px 0 0;
            color: #70756f;
            font-size: 12px;
            line-height: 1.65;
        }

        html.dark .success-modal-content > p {
            color: #969e96;
        }

        .success-details {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-top: 18px;
        }

        .success-detail-item {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 10px 11px;
            border: 1px solid #e4e7e2;
            border-radius: 10px;
            background: #fafaf8;
            color: #697169;
            font-size: 10px;
            font-weight: 600;
        }

        html.dark .success-detail-item {
            border-color: #2d322d;
            background: #111311;
            color: #99a199;
        }

        .success-detail-item svg {
            width: 15px;
            height: 15px;
            color: #647565;
        }

        html.dark .success-detail-item svg {
            color: #91a493;
        }

        .success-actions {
            display: flex;
            gap: 8px;
            margin-top: 20px;
        }

        .toast-container {
            position: fixed;
            top: 82px;
            right: 16px;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 8px;
            max-width: min(370px, calc(100vw - 32px));
        }

        .toast {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 11px 13px;
            border: 1px solid #dedfd9;
            border-radius: 10px;
            background: #fff;
            color: #171918;
            box-shadow: 0 14px 35px rgba(0,0,0,.08);
            font-size: 10px;
            font-weight: 700;
        }

        html.dark .toast {
            border-color: #2d322d;
            background: #191c19;
            color: #fff;
            box-shadow: 0 14px 35px rgba(0,0,0,.32);
        }

        .toast.success i {
            color: #647565;
        }

        .toast.error i {
            color: #8a6d67;
        }

        .toast.info i {
            color: #747d75;
        }

        @media (max-width: 900px) {

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full-width {
                grid-column: auto;
            }

            .device-list {
                grid-template-columns: repeat(2, minmax(0,1fr)) !important;
            }

            .recent-student-card {
                grid-template-columns: auto minmax(0,1fr) auto;
            }

            .recent-student-time {
                display: none;
            }

        }

        @media (max-width: 700px) {

            .student-shell {
                padding: 16px 12px 38px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
                gap: 8px;
                padding-bottom: 16px;
            }

            .page-title {
                font-size: 33px;
            }

            .page-subtitle {
                font-size: 12px;
            }

            .form-section {
                padding: 16px;
                border-radius: 15px;
            }

            .checkbox-group {
                grid-template-columns: 1fr;
            }

            .form-actions {
                flex-direction: column-reverse;
            }

            .btn-primary,
            .btn-secondary {
                width: 100%;
            }

            .device-list {
                grid-template-columns: 1fr !important;
            }

            .section-header {
                align-items: flex-start;
                flex-direction: column;
                gap: 8px;
            }

            .recent-student-card {
                grid-template-columns: auto minmax(0,1fr) auto;
            }

            .recent-student-meta {
                flex-direction: column;
                align-items: flex-start;
                gap: 4px;
            }

            .success-modal-content {
                padding: 22px;
                border-radius: 16px;
            }

            .success-actions {
                flex-direction: column;
            }

            .success-actions .btn-primary,
            .success-actions .btn-outline {
                width: 100%;
            }

        }

        @media (max-width: 430px) {

            .student-shell {
                padding: 10px 9px 28px;
            }

            .page-title {
                font-size: 29px;
            }

            .form-section {
                padding: 14px;
            }

            .form-section-title {
                font-size: 15px;
            }

            .recent-student-card {
                grid-template-columns: auto minmax(0,1fr);
            }

            .recent-student-actions {
                grid-column: 2;
            }

        }

    </style>

</head>

<body>

    <?php include 'navbar.php'; ?>

    <main class="main-content">

        <div class="student-shell">

            <header class="page-header">

                <div class="page-header-copy">

                    <p class="page-kicker">
                        Student management
                    </p>

                    <h1 class="page-title">
                        Add New Student
                    </h1>

                    <p class="page-subtitle">
                        Register a student and assign an IoT monitoring device.
                    </p>

                </div>

            </header>


            <?php if ($error_message): ?>

                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= $error_message ?></span>
                </div>

            <?php endif; ?>


            <?php if ($success_message): ?>

                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <span><?= $success_message ?></span>
                </div>

            <?php endif; ?>


            <form
                method="POST"
                enctype="multipart/form-data"
                id="addStudentForm"
                novalidate
            >


                <section class="form-section">

                    <h3 class="form-section-title">
                        <i class="fas fa-user"></i>
                        Personal Information
                    </h3>

                    <div class="form-grid">

                        <div class="form-group">

                            <label class="form-label">
                                First Name
                                <span class="required">*</span>
                            </label>

                            <input
                                type="text"
                                name="firstName"
                                class="form-input"
                                placeholder="Enter first name"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Last Name
                                <span class="required">*</span>
                            </label>

                            <input
                                type="text"
                                name="lastName"
                                class="form-input"
                                placeholder="Enter last name"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Date of Birth
                                <span class="required">*</span>
                            </label>

                            <input
                                type="date"
                                name="dateOfBirth"
                                class="form-input"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Gender
                                <span class="required">*</span>
                            </label>

                            <select
                                name="gender"
                                class="form-select"
                                required
                            >
                                <option value="">
                                    Select gender
                                </option>

                                <option value="male">
                                    Male
                                </option>

                                <option value="female">
                                    Female
                                </option>

                                <option value="other">
                                    Other
                                </option>
                            </select>

                        </div>


                        <div class="form-group full-width">

                            <label class="form-label">
                                Condition
                                <span class="required">*</span>
                            </label>

                            <div class="checkbox-group">

                                <label class="checkbox-label">

                                    <input
                                        type="checkbox"
                                        name="condition[]"
                                        value="adhd"
                                    >

                                    <span class="checkbox-custom"></span>

                                    <span class="checkbox-text">
                                        ADHD
                                    </span>

                                </label>


                                <label class="checkbox-label">

                                    <input
                                        type="checkbox"
                                        name="condition[]"
                                        value="autism"
                                    >

                                    <span class="checkbox-custom"></span>

                                    <span class="checkbox-text">
                                        Autism Spectrum Disorder
                                    </span>

                                </label>

                            </div>

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Diagnosis Date
                            </label>

                            <input
                                type="date"
                                name="diagnosisDate"
                                class="form-input"
                            >

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Medications
                            </label>

                            <input
                                type="text"
                                name="medications"
                                class="form-input"
                                placeholder="Current medications (if any)"
                            >

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Allergies
                            </label>

                            <input
                                type="text"
                                name="allergies"
                                class="form-input"
                                placeholder="Known allergies"
                            >

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Special Needs
                            </label>

                            <input
                                type="text"
                                name="specialNeeds"
                                class="form-input"
                                placeholder="Any special requirements"
                            >

                        </div>


                        <div class="form-group full-width">

                            <label class="form-label">
                                Student Photo
                            </label>

                            <div class="file-upload-wrapper">

                                <input
                                    type="file"
                                    name="studentPhoto"
                                    id="studentPhoto"
                                    class="file-input"
                                    accept="image/*"
                                >

                                <div id="photoUploadArea">

                                    <label
                                        for="studentPhoto"
                                        class="file-upload-label"
                                    >

                                        <i class="fas fa-cloud-upload-alt"></i>

                                        <span>
                                            Click to upload photo
                                        </span>

                                        <small>
                                            JPG, PNG, WEBP — max 5 MB
                                        </small>

                                    </label>

                                </div>

                            </div>

                        </div>

                    </div>

                </section>


                <section class="form-section">

                    <h3 class="form-section-title">
                        <i class="fas fa-user-friends"></i>
                        Guardian Information
                    </h3>

                    <div class="form-grid">

                        <div class="form-group">

                            <label class="form-label">
                                Guardian Name
                                <span class="required">*</span>
                            </label>

                            <input
                                type="text"
                                name="guardianName"
                                class="form-input"
                                placeholder="Full name"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Relationship
                                <span class="required">*</span>
                            </label>

                            <select
                                name="relationship"
                                class="form-select"
                                required
                            >
                                <option value="">
                                    Select relationship
                                </option>

                                <option value="parent">
                                    Parent
                                </option>

                                <option value="grandparent">
                                    Grandparent
                                </option>

                                <option value="sibling">
                                    Sibling
                                </option>

                                <option value="guardian">
                                    Legal Guardian
                                </option>

                                <option value="caregiver">
                                    Caregiver
                                </option>

                                <option value="other">
                                    Other
                                </option>

                            </select>

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Phone Number
                                <span class="required">*</span>
                            </label>

                            <input
                                type="tel"
                                name="guardianPhone"
                                class="form-input"
                                placeholder="+94 77 xxx xxxx"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Email Address
                                <span class="required">*</span>
                            </label>

                            <input
                                type="email"
                                name="guardianEmail"
                                class="form-input"
                                placeholder="guardian@email.com"
                                required
                            >

                        </div>


                        <div class="form-group full-width">

                            <label class="form-label">
                                Home Address
                                <span class="required">*</span>
                            </label>

                            <textarea
                                name="address"
                                class="form-textarea"
                                placeholder="Enter full home address"
                                required
                            ></textarea>

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Emergency Contact Name
                            </label>

                            <input
                                type="text"
                                name="emergencyContactName"
                                class="form-input"
                                placeholder="Emergency contact name"
                            >

                        </div>


                        <div class="form-group">

                            <label class="form-label">
                                Emergency Contact Number
                            </label>

                            <input
                                type="tel"
                                name="emergencyContact"
                                class="form-input"
                                placeholder="Emergency phone number"
                            >

                        </div>

                    </div>

                </section>


                <section class="form-section">

                    <h3 class="form-section-title">
                        <i class="fas fa-microchip"></i>
                        Device Assignment
                    </h3>

                    <div class="form-grid">

                        <div class="form-group full-width">

                            <label class="form-label">
                                Device ID
                                <span class="required">*</span>
                            </label>

                            <select
                                name="deviceId"
                                class="form-select"
                                id="deviceIdSelect"
                                required
                            >
                                <option value="">
                                    Loading devices...
                                </option>
                            </select>

                        </div>

                    </div>

                </section>


                <section class="form-section">

                    <h3 class="form-section-title">
                        <i class="fas fa-clipboard"></i>
                        Behavioral Information
                    </h3>

                    <div class="form-grid">

                        <div class="form-group full-width">

                            <label class="form-label">
                                Behavioral Notes
                            </label>

                            <textarea
                                name="behavioralNotes"
                                class="form-textarea"
                                rows="4"
                                placeholder="Key behavioral patterns, triggers, or observations..."
                            ></textarea>

                        </div>


                        <div class="form-group full-width">

                            <label class="form-label">
                                Learning Goals
                            </label>

                            <textarea
                                name="goals"
                                class="form-textarea"
                                rows="4"
                                placeholder="Therapeutic and educational objectives for this student..."
                            ></textarea>

                        </div>

                    </div>

                </section>


                <section class="form-section">

                    <h3 class="form-section-title">
                        <i class="fas fa-bell"></i>
                        Notification Preferences
                    </h3>

                    <div class="checkbox-group">

                        <label class="checkbox-label">

                            <input
                                type="checkbox"
                                name="emailNotifications"
                            >

                            <span class="checkbox-custom"></span>

                            <span class="checkbox-text">
                                Email Alerts
                            </span>

                        </label>


                        <label class="checkbox-label">

                            <input
                                type="checkbox"
                                name="smsNotifications"
                            >

                            <span class="checkbox-custom"></span>

                            <span class="checkbox-text">
                                SMS Alerts
                            </span>

                        </label>


                        <label class="checkbox-label">

                            <input
                                type="checkbox"
                                name="pushNotifications"
                            >

                            <span class="checkbox-custom"></span>

                            <span class="checkbox-text">
                                Push Notifications
                            </span>

                        </label>

                    </div>

                </section>


                <div class="form-actions">

                    <button
                        type="button"
                        class="btn-secondary"
                        onclick="if(confirm('Reset form?'))document.getElementById('addStudentForm').reset()"
                    >
                        <i data-lucide="rotate-ccw"></i>
                        Reset
                    </button>

                    <button
                        type="submit"
                        class="btn-primary"
                        id="submitBtn"
                    >
                        <i data-lucide="user-plus"></i>
                        Add Student
                    </button>

                </div>

            </form>


            <div class="section-header">

                <h2 class="section-title">
                    <i data-lucide="history"></i>
                    Recently Added Students
                </h2>

                <a href="student_monitor.php">
                    View all
                    <i
                        data-lucide="arrow-right"
                        style="width:13px;height:13px;vertical-align:-2px"
                    ></i>
                </a>

            </div>


            <div class="recent-students-list">

                <?php if (empty($recentStudents)): ?>

                    <div class="empty-box">

                        <i data-lucide="user-x"></i>

                        <p>
                            No students added yet
                        </p>

                    </div>

                <?php else: ?>

                    <?php foreach ($recentStudents as $idx => $s):

                        $dob  = $s['date_of_birth'] ?? null;
                        $age  = calcAge($dob);
                        $cond = displayCondition(
                            $s['condition_val'] ?? '',
                            (int)($s['condition_adhd'] ?? 0),
                            (int)($s['condition_autism'] ?? 0)
                        );
                        $ini  = strtoupper(
                            substr($s['first_name'],0,1) .
                            substr($s['last_name'],0,1)
                        );

                    ?>

                        <div class="recent-student-card">

                            <div class="recent-student-avatar">
                                <?= $ini ?>
                            </div>

                            <div class="recent-student-info">

                                <h4>
                                    <?= htmlspecialchars(
                                        $s['first_name'].' '.$s['last_name']
                                    ) ?>
                                </h4>

                                <div class="recent-student-meta">

                                    <span>
                                        <i
                                            data-lucide="cake"
                                            style="width:12px;height:12px"
                                        ></i>

                                        <?= $age ?> yrs
                                    </span>

                                    <span>
                                        <i
                                            data-lucide="brain"
                                            style="width:12px;height:12px"
                                        ></i>

                                        <?= htmlspecialchars($cond) ?>
                                    </span>

                                    <?php if (!empty($s['device_id'])): ?>

                                        <span>
                                            <i
                                                data-lucide="cpu"
                                                style="width:12px;height:12px"
                                            ></i>

                                            <?= htmlspecialchars(
                                                $s['device_id']
                                            ) ?>
                                        </span>

                                    <?php endif; ?>

                                </div>

                            </div>


                            <div class="recent-student-time">

                                <i
                                    data-lucide="clock"
                                    style="width:12px;height:12px"
                                ></i>

                                <?= timeAgo($s['created_at']) ?>

                            </div>


                            <div class="recent-student-actions">

                                <button
                                    type="button"
                                    class="icon-btn"
                                    title="View in Monitor"
                                    onclick="location.href='student_monitor.php?student=<?= $s['id'] ?>'"
                                >
                                    <i data-lucide="eye"></i>
                                </button>

                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </div>

    </main>


    <?php if ($success_message): ?>

        <div
            class="success-modal show"
            id="successModal"
        >

            <div
                class="success-modal-overlay"
                onclick="closeModal()"
            ></div>

            <div class="success-modal-content">

                <div class="success-icon">
                    <i data-lucide="check"></i>
                </div>

                <h2>
                    Student Added!
                </h2>

                <p>
                    <?= htmlspecialchars($newStudentName) ?>
                    has been successfully registered in the system.
                </p>

                <div class="success-details">

                    <div class="success-detail-item">

                        <i data-lucide="user-check"></i>

                        <span>
                            Profile created and saved
                        </span>

                    </div>

                    <div class="success-detail-item">

                        <i data-lucide="cpu"></i>

                        <span>
                            IoT device assigned
                        </span>

                    </div>

                    <div class="success-detail-item">

                        <i data-lucide="bell"></i>

                        <span>
                            Notifications configured
                        </span>

                    </div>

                </div>

                <div class="success-actions">

                    <a
                        href="student_monitor.php"
                        class="btn-primary"
                    >
                        <i data-lucide="search"></i>
                        View Monitor
                    </a>

                    <button
                        type="button"
                        onclick="closeModal()"
                        class="btn-outline"
                    >
                        Add Another
                    </button>

                </div>

            </div>

        </div>

    <?php endif; ?>


    <div
        class="toast-container"
        id="toastContainer"
    ></div>


    <script>

        function closeModal(){

            var m =
                document.getElementById(
                    'successModal'
                );

            if(m){

                m.style.opacity = '0';

                m.style.transition =
                    'opacity .25s ease';

                setTimeout(
                    function(){
                        m.style.display = 'none';
                    },
                    260
                );

            }

        }


        function showToast(msg,type){

            var c =
                document.getElementById(
                    'toastContainer'
                );

            var t =
                document.createElement(
                    'div'
                );

            t.className =
                'toast ' +
                (type || 'info');

            var icons = {
                success: 'check-circle',
                error: 'exclamation-circle',
                info: 'info-circle'
            };

            t.innerHTML =
                '<i class="fas fa-' +
                (icons[type] || 'info-circle') +
                '"></i>' +
                '<span>' +
                msg +
                '</span>';

            c.appendChild(t);

            setTimeout(
                function(){

                    t.style.opacity =
                        '0';

                    t.style.transform =
                        'translateX(10px)';

                    t.style.transition =
                        'opacity .25s ease, transform .25s ease';

                    setTimeout(
                        function(){
                            t.remove();
                        },
                        260
                    );

                },
                3500
            );

        }


        document.addEventListener(
            'DOMContentLoaded',
            function(){

                var sel =
                    document.getElementById(
                        'deviceIdSelect'
                    );


                function loadDevices(){

                    sel.innerHTML =
                        '<option value="">Loading devices...</option>';

                    fetch(
                        '../api/get_available_devices.php'
                    )
                    .then(
                        function(r){

                            if (!r.ok) {
                                throw new Error();
                            }

                            return r.json();

                        }
                    )
                    .then(
                        function(data){

                            var devices =
                                data.devices ||
                                [];

                            if(
                                devices.length === 0
                            ){

                                sel.innerHTML =
                                    '<option value="">No available devices found</option>';

                                return;

                            }

                            sel.innerHTML =
                                '<option value="">— Select a device —</option>';

                            devices.forEach(
                                function(d){

                                    var opt =
                                        document.createElement(
                                            'option'
                                        );

                                    opt.value =
                                        d.device_id;

                                    opt.textContent =
                                        d.device_id +
                                        (
                                            d.toy_type
                                                ? ' — ' +
                                                  d.toy_type
                                                : ''
                                        ) +
                                        ' (' +
                                        (
                                            d.status ||
                                            'inactive'
                                        ) +
                                        ')';

                                    sel.appendChild(
                                        opt
                                    );

                                }
                            );

                        }
                    )
                    .catch(
                        function(){

                            fetch(
                                '../api/get_device_data.php?scope=devices'
                            )
                            .then(
                                function(r){
                                    return r.json();
                                }
                            )
                            .then(
                                function(data){

                                    var devices =
                                        (
                                            data.data ||
                                            []
                                        ).filter(
                                            function(d){

                                                return !d.student_name ||
                                                    d.student_name ===
                                                    'Unassigned';

                                            }
                                        );

                                    if(
                                        devices.length === 0
                                    ){

                                        sel.innerHTML =
                                            '<option value="">No available devices found</option>';

                                        return;

                                    }

                                    sel.innerHTML =
                                        '<option value="">— Select a device —</option>';

                                    devices.forEach(
                                        function(d){

                                            var opt =
                                                document.createElement(
                                                    'option'
                                                );

                                            opt.value =
                                                d.device_id;

                                            opt.textContent =
                                                d.device_id +
                                                (
                                                    d.toy_type
                                                        ? ' — ' +
                                                          d.toy_type
                                                        : ''
                                                ) +
                                                ' (' +
                                                (
                                                    d.status ||
                                                    'inactive'
                                                ) +
                                                ')';

                                            sel.appendChild(
                                                opt
                                            );

                                        }
                                    );

                                }
                            )
                            .catch(
                                function(){

                                    sel.innerHTML =
                                        '<option value="">Could not load devices</option>';

                                }
                            );

                        }
                    );

                }


                loadDevices();


                var photoInput =
                    document.getElementById(
                        'studentPhoto'
                    );


                if(photoInput){

                    photoInput.addEventListener(
                        'change',
                        function(){

                            var f =
                                this.files[0];

                            if(!f){
                                return;
                            }

                            if(
                                f.size >
                                5 * 1024 * 1024
                            ){

                                this.value = '';

                                showToast(
                                    'Photo must be 5 MB or smaller',
                                    'error'
                                );

                                return;

                            }

                            var r =
                                new FileReader();

                            r.onload =
                                function(e){

                                    document
                                        .getElementById(
                                            'photoUploadArea'
                                        )
                                        .innerHTML =
                                            '<div class="photo-preview">' +
                                                '<img src="' +
                                                e.target.result +
                                                '" alt="Preview">' +
                                                '<button type="button" class="remove-photo-btn" onclick="removePhoto()">' +
                                                    '<i class="fas fa-times"></i>' +
                                                '</button>' +
                                            '</div>';

                                };

                            r.readAsDataURL(f);

                        }
                    );

                }


                var form =
                    document.getElementById(
                        'addStudentForm'
                    );


                if(form){

                    form.addEventListener(
                        'submit',
                        function(e){

                            var conditions =
                                document.querySelectorAll(
                                    'input[name="condition[]"]:checked'
                                );

                            if(
                                conditions.length === 0
                            ){

                                e.preventDefault();

                                showToast(
                                    'Please select at least one condition',
                                    'error'
                                );

                                return;

                            }


                            var devVal =
                                document.getElementById(
                                    'deviceIdSelect'
                                ).value;

                            if(!devVal){

                                e.preventDefault();

                                showToast(
                                    'Please select a device',
                                    'error'
                                );

                                return;

                            }


                            var sb =
                                document.getElementById(
                                    'submitBtn'
                                );

                            if(sb){

                                sb.disabled =
                                    true;

                                sb.innerHTML =
                                    '<i class="fas fa-spinner fa-spin"></i> Saving...';

                            }

                        }
                    );

                }


                if(window.lucide){

                    lucide.createIcons();

                }

            }
        );


        function removePhoto(){

            document.getElementById(
                'studentPhoto'
            ).value = '';

            document.getElementById(
                'photoUploadArea'
            ).innerHTML =
                '<label for="studentPhoto" class="file-upload-label">' +
                    '<i class="fas fa-cloud-upload-alt"></i>' +
                    '<span>Click to upload photo</span>' +
                    '<small>JPG, PNG, WEBP — max 5 MB</small>' +
                '</label>';

        }

    </script>

</body>
</html>