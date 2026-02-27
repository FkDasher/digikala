<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// auth.php
// مدیریت ورود کاربران: ارسال و تأیید کد یکبار مصرف

// تنظیمات سشن و شروع آن
ini_set('session.gc_maxlifetime', 1296000);
ini_set('session.cookie_lifetime', 1296000);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';

// ===========================================
// ۱. تابع اصلی ارسال ایمیل
// ===========================================
function send_auth_email($to, $code) {

    // کلید API شما
    $RESEND_API_KEY = 're_DD4o2w3o_4pjW7y5wvknhR9frPZy9bnpv';
    
    // آدرس فرستنده: حتماً باید یک آدرس احراز هویت شده در پنل Resend باشد!
    // **تا زمان تایید دامنه، از 'onboarding@resend.dev' استفاده کنید.**
    $FROM_EMAIL = 'no-reply@free-em.denvo.xyz'; 
    
    // ساخت محتوای متنی ایمیل
    $message  = "سلام،\n\n";
    $message .= "کد تأیید ۵ رقمی شما برای ورود به دفترچه مرگ: " . $code . "\n\n";
    $message .= "این کد تا ۵ دقیقه معتبر است.\n\n";
    $message .= "در صورت عدم درخواست، این ایمیل را نادیده بگیرید.";

    // ساخت بدنه JSON برای ارسال به API
    $payload = json_encode([
        'from' => $FROM_EMAIL,
        'to' => $to,
        'subject' => 'کد تأیید ورود به دفترچه مرگ',
        'text' => $message,
    ]);

    // ===========================================
    // ارسال درخواست API با استفاده از cURL
    // ===========================================
    $ch = curl_init();
    
    // تنظیم آدرس API مقصد
    curl_setopt($ch, CURLOPT_URL, 'https://api.resend.com/emails');
    
    // تنظیم متد به POST
    curl_setopt($ch, CURLOPT_POST, true);
    
    // تنظیم هدرها (کلید API و نوع محتوا)
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $RESEND_API_KEY,
        'Content-Type: application/json',
    ]);
    
    // تنظیم بدنه داده (Payload)
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    
    // تنظیم برای بازگشت پاسخ به متغیر
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    // تنظیم برای پیروی از ریدایرکت‌ها
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);

    // اجرای درخواست و دریافت پاسخ
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    
    // بررسی خطا در cURL
    if (curl_errno($ch)) {
        error_log("MAIL_FAILED_CURL_ERROR: To=$to, Error=" . curl_error($ch));
        curl_close($ch);
        return false;
    }

    curl_close($ch);

    // پردازش پاسخ از Resend
    $responseData = json_decode($response, true);
    
    if ($http_code === 200 || $http_code === 201) {
        // ایمیل با موفقیت ارسال شد (کد 200 یا 201 معمولاً نشان‌دهنده موفقیت است)
        $email_id = $responseData['id'] ?? 'N/A';
        error_log("MAIL_SENT_RESEND_CURL: To=$to, ID=$email_id");
        return true;
    } else {
        // خطا در API Resend
        $error_message = $responseData['message'] ?? 'Unknown Resend Error';
        error_log("MAIL_FAILED_RESEND_API: To=$to, HTTP Code=$http_code, Message=$error_message");
        return false;
    }
}

// ===========================================
// ۲. ارسال کد تأیید (Send Code)
// ===========================================
if ($action === 'send_code') {
    $email = trim($input['email'] ?? '');

    if (empty($email)) {
        echo json_encode(['status' => 'error', 'message' => 'لطفاً ایمیل را وارد کنید.']);
        exit;
    }

    // جستجو در جدول کاربران وردپرس
    $table_name = TABLE_PREFIX . 'users'; 
    $stmt = $conn_users->prepare("SELECT ID, user_email, display_name FROM $table_name WHERE user_email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows === 0) {
        $stmt->close();
        // **منطق ریدایرکت جدید: اگر کاربر یافت نشد، به irclub.net هدایت شود**
        echo json_encode([
            'status' => 'redirect', 
            'redirect' => 'https://irclub.net/?login=true', 
            'message' => 'کاربری با این ایمیل یافت نشد. به صفحه ورود اصلی هدایت می‌شوید.'
        ]);
        exit;
    }

    $stmt->bind_result($user_id_from_db, $user_email, $display_name);
    $stmt->fetch();
    $stmt->close();
    
    // تولید کد ۵ رقمی تصادفی
    $code = str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
    $expiry_time = time() + (5 * 60); // ۵ دقیقه انقضا

    // ذخیره موقت در سشن
    $_SESSION['auth_code'] = $code;
    $_SESSION['code_expires'] = $expiry_time;
    $_SESSION['user_user_id'] = $user_id_from_db;
    $_SESSION['user_name'] = $display_name;

    // ارسال کد تأیید
    if (send_auth_email($user_email, $code)) {
        echo json_encode([
            'status' => 'success',
            'message' => 'کد تأیید به ایمیل شما ارسال شد.'
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'خطا در برقراری ارتباط با سرور ایمیل. لطفاً مجدداً تلاش کنید.']);
    }


// ===========================================
// ۳. تأیید کد (Verify Code)
// ===========================================
} elseif ($action === 'verify_code') {
    
    $input_code = trim($input['code'] ?? ''); 
    $stored_code = trim($_SESSION['auth_code'] ?? ''); 

    if (!isset($_SESSION['auth_code']) || time() > ($_SESSION['code_expires'] ?? 0)) {
        unset($_SESSION['auth_code'], $_SESSION['code_expires'], $_SESSION['user_user_id'], $_SESSION['user_name']); 
        echo json_encode(['status' => 'error', 'message' => 'کد منقضی شده است. لطفاً مجدداً اقدام کنید.']);
        exit;
    }
    
    if ($stored_code === $input_code) {
        
        $user_id = $_SESSION['user_user_id'];
        $user_name = $_SESSION['user_name'];
        
        $_SESSION['logged_in'] = true;
        $_SESSION['user_id'] = $user_id; 
        $_SESSION['user_name'] = $user_name; 

        unset($_SESSION['auth_code'], $_SESSION['code_expires'], $_SESSION['user_user_id'], $_SESSION['user_name']);

        echo json_encode(['status' => 'success', 'redirect' => 'index.php']);
        
    } else {
        echo json_encode(['status' => 'error', 'message' => 'کد وارد شده اشتباه است.']);
    }

} else {
    echo json_encode(['status' => 'error', 'message' => 'درخواست نامعتبر.']);
}
?>
