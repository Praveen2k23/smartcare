<?php
session_start();
if (empty($_SESSION['teacher_id'])) {
    header('Location: teacher_login.php');
    exit;
}
require_once '../config/db.php';

$teacherId = (int)$_SESSION['teacher_id'];
$db = getDB();

function alertCssFromMsg(string $msg): string {
    $msg = strtolower($msg);
    if (str_contains($msg, 'aggress'))  return 'danger';
    if (str_contains($msg, 'agitat'))   return 'warning';
    if (str_contains($msg, 'battery'))  return 'warning';
    if (str_contains($msg, 'offline'))  return 'warning';
    if (str_contains($msg, 'focus') || str_contains($msg, 'achiev')) return 'success';
    return 'warning';
}
function alertIconFromMsg(string $msg): string {
    $msg = strtolower($msg);
    if (str_contains($msg, 'aggress'))  return 'fas fa-exclamation-circle';
    if (str_contains($msg, 'agitat'))   return 'fas fa-exclamation-triangle';
    if (str_contains($msg, 'battery'))  return 'fas fa-battery-quarter';
    if (str_contains($msg, 'offline'))  return 'fas fa-wifi';
    if (str_contains($msg, 'focus') || str_contains($msg, 'achiev')) return 'fas fa-check-circle';
    return 'fas fa-bell';
}
function timeAgo(string $dt): string {
    $diff = time() - strtotime($dt);
    if ($diff < 60)    return 'Just now';
    if ($diff < 3600)  return floor($diff/60) . 'm ago';
    if ($diff < 86400) return floor($diff/3600) . 'h ago';
    return date('M d', strtotime($dt));
}

// Badge count
$r = $db->prepare('SELECT COUNT(*) AS cnt FROM alerts a JOIN students s ON s.id=a.student_id WHERE s.teacher_id=? AND DATE(a.created_at)=CURDATE()');
$r->bind_param('i', $teacherId); $r->execute();
$badgeCount = (int)($r->get_result()->fetch_assoc()['cnt'] ?? 0);
$r->close();

$r = $db->prepare('SELECT a.message,a.created_at,CONCAT(s.first_name," ",s.last_name) AS student_name FROM alerts a JOIN students s ON s.id=a.student_id WHERE s.teacher_id=? ORDER BY a.created_at DESC LIMIT 5');
$r->bind_param('i', $teacherId); $r->execute();
$alertRows = $r->get_result()->fetch_all(MYSQLI_ASSOC);
$r->close();

// assign
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign') {
    header('Content-Type: application/json');
    $activityName = trim($_POST['activity']    ?? '');
    $category     = trim($_POST['category']    ?? 'combined');
    $studentId    = (int)($_POST['student_id'] ?? 0);
    if (empty($activityName)) { echo json_encode(['success'=>false,'message'=>'Activity name required']); exit; }
    if ($studentId <= 0)       { echo json_encode(['success'=>false,'message'=>'Please select a student first']); exit; }
    $chk = $db->prepare('SELECT id FROM students WHERE id=? AND teacher_id=?');
    $chk->bind_param('ii', $studentId, $teacherId); $chk->execute();
    if (!$chk->get_result()->fetch_assoc()) { echo json_encode(['success'=>false,'message'=>'Invalid student']); exit; }
    $chk->close();
    $dup = $db->prepare("SELECT id FROM assigned_activities WHERE student_id=? AND teacher_id=? AND activity_name=? AND status IN ('assigned','in_progress')");
    $dup->bind_param('iis', $studentId, $teacherId, $activityName); $dup->execute();
    if ($dup->get_result()->fetch_assoc()) { echo json_encode(['success'=>false,'message'=>'Already assigned to this student']); exit; }
    $dup->close();
    $ins = $db->prepare('INSERT INTO assigned_activities (student_id,teacher_id,activity_name,category,status,assigned_at) VALUES (?,?,?,?,"assigned",NOW())');
    $ins->bind_param('iiss', $studentId, $teacherId, $activityName, $category);
    if ($ins->execute()) echo json_encode(['success'=>true,'id'=>$db->insert_id]);
    else echo json_encode(['success'=>false,'message'=>'Database error']);
    $ins->close(); exit;
}

// remove
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remove') {
    header('Content-Type: application/json');
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) { echo json_encode(['success'=>false,'message'=>'Invalid ID']); exit; }
    $upd = $db->prepare("UPDATE assigned_activities SET status='removed' WHERE id=? AND teacher_id=?");
    $upd->bind_param('ii', $id, $teacherId);
    $upd->execute();
    echo json_encode(['success'=>true]);
    $upd->close(); exit;
}

// update_status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    header('Content-Type: application/json');
    $id     = (int)($_POST['id']    ?? 0);
    $status = trim($_POST['status'] ?? '');
    if (!in_array($status, ['assigned','in_progress','completed']) || $id <= 0) {
        echo json_encode(['success'=>false,'message'=>'Invalid params']); exit;
    }
    $extra = $status === 'completed' ? ', completed_at=NOW()' : '';
    $db->query("UPDATE assigned_activities SET status='$status'$extra WHERE id=$id AND teacher_id=$teacherId");
    echo json_encode(['success'=>true]); exit;
}

// Load students
$sRes = $db->prepare('SELECT id,first_name,last_name FROM students WHERE teacher_id=? ORDER BY first_name');
$sRes->bind_param('i', $teacherId); $sRes->execute();
$students = $sRes->get_result()->fetch_all(MYSQLI_ASSOC);
$sRes->close();

