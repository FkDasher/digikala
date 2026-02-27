<?php

// config.php - فایل تنظیمات و اتصال به دیتابیس

// ===========================================
// تنظیمات محیط و سشن
// ===========================================

// 1. تنظیمات نمایش ارور برای دیباگ (برای محیط اصلی display_errors را 0 کنید)
ini_set('display_errors', 0); 
ini_set('log_errors', 1);
error_reporting(E_ALL);

// ... (بخش هندل کردن خطاهای مهلک بدون تغییر) ...

// 2. تنظیمات هدر CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");


// ===========================================
// اتصال اول: دیتابیس کاربران (وردپرس)
// **⚠️ مقادیر زیر را در سرور خود با اطلاعات واقعی جایگزین کنید!**
// ===========================================
define('WP_DB_HOST', 'localhost');
define('WP_DB_USER', 'denvoxyz_main'); 
define('WP_DB_PASS', 'kVC[fe]Rz#8l'); 
define('WP_DB_NAME', 'denvoxyz_main'); 
define('TABLE_PREFIX', 'main_'); 


$conn_users = new mysqli(WP_DB_HOST, WP_DB_USER, WP_DB_PASS, WP_DB_NAME);

if ($conn_users->connect_error) {
    if (!headers_sent()) header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'خطا در اتصال به دیتابیس کاربران (وردپرس): ' . $conn_users->connect_error]);
    exit;
}
$conn_users->set_charset("utf8mb4");


// ===========================================
// اتصال دوم: دیتابیس خاطرات (دفترچه مرگ)
// **⚠️ مقادیر زیر را در سرور خود با اطلاعات واقعی جایگزین کنید!**
// ===========================================
define('DIARY_DB_HOST', 'localhost');
define('DIARY_DB_USER', 'denvoxyz_main');
define('DIARY_DB_PASS', 'kVC[fe]Rz#8l');
define('DIARY_DB_NAME', 'denvoxyz_diary');


$conn_diary = new mysqli(DIARY_DB_HOST, DIARY_DB_USER, DIARY_DB_PASS, DIARY_DB_NAME);

if ($conn_diary->connect_error) {
    if (!headers_sent()) header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'خطا در اتصال به دیتابیس خاطرات (دفترچه مرگ): ' . $conn_diary->connect_error]);
    exit;
}

$conn_diary->set_charset("utf8mb4");

// ===========================================
// کلید رمزنگاری (برای استفاده‌های امنیتی در آینده)
// ===========================================
define('ENCRYPTION_KEY', 'YOUR_VERY_SECRET_ENCRYPTION_KEY_32_CHAR');
?>