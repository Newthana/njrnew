<?php
/**
 * Admin - สำรองข้อมูล
 * Database and Files Backup
 */

define('SYSTEM_ACCESS', true);
require_once '../../includes/init.php';
require_once '../../includes/auth.php';

// ตรวจสอบสิทธิ์
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../../login.php');
    exit;
}

$backup_type = $_GET['type'] ?? 'database';
$allowed_types = ['database', 'files', 'full'];

if (!in_array($backup_type, $allowed_types)) {
    $_SESSION['error'] = 'ประเภทการสำรองข้อมูลไม่ถูกต้อง';
    header('Location: index.php');
    exit;
}

// สร้างโฟลเดอร์สำรอง
$backup_dir = '../../backups';
if (!file_exists($backup_dir)) {
    mkdir($backup_dir, 0755, true);
}

$timestamp = date('Y-m-d_H-i-s');
$backup_filename = "backup_{$backup_type}_{$timestamp}";

try {
    switch ($backup_type) {
        case 'database':
            $backup_file = backupDatabase($backup_dir, $backup_filename);
            break;
            
        case 'files':
            $backup_file = backupFiles($backup_dir, $backup_filename);
            break;
            
        case 'full':
            $backup_file = backupFull($backup_dir, $backup_filename);
            break;
    }
    
    if ($backup_file && file_exists($backup_file)) {
        // ส่งไฟล์ให้ดาวน์โหลด
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($backup_file) . '"');
        header('Content-Length: ' . filesize($backup_file));
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        
        readfile($backup_file);
        
        // ลบไฟล์ชั่วคราว
        unlink($backup_file);
        exit;
    } else {
        throw new Exception('ไม่สามารถสร้างไฟล์สำรองได้');
    }
    
} catch (Exception $e) {
    $_SESSION['error'] = 'เกิดข้อผิดพลาดในการสำรองข้อมูล: ' . $e->getMessage();
    header('Location: index.php');
    exit;
}

/**
 * สำรองฐานข้อมูล
 */
function backupDatabase($backup_dir, $filename) {
    $config = require '../../config/database.php';
    
    $backup_file = $backup_dir . '/' . $filename . '.sql';
    
    // สร้างคำสั่ง mysqldump
    $command = sprintf(
        'mysqldump --host=%s --user=%s --password=%s --single-transaction --routines --triggers %s > %s',
        escapeshellarg($config['host']),
        escapeshellarg($config['username']),
        escapeshellarg($config['password']),
        escapeshellarg($config['database']),
        escapeshellarg($backup_file)
    );
    
    // รันคำสั่ง
    $output = [];
    $return_var = 0;
    exec($command . ' 2>&1', $output, $return_var);
    
    if ($return_var !== 0) {
        throw new Exception('mysqldump failed: ' . implode('\n', $output));
    }
    
    if (!file_exists($backup_file) || filesize($backup_file) === 0) {
        throw new Exception('ไฟล์สำรองฐานข้อมูลไม่ถูกสร้างหรือมีขนาด 0 ไบต์');
    }
    
    return $backup_file;
}

/**
 * สำรองไฟล์ระบบ
 */
function backupFiles($backup_dir, $filename) {
    $backup_file = $backup_dir . '/' . $filename . '.zip';
    
    $zip = new ZipArchive();
    if ($zip->open($backup_file, ZipArchive::CREATE) !== TRUE) {
        throw new Exception('ไม่สามารถสร้างไฟล์ ZIP ได้');
    }
    
    // รายการโฟลเดอร์ที่ต้องการสำรอง
    $folders_to_backup = [
        '../../uploads',
        '../../config',
        '../../includes',
        '../../admin',
        '../../line',
        '../../api'
    ];
    
    foreach ($folders_to_backup as $folder) {
        if (is_dir($folder)) {
            addFolderToZip($zip, $folder, basename($folder));
        }
    }
    
    // เพิ่มไฟล์หลัก
    $main_files = [
        '../../index.php',
        '../../login.php',
        '../../logout.php',
        '../../register.php'
    ];
    
    foreach ($main_files as $file) {
        if (file_exists($file)) {
            $zip->addFile($file, basename($file));
        }
    }
    
    $zip->close();
    
    if (!file_exists($backup_file)) {
        throw new Exception('ไม่สามารถสร้างไฟล์สำรองได้');
    }
    
    return $backup_file;
}

/**
 * สำรองข้อมูลทั้งหมด
 */
function backupFull($backup_dir, $filename) {
    // สำรองฐานข้อมูลก่อน
    $db_backup = backupDatabase($backup_dir, $filename . '_db');
    
    // สร้างไฟล์ ZIP สำหรับข้อมูลทั้งหมด
    $backup_file = $backup_dir . '/' . $filename . '.zip';
    
    $zip = new ZipArchive();
    if ($zip->open($backup_file, ZipArchive::CREATE) !== TRUE) {
        throw new Exception('ไม่สามารถสร้างไฟล์ ZIP ได้');
    }
    
    // เพิ่มไฟล์ฐานข้อมูล
    $zip->addFile($db_backup, 'database.sql');
    
    // รายการโฟลเดอร์ที่ต้องการสำรอง
    $folders_to_backup = [
        '../../uploads',
        '../../config',
        '../../includes',
        '../../admin',
        '../../line',
        '../../api'
    ];
    
    foreach ($folders_to_backup as $folder) {
        if (is_dir($folder)) {
            addFolderToZip($zip, $folder, 'files/' . basename($folder));
        }
    }
    
    // เพิ่มไฟล์หลัก
    $main_files = [
        '../../index.php',
        '../../login.php',
        '../../logout.php',
        '../../register.php'
    ];
    
    foreach ($main_files as $file) {
        if (file_exists($file)) {
            $zip->addFile($file, 'files/' . basename($file));
        }
    }
    
    $zip->close();
    
    // ลบไฟล์ฐานข้อมูลชั่วคราว
    if (file_exists($db_backup)) {
        unlink($db_backup);
    }
    
    if (!file_exists($backup_file)) {
        throw new Exception('ไม่สามารถสร้างไฟล์สำรองได้');
    }
    
    return $backup_file;
}

/**
 * เพิ่มโฟลเดอร์ลงใน ZIP
 */
function addFolderToZip($zip, $folder, $zipPath) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    
    foreach ($iterator as $file) {
        $filePath = $file->getRealPath();
        $relativePath = str_replace($folder . DIRECTORY_SEPARATOR, '', $filePath);
        $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
        
        if ($file->isDir()) {
            $zip->addEmptyDir($zipPath . '/' . $relativePath);
        } else {
            $zip->addFile($filePath, $zipPath . '/' . $relativePath);
        }
    }
}
?>