// Load today's assigned activities
$aRes = $db->prepare("
    SELECT aa.id, aa.activity_name, aa.category, aa.status, aa.assigned_at,
           CONCAT(s.first_name,' ',s.last_name) AS student_name, aa.student_id
    FROM assigned_activities aa
    JOIN students s ON s.id=aa.student_id
    WHERE aa.teacher_id=? AND aa.status!='removed' AND DATE(aa.assigned_at)=CURDATE()
    ORDER BY aa.assigned_at DESC
");
$aRes->bind_param('i', $teacherId); $aRes->execute();
$todayActivities = $aRes->get_result()->fetch_all(MYSQLI_ASSOC);
$aRes->close();
$db->close();

// Activity Data 
$adhdActivities = [
    'Aerobic & Energy Release' => [
        'icon_class' => 'fas fa-running',
        'items' => [
            ['title'=>'Jumping Jacks Countdown','desc'=>'Child performs jumping jacks while counting backwards from 20. Combines aerobic movement with cognitive load to burn excess energy and reset attention span.','time'=>'5–10 min','level'=>'Easy','key'=>'Jumping Jacks Countdown','gradient'=>'linear-gradient(135deg,#f59e0b,#ef4444)','icon'=>'fas fa-running'],
            ['title'=>'Obstacle Course Run','desc'=>'Navigate cones, mats, crawl tunnels and balance boards in sequence. Burns hyperactive energy while practising sequential instruction-following and planning.','time'=>'15–20 min','level'=>'Medium','key'=>'Obstacle Course Run','gradient'=>'linear-gradient(135deg,#10b981,#06b6d4)','icon'=>'fas fa-flag-checkered'],
            ['title'=>'Ball Toss & Catch','desc'=>'Two-hand ball toss with gradually increasing distance. Builds sustained visual attention, hand-eye coordination and turn-taking patience.','time'=>'10–15 min','level'=>'Easy','key'=>'Ball Toss Catch','gradient'=>'linear-gradient(135deg,#3b82f6,#06b6d4)','icon'=>'fas fa-baseball-ball'],
        ],
    ],
    'Impulse & Self-Control' => [
        'icon_class' => 'fas fa-hand-paper',
        'items' => [
            ['title'=>'Freeze Dance','desc'=>'Dance freely to music, then freeze completely when music stops. Directly trains inhibitory control — the core executive function deficit in ADHD.','time'=>'10–15 min','level'=>'Easy','key'=>'Freeze Dance','gradient'=>'linear-gradient(135deg,#f97316,#fbbf24)','icon'=>'fas fa-music'],
            ['title'=>'Simon Says','desc'=>'Classic movement instruction game requiring children to respond only to commands prefixed with "Simon says". Builds selective attention and impulse inhibition.','time'=>'10–15 min','level'=>'Easy','key'=>'Simon Says','gradient'=>'linear-gradient(135deg,#f97316,#fbbf24)','icon'=>'fas fa-hand-point-up'],
            ['title'=>'Balloon Volleyball','desc'=>'Keep a balloon in the air using only controlled, deliberate taps. Slows reaction speed, rewards patience and penalises impulsive swinging.','time'=>'10–15 min','level'=>'Easy','key'=>'Balloon Volleyball','gradient'=>'linear-gradient(135deg,#06b6d4,#10b981)','icon'=>'fas fa-circle'],
        ],
    ],
    'Balance & Focus Training' => [
        'icon_class' => 'fas fa-balance-scale',
        'items' => [
            ['title'=>'Balance Beam Walk','desc'=>'Walk heel-to-toe along a taped line or low beam while keeping arms out. Ranked top intervention for improving executive function in ADHD by a 2023 network meta-analysis.','time'=>'10–15 min','level'=>'Medium','key'=>'Balance Beam Walk','gradient'=>'linear-gradient(135deg,#10b981,#06b6d4)','icon'=>'fas fa-shoe-prints'],
            ['title'=>'Kids Yoga — Focus Poses','desc'=>'Tree pose, warrior, cobra and child\'s pose sequence. Calms the sympathetic nervous system, teaches body stillness and improves working memory in ADHD children.','time'=>'15–20 min','level'=>'Easy','key'=>'Kids Yoga Focus Poses','gradient'=>'linear-gradient(135deg,#10b981,#34d399)','icon'=>'fas fa-spa'],
            ['title'=>'Hula Hoop Challenge','desc'=>'Sustain hula hoop rotation at the waist for increasing durations. Requires rhythmic body focus, proprioceptive feedback and sustained concentration.','time'=>'10–15 min','level'=>'Medium','key'=>'Hula Hoop Challenge','gradient'=>'linear-gradient(135deg,#f59e0b,#f97316)','icon'=>'fas fa-circle-notch'],
        ],
    ],
];

$autismActivities = [
    'Sensory Regulation' => [
        'icon_class' => 'fas fa-hand-sparkles',
        'items' => [
            ['title'=>'Trampoline Jumping','desc'=>'Structured bouncing on a mini trampoline with rhythm cues. Delivers deep proprioceptive input proven to reduce sensory overload and anxiety in ASD children.','time'=>'10–15 min','level'=>'Easy','key'=>'Trampoline Jumping','gradient'=>'linear-gradient(135deg,#3b82f6,#06b6d4)','icon'=>'fas fa-child'],
            ['title'=>'Animal Walks','desc'=>'Bear crawl, crab walk, frog jumps and inchworm across a mat. Whole-body movement builds motor planning, body awareness and provides calming heavy-work proprioceptive input.','time'=>'10–15 min','level'=>'Easy','key'=>'Animal Walks','gradient'=>'linear-gradient(135deg,#10b981,#fbbf24)','icon'=>'fas fa-paw'],
            ['title'=>'Wheelbarrow Walking','desc'=>'Child walks on hands while legs are supported by the teacher. Heavy joint compression delivers calming proprioceptive input for sensory-seeking children with ASD.','time'=>'5–10 min','level'=>'Medium','key'=>'Wheelbarrow Walking','gradient'=>'linear-gradient(135deg,#06b6d4,#3b82f6)','icon'=>'fas fa-hands'],
        ],
    ],
    'Social & Communication Movement' => [
        'icon_class' => 'fas fa-users',
        'items' => [
            ['title'=>'Mirror Movement Game','desc'=>'Child and teacher face each other and mirror movements in real time. Targets mirror-neuron system deficits in ASD — improving eye contact, turn-taking and social imitation.','time'=>'10–15 min','level'=>'Easy','key'=>'Mirror Movement Game','gradient'=>'linear-gradient(135deg,#10b981,#06b6d4)','icon'=>'fas fa-user-friends'],
            ['title'=>'Parachute Group Play','desc'=>'Group activity moving a colourful parachute up, down and in waves together. Teaches cooperative movement, shared attention and joint action — core ASD social skill targets.','time'=>'15–20 min','level'=>'Easy','key'=>'Parachute Group Play','gradient'=>'linear-gradient(135deg,#f59e0b,#ef4444)','icon'=>'fas fa-umbrella'],
            ['title'=>'Bowling Turn-Taking','desc'=>'Take turns rolling a soft ball to knock down pins. Structured waiting, celebrating others\' turns and managing wins/losses builds emotional regulation and social reciprocity.','time'=>'15–20 min','level'=>'Easy','key'=>'Bowling Turn Taking','gradient'=>'linear-gradient(135deg,#06b6d4,#3b82f6)','icon'=>'fas fa-bowling-ball'],
        ],
    ],
    'Rhythm & Body Awareness' => [
        'icon_class' => 'fas fa-drum',
        'items' => [
            ['title'=>'Rhythm Drumming Circle','desc'=>'Follow and echo beat patterns on a hand drum with peers. Builds social timing, turn-taking communication and emotional self-regulation through structured rhythmic engagement.','time'=>'15–20 min','level'=>'Easy','key'=>'Rhythm Drumming Circle','gradient'=>'linear-gradient(135deg,#f97316,#fbbf24)','icon'=>'fas fa-drum'],
            ['title'=>'Yoga for Calm — ASD Protocol','desc'=>'Child-adapted yoga sequence (mountain, butterfly, happy baby) focused on body-awareness and breath regulation. Reduces sensory defensiveness and increases social communication scores.','time'=>'15–20 min','level'=>'Easy','key'=>'Yoga Calm ASD','gradient'=>'linear-gradient(135deg,#10b981,#06b6d4)','icon'=>'fas fa-spa'],
        ],
    ],
];

$combinedActivities = [
    'Multi-Skill Physical Therapy' => [
        'icon_class' => 'fas fa-puzzle-piece',
        'items' => [
            ['title'=>'Sensory Obstacle Course','desc'=>'Multi-station course with textured mats, balance boards, crawl tunnels and weighted carry stations. Simultaneously targets ADHD focus deficits and ASD sensory regulation needs.','time'=>'20–30 min','level'=>'Medium','key'=>'Sensory Obstacle Course','gradient'=>'linear-gradient(135deg,#f59e0b,#ef4444)','icon'=>'fas fa-route'],
            ['title'=>'Swimming / Water Movement','desc'=>'Structured water activities including kicking, floating and supported swimming. Full-body sensory input calms both hyperactivity (ADHD) and sensory hypersensitivity (ASD) simultaneously.','time'=>'30–45 min','level'=>'Medium','key'=>'Swimming Water Movement','gradient'=>'linear-gradient(135deg,#3b82f6,#06b6d4)','icon'=>'fas fa-swimmer'],
            ['title'=>'Dance Movement Therapy','desc'=>'Guided creative movement to music with imitation, free expression and partner mirroring components. Improves body awareness, social interaction, focus and emotional expression in one session.','time'=>'20–30 min','level'=>'Easy','key'=>'Dance Movement Therapy','gradient'=>'linear-gradient(135deg,#f97316,#fbbf24)','icon'=>'fas fa-music'],
            ['title'=>'Martial Arts Basics','desc'=>'Beginner karate/taekwondo stances, blocks and kicks in a structured sequence. Builds self-discipline, sustained focus, body control and confidence — benefits validated for both ADHD and ASD.','time'=>'20–25 min','level'=>'Medium','key'=>'Martial Arts Basics','gradient'=>'linear-gradient(135deg,#f59e0b,#ef4444)','icon'=>'fas fa-fist-raised'],
            ['title'=>'Movement Breaks','desc'=>'Short structured physical breaks (star jumps, wall push-ups, march in place) every 20 minutes. Explicitly recommended by NHS UK for all neurodivergent children to reset attention and reduce distress.','time'=>'3–5 min','level'=>'Easy','key'=>'Movement Breaks','gradient'=>'linear-gradient(135deg,#10b981,#34d399)','icon'=>'fas fa-heartbeat'],
        ],
    ],
];

function renderSection(string $id, string $sectionIcon, string $title, string $desc, array $groups, bool $hidden, string $cat): void {
    $style = $hidden ? ' style="display:none"' : '';
    echo "<section class=\"act-section\" id=\"{$id}\"{$style}>\n";
    echo "  <div class=\"act-section-header\">\n";
    echo "    <h2><i class=\"fas fa-{$sectionIcon}\"></i> {$title}</h2>\n";
    echo "    <p>{$desc}</p>\n";
    echo "  </div>\n";
    foreach ($groups as $groupName => $group) {
        $k = htmlspecialchars($groupName);
        echo "  <div class=\"act-group\">\n";
        echo "    <div class=\"act-group-title\"><i class=\"{$group['icon_class']}\"></i> {$k}</div>\n";
        echo "    <div class=\"act-cards-grid\">\n";
        foreach ($group['items'] as $item) {
            echo "      <div class=\"act-card\">\n";
            echo "        <div class=\"act-card-top\" style=\"background:{$item['gradient']}\">\n";
            echo "          <i class=\"{$item['icon']}\"></i>\n";
            echo "          <span class=\"act-level\">{$item['level']}</span>\n";
            echo "        </div>\n";
            echo "        <div class=\"act-card-body\">\n";
            echo "          <h4>" . htmlspecialchars($item['title']) . "</h4>\n";
            echo "          <p>" . htmlspecialchars($item['desc']) . "</p>\n";
            echo "          <div class=\"act-meta\"><span><i class=\"fas fa-clock\"></i> {$item['time']}</span></div>\n";
            echo "        </div>\n";
            echo "        <div class=\"act-card-footer\">\n";
            echo "          <button class=\"assign-btn\" onclick=\"assignActivity('" . addslashes($item['key']) . "','{$cat}',event)\">\n";
            echo "            <i class=\"fas fa-plus-circle\"></i> Assign to Student\n";
            echo "          </button>\n";
            echo "        </div>\n";
            echo "      </div>\n";
        }
        echo "    </div>\n  </div>\n";
    }
    echo "</section>\n";
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>SMART CARE — Learning Activities</title>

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
                        sageDark: '#526152'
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
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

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

        .activity-shell {
            width: 100%;
            max-width: 1320px;
            margin: 0 auto;
            padding: 24px 22px 48px;
        }

        .font-display {
            font-family: 'Manrope', sans-serif;
        }

        .page-header {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 24px;
            margin-bottom: 20px;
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
            font-size: 40px;
            font-weight: 800;
            line-height: 1.04;
            letter-spacing: -.055em;
        }

        html.dark .page-title {
            color: #fff;
        }

        .page-subtitle {
            max-width: 680px;
            margin: 9px 0 0;
            color: #70756f;
            font-size: 13px;
            line-height: 1.7;
        }

        html.dark .page-subtitle {
            color: #969d96;
        }

        .today-count {
            flex-shrink: 0;
            padding: 11px 14px;
            border: 1px solid #dedfd9;
            border-radius: 11px;
            background: #fff;
        }

        html.dark .today-count {
            border-color: #2d322d;
            background: #191c19;
        }

        .today-count-label {
            color: #909790;
            font-size: 8px;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
        }

        .today-count-value {
            margin-top: 3px;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            font-weight: 800;
            letter-spacing: -.03em;
        }

        html.dark .today-count-value {
            color: #fff;
        }

        .selector-card {
            display: grid;
            grid-template-columns: auto minmax(0,1fr) auto;
            align-items: center;
            gap: 14px;
            margin-bottom: 14px;
            padding: 14px 16px;
            border: 1px solid #dedfd9;
            border-radius: 14px;
            background: #fff;
        }

        html.dark .selector-card {
            border-color: #2d322d;
            background: #191c19;
        }

        .selector-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #171918;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        html.dark .selector-label {
            color: #fff;
        }

        .selector-label i {
            color: #647565;
        }

        html.dark .selector-label i {
            color: #91a493;
        }

        .student-select {
            width: 100%;
            min-width: 0;
            height: 42px;
            padding: 0 40px 0 13px;
            border: 1px solid #dedfd9;
            border-radius: 10px;
            outline: none;
            background: #f6f6f3;
            color: #171918;
            font-family: 'Inter', sans-serif;
            font-size: 12px;
            font-weight: 600;
        }

        .student-select:focus {
            border-color: #647565;
            box-shadow: 0 0 0 3px rgba(100,117,101,.1);
        }

        html.dark .student-select {
            border-color: #2d322d;
            background: #111311;
            color: #fff;
        }

        html.dark .student-select:focus {
            border-color: #91a493;
            box-shadow: 0 0 0 3px rgba(145,164,147,.08);
        }

        .student-select option {
            background: #fff;
            color: #171918;
        }

        html.dark .student-select option {
            background: #111311;
            color: #fff;
        }

        .student-hint {
            display: none;
            align-items: center;
            gap: 6px;
            color: #8a7066;
            font-size: 10px;
            font-weight: 600;
            white-space: nowrap;
        }

        html.dark .student-hint {
            color: #b09a8e;
        }

        .category-tabs {
            display: grid;
            grid-template-columns: repeat(3, minmax(0,1fr));
            gap: 8px;
            margin-bottom: 24px;
        }

        .act-tab {
            min-width: 0;
            min-height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 9px 12px;
            border: 1px solid #dedfd9;
            border-radius: 10px;
            background: #fff;
            color: #70756f;
            font-family: 'Inter', sans-serif;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            transition:
                border-color .18s ease,
                background .18s ease,
                color .18s ease;
        }

        .act-tab:hover {
            border-color: #c1c6bf;
            color: #171918;
            background: #fafaf8;
        }

        .act-tab.active {
            border-color: #171918;
            background: #171918;
            color: #fff;
        }

        html.dark .act-tab {
            border-color: #2d322d;
            background: #191c19;
            color: #838b83;
        }

        html.dark .act-tab:hover {
            border-color: #464d46;
            color: #fff;
            background: #1e221e;
        }

        html.dark .act-tab.active {
            border-color: #fff;
            background: #fff;
            color: #171918;
        }

        .tab-count {
            min-width: 20px;
            padding: 3px 6px;
            border-radius: 999px;
            background: #f0f2ed;
            color: #647565;
            font-size: 8px;
            font-weight: 800;
            line-height: 1;
            text-align: center;
        }

        .act-tab.active .tab-count {
            background: rgba(255,255,255,.16);
            color: #fff;
        }

        html.dark .act-tab .tab-count {
            background: #111311;
            color: #91a493;
        }

        html.dark .act-tab.active .tab-count {
            background: #ecefe9;
            color: #171918;
        }

        .act-section {
            margin-bottom: 28px;
        }

        .act-section-header {
            margin-bottom: 15px;
            padding-bottom: 13px;
            border-bottom: 1px solid #dedfd9;
        }

        html.dark .act-section-header {
            border-color: #2d322d;
        }

        .act-section-header h2 {
            display: flex;
            align-items: center;
            gap: 9px;
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -.035em;
        }

        html.dark .act-section-header h2 {
            color: #fff;
        }

        .act-section-header h2 i {
            color: #647565;
            font-size: 14px;
        }

        html.dark .act-section-header h2 i {
            color: #91a493;
        }

        .act-section-header p {
            max-width: 760px;
            margin: 6px 0 0;
            color: #7d857e;
            font-size: 11px;
            line-height: 1.6;
        }

        html.dark .act-section-header p {
            color: #8d958d;
        }

        .act-group {
            margin-bottom: 22px;
        }

        .act-group-title {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 11px;
            color: #647565;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .11em;
            text-transform: uppercase;
        }

        html.dark .act-group-title {
            color: #91a493;
        }

        .act-cards-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0,1fr));
            gap: 10px;
        }

        .act-card {
            display: flex;
            flex-direction: column;
            min-width: 0;
            overflow: hidden;
            border: 1px solid #dedfd9;
            border-radius: 16px;
            background: #fff;
            transition:
                transform .18s ease,
                border-color .18s ease,
                background .18s ease;
        }

        .act-card:hover {
            transform: translateY(-2px);
            border-color: #c2c8c0;
            background: #fafaf8;
        }

        html.dark .act-card {
            border-color: #2d322d;
            background: #191c19;
        }

        html.dark .act-card:hover {
            border-color: #454b45;
            background: #1d211d;
        }

        .act-card-top {
            height: 74px !important;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 16px;
            background: #e5ebe4 !important;
        }

        .act-card:nth-child(1) .act-card-top {
            background: #e4ebe3 !important;
        }

        .act-card:nth-child(2) .act-card-top {
            background: #ebe8df !important;
        }

        .act-card:nth-child(3) .act-card-top {
            background: #e2e9e4 !important;
        }

        .act-card:nth-child(4) .act-card-top {
            background: #ece5df !important;
        }

        .act-card:nth-child(5) .act-card-top {
            background: #e6eadf !important;
        }

        .act-card:nth-child(6) .act-card-top {
            background: #e9e7de !important;
        }

        .act-card:nth-child(1) .act-card-top i {
            color: #647565 !important;
        }

        .act-card:nth-child(2) .act-card-top i {
            color: #756d5c !important;
        }

        .act-card:nth-child(3) .act-card-top i {
            color: #607467 !important;
        }

        .act-card:nth-child(4) .act-card-top i {
            color: #806b5d !important;
        }

        .act-card:nth-child(5) .act-card-top i {
            color: #68755f !important;
        }

        .act-card:nth-child(6) .act-card-top i {
            color: #746b59 !important;
        }

        .act-card-top i {
            font-size: 22px;
            text-shadow: none !important;
        }

        .act-level {
            padding: 5px 8px;
            border: 1px solid #c7d0c5 !important;
            border-radius: 7px;
            background: rgba(255,255,255,.65) !important;
            color: #536254 !important;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        html.dark .act-card-top {
            background: #202620 !important;
        }

        html.dark .act-card:nth-child(1) .act-card-top {
            background: #202820 !important;
        }

        html.dark .act-card:nth-child(2) .act-card-top {
            background: #29271f !important;
        }

        html.dark .act-card:nth-child(3) .act-card-top {
            background: #202722 !important;
        }

        html.dark .act-card:nth-child(4) .act-card-top {
            background: #29231f !important;
        }

        html.dark .act-card:nth-child(5) .act-card-top {
            background: #23281f !important;
        }

        html.dark .act-card:nth-child(6) .act-card-top {
            background: #28261f !important;
        }

        html.dark .act-card:nth-child(1) .act-card-top i {
            color: #a3b2a5 !important;
        }

        html.dark .act-card:nth-child(2) .act-card-top i {
            color: #b5aa90 !important;
        }

        html.dark .act-card:nth-child(3) .act-card-top i {
            color: #9fb3a6 !important;
        }

        html.dark .act-card:nth-child(4) .act-card-top i {
            color: #b39a8b !important;
        }

        html.dark .act-card:nth-child(5) .act-card-top i {
            color: #a8b49d !important;
        }

        html.dark .act-card:nth-child(6) .act-card-top i {
            color: #b1a78d !important;
        }

        html.dark .act-level {
            border-color: #4a5149 !important;
            background: rgba(255,255,255,.06) !important;
            color: #b7c2b8 !important;
        }

        .act-card-body {
            flex: 1;
            padding: 16px;
        }

        .act-card-body h4 {
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.35;
            letter-spacing: -.02em;
        }

        html.dark .act-card-body h4 {
            color: #fff;
        }

        .act-card-body p {
            margin: 8px 0 12px;
            color: #70756f;
            font-size: 11px;
            line-height: 1.65;
        }

        html.dark .act-card-body p {
            color: #979f97;
        }

        .act-meta span {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #8b938c;
            font-size: 10px;
        }

        .act-meta span i {
            color: #647565;
        }

        html.dark .act-meta span i {
            color: #91a493;
        }

        .act-card-footer {
            padding: 11px 15px;
            border-top: 1px solid #e6e9e4;
            background: #fafaf8;
        }

        html.dark .act-card-footer {
            border-color: #252a25;
            background: #111311;
        }

        .assign-btn {
            width: 100%;
            min-height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            border: 1px solid #171918;
            border-radius: 9px;
            background: #171918;
            color: #fff;
            font-family: 'Inter', sans-serif;
            font-size: 10px;
            font-weight: 700;
            cursor: pointer;
            transition:
                background .18s ease,
                border-color .18s ease,
                transform .18s ease;
        }

        .assign-btn:hover {
            background: #536254;
            border-color: #536254;
        }

        .assign-btn:active {
            transform: scale(.99);
        }

        .assign-btn:disabled {
            opacity: .55;
            cursor: not-allowed;
        }

        html.dark .assign-btn {
            border-color: #fff;
            background: #fff;
            color: #171918;
        }

        html.dark .assign-btn:hover {
            background: #dfe4df;
            border-color: #dfe4df;
        }

        .act-assigned-section {
            margin-top: 4px;
            padding: 19px;
            border: 1px solid #dedfd9;
            border-radius: 18px;
            background: #fff;
        }

        html.dark .act-assigned-section {
            border-color: #2d322d;
            background: #191c19;
        }

        .act-assigned-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 15px;
        }

        .act-assigned-header h2 {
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

        html.dark .act-assigned-header h2 {
            color: #fff;
        }

        .act-assigned-header h2 i {
            color: #647565;
        }

        html.dark .act-assigned-header h2 i {
            color: #91a493;
        }

        .assigned-count-badge {
            padding: 6px 9px;
            border: 1px solid #dedfd9;
            border-radius: 8px;
            background: #f6f6f3;
            color: #70756f;
            font-size: 9px;
            font-weight: 700;
        }

        html.dark .assigned-count-badge {
            border-color: #2d322d;
            background: #111311;
            color: #8b938b;
        }

        .assigned-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            border: 1px solid #dedfd9;
            border-radius: 12px;
            background: #fafaf8;
            transition:
                border-color .18s ease,
                background .18s ease,
                opacity .2s ease;
        }

        .assigned-item + .assigned-item {
            margin-top: 8px;
        }

        .assigned-item:hover {
            border-color: #c5cac3;
        }

        html.dark .assigned-item {
            border-color: #2d322d;
            background: #111311;
        }

        html.dark .assigned-item:hover {
            border-color: #454b45;
        }

        .assigned-item-dot {
            width: 9px;
            height: 9px;
            flex-shrink: 0;
            border-radius: 50%;
        }

        .assigned-item-info {
            min-width: 0;
            flex: 1;
        }

        .assigned-item-info h4 {
            margin: 0;
            overflow: hidden;
            color: #171918;
            font-size: 12px;
            font-weight: 700;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark .assigned-item-info h4 {
            color: #fff;
        }

        .assigned-item-meta {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px 12px;
            margin-top: 6px;
        }

        .assigned-item-meta span {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #8a928b;
            font-size: 9px;
        }

        .cat-pill {
            padding: 3px 7px;
            border-radius: 999px;
            font-size: 8px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        .assigned-item-actions {
            display: flex;
            align-items: center;
            gap: 7px;
            flex-shrink: 0;
        }

        .status-sel {
            height: 35px;
            padding: 0 10px;
            border: 1px solid #dedfd9;
            border-left-width: 3px;
            border-radius: 8px;
            outline: none;
            background: #fff;
            color: #171918;
            font-family: 'Inter', sans-serif;
            font-size: 9px;
            font-weight: 700;
        }

        html.dark .status-sel {
            border-color: #2d322d;
            background: #191c19;
            color: #fff;
        }

        .remove-act-btn {
            height: 35px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 0 10px;
            border: 1px solid #e2d4d2;
            border-radius: 8px;
            background: #faf4f3;
            color: #876967;
            font-family: 'Inter', sans-serif;
            font-size: 9px;
            font-weight: 700;
            cursor: pointer;
        }

        .remove-act-btn:hover {
            border-color: #bc8d89;
            background: #f2e6e4;
        }

        html.dark .remove-act-btn {
            border-color: #473737;
            background: #291f1f;
            color: #b79794;
        }

        .act-empty-state {
            padding: 35px 15px;
            text-align: center;
            color: #8b938c;
        }

        .act-empty-state i {
            display: block;
            margin: 0 auto 11px;
            color: #647565;
            font-size: 28px;
            opacity: .55;
        }

        html.dark .act-empty-state i {
            color: #91a493;
        }

        .act-empty-state h3 {
            margin: 0;
            color: #171918;
            font-family: 'Manrope', sans-serif;
            font-size: 13px;
            font-weight: 700;
        }

        html.dark .act-empty-state h3 {
            color: #fff;
        }

        .act-empty-state p {
            max-width: 440px;
            margin: 6px auto 0;
            color: #8a928b;
            font-size: 10px;
            line-height: 1.6;
        }

        .sc-toast {
            position: fixed;
            top: 88px;
            right: 18px;
            z-index: 99999;
            max-width: min(360px, calc(100vw - 36px));
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 12px 14px;
            border: 1px solid #dedfd9;
            border-radius: 11px;
            background: #fff;
            color: #171918;
            box-shadow: 0 14px 35px rgba(0,0,0,.08);
            font-family: 'Inter', sans-serif;
            font-size: 11px;
            font-weight: 700;
            animation: scToastIn .22s ease;
        }

        html.dark .sc-toast {
            border-color: #2d322d;
            background: #191c19;
            color: #fff;
            box-shadow: 0 14px 35px rgba(0,0,0,.3);
        }

        .sc-toast i {
            color: #647565;
        }

        html.dark .sc-toast i {
            color: #91a493;
        }

        @keyframes scToastIn {
            from {
                opacity: 0;
                transform: translateY(-6px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes scToastOut {
            from {
                opacity: 1;
            }

            to {
                opacity: 0;
                transform: translateY(-5px);
            }
        }

        @media (max-width: 1080px) {

            .act-cards-grid {
                grid-template-columns: repeat(2, minmax(0,1fr));
            }

            .selector-card {
                grid-template-columns: auto minmax(0,1fr);
            }

            .student-hint {
                grid-column: 1 / -1;
            }

        }

        @media (max-width: 760px) {

            .activity-shell {
                padding: 16px 12px 38px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
                gap: 12px;
                margin-bottom: 15px;
                padding-bottom: 15px;
            }

            .page-title {
                font-size: 32px;
            }

            .page-subtitle {
                font-size: 12px;
            }

            .today-count {
                width: 100%;
            }

            .selector-card {
                grid-template-columns: 1fr;
                gap: 9px;
                padding: 13px;
            }

            .selector-label {
                font-size: 11px;
            }

            .student-hint {
                grid-column: auto;
            }

            .category-tabs {
                grid-template-columns: 1fr;
                gap: 6px;
            }

            .act-tab {
                justify-content: space-between;
                padding-left: 13px;
                padding-right: 13px;
            }

            .act-cards-grid {
                grid-template-columns: 1fr;
                gap: 8px;
            }

            .act-section-header h2 {
                font-size: 16px;
            }

            .act-section-header p {
                font-size: 10px;
            }

            .assigned-item {
                align-items: flex-start;
                flex-wrap: wrap;
            }

            .assigned-item-info {
                flex-basis: calc(100% - 25px);
            }

            .assigned-item-actions {
                width: 100%;
                margin-left: 21px;
            }

            .status-sel {
                flex: 1;
            }

            .remove-act-btn {
                flex: 1;
                justify-content: center;
            }

            .sc-toast {
                top: 76px;
                right: 10px;
                left: 10px;
                max-width: none;
            }

        }

        @media (max-width: 430px) {

            .activity-shell {
                padding: 10px 9px 28px;
            }

            .page-title {
                font-size: 28px;
            }

            .selector-card,
            .act-assigned-section {
                border-radius: 14px;
            }

            .act-card-top {
                height: 68px !important;
            }

            .act-card-body {
                padding: 14px;
            }

            .act-card-footer {
                padding: 10px 12px;
            }

            .assigned-item-actions {
                margin-left: 0;
            }

        }
    </style>
</head>

<body>

    <?php include 'navbar.php'; ?>

    <main class="main-content">

        <div class="activity-shell">

            <header class="page-header">

                <div class="page-header-copy">

                    <p class="page-kicker">
                        Teacher workspace
                    </p>

                    <h1 class="page-title">
                        Learning Activities
                    </h1>

                    <p class="page-subtitle">
                        Choose a student, select an activity, and assign structured therapeutic learning exercises.
                    </p>

                </div>

                <div class="today-count">

                    <div class="today-count-label">
                        Assigned today
                    </div>

                    <div
                        class="today-count-value"
                        id="headerAssignedCount"
                    >
                        <?= count($todayActivities) ?>
                    </div>

                </div>

            </header>


            <section class="selector-card">

                <label
                    for="selectedStudent"
                    class="selector-label"
                >
                    <i class="fas fa-user-graduate"></i>
                    Assign to Student
                </label>

                <select
                    id="selectedStudent"
                    class="student-select"
                >
                    <option value="">
                        — Select a student first —
                    </option>

                    <?php foreach ($students as $s): ?>

                        <option value="<?= $s['id'] ?>">
                            <?= htmlspecialchars(
                                $s['first_name'].' '.$s['last_name']
                            ) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <span
                    id="studentHint"
                    class="student-hint"
                >
                    <i class="fas fa-exclamation-triangle"></i>
                    Select a student before assigning
                </span>

            </section>


            <div class="category-tabs">

                <button
                    type="button"
                    class="act-tab active"
                    onclick="showCategory('adhd',event)"
                >
                    <span class="flex items-center gap-2">
                        <i class="fas fa-brain"></i>
                        ADHD Activities
                    </span>

                    <span class="tab-count">
                        9
                    </span>
                </button>

                <button
                    type="button"
                    class="act-tab"
                    onclick="showCategory('autism',event)"
                >
                    <span class="flex items-center gap-2">
                        <i class="fas fa-puzzle-piece"></i>
                        Autism Activities
                    </span>

                    <span class="tab-count">
                        8
                    </span>
                </button>

                <button
                    type="button"
                    class="act-tab"
                    onclick="showCategory('combined',event)"
                >
                    <span class="flex items-center gap-2">
                        <i class="fas fa-users"></i>
                        Combined Therapy
                    </span>

                    <span class="tab-count">
                        5
                    </span>
                </button>

            </div>


            <?php
                renderSection(
                    'adhd-activities',
                    'brain',
                    'ADHD Physical Activities',
                    'Aerobic, balance and impulse-control movement backed by NIH PMC &amp; Frontiers in Public Health',
                    $adhdActivities,
                    false,
                    'adhd'
                );

                renderSection(
                    'autism-activities',
                    'puzzle-piece',
                    'Autism Physical Activities',
                    'Sensory regulation, social movement and rhythm therapy backed by Wiley Autism Research &amp; TEACCH Institute',
                    $autismActivities,
                    true,
                    'autism'
                );

                renderSection(
                    'combined-activities',
                    'users',
                    'Combined Therapy Activities',
                    'Multi-skill physical therapy for children with both ADHD and Autism — backed by NHS UK &amp; PMC',
                    $combinedActivities,
                    true,
                    'combined'
                );
            ?>


            <section class="act-assigned-section">

                <div class="act-assigned-header">

                    <h2>
                        <i class="fas fa-clipboard-check"></i>
                        Today's Assigned Activities
                    </h2>

                    <span
                        id="assignedCount"
                        class="assigned-count-badge"
                    >
                        <?= count($todayActivities) ?> assigned
                    </span>

                </div>


                <div id="assignedActivities">

                    <?php if (empty($todayActivities)): ?>

                        <div class="act-empty-state">

                            <i class="fas fa-clipboard-list"></i>

                            <h3>
                                No activities assigned today
                            </h3>

                            <p>
                                Select a student above, then click
                                <strong>Assign to Student</strong>
                                on any activity card.
                            </p>

                        </div>

                    <?php else: ?>

                        <?php foreach ($todayActivities as $act):

                            $sc = match($act['status']) {
                                'completed' => '#647565',
                                'in_progress' => '#8a7860',
                                default => '#70756f'
                            };

                            $cc = match($act['category']) {
                                'adhd' => '#647565',
                                'autism' => '#60736a',
                                default => '#536254'
                            };

                        ?>

                            <div
                                class="assigned-item"
                                id="act-<?= $act['id'] ?>"
                            >

                                <div
                                    class="assigned-item-dot"
                                    style="background:<?= $sc ?>"
                                ></div>

                                <div class="assigned-item-info">

                                    <h4>
                                        <?= htmlspecialchars(
                                            $act['activity_name']
                                        ) ?>
                                    </h4>

                                    <div class="assigned-item-meta">

                                        <span>
                                            <i class="fas fa-user"></i>
                                            <?= htmlspecialchars(
                                                $act['student_name']
                                            ) ?>
                                        </span>

                                        <span
                                            class="cat-pill"
                                            style="
                                                background:<?= $cc ?>18;
                                                color:<?= $cc ?>
                                            "
                                        >
                                            <?= ucfirst(
                                                $act['category']
                                            ) ?>
                                        </span>

                                        <span>
                                            <i class="fas fa-clock"></i>
                                            <?= date(
                                                'H:i',
                                                strtotime(
                                                    $act['assigned_at']
                                                )
                                            ) ?>
                                        </span>

                                    </div>

                                </div>


                                <div class="assigned-item-actions">

                                    <select
                                        class="status-sel"
                                        onchange="updateStatus(<?= $act['id'] ?>,this.value)"
                                        style="border-left-color:<?= $sc ?>"
                                    >
                                        <option
                                            value="assigned"
                                            <?= $act['status']==='assigned' ? 'selected' : '' ?>
                                        >
                                            Assigned
                                        </option>

                                        <option
                                            value="in_progress"
                                            <?= $act['status']==='in_progress' ? 'selected' : '' ?>
                                        >
                                            In Progress
                                        </option>

                                        <option
                                            value="completed"
                                            <?= $act['status']==='completed' ? 'selected' : '' ?>
                                        >
                                            Completed
                                        </option>

                                    </select>

                                    <button
                                        type="button"
                                        class="remove-act-btn"
                                        onclick="removeActivity(<?= $act['id'] ?>)"
                                    >
                                        <i class="fas fa-trash-alt"></i>
                                        Remove
                                    </button>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </section>

        </div>

    </main>


    <script>
        function showCategory(category, event) {

            [
                'adhd-activities',
                'autism-activities',
                'combined-activities'
            ].forEach(function(id){

                var el =
                    document.getElementById(id);

                if (el) {
                    el.style.display = 'none';
                }

            });

            document
                .querySelectorAll('.act-tab')
                .forEach(function(button){
                    button.classList.remove('active');
                });

            var section =
                document.getElementById(
                    category + '-activities'
                );

            if (section) {
                section.style.display = 'block';
            }

            if (
                event &&
                event.currentTarget
            ) {
                event.currentTarget.classList.add(
                    'active'
                );
            }
        }


        function assignActivity(
            activityName,
            category,
            event
        ) {

            var studentSelect =
                document.getElementById(
                    'selectedStudent'
                );

            var studentId =
                studentSelect
                    ? studentSelect.value
                    : '';

            if (!studentId) {

                var hint =
                    document.getElementById(
                        'studentHint'
                    );

                if (hint) {

                    hint.style.display = 'flex';

                    setTimeout(
                        function(){
                            hint.style.display = 'none';
                        },
                        3500
                    );

                }

                showToast(
                    'Please select a student first',
                    'warning'
                );

                return;
            }

            var btn =
                event &&
                event.currentTarget
                    ? event.currentTarget
                    : null;

            if (btn) {

                btn.disabled = true;

                btn.innerHTML =
                    '<i class="fas fa-spinner fa-spin"></i> Assigning...';

            }

            fetch(
                window.location.href,
                {
                    method: 'POST',
                    headers: {
                        'Content-Type':
                            'application/x-www-form-urlencoded'
                    },
                    body: new URLSearchParams({
                        action: 'assign',
                        activity: activityName,
                        category: category,
                        student_id: studentId
                    })
                }
            )
            .then(function(response){
                return response.json();
            })
            .then(function(data){

                if (btn) {

                    btn.disabled = false;

                    btn.innerHTML =
                        '<i class="fas fa-plus-circle"></i> Assign to Student';

                }

                if (!data.success) {

                    showToast(
                        data.message ||
                        'Failed to assign',
                        'error'
                    );

                    return;
                }

                showToast(
                    activityName +
                    ' assigned successfully!',
                    'success'
                );

                setTimeout(
                    function(){
                        location.reload();
                    },
                    1000
                );

            })
            .catch(function(){

                if (btn) {

                    btn.disabled = false;

                    btn.innerHTML =
                        '<i class="fas fa-plus-circle"></i> Assign to Student';

                }

                showToast(
                    'Network error — please try again',
                    'error'
                );

            });
        }


        function removeActivity(id) {

            if (
                !confirm(
                    'Remove this activity from today\'s list?'
                )
            ) {
                return;
            }

            fetch(
                window.location.href,
                {
                    method: 'POST',
                    headers: {
                        'Content-Type':
                            'application/x-www-form-urlencoded'
                    },
                    body:
                        'action=remove&id=' +
                        id
                }
            )
            .then(function(response){
                return response.json();
            })
            .then(function(data){

                if (data.success) {

                    var element =
                        document.getElementById(
                            'act-' + id
                        );

                    if (element) {

                        element.style.opacity = '0';

                        element.style.transition =
                            'opacity .3s ease';

                        setTimeout(
                            function(){

                                element.remove();

                                updateAssignedCount();

                            },
                            300
                        );

                    }

                    showToast(
                        'Activity removed',
                        'info'
                    );
                }

            })
            .catch(function(){

                showToast(
                    'Network error',
                    'error'
                );

            });
        }


        function updateStatus(id, status) {

            fetch(
                window.location.href,
                {
                    method: 'POST',
                    headers: {
                        'Content-Type':
                            'application/x-www-form-urlencoded'
                    },
                    body:
                        'action=update_status&id=' +
                        id +
                        '&status=' +
                        encodeURIComponent(status)
                }
            )
            .then(function(response){
                return response.json();
            })
            .then(function(data){

                if (data.success) {

                    var colors = {
                        completed: '#647565',
                        in_progress: '#8a7860',
                        assigned: '#70756f'
                    };

                    var color =
                        colors[status] ||
                        '#70756f';

                    var dot =
                        document.querySelector(
                            '#act-' +
                            id +
                            ' .assigned-item-dot'
                        );

                    var select =
                        document.querySelector(
                            '#act-' +
                            id +
                            ' .status-sel'
                        );

                    if (dot) {
                        dot.style.background =
                            color;
                    }

                    if (select) {
                        select.style.borderLeftColor =
                            color;
                    }

                    showToast(
                        'Status updated: ' +
                        status.replace('_', ' '),
                        'success'
                    );

                }

            })
            .catch(function(){

                showToast(
                    'Failed to update status',
                    'error'
                );

            });
        }


        function updateAssignedCount() {

            var remaining =
                document.querySelectorAll(
                    '.assigned-item'
                ).length;

            var countElement =
                document.getElementById(
                    'assignedCount'
                );

            var headerCount =
                document.getElementById(
                    'headerAssignedCount'
                );

            var label =
                Math.max(
                    0,
                    remaining
                ) + ' assigned';

            if (countElement) {
                countElement.textContent =
                    label;
            }

            if (headerCount) {
                headerCount.textContent =
                    Math.max(
                        0,
                        remaining
                    );
            }

            if (remaining === 0) {

                var container =
                    document.getElementById(
                        'assignedActivities'
                    );

                if (container) {

                    container.innerHTML =
                        '<div class="act-empty-state">' +
                            '<i class="fas fa-clipboard-list"></i>' +
                            '<h3>No activities assigned today</h3>' +
                            '<p>Select a student above, then click <strong>Assign to Student</strong> on any activity card</p>' +
                        '</div>';

                }

            }
        }


        function showToast(msg, type) {

            var existing =
                document.querySelector(
                    '.sc-toast'
                );

            if (existing) {
                existing.remove();
            }

            var icons = {

                success:
                    'check-circle',

                error:
                    'circle-alert',

                warning:
                    'triangle-alert',

                info:
                    'info'

            };

            var toast =
                document.createElement(
                    'div'
                );

            toast.className =
                'sc-toast';

            toast.innerHTML =
                '<i class="fas fa-' +
                (
                    type === 'success'
                        ? 'check-circle'
                        : type === 'error'
                            ? 'circle-exclamation'
                            : type === 'warning'
                                ? 'triangle-exclamation'
                                : 'circle-info'
                ) +
                '"></i>' +
                '<span>' +
                msg +
                '</span>';

            document.body.appendChild(
                toast
            );

            setTimeout(
                function(){

                    toast.style.animation =
                        'scToastOut .25s ease forwards';

                    setTimeout(
                        function(){
                            toast.remove();
                        },
                        250
                    );

                },
                3500
            );
        }


        document.addEventListener(
            'DOMContentLoaded',
            function(){

                if (window.lucide) {
                    lucide.createIcons();
                }

                var select =
                    document.getElementById(
                        'selectedStudent'
                    );

                if (select) {

                    select.addEventListener(
                        'change',
                        function(){

                            var hint =
                                document.getElementById(
                                    'studentHint'
                                );

                            if (
                                hint &&
                                select.value
                            ) {
                                hint.style.display =
                                    'none';
                            }

                        }
                    );

                }

            }
        );
    </script>

</body>
</html>