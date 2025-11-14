<?php
/**
 * ไฟล์เริ่มต้นระบบจัดการหอพัก
 * System Initialization File for Dormitory Management System
 */

// เริ่ม session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// กำหนดค่าคงที่สำหรับระบบ
// define('SYSTEM_ACCESS', true);
define('ROOT_PATH', dirname(__DIR__) . '/');
define('CONFIG_PATH', ROOT_PATH . 'config/');
define('INCLUDES_PATH', ROOT_PATH . 'includes/');
define('ADMIN_PATH', ROOT_PATH . 'admin/');
define('LINE_PATH', ROOT_PATH . 'line/');
define('ASSETS_PATH', ROOT_PATH . 'assets/');
define('TEMPLATES_PATH', ROOT_PATH . 'templates/');

// กำหนดค่าคงที่เพิ่มเติม
define('UPLOAD_PATH', ROOT_PATH . 'uploads/');
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx']);
define('SESSION_TIMEOUT', 3600); // 1 ชั่วโมง
define('REMEMBER_TOKEN_EXPIRE', 30 * 24 * 3600); // 30 วัน
define('LOG_ACCESS', true); // เปิดใช้งาน access log

// โหลดไฟล์การตั้งค่า
require_once CONFIG_PATH . 'config.php';
require_once CONFIG_PATH . 'database.php';

// โหลดไฟล์ functions
require_once INCLUDES_PATH . 'functions.php';
require_once INCLUDES_PATH . 'auth.php';
require_once INCLUDES_PATH . 'validation.php';

// ตั้งค่า Error Handler
set_error_handler('customErrorHandler');
set_exception_handler('customExceptionHandler');

/**
 * Custom Error Handler
 */
function customErrorHandler($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    
    $errorTypes = [
        E_ERROR => 'ERROR',
        E_WARNING => 'WARNING',
        E_PARSE => 'PARSE',
        E_NOTICE => 'NOTICE',
        E_CORE_ERROR => 'CORE_ERROR',
        E_CORE_WARNING => 'CORE_WARNING',
        E_USER_ERROR => 'USER_ERROR',
        E_USER_WARNING => 'USER_WARNING',
        E_USER_NOTICE => 'USER_NOTICE'
    ];
    
    $errorType = isset($errorTypes[$severity]) ? $errorTypes[$severity] : 'UNKNOWN';
    $errorMessage = "[{$errorType}] {$message} in {$file} on line {$line}";
    
    logMessage($errorMessage, 'ERROR');
    
    if (DEBUG_MODE) {
        echo "<div style='background: #ffebee; border: 1px solid #f44336; padding: 10px; margin: 10px; border-radius: 4px;'>";
        echo "<strong>Error:</strong> {$errorMessage}";
        echo "</div>";
    }
    
    return true;
}

/**
 * Custom Exception Handler
 */
function customExceptionHandler($exception) {
    $message = "Uncaught exception: " . $exception->getMessage() . " in " . $exception->getFile() . " on line " . $exception->getLine();
    logMessage($message, 'ERROR');
    
    if (DEBUG_MODE) {
        echo "<div style='background: #ffebee; border: 1px solid #f44336; padding: 10px; margin: 10px; border-radius: 4px;'>";
        echo "<strong>Exception:</strong> " . $exception->getMessage() . "<br>";
        echo "<strong>File:</strong> " . $exception->getFile() . "<br>";
        echo "<strong>Line:</strong> " . $exception->getLine() . "<br>";
        echo "<strong>Trace:</strong><pre>" . $exception->getTraceAsString() . "</pre>";
        echo "</div>";
    } else {
        echo "<div style='text-align: center; padding: 50px;'>";
        echo "<h2>เกิดข้อผิดพลาดในระบบ</h2>";
        echo "<p>กรุณาลองใหม่อีกครั้ง หรือติดต่อผู้ดูแลระบบ</p>";
        echo "</div>";
    }
}

/**
 * ฟังก์ชันบันทึก Log
 */
