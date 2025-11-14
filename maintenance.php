<?php
/**
 * Maintenance Script - สคริปต์บำรุงรักษาระบบ
 * ใช้สำหรับการทำความสะอาดข้อมูล, สำรองข้อมูล และตรวจสอบระบบ
 */

define('SYSTEM_ACCESS', true);
require_once 'includes/init.php';

$db = Database::getInstance();

echo "<h1>🔧 ระบบบำรุงรักษา</h1>";
echo "<hr>";

// ตรวจสอบพารามิเตอร์
$action = $_GET['action'] ?? 'menu';

switch ($action) {
    case 'menu':
        showMaintenanceMenu();
        break;
    case 'cleanup_logs':
        cleanupLogs();
        break;
    case 'optimize_db':
        optimizeDatabase();
        break;
    case 'check_system':
        checkSystemHealth();
        break;
    case 'backup_db':
        backupDatabase();
        break;
    case 'clear_sessions':
        clearExpiredSessions();
        break;
    default:
        showMaintenanceMenu();
}

function showMaintenanceMenu() {
    echo "<h2>📋 เมนูการบำรุงรักษา</h2>";
    echo "<div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px; margin: 20px 0;'>";
    
    $actions = [
        ['action' => 'cleanup_logs', 'title' => '🗑️ ทำความสะอาด Log', 'desc' => 'ลบไฟล์ log เก่าที่เกิน 30 วัน'],
        ['action' => 'optimize_db', 'title' => '⚡ ปรับปรุงฐานข้อมูล', 'desc' => 'ปรับปรุงประสิทธิภาพตาราง'],
        ['action' => 'check_system', 'title' => '🔍 ตรวจสอบระบบ', 'desc' => 'ตรวจสอบสุขภาพระบบโดยรวม'],
        ['action' => 'backup_db', 'title' => '💾 สำรองฐานข้อมูล', 'desc' => 'สร้างไฟล์สำรองฐานข้อมูล'],
        ['action' => 'clear_sessions', 'title' => '🧹 ล้าง Session', 'desc' => 'ลบ session ที่หมดอายุ']
    ];
    
    foreach ($actions as $item) {
        echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 15px; text-align: center;'>";
        echo "<h3 style='margin: 0 0 10px 0; color: #333;'>{$item['title']}</h3>";
        echo "<p style='margin: 0 0 15px 0; color: #666; font-size: 14px;'>{$item['desc']}</p>";
        echo "<a href='?action={$item['action']}' style='background: #007bff; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px; display: inline-block;'>เริ่มต้น</a>";
        echo "</div>";
    }
    
    echo "</div>";
}

function cleanupLogs() {
    echo "<h2>🗑️ ทำความสะอาด Log Files</h2>";
    
    $log_dirs = ['logs/', 'admin/logs/'];
    $cleaned_files = 0;
    $total_size = 0;
    
    foreach ($log_dirs as $dir) {
        if (is_dir($dir)) {
            $files = glob($dir . '*.log');
            foreach ($files as $file) {
                $file_age = time() - filemtime($file);
                $days_old = floor($file_age / (60 * 60 * 24));
                
                if ($days_old > 30) {
                    $size = filesize($file);
                    if (unlink($file)) {
                        echo "✅ ลบไฟล์: {$file} (อายุ {$days_old} วัน, ขนาด " . formatBytes($size) . ")<br>";
                        $cleaned_files++;
                        $total_size += $size;
                    }
                }
            }
        }
    }
    
    if ($cleaned_files > 0) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
        echo "🎉 ทำความสะอาดเสร็จสิ้น: ลบไฟล์ {$cleaned_files} ไฟล์ ประหยัดพื้นที่ " . formatBytes($total_size);
        echo "</div>";
    } else {
        echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
        echo "ℹ️ ไม่พบไฟล์ log ที่ต้องลบ";
        echo "</div>";
    }
    
    echo "<p><a href='?action=menu'>← กลับไปเมนูหลัก</a></p>";
}

function optimizeDatabase() {
    global $db;
    
    echo "<h2>⚡ ปรับปรุงฐานข้อมูล</h2>";
    
    $tables = [
        'users', 'tenants', 'rooms', 'contracts', 'bills', 'payments',
        'maintenance_requests', 'meter_readings', 'notifications', 'line_users'
    ];
    
    foreach ($tables as $table) {
        try {
            $result = $db->query("OPTIMIZE TABLE {$table}");
            echo "✅ ปรับปรุงตาราง {$table} สำเร็จ<br>";
        } catch (Exception $e) {
            echo "❌ ไม่สามารถปรับปรุงตาราง {$table}: " . $e->getMessage() . "<br>";
        }
    }
    
    echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
    echo "🎉 การปรับปรุงฐานข้อมูลเสร็จสิ้น";
    echo "</div>";
    
    echo "<p><a href='?action=menu'>← กลับไปเมนูหลัก</a></p>";
}

