<?php
/**
 * Backup & Restore Script - สคริปต์สำรองข้อมูลและกู้คืน
 * ใช้สำหรับการสำรองข้อมูลและกู้คืนข้อมูลระบบ
 */

define('SYSTEM_ACCESS', true);
require_once 'includes/init.php';

echo "<h1>💾 สำรองข้อมูลและกู้คืน</h1>";
echo "<hr>";

$action = $_GET['action'] ?? 'menu';

switch ($action) {
    case 'menu':
        showBackupMenu();
        break;
    case 'create_backup':
        createBackup();
        break;
    case 'list_backups':
        listBackups();
        break;
    case 'restore':
        restoreBackup();
        break;
    case 'download':
        downloadBackup();
        break;
    case 'delete':
        deleteBackup();
        break;
    case 'auto_backup':
        setupAutoBackup();
        break;
    default:
        showBackupMenu();
}

function showBackupMenu() {
    echo "<h2>📋 เมนูสำรองข้อมูล</h2>";
    
    // แสดงสถานะพื้นที่ดิสก์
    $backupDir = 'backups/';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0755, true);
    }
    
    $diskSpace = disk_free_space('.');
    $backupSize = getDirSize($backupDir);
    
    echo "<div style='background: #e3f2fd; border: 1px solid #bbdefb; padding: 15px; border-radius: 8px; margin: 15px 0;'>";
    echo "<h3 style='margin: 0 0 10px 0;'>💽 สถานะพื้นที่</h3>";
    echo "<p style='margin: 5px 0;'>พื้นที่ว่าง: " . formatBytes($diskSpace) . "</p>";
    echo "<p style='margin: 5px 0;'>ขนาดไฟล์สำรอง: " . formatBytes($backupSize) . "</p>";
    echo "</div>";
    
    echo "<div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px; margin: 20px 0;'>";
    
    $options = [
        ['action' => 'create_backup', 'title' => '💾 สร้างไฟล์สำรอง', 'desc' => 'สำรองข้อมูลฐานข้อมูลและไฟล์', 'color' => '#28a745'],
        ['action' => 'list_backups', 'title' => '📋 ดูไฟล์สำรอง', 'desc' => 'แสดงรายการไฟล์สำรองทั้งหมด', 'color' => '#007bff'],
        ['action' => 'restore', 'title' => '🔄 กู้คืนข้อมูล', 'desc' => 'กู้คืนข้อมูลจากไฟล์สำรอง', 'color' => '#ffc107'],
        ['action' => 'auto_backup', 'title' => '⏰ ตั้งค่าสำรองอัตโนมัติ', 'desc' => 'กำหนดการสำรองข้อมูลอัตโนมัติ', 'color' => '#6f42c1']
    ];
    
    foreach ($options as $option) {
        echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 15px; text-align: center;'>";
        echo "<h3 style='margin: 0 0 10px 0; color: #333;'>{$option['title']}</h3>";
        echo "<p style='margin: 0 0 15px 0; color: #666; font-size: 14px;'>{$option['desc']}</p>";
        echo "<a href='?action={$option['action']}' style='background: {$option['color']}; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px; display: inline-block;'>เริ่มต้น</a>";
        echo "</div>";
    }
    
    echo "</div>";
}

