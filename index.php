<?php
// index.php - نسخه نهایی دفترچه مرگ با تشخیص صدای واقعی (بدون پاپ‌آپ)

ini_set('session.gc_maxlifetime', 1296000);
ini_set('session.cookie_lifetime', 1296000);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php'; 
if (!isset($_SESSION['logged_in'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'ناشناس';

if (!empty($user_id) && $user_id > 0) {
    $conn_users = $GLOBALS['conn_users']; 
    $table_name = TABLE_PREFIX . 'users';
    
    $stmt_user = $conn_users->prepare("SELECT user_login, display_name FROM $table_name WHERE ID = ?");
    if ($stmt_user) {
        $stmt_user->bind_param("i", $user_id);
        $stmt_user->execute();
        $stmt_user->bind_result($user_login, $display_name_from_db);
        if ($stmt_user->fetch()) {
            $resolved = !empty($display_name_from_db) ? $display_name_from_db : $user_login;
            if (!empty($resolved)) {
                $user_name = $resolved;
                $_SESSION['user_name'] = $user_name; 
            }
        }
        $stmt_user->close();
    }
}

// توابع تاریخ شمسی
if (!function_exists('shamsi_date')) {
    function tr_num($str) {
        $fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
        $en = ['0','1','2','3','4','5','6','7','8','9'];
        return str_replace($en, $fa, $str);
    }
    function div($a,$b){return (int)($a/$b);}
    function gregorian_to_jalali($gy,$gm,$gd,$timeStr){
        $g_days_in_month=[31,28,31,30,31,30,31,31,30,31,30,31];
        $j_days_in_month=[31,31,31,31,31,31,30,30,30,30,30,29];
        $gy=$gy-1600;$gm=$gm-1;$gd=$gd-1;
        $g_day_no=365*$gy+div($gy+3,4)-div($gy+99,100)+div($gy+399,400);
        for($i=0;$i<$gm;++$i)$g_day_no+=$g_days_in_month[$i];
        if($gm>1&&(($gy%4==0&&$gy%100!=0)||($gy%400==0)))$g_day_no++;
        $g_day_no+=$gd;$j_day_no=$g_day_no-79;$j_np=div($j_day_no,12053);$j_day_no%=12053;
        $jy=979+33*$j_np+4*div($j_day_no,1461);$j_day_no%=1461;
        if($j_day_no>=366){$jy+=div($j_day_no-1,365);$j_day_no=($j_day_no-1)%365;}
        for($i=0;$i<11&&$j_day_no>=$j_days_in_month[$i];++$i)$j_day_no-=$j_days_in_month[$i];
        $jm=$i+1;$jd=$j_day_no+1;
        return [$jy,$jm,$jd,$timeStr];
    }
    function shamsi_date($format,$gDate){
        $timestamp=strtotime($gDate);
        if($timestamp===false)return'تاریخ نامعتبر';
        $gYear=(int)date('Y',$timestamp);$gMonth=(int)date('m',$timestamp);$gDay=(int)date('d',$timestamp);
        $timeStr=date('H:i',$timestamp);
        list($jy,$jm,$jd)=gregorian_to_jalali($gYear,$gMonth,$gDay,$timeStr);
        $output=str_replace(['Y','m','d','H:i'],[$jy,str_pad($jm,2,'0',STR_PAD_LEFT),str_pad($jd,2,'0',STR_PAD_LEFT),$timeStr],$format);
        return tr_num($output);
    }
}

// دریافت خاطرات
$conn_diary = $GLOBALS['conn_diary'];
$stmt = $conn_diary->prepare("SELECT id, title, LEFT(content, 150) AS content_preview, created_at FROM diary_entries WHERE user_id = ? ORDER BY created_at DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->store_result();
$stmt->bind_result($d_id, $d_title, $d_content_preview, $d_created_at);
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>دفترچه مرگ | خاطرات</title>
    <link rel="shortcut icon" href="https://note.irclub.net/assets/img/favicon.webp">
    <link href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css" rel="stylesheet">
    <style>
        @import url('https://cdn.jsdelivr.net/gh/rastikerdar/vazirmatn@v33.003/Vazirmatn-font-face.css');
        :root{
            --color-background:#111;--color-surface:#1a1a1a;--color-border:#333;--color-text-primary:#f0f0f0;
            --color-primary:#C0392B;--color-primary-hover:#A93226;--color-error:#6C3428;
        }
        *{box-sizing:border-box;margin:0;padding:0;user-select:none;}
        body{font-family:Vazirmatn,sans-serif;background:var(--color-background);color:var(--color-text-primary);direction:rtl;line-height:1.6;overflow-x:hidden;}

        .dashboard-nav{position:fixed;top:0;left:0;right:0;display:flex;justify-content:space-between;align-items:center;padding:10px 20px;background:var(--color-background);border-bottom:1px solid var(--color-border);z-index:1000;box-shadow:0 4px 12px rgba(0,0,0,0.4);}
        .nav-logo{height:38px;width:auto;max-width:180px;object-fit:contain;}

        .container{max-width:900px;margin:80px auto 20px;padding:20px;}
        .entries-list{margin-top:20px;}

        /* حلقه قرمز خون‌آلود دور صفحه */
        .death-border{
            position:fixed;top:-15px;left:-15px;right:-15px;bottom:-15px;
            border:15px solid transparent;
            border-image:repeating-linear-gradient(45deg,#C0392B 0px,#E74C3C 15px,#8E1A0F 15px,#600000 30px) 30;
            pointer-events:none;z-index:99999;
            opacity:0;transition:opacity 1s ease, border-image 0.5s;
            box-shadow:0 0 80px rgba(192,57,43,0.8) inset;
        }
        .death-border.active{opacity:1;}

        body.deathnote-active{filter:brightness(0.8) hue-rotate(10deg);}

        @keyframes deathGlow{
            0%,100%{box-shadow:0 0 30px rgba(192,57,43,0.7);}
            50%{box-shadow:0 0 60px rgba(231,76,60,1);}
        }
        .death-card{border:2px solid #C0392B !important;box-shadow:0 0 30px rgba(192,57,43,0.7);animation:deathGlow 3s infinite;}
    </style>
</head>
<body>

<!-- حلقه قرمز دور صفحه -->
<div class="death-border" id="deathBorder"></div>

<!-- نوار بالا -->
<div class="dashboard-nav">
    <img src="https://note.irclub.net/assets/img/logo.png" alt="Logo" class="nav-logo">
    <div id="user-avatar-container" style="cursor:pointer;">
        <img id="user-avatar-img" src="https://ircdn.net/default.webp" width="40" height="40" style="border-radius:50%;">
    </div>
</div>

<div class="container">
    <h1 style="text-align:center;color:#C0392B;margin:30px 0;font-size:28px;">دفترچه مرگ</h1>
    <div class="entries-list" id="entriesList">
        <?php while($stmt->fetch()): ?>
            <div class="entry-card" data-entry-id="<?php echo $d_id; ?>" onclick='openEditor(<?php echo $d_id; ?>)' style="background:var(--color-surface);padding:18px;margin:15px 0;border-radius:12px;cursor:pointer;">
                <div style="font-size:13px;color:#aaa;margin-bottom:8px;display:flex;justify-content:space-between;">
                    <span><?php echo shamsi_date('Y/m/d H:i', $d_created_at); ?></span>
                    <span>نویسنده: <?php echo htmlspecialchars($user_name); ?></span>
                </div>
                <h3 style="color:#C0392B;margin:8px 0;"><?php echo htmlspecialchars($d_title); ?></h3>
                <div style="color:#ccc;line-height:1.8;"><?php echo nl2br(htmlspecialchars($d_content_preview)).(strlen($d_content_preview)>=150?'...':''); ?></div>
            </div>
        <?php endwhile; ?>
        <?php if($stmt->num_rows === 0): ?>
            <div style="text-align:center;color:#666;margin:100px 0;font-size:18px;">هنوز هیچ یادداشتی ثبت نشده.</div>
        <?php endif; ?>
    </div>
</div>

<script>
// متغیرهای حالت
let isSpaceHeld = false;
let spaceTimer = null;
let isDeathNoteActive = false;
let recognition = null;
let finalTranscript = "";

// عناصر
const deathBorder = document.getElementById('deathBorder');
const entriesList = document.getElementById('entriesList');

// راه‌اندازی تشخیص گفتار
if ('SpeechRecognition' in window || 'webkitSpeechRecognition' in window) {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    recognition = new SpeechRecognition();
    recognition.lang = 'fa-IR';
    recognition.continuous = true;
    recognition.interimResults = true;

    recognition.onresult = (event) => {
        let final = '';
        for (let i = event.resultIndex; i < event.results.length; i++) {
            if (event.results[i].isFinal) {
                final += event.results[i][0].transcript + ' ';
            }
        }
        if (final) {
            finalTranscript += final;
            createVoiceEntry(finalTranscript.trim());
        }
    };

    recognition.onerror = (e) => {
        if (e.error === 'not-allowed') {
            alert('اجازه دسترسی به میکروفن داده نشده!');
            toggleDeathMode();
        }
    };

    recognition.onend = () => {
        if (isDeathNoteActive) {
            setTimeout(() => recognition.start(), 300);
        }
    };
}

// کلید Space
document.addEventListener('keydown', (e) => {
    if (e.code === 'Space') {
        e.preventDefault();
        if (!isSpaceHeld) {
            isSpaceHeld = true;
            spaceTimer = setTimeout(() => {
                toggleDeathMode();
            }, 1000);
        }
    }
});

document.addEventListener('keyup', (e) => {
    if (e.code === 'Space') {
        isSpaceHeld = false;
        clearTimeout(spaceTimer);
    }
});

function toggleDeathMode() {
    if (isDeathNoteActive) {
        // غیرفعال کردن
        isDeathNoteActive = false;
        deathBorder.classList.remove('active');
        document.body.classList.remove('deathnote-active');
        if (recognition) recognition.stop();
        setTimeout(() => location.reload(), 1200);
    } else {
        // فعال کردن
        isDeathNoteActive = true;
        deathBorder.classList.add('active');
        document.body.classList.add('deathnote-active');
        finalTranscript = "";
        if (recognition) recognition.start();
        if (navigator.vibrate) navigator.vibrate(200);
    }
}

// ساخت کارت صوتی جدید
function createVoiceEntry(text) {
    if (!text) return;

    const card = document.createElement('div');
    card.className = 'entry-card death-card';
    card.innerHTML = `
        <div style="font-size:13px;color:#ff6666;margin-bottom:8px;display:flex;justify-content:space-between;">
            <span>همین الان (صدا)</span>
            <span>نویسنده: ${<?php echo json_encode($user_name); ?>}</span>
        </div>
        <h3 style="color:#E74C3C;margin:10px 0;font-size:19px;">ساخته شده توسط کلاب</h3>
        <div style="color:#fff;line-height:1.9;font-style:italic;padding:10px;background:#0002;border-radius:8px;">${text}</div>
        <div style="margin-top:12px;color:#C0392B;font-size:12px;">با دستور صوتی نوشته شد</div>
    `;
    entriesList.insertBefore(card, entriesList.firstChild);

    // ذخیره در دیتابیس
    fetch('api.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify({
            action: 'save',
            title: 'ساخته شده توسط کلاب',
            content: text
        })
    });
}
</script>
</body>
</html>