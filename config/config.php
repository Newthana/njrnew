<?php
/**
 * ไฟล์การตั้งค่าหลักของระบบจัดการหอพัก
 * Dormitory Management System Configuration
 */

// ป้องกันการเข้าถึงไฟล์โดยตรง
if (!defined('SYSTEM_ACCESS')) {
    die('Direct access not allowed');
}

// การตั้งค่าฐานข้อมูล
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'dormitory_management');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// การตั้งค่า LINE Official Account (ย้ายไปที่ line/config.php แล้ว)
// define('LINE_CHANNEL_ACCESS_TOKEN', 'eY9O5QHB2uBu1D4EiLX7eJMjdZFOWcYkyybNpW23NORApdRKWwpQ5v+EzoB9vBEu3yKd1tLVRtHg5UBhE71mH+B4hMiIhnijAVhL3KJp4wkjf868+AoawYmv9SdC+PtI5UUwF7q8AM7ChBPm3WSRAAdB04t89/1O/w1cDnyilFU=');
// define('LINE_CHANNEL_SECRET', '12095fa60b81d72153e595d52afb66da');
define('LINE_WEBHOOK_URL', 'https://13d85438dce6.ngrok-free.app/line/webhook.php');

// การตั้งค่าระบบ
define('SYSTEM_NAME', 'ระบบจัดการหอพัก');
define('SYSTEM_VERSION', '1.0.0');
define('TIMEZONE', 'Asia/Bangkok');
define('DEFAULT_LANGUAGE', 'th');

// การตั้งค่าความปลอดภัย
define('SESSION_LIFETIME', 3600); // 1 ชั่วโมง
define('PASSWORD_MIN_LENGTH', 6);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 นาที

// การตั้งค่าไฟล์
define('UPLOAD_MAX_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif']);

// การตั้งค่าการแจ้งเตือน
define('BILL_DUE_DAYS', 5); // แจ้งเตือนก่อนครบกำหนด 5 วัน
define('MAINTENANCE_AUTO_CLOSE_DAYS', 30); // ปิดงานซ่อมอัตโนมัติหลัง 30 วัน

// การตั้งค่าค่าใช้จ่าย
define('WATER_RATE_PER_UNIT', 18); // บาทต่อหน่วย
define('ELECTRIC_RATE_PER_UNIT', 8); // บาทต่อหน่วย
define('DEFAULT_DEPOSIT_MONTHS', 2); // เงินประกัน 2 เดือน

// การตั้งค่าการพัฒนา
define('DEBUG_MODE', true);
define('LOG_LEVEL', 'INFO'); // DEBUG, INFO, WARNING, ERROR
define('LOG_PATH', dirname(__DIR__) . '/logs/');

// การตั้งค่า URL
define('BASE_URL', 'http://localhost/projectLinebook/');
define('ADMIN_URL', BASE_URL . 'admin/');
define('API_URL', BASE_URL . 'api/');

// การตั้งค่าเวลา
date_default_timezone_set(TIMEZONE);

// การตั้งค่าการแสดงข้อผิดพลาด
if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// ฟังก์ชันสำหรับโหลดการตั้งค่าจากฐานข้อมูล
function loadSystemSettings() {
    try {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
        
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
        $settings = $stmt->fetchAll();
        
        foreach ($settings as $setting) {
            if (!defined($setting['setting_key'])) {
                define($setting['setting_key'], $setting['setting_value']);
            }
        }
        
        return true;
    } catch (PDOException $e) {
        if (DEBUG_MODE) {
            error_log("Database connection failed: " . $e->getMessage());
        }
        return false;
    }
}

// โหลดการตั้งค่าเพิ่มเติมจากฐานข้อมูล
loadSystemSettings();

?>