function createBackup() {
    global $pdo;
    
    echo "<h2>💾 สร้างไฟล์สำรอง</h2>";
    
    $backupDir = 'backups/';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0755, true);
    }
    
    $timestamp = date('Y-m-d_H-i-s');
    $backupFile = $backupDir . "backup_{$timestamp}.sql";
    
    try {
        echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "⏳ กำลังสร้างไฟล์สำรอง...";
        echo "</div>";
        
        // ดึงรายชื่อตาราง
        $tables = [];
        $stmt = $pdo->query("SHOW TABLES");
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            $tables[] = $row[0];
        }
        
        $sql = "-- Database Backup\n";
        $sql .= "-- Created: " . date('Y-m-d H:i:s') . "\n";
        $sql .= "-- Tables: " . implode(', ', $tables) . "\n\n";
        
        $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";
        
        foreach ($tables as $table) {
            // โครงสร้างตาราง
            $stmt = $pdo->query("SHOW CREATE TABLE `{$table}`");
            $row = $stmt->fetch(PDO::FETCH_NUM);
            
            $sql .= "-- Structure for table `{$table}`\n";
            $sql .= "DROP TABLE IF EXISTS `{$table}`;\n";
            $sql .= $row[1] . ";\n\n";
            
            // ข้อมูลในตาราง
            $stmt = $pdo->query("SELECT * FROM `{$table}`");
            $rowCount = $stmt->rowCount();
            
            if ($rowCount > 0) {
                $sql .= "-- Data for table `{$table}` ({$rowCount} rows)\n";
                
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $values = [];
                    foreach ($row as $value) {
                        if ($value === null) {
                            $values[] = 'NULL';
                        } else {
                            $values[] = "'" . addslashes($value) . "'";
                        }
                    }
                    
                    $sql .= "INSERT INTO `{$table}` VALUES (" . implode(', ', $values) . ");\n";
                }
                
                $sql .= "\n";
            }
        }
        
        $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";
        
        // บันทึกไฟล์
        if (file_put_contents($backupFile, $sql)) {
            $fileSize = filesize($backupFile);
            
            echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
            echo "✅ สร้างไฟล์สำรองสำเร็จ<br>";
            echo "📁 ไฟล์: {$backupFile}<br>";
            echo "📊 ขนาด: " . formatBytes($fileSize) . "<br>";
            echo "📋 ตาราง: " . count($tables) . " ตาราง<br>";
            echo "⏰ เวลา: " . date('Y-m-d H:i:s');
            echo "</div>";
            
            echo "<div style='margin: 15px 0;'>";
            echo "<a href='?action=download&file=" . urlencode(basename($backupFile)) . "' style='background: #007bff; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px; margin-right: 10px;'>📥 ดาวน์โหลด</a>";
            echo "<a href='?action=list_backups' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>📋 ดูรายการ</a>";
            echo "</div>";
            
        } else {
            echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
            echo "❌ ไม่สามารถสร้างไฟล์สำรองได้";
            echo "</div>";
        }
        
    } catch (Exception $e) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage();
        echo "</div>";
    }
    
    echo "<p><a href='?action=menu'>← กลับไปเมนูหลัก</a></p>";
}

function listBackups() {
    echo "<h2>📋 รายการไฟล์สำรอง</h2>";
    
    $backupDir = 'backups/';
    
    if (!is_dir($backupDir)) {
        echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "ℹ️ ไม่พบโฟลเดอร์สำรองข้อมูล";
        echo "</div>";
        echo "<p><a href='?action=menu'>← กลับไปเมนูหลัก</a></p>";
        return;
    }
    
    $files = glob($backupDir . '*.sql');
    
    if (empty($files)) {
        echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "ℹ️ ไม่พบไฟล์สำรองข้อมูล";
        echo "</div>";
    } else {
        // เรียงตามวันที่ใหม่ที่สุด
        usort($files, function($a, $b) {
            return filemtime($b) - filemtime($a);
        });
        
        echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 15px; margin: 15px 0;'>";
        echo "<table style='width: 100%; border-collapse: collapse;'>";
        echo "<tr style='background: #f8f9fa;'>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>ไฟล์</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>ขนาด</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>วันที่สร้าง</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: center;'>จัดการ</th>";
        echo "</tr>";
        
        foreach ($files as $file) {
            $filename = basename($file);
            $size = formatBytes(filesize($file));
            $created = date('Y-m-d H:i:s', filemtime($file));
            
            echo "<tr>";
            echo "<td style='padding: 10px; border: 1px solid #ddd; font-family: monospace;'>{$filename}</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>{$size}</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>{$created}</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd; text-align: center;'>";
            echo "<a href='?action=download&file=" . urlencode($filename) . "' style='color: #007bff; text-decoration: none; margin-right: 10px;'>📥 ดาวน์โหลด</a>";
            echo "<a href='?action=restore&file=" . urlencode($filename) . "' onclick='return confirm(\"ต้องการกู้คืนข้อมูลจากไฟล์นี้? ข้อมูลปัจจุบันจะถูกแทนที่\")' style='color: #ffc107; text-decoration: none; margin-right: 10px;'>🔄 กู้คืน</a>";
            echo "<a href='?action=delete&file=" . urlencode($filename) . "' onclick='return confirm(\"ต้องการลบไฟล์สำรองนี้?\")' style='color: #dc3545; text-decoration: none;'>🗑️ ลบ</a>";
            echo "</td>";
            echo "</tr>";
        }
        
        echo "</table>";
        echo "</div>";
        
        $totalSize = array_sum(array_map('filesize', $files));
        echo "<p><strong>รวม:</strong> " . count($files) . " ไฟล์, ขนาด " . formatBytes($totalSize) . "</p>";
    }
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=create_backup' style='background: #28a745; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px; margin-right: 10px;'>💾 สร้างไฟล์สำรองใหม่</a>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับไปเมนูหลัก</a>";
    echo "</div>";
}