function logMessage($message, $level = 'INFO') {
    if (!defined('LOG_PATH')) {
        return false;
    }
    
    $logLevels = ['DEBUG' => 0, 'INFO' => 1, 'WARNING' => 2, 'ERROR' => 3];
    $currentLevel = isset($logLevels[LOG_LEVEL]) ? $logLevels[LOG_LEVEL] : 1;
    $messageLevel = isset($logLevels[$level]) ? $logLevels[$level] : 1;
    
    if ($messageLevel < $currentLevel) {
        return false;
    }
    
    $logFile = LOG_PATH . 'system_' . date('Y-m-d') . '.log';
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[{$timestamp}] [{$level}] {$message}" . PHP_EOL;
    
    if (!is_dir(LOG_PATH)) {
        mkdir(LOG_PATH, 0755, true);
    }
    
    return file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
}

/**
 * ตรวจสอบการติดตั้งระบบ
 */
function checkSystemInstallation() {
    try {
        $db = Database::getInstance();
        $connection = $db->getConnection();
        
        // ตรวจสอบตารางหลัก
        $tables = ['users', 'rooms', 'tenants', 'contracts'];
        foreach ($tables as $table) {
            $stmt = $connection->query("SHOW TABLES LIKE '{$table}'");
            if (!$stmt->fetch()) {
                throw new Exception("ตาราง {$table} ไม่พบในฐานข้อมูล กรุณาติดตั้งฐานข้อมูลก่อน");
            }
        }
        
        return true;
    } catch (Exception $e) {
        if (DEBUG_MODE) {
            die("<div style='background: #ffebee; border: 1px solid #f44336; padding: 20px; margin: 20px; border-radius: 4px;'>
                 <h3>ข้อผิดพลาดในการติดตั้งระบบ</h3>
                 <p>{$e->getMessage()}</p>
                 <p><strong>คำแนะนำ:</strong> กรุณานำเข้าไฟล์ database.sql เข้าสู่ฐานข้อมูล MySQL</p>
                 </div>");
        } else {
            die("<div style='text-align: center; padding: 50px;'>
                 <h2>ระบบยังไม่ได้ติดตั้ง</h2>
                 <p>กรุณาติดต่อผู้ดูแลระบบ</p>
                 </div>");
        }
    }
}

/**
 * ตรวจสอบสิทธิ์การเข้าถึงหน้า Admin
 */
function requireAdminAuth() {
    if (!isLoggedIn() || !isAdmin()) {
        header('Location: ' . BASE_URL . 'admin/login.php');
        exit;
    }
}

/**
 * ตรวจสอบ CSRF Token
 */
function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * สร้าง CSRF Token
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * ทำความสะอาด Input
 */
function cleanInput($data) {
    if (is_array($data)) {
        return array_map('cleanInput', $data);
    }
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * ตรวจสอบ HTTP Method
 */
function isPostRequest() {
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function isGetRequest() {
    return $_SERVER['REQUEST_METHOD'] === 'GET';
}

/**
 * Redirect with message
 */
function redirectWithMessage($url, $message, $type = 'success') {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
    header("Location: {$url}");
    exit;
}

/**
 * แสดง Flash Message
 */
function getFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        $type = $_SESSION['flash_type'] ?? 'info';
        
        unset($_SESSION['flash_message']);
        unset($_SESSION['flash_type']);
        
        return ['message' => $message, 'type' => $type];
    }
    return null;
}

/**
 * ตรวจสอบการติดตั้งระบบเมื่อโหลดไฟล์
 */
if (!defined('SKIP_SYSTEM_CHECK')) {
    checkSystemInstallation();
}

// บันทึก Log การเข้าถึงระบบ
if (defined('LOG_ACCESS') && LOG_ACCESS) {
    $accessLog = [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
        'request_uri' => $_SERVER['REQUEST_URI'] ?? 'unknown',
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'unknown'
    ];
    logMessage('Access: ' . json_encode($accessLog, JSON_UNESCAPED_UNICODE), 'DEBUG');
}

?>