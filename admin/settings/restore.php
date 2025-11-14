<?php
/**
 * Admin - นำเข้าข้อมูลจากไฟล์สำรอง
 * Database and Files Restore
 */

define('SYSTEM_ACCESS', true);
require_once '../../includes/init.php';
require_once '../../includes/auth.php';

// ตรวจสอบสิทธิ์
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'การเข้าถึงไม่ถูกต้อง';
    header('Location: index.php');
    exit;
}

if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
    $_SESSION['error'] = 'กรุณาเลือกไฟล์สำรองที่ถูกต้อง';
    header('Location: index.php');
    exit;
}

$uploaded_file = $_FILES['backup_file'];
$file_extension = strtolower(pathinfo($uploaded_file['name'], PATHINFO_EXTENSION));

// ตรวจสอบประเภทไฟล์
if (!in_array($file_extension, ['sql', 'zip'])) {
    $_SESSION['error'] = 'รองรับเฉพาะไฟล์ .sql และ .zip เท่านั้น';
    header('Location: index.php');
    exit;
}

// สร้างโฟลเดอร์ชั่วคราว
$temp_dir = '../../temp_restore';
if (!file_exists($temp_dir)) {
    mkdir($temp_dir, 0755, true);
}

$temp_file = $temp_dir . '/' . uniqid() . '.' . $file_extension;

try {
    // อัพโหลดไฟล์
    if (!move_uploaded_file($uploaded_file['tmp_name'], $temp_file)) {
        throw new Exception('ไม่สามารถอัพโหลดไฟล์ได้');
    }
    
    if ($file_extension === 'sql') {
        // นำเข้าฐานข้อมูล
        restoreDatabase($temp_file);
        $_SESSION['success'] = 'นำเข้าฐานข้อมูลเรียบร้อยแล้ว';
    } else if ($file_extension === 'zip') {
        // นำเข้าไฟล์
        restoreFiles($temp_file);
        $_SESSION['success'] = 'นำเข้าไฟล์เรียบร้อยแล้ว';
    }
    
} catch (Exception $e) {
    $_SESSION['error'] = 'เกิดข้อผิดพลาดในการนำเข้าข้อมูล: ' . $e->getMessage();
} finally {
    // ลบไฟล์ชั่วคราว
    if (file_exists($temp_file)) {
        unlink($temp_file);
    }
    
    // ลบโฟลเดอร์ชั่วคราว
    if (is_dir($temp_dir)) {
        rmdir($temp_dir);
    }
}

header('Location: index.php');
exit;

/**
 * นำเข้าฐานข้อมูล
 */
function restoreDatabase($sql_file) {
    $config = require '../../config/database.php';
    
    // อ่านไฟล์ SQL
    $sql_content = file_get_contents($sql_file);
    if ($sql_content === false) {
        throw new Exception('ไม่สามารถอ่านไฟล์ SQL ได้');
    }
    
    // แยกคำสั่ง SQL
    $sql_statements = explode(';', $sql_content);
    
    try {
        $db = Database::getInstance();
        
        // เริ่ม transaction
        $db->beginTransaction();
        
        foreach ($sql_statements as $statement) {
            $statement = trim($statement);
            if (!empty($statement) && !preg_match('/^\s*--/', $statement)) {
                $db->query($statement);
            }
        }
        
        // commit transaction
        $db->commit();
        
    } catch (Exception $e) {
        $db->rollback();
        throw new Exception('เกิดข้อผิดพลาดในการนำเข้าฐานข้อมูล: ' . $e->getMessage());
    }
}

/**
 * นำเข้าไฟล์
 */
function restoreFiles($zip_file) {
    $zip = new ZipArchive();
    
    if ($zip->open($zip_file) !== TRUE) {
        throw new Exception('ไม่สามารถเปิดไฟล์ ZIP ได้');
    }
    
    // สร้างโฟลเดอร์ชั่วคราวสำหรับแตกไฟล์
    $extract_dir = '../../temp_extract_' . uniqid();
    
    try {
        // แตกไฟล์
        if (!$zip->extractTo($extract_dir)) {
            throw new Exception('ไม่สามารถแตกไฟล์ได้');
        }
        
        $zip->close();
        
        // ตรวจสอบโครงสร้างไฟล์
        if (file_exists($extract_dir . '/database.sql')) {
            // นี่คือไฟล์สำรองแบบเต็ม
            restoreFullBackup($extract_dir);
        } else {
            // นี่คือไฟล์สำรองเฉพาะไฟล์
            restoreFilesOnly($extract_dir);
        }
        
    } finally {
        // ลบโฟลเดอร์ชั่วคราว
        if (is_dir($extract_dir)) {
            removeDirectory($extract_dir);
        }
    }
}

/**
 * นำเข้าข้อมูลแบบเต็ม
 */
function restoreFullBackup($extract_dir) {
    // นำเข้าฐานข้อมูลก่อน
    if (file_exists($extract_dir . '/database.sql')) {
        restoreDatabase($extract_dir . '/database.sql');
    }
    
    // นำเข้าไฟล์
    if (is_dir($extract_dir . '/files')) {
        restoreFilesOnly($extract_dir . '/files');
    }
}

/**
 * นำเข้าเฉพาะไฟล์
 */
function restoreFilesOnly($source_dir) {
    $target_base = '../..';
    
    // รายการโฟลเดอร์ที่อนุญาตให้นำเข้า
    $allowed_folders = [
        'uploads',
        'config',
        'includes',
        'admin',
        'line',
        'api'
    ];
    
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source_dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    
    foreach ($iterator as $file) {
        $relativePath = str_replace($source_dir . DIRECTORY_SEPARATOR, '', $file->getRealPath());
        $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
        
        // ตรวจสอบว่าเป็นโฟลเดอร์ที่อนุญาต
        $folder_name = explode('/', $relativePath)[0];
        if (!in_array($folder_name, $allowed_folders) && !in_array($relativePath, ['index.php', 'login.php', 'logout.php', 'register.php'])) {
            continue;
        }
        
        $target_path = $target_base . '/' . $relativePath;
        
        if ($file->isDir()) {
            // สร้างโฟลเดอร์
            if (!is_dir($target_path)) {
                mkdir($target_path, 0755, true);
            }
        } else {
            // คัดลอกไฟล์
            $target_dir = dirname($target_path);
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0755, true);
            }
            
            if (!copy($file->getRealPath(), $target_path)) {
                throw new Exception('ไม่สามารถคัดลอกไฟล์ ' . $relativePath . ' ได้');
            }
        }
    }
}

/**
 * ลบโฟลเดอร์และไฟล์ทั้งหมด
 */
function removeDirectory($dir) {
    if (!is_dir($dir)) {
        return;
    }
    
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    
    foreach ($iterator as $file) {
        if ($file->isDir()) {
            rmdir($file->getRealPath());
        } else {
            unlink($file->getRealPath());
        }
    }
    
    rmdir($dir);
}
?>