function restoreBackup() {
    global $pdo;
    
    $filename = $_GET['file'] ?? '';
    
    echo "<h2>🔄 กู้คืนข้อมูล</h2>";
    
    if (empty($filename)) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่พบชื่อไฟล์";
        echo "</div>";
        echo "<p><a href='?action=list_backups'>← กลับไปดูรายการ</a></p>";
        return;
    }
    
    $backupFile = 'backups/' . $filename;
    
    if (!file_exists($backupFile)) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่พบไฟล์สำรอง: {$filename}";
        echo "</div>";
        echo "<p><a href='?action=list_backups'>← กลับไปดูรายการ</a></p>";
        return;
    }
    
    try {
        echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "⏳ กำลังกู้คืนข้อมูลจาก: {$filename}";
        echo "</div>";
        
        $sql = file_get_contents($backupFile);
        
        // แยก SQL statements
        $statements = explode(';', $sql);
        $executedCount = 0;
        
        $pdo->beginTransaction();
        
        foreach ($statements as $statement) {
            $statement = trim($statement);
            if (!empty($statement) && !preg_match('/^--/', $statement)) {
                $pdo->exec($statement);
                $executedCount++;
            }
        }
        
        $pdo->commit();
        
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "✅ กู้คืนข้อมูลสำเร็จ<br>";
        echo "📊 ดำเนินการ: {$executedCount} คำสั่ง<br>";
        echo "📁 จากไฟล์: {$filename}<br>";
        echo "⏰ เวลา: " . date('Y-m-d H:i:s');
        echo "</div>";
        
    } catch (Exception $e) {
        $pdo->rollBack();
        
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ เกิดข้อผิดพลาดในการกู้คืน: " . $e->getMessage();
        echo "</div>";
    }
    
    echo "<p><a href='?action=list_backups'>← กลับไปดูรายการ</a></p>";
}

function downloadBackup() {
    $filename = $_GET['file'] ?? '';
    
    if (empty($filename)) {
        die('ไม่พบชื่อไฟล์');
    }
    
    $backupFile = 'backups/' . $filename;
    
    if (!file_exists($backupFile)) {
        die('ไม่พบไฟล์: ' . $filename);
    }
    
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($backupFile));
    
    readfile($backupFile);
    exit;
}

function deleteBackup() {
    $filename = $_GET['file'] ?? '';
    
    echo "<h2>🗑️ ลบไฟล์สำรอง</h2>";
    
    if (empty($filename)) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่พบชื่อไฟล์";
        echo "</div>";
        echo "<p><a href='?action=list_backups'>← กลับไปดูรายการ</a></p>";
        return;
    }
    
    $backupFile = 'backups/' . $filename;
    
    if (!file_exists($backupFile)) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่พบไฟล์: {$filename}";
        echo "</div>";
    } else {
        if (unlink($backupFile)) {
            echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
            echo "✅ ลบไฟล์สำรองสำเร็จ: {$filename}";
            echo "</div>";
        } else {
            echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
            echo "❌ ไม่สามารถลบไฟล์ได้: {$filename}";
            echo "</div>";
        }
    }
    
    echo "<p><a href='?action=list_backups'>← กลับไปดูรายการ</a></p>";
}

