<?php
/**
 * LINE Official Account Configuration
 * ไฟล์การตั้งค่า LINE Official Account API
 */

// LINE Channel Configuration - ดึงจากฐานข้อมูล
// LINE Channel Configuration - ดึงจากฐานข้อมูล system_settings
if (!defined('LINE_CHANNEL_ACCESS_TOKEN') || !defined('LINE_CHANNEL_SECRET')) {
    try {
        require_once __DIR__ . '/../config/database.php';
        $db = Database::getInstance();

        // ดึงค่า Access Token
        $tokenRow = $db->selectOne("SELECT setting_value FROM system_settings WHERE setting_key = 'line_channel_access_token'");
        
        // ดึงค่า Channel Secret
        $secretRow = $db->selectOne("SELECT setting_value FROM system_settings WHERE setting_key = 'line_channel_secret'");

        // ถ้ามีค่า → define
        if ($tokenRow && $secretRow) {
            define('LINE_CHANNEL_ACCESS_TOKEN', $tokenRow['setting_value']);
            define('LINE_CHANNEL_SECRET', $secretRow['setting_value']);
        } else {
            define('LINE_CHANNEL_ACCESS_TOKEN', '');
            define('LINE_CHANNEL_SECRET', '');
        }

    } catch (Exception $e) {
        define('LINE_CHANNEL_ACCESS_TOKEN', '');
        define('LINE_CHANNEL_SECRET', '');
    }
}


// LINE API URLs
define('LINE_API_URL', 'https://api.line.me/v2/bot/');
define('LINE_PUSH_URL', LINE_API_URL . 'message/push');
define('LINE_REPLY_URL', LINE_API_URL . 'message/reply');
define('LINE_PROFILE_URL', LINE_API_URL . 'profile/');
define('LINE_RICHMENU_URL', LINE_API_URL . 'richmenu');

// Web hook Configuration (ngrok)
// ตัวอย่าง: https://abc123.ngrok.io/projectLinebook/webhook.php
define('WEBHOOK_URL', 'https://13d85438dce6.ngrok-free.app/projectLinebook/webhook.php');
define('WEBHOOK_PORT', 8888);

// LINE Bot Settings
define('BOT_NAME', 'ระบบจัดการหอพัก');
define('BOT_DESCRIPTION', 'บอทสำหรับจัดการข้อมูลหอพักและแจ้งเตือนต่างๆ');

// Message Templates
define('WELCOME_MESSAGE', 'ยินดีต้อนรับสู่ระบบจัดการหอพัก\nกรุณาพิมพ์ "เมนู" เพื่อดูคำสั่งที่ใช้ได้');
define('HELP_MESSAGE', 'คำสั่งที่ใช้ได้:\n• เมนู - แสดงเมนูหลัก\n• ค่าใช้จ่าย - ตรวจสอบค่าใช้จ่าย\n• แจ้งซ่อม - แจ้งปัญหาการซ่อม\n• ข้อมูลห้อง - ดูข้อมูลห้องพัก\n• ติดต่อ - ติดต่อเจ้าของหอพัก');

// Error Messages
define('ERROR_NOT_REGISTERED', 'คุณยังไม่ได้ลงทะเบียนในระบบ\nกรุณาติดต่อเจ้าของหอพักเพื่อลงทะเบียน');
define('ERROR_INVALID_COMMAND', 'ไม่เข้าใจคำสั่ง กรุณาพิมพ์ "เมนู" เพื่อดูคำสั่งที่ใช้ได้');
define('ERROR_SYSTEM', 'เกิดข้อผิดพลาดในระบบ กรุณาลองใหม่อีกครั้ง');

// Notification Settings
define('NOTIFY_BILL_DUE_DAYS', 3); // แจ้งเตือนก่อนครบกำหนด 3 วัน
define('NOTIFY_OVERDUE_DAYS', 1); // แจ้งเตือนค้างชำระทุก 1 วัน
define('MAX_NOTIFICATION_RETRY', 3); // ส่งซ้ำสูงสุด 3 ครั้ง

define("UPLOAD_URL", "http://localhost:8888/projectLinebook/uploads/");
// Rich Menu Configuration
define('RICHMENU_HEIGHT', 1686);
define('RICHMENU_WIDTH', 2500);

// Logging
define('LINE_LOG_FILE', '../logs/line_webhook.log');
define('LINE_ERROR_LOG', '../logs/line_error.log');
define('ENABLE_LINE_LOGGING', true);
define('LOG_MAINTENANCE', true);

// Development Settings
define('LINE_DEBUG_MODE', true); // เปิดใช้งานในขณะพัฒนา

// Dormitory Information
define('DORM_NAME', 'หอพักตัวอย่าง');
define('DORM_ADDRESS', '123 ถนนตัวอย่าง แขวงตัวอย่าง เขตตัวอย่าง กรุงเทพฯ 10000');
define('DORM_PHONE', '02-123-4567');
define('DORM_EMAIL', 'info@example-dorm.com');

/**
 * ตรวจสอบ LINE Signature - ฟังก์ชันนี้ถูกย้ายไปที่ webhook.php แล้ว
 */
define('LINE_TEST_USER_ID', ''); // User ID สำหรับทดสอบ

/**
 * ฟังก์ชันตรวจสอบการตั้งค่า LINE
 */
function validateLineConfig() {
    $required_constants = [
        'LINE_CHANNEL_ACCESS_TOKEN',
        'LINE_CHANNEL_SECRET'
    ];
    
    foreach ($required_constants as $constant) {
        if (!defined($constant) || empty(constant($constant))) {
            throw new Exception("Missing required LINE configuration: {$constant}");
        }
    }
    
    return true;
}

/**
 * ฟังก์ชันสร้าง HTTP Headers สำหรับ LINE API
 */
function getLineHeaders() {
    return [
        'Content-Type: application/json',
        'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN
    ];
}

/**
 * ฟังก์ชันตรวจสอบ Signature จาก LINE
 */
function verifyLineSignature($body, $signature) {
    $hash = hash_hmac('sha256', $body, LINE_CHANNEL_SECRET, true);
    $expected = base64_encode($hash);
    
    return hash_equals($expected, $signature);
}

/**
 * ฟังก์ชันบันทึก Log สำหรับ LINE
 */
function logLineActivity($message, $type = 'INFO') {
    if (!ENABLE_LINE_LOGGING) return;
    
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[{$timestamp}] [{$type}] {$message}" . PHP_EOL;
    
    $logFile = ($type === 'ERROR') ? LINE_ERROR_LOG : LINE_LOG_FILE;
    
    // สร้างโฟลเดอร์ logs หากไม่มี
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
}

// ตรวจสอบการตั้งค่าเมื่อโหลดไฟล์
try {
    validateLineConfig();
    logLineActivity('LINE configuration loaded successfully');
} catch (Exception $e) {
    logLineActivity('LINE configuration error: ' . $e->getMessage(), 'ERROR');
    if (LINE_DEBUG_MODE) {
        throw $e;
    }
}
?>