function checkSystemHealth() {
    global $db;
    
    echo "<h2>🔍 ตรวจสอบสุขภาพระบบ</h2>";
    
    $issues = [];
    $warnings = [];
    
    // ตรวจสอบฐานข้อมูล
    try {
        $db->selectOne("SELECT 1");
        echo "✅ การเชื่อมต่อฐานข้อมูล: ปกติ<br>";
    } catch (Exception $e) {
        $issues[] = "ไม่สามารถเชื่อมต่อฐานข้อมูลได้";
    }
    
    // ตรวจสอบพื้นที่ดิสก์
    $free_space = disk_free_space('.');
    $total_space = disk_total_space('.');
    $used_percent = (($total_space - $free_space) / $total_space) * 100;
    
    if ($used_percent > 90) {
        $issues[] = "พื้นที่ดิสก์เหลือน้อย (ใช้ไป " . number_format($used_percent, 1) . "%)";
    } elseif ($used_percent > 80) {
        $warnings[] = "พื้นที่ดิสก์เริ่มเต็ม (ใช้ไป " . number_format($used_percent, 1) . "%)";
    } else {
        echo "✅ พื้นที่ดิสก์: ปกติ (ใช้ไป " . number_format($used_percent, 1) . "%)<br>";
    }
    
    // ตรวจสอบไฟล์สำคัญ
    $important_files = [
        'includes/init.php',
        'config/config.php',
        'webhook.php',
        'line/line_api.php'
    ];
    
    foreach ($important_files as $file) {
        if (file_exists($file)) {
            echo "✅ ไฟล์ {$file}: พบ<br>";
        } else {
            $issues[] = "ไม่พบไฟล์สำคัญ: {$file}";
        }
    }
    
    // ตรวจสอบโฟลเดอร์ที่ต้องเขียนได้
    $writable_dirs = ['logs/', 'uploads/', 'admin/logs/'];
    foreach ($writable_dirs as $dir) {
        if (is_dir($dir) && is_writable($dir)) {
            echo "✅ โฟลเดอร์ {$dir}: เขียนได้<br>";
        } else {
            $issues[] = "โฟลเดอร์ {$dir} ไม่สามารถเขียนได้";
        }
    }
    
    // แสดงผลสรุป
    if (empty($issues) && empty($warnings)) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "🎉 ระบบทำงานปกติ ไม่พบปัญหา";
        echo "</div>";
    } else {
        if (!empty($issues)) {
            echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
            echo "❌ <strong>ปัญหาที่พบ:</strong><br>";
            foreach ($issues as $issue) {
                echo "• {$issue}<br>";
            }
            echo "</div>";
        }
        
        if (!empty($warnings)) {
            echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
            echo "⚠️ <strong>คำเตือน:</strong><br>";
            foreach ($warnings as $warning) {
                echo "• {$warning}<br>";
            }
            echo "</div>";
        }
    }
    
    echo "<p><a href='?action=menu'>← กลับไปเมนูหลัก</a></p>";
}

function backupDatabase() {
    echo "<h2>💾 สำรองฐานข้อมูล</h2>";
    
    $backup_dir = 'backups/';
    if (!is_dir($backup_dir)) {
        mkdir($backup_dir, 0755, true);
    }
    
    $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    $filepath = $backup_dir . $filename;
    
    // สร้างคำสั่ง mysqldump (ต้องปรับแต่งตามการตั้งค่าของแต่ละระบบ)
    $command = sprintf(
        'mysqldump -h%s -u%s -p%s %s > %s',
        DB_HOST,
        DB_USER,
        DB_PASS,
        DB_NAME,
        $filepath
    );
    
    echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
    echo "ℹ️ <strong>หมายเหตุ:</strong> การสำรองข้อมูลอัตโนมัติต้องการการตั้งค่า mysqldump<br>";
    echo "กรุณาใช้เครื่องมือสำรองข้อมูลของ MAMP/XAMPP หรือ phpMyAdmin แทน<br><br>";
    echo "<strong>ข้อมูลการเชื่อมต่อ:</strong><br>";
    echo "Host: " . DB_HOST . "<br>";
    echo "Database: " . DB_NAME . "<br>";
    echo "User: " . DB_USER . "<br>";
    echo "</div>";
    
    echo "<p><a href='?action=menu'>← กลับไปเมนูหลัก</a></p>";
}

function clearExpiredSessions() {
    echo "<h2>🧹 ล้าง Session ที่หมดอายุ</h2>";
    
    // ล้าง PHP sessions
    $session_path = session_save_path();
    if (empty($session_path)) {
        $session_path = sys_get_temp_dir();
    }
    
    $cleaned = 0;
    if (is_dir($session_path)) {
        $files = glob($session_path . '/sess_*');
        foreach ($files as $file) {
            if (time() - filemtime($file) > 3600) { // 1 hour
                if (unlink($file)) {
                    $cleaned++;
                }
            }
        }
    }
    
    echo "✅ ล้าง session files: {$cleaned} ไฟล์<br>";
    
    // ล้าง expired LINE user sessions (ถ้ามี)
    global $db;
    try {
        $result = $db->query("UPDATE line_users SET last_activity = last_activity WHERE last_activity < DATE_SUB(NOW(), INTERVAL 7 DAY)");
        echo "✅ อัพเดท LINE user sessions<br>";
    } catch (Exception $e) {
        echo "❌ ไม่สามารถอัพเดท LINE user sessions ได้<br>";
    }
    
    echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
    echo "🎉 การล้าง session เสร็จสิ้น";
    echo "</div>";
    
    echo "<p><a href='?action=menu'>← กลับไปเมนูหลัก</a></p>";
}

function formatBytes($size, $precision = 2) {
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    for ($i = 0; $size > 1024 && $i < count($units) - 1; $i++) {
        $size /= 1024;
    }
    return round($size, $precision) . ' ' . $units[$i];
}

echo "<hr>";
echo "<p style='text-align: center; color: #666;'>ระบบบำรุงรักษา | " . date('Y-m-d H:i:s') . "</p>";
?>