function setupAutoBackup() {
    echo "<h2>⏰ ตั้งค่าสำรองอัตโนมัติ</h2>";
    
    echo "<div style='background: #e3f2fd; border: 1px solid #bbdefb; padding: 15px; border-radius: 8px; margin: 15px 0;'>";
    echo "<h3 style='margin: 0 0 15px 0;'>📋 วิธีการตั้งค่า Cron Job</h3>";
    echo "<p>เพื่อให้ระบบสำรองข้อมูลอัตโนมัติ ให้เพิ่ม Cron Job ดังนี้:</p>";
    
    $cronCommands = [
        'รายวัน (เวลา 02:00)' => '0 2 * * * /usr/bin/php ' . realpath('.') . '/backup_restore.php?action=create_backup > /dev/null 2>&1',
        'รายสัปดาห์ (วันอาทิตย์ เวลา 03:00)' => '0 3 * * 0 /usr/bin/php ' . realpath('.') . '/backup_restore.php?action=create_backup > /dev/null 2>&1',
        'รายเดือน (วันที่ 1 เวลา 04:00)' => '0 4 1 * * /usr/bin/php ' . realpath('.') . '/backup_restore.php?action=create_backup > /dev/null 2>&1'
    ];
    
    foreach ($cronCommands as $desc => $command) {
        echo "<div style='background: #f8f9fa; border: 1px solid #dee2e6; padding: 10px; margin: 10px 0; border-radius: 4px;'>";
        echo "<strong>{$desc}:</strong><br>";
        echo "<code style='background: #e9ecef; padding: 5px; border-radius: 3px; font-family: monospace; font-size: 12px; display: block; margin-top: 5px;'>{$command}</code>";
        echo "</div>";
    }
    
    echo "</div>";
    
    echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
    echo "<h4 style='margin: 0 0 10px 0;'>📝 วิธีการเพิ่ม Cron Job</h4>";
    echo "<ol style='margin: 0; padding-left: 20px;'>";
    echo "<li>เปิด Terminal</li>";
    echo "<li>พิมพ์: <code>crontab -e</code></li>";
    echo "<li>เพิ่มบรรทัดที่ต้องการจากด้านบน</li>";
    echo "<li>บันทึกและออก</li>";
    echo "<li>ตรวจสอบด้วย: <code>crontab -l</code></li>";
    echo "</ol>";
    echo "</div>";
    
    // แสดงสคริปต์สำหรับการทำงานผ่าน CLI
    echo "<div style='background: #d1ecf1; border: 1px solid #bee5eb; color: #0c5460; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
    echo "<h4 style='margin: 0 0 10px 0;'>🔧 สคริปต์สำหรับ CLI</h4>";
    echo "<p>สร้างไฟล์ <code>auto_backup.php</code> สำหรับการทำงานผ่าน Command Line:</p>";
    
    $cliScript = '<?php\n';
    $cliScript .= 'define(\'SYSTEM_ACCESS\', true);\n';
    $cliScript .= 'require_once \'includes/init.php\';\n\n';
    $cliScript .= '// สร้างไฟล์สำรอง\n';
    $cliScript .= 'include \'backup_restore.php\';\n';
    $cliScript .= '$_GET[\'action\'] = \'create_backup\';\n';
    $cliScript .= 'createBackup();\n';
    
    echo "<pre style='background: #f8f9fa; padding: 10px; border-radius: 4px; overflow-x: auto;'><code>" . htmlspecialchars($cliScript) . "</code></pre>";
    echo "</div>";
    
    echo "<p><a href='?action=menu'>← กลับไปเมนูหลัก</a></p>";
}

function getDirSize($dir) {
    $size = 0;
    if (is_dir($dir)) {
        $files = glob($dir . '*', GLOB_MARK);
        foreach ($files as $file) {
            if (is_file($file)) {
                $size += filesize($file);
            } elseif (is_dir($file)) {
                $size += getDirSize($file);
            }
        }
    }
    return $size;
}

function formatBytes($size, $precision = 2) {
    if ($size == 0) return '0 B';
    $base = log($size, 1024);
    $suffixes = array('B', 'KB', 'MB', 'GB', 'TB');
    return round(pow(1024, $base - floor($base)), $precision) . ' ' . $suffixes[floor($base)];
}

echo "<hr>";
echo "<p style='text-align: center; color: #666;'>Backup & Restore Tool | " . date('Y-m-d H:i:s') . "</p>";
?>