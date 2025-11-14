<?php
/**
 * Database Manager - จัดการฐานข้อมูลและการสำรองข้อมูล
 * ใช้สำหรับการจัดการตาราง การสำรองข้อมูล และการกู้คืนข้อมูล
 */

define('SYSTEM_ACCESS', true);
require_once 'config/database.php';

echo "<h1>🗄️ จัดการฐานข้อมูล</h1>";
echo "<hr>";

$action = $_GET['action'] ?? 'menu';

switch ($action) {
    case 'menu':
        showDatabaseMenu();
        break;
    case 'tables':
        showTables();
        break;
    case 'backup':
        createBackup();
        break;
    case 'restore':
        showRestoreForm();
        break;
    case 'optimize':
        optimizeDatabase();
        break;
    case 'check_integrity':
        checkDatabaseIntegrity();
        break;
    case 'view_table':
        viewTableData();
        break;
    case 'export_csv':
        exportTableCSV();
        break;
    default:
        showDatabaseMenu();
}

function showDatabaseMenu() {
    echo "<h2>🗄️ เมนูจัดการฐานข้อมูล</h2>";
    
    // ตรวจสอบการเชื่อมต่อฐานข้อมูล
    $dbStatus = checkDatabaseConnection();
    
    echo "<div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin: 20px 0;'>";
    
    // สถานะฐานข้อมูล
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #007bff;'>📊 สถานะฐานข้อมูล</h3>";
    
    if ($dbStatus['connected']) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
        echo "✅ เชื่อมต่อฐานข้อมูลสำเร็จ";
        echo "</div>";
        
        echo "<p><strong>Database:</strong> {$dbStatus['database']}<br>";
        echo "<strong>Server:</strong> {$dbStatus['server']}<br>";
        echo "<strong>Version:</strong> {$dbStatus['version']}</p>";
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
        echo "❌ ไม่สามารถเชื่อมต่อฐานข้อมูลได้<br>";
        echo "Error: {$dbStatus['error']}";
        echo "</div>";
    }
    
    echo "</div>";
    
    // จัดการตาราง
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #28a745;'>📋 จัดการตาราง</h3>";
    
    if ($dbStatus['connected']) {
        $tableCount = getTableCount();
        echo "<p>จำนวนตารางทั้งหมด: <strong>{$tableCount}</strong> ตาราง</p>";
        
        echo "<div style='margin-top: 15px;'>";
        echo "<a href='?action=tables' style='background: #007bff; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px; margin-right: 10px;'>📋 ดูตาราง</a>";
        echo "<a href='?action=check_integrity' style='background: #17a2b8; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px;'>🔍 ตรวจสอบความถูกต้อง</a>";
        echo "</div>";
    } else {
        echo "<p style='color: #666;'>ไม่สามารถเข้าถึงข้อมูลตารางได้</p>";
    }
    
    echo "</div>";
    
    // การสำรองข้อมูล
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #ffc107;'>💾 การสำรองข้อมูล</h3>";
    
    $backupDir = 'backups/';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0755, true);
    }
    
    $backupFiles = getBackupFiles();
    echo "<p>ไฟล์สำรองข้อมูล: <strong>" . count($backupFiles) . "</strong> ไฟล์</p>";
    
    if ($backupFiles) {
        $latestBackup = $backupFiles[0];
        echo "<p><strong>ล่าสุด:</strong> " . date('Y-m-d H:i:s', $latestBackup['time']) . "<br>";
        echo "<strong>ขนาด:</strong> " . formatBytes($latestBackup['size']) . "</p>";
    }
    
    echo "<div style='margin-top: 15px;'>";
    echo "<a href='?action=backup' style='background: #28a745; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px; margin-right: 10px;'>💾 สำรองข้อมูล</a>";
    echo "<a href='?action=restore' style='background: #dc3545; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px;'>🔄 กู้คืนข้อมูล</a>";
    echo "</div>";
    
    echo "</div>";
    
    // การปรับปรุงประสิทธิภาพ
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #6f42c1;'>⚡ ประสิทธิภาพ</h3>";
    
    if ($dbStatus['connected']) {
        $dbSize = getDatabaseSize();
        echo "<p><strong>ขนาดฐานข้อมูล:</strong> " . formatBytes($dbSize) . "</p>";
        
        echo "<div style='margin-top: 15px;'>";
        echo "<a href='?action=optimize' style='background: #6f42c1; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px;'>⚡ ปรับปรุงประสิทธิภาพ</a>";
        echo "</div>";
    } else {
        echo "<p style='color: #666;'>ไม่สามารถเข้าถึงข้อมูลได้</p>";
    }
    
    echo "</div>";
    
    echo "</div>";
}

function showTables() {
    global $pdo;
    
    echo "<h2>📋 ตารางในฐานข้อมูล</h2>";
    
    try {
        $stmt = $pdo->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
        echo "<h3>📊 รายการตาราง (" . count($tables) . " ตาราง)</h3>";
        
        if ($tables) {
            echo "<div style='overflow-x: auto;'>";
            echo "<table style='width: 100%; border-collapse: collapse; margin-top: 15px;'>";
            echo "<thead>";
            echo "<tr style='background: #f8f9fa;'>";
            echo "<th style='padding: 12px; border: 1px solid #ddd; text-align: left;'>ชื่อตาราง</th>";
            echo "<th style='padding: 12px; border: 1px solid #ddd; text-align: center;'>จำนวนแถว</th>";
            echo "<th style='padding: 12px; border: 1px solid #ddd; text-align: center;'>ขนาด</th>";
            echo "<th style='padding: 12px; border: 1px solid #ddd; text-align: center;'>การจัดการ</th>";
            echo "</tr>";
            echo "</thead>";
            echo "<tbody>";
            
            foreach ($tables as $table) {
                $tableInfo = getTableInfo($table);
                
                echo "<tr>";
                echo "<td style='padding: 12px; border: 1px solid #ddd;'><strong>{$table}</strong></td>";
                echo "<td style='padding: 12px; border: 1px solid #ddd; text-align: center;'>" . number_format($tableInfo['rows']) . "</td>";
                echo "<td style='padding: 12px; border: 1px solid #ddd; text-align: center;'>" . formatBytes($tableInfo['size']) . "</td>";
                echo "<td style='padding: 12px; border: 1px solid #ddd; text-align: center;'>";
                echo "<a href='?action=view_table&table={$table}' style='background: #007bff; color: white; padding: 4px 8px; text-decoration: none; border-radius: 3px; font-size: 12px; margin-right: 5px;'>👁️ ดู</a>";
                echo "<a href='?action=export_csv&table={$table}' style='background: #28a745; color: white; padding: 4px 8px; text-decoration: none; border-radius: 3px; font-size: 12px;'>📥 CSV</a>";
                echo "</td>";
                echo "</tr>";
            }
            
            echo "</tbody>";
            echo "</table>";
            echo "</div>";
        } else {
            echo "<p style='color: #666; text-align: center; padding: 20px;'>ไม่มีตารางในฐานข้อมูล</p>";
        }
        
        echo "</div>";
    } catch (Exception $e) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่สามารถดึงข้อมูลตารางได้: " . $e->getMessage();
        echo "</div>";
    }
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function createBackup() {
    echo "<h2>💾 สำรองข้อมูล</h2>";
    
    $backupDir = 'backups/';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0755, true);
    }
    
    $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    $filepath = $backupDir . $filename;
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>💾 กำลังสำรองข้อมูล...</h3>";
    echo "<p><strong>ไฟล์:</strong> {$filename}</p>";
    
    try {
        $result = performDatabaseBackup($filepath);
        
        if ($result['success']) {
            echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
            echo "✅ สำรองข้อมูลสำเร็จ<br>";
            echo "📁 ไฟล์: {$filename}<br>";
            echo "📊 ขนาด: " . formatBytes(filesize($filepath)) . "<br>";
            echo "⏱️ เวลาที่ใช้: {$result['time']} วินาที<br>";
            echo "📋 ตาราง: {$result['tables']} ตาราง";
            echo "</div>";
            
            echo "<div style='margin-top: 15px;'>";
            echo "<a href='{$filepath}' style='background: #28a745; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px; margin-right: 10px;'>📥 ดาวน์โหลด</a>";
            echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
            echo "</div>";
        } else {
            echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
            echo "❌ ไม่สามารถสำรองข้อมูลได้<br>";
            echo "Error: {$result['error']}";
            echo "</div>";
        }
    } catch (Exception $e) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage();
        echo "</div>";
    }
    
    echo "</div>";
}

function showRestoreForm() {
    echo "<h2>🔄 กู้คืนข้อมูล</h2>";
    
    $backupFiles = getBackupFiles();
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>🔄 เลือกไฟล์สำรองข้อมูล</h3>";
    
    if ($backupFiles) {
        echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "⚠️ <strong>คำเตือน:</strong> การกู้คืนข้อมูลจะเขียนทับข้อมูลปัจจุบันทั้งหมด กรุณาสำรองข้อมูลปัจจุบันก่อน";
        echo "</div>";
        
        echo "<div style='max-height: 300px; overflow-y: auto;'>";
        echo "<table style='width: 100%; border-collapse: collapse;'>";
        echo "<thead>";
        echo "<tr style='background: #f8f9fa;'>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>ไฟล์</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: center;'>วันที่</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: center;'>ขนาด</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: center;'>การจัดการ</th>";
        echo "</tr>";
        echo "</thead>";
        echo "<tbody>";
        
        foreach ($backupFiles as $backup) {
            echo "<tr>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>{$backup['name']}</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd; text-align: center;'>" . date('Y-m-d H:i:s', $backup['time']) . "</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd; text-align: center;'>" . formatBytes($backup['size']) . "</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd; text-align: center;'>";
            echo "<a href='javascript:void(0)' onclick='confirmRestore(\"{$backup['name']}\")' style='background: #dc3545; color: white; padding: 4px 8px; text-decoration: none; border-radius: 3px; font-size: 12px; margin-right: 5px;'>🔄 กู้คืน</a>";
            echo "<a href='{$backup['path']}' style='background: #28a745; color: white; padding: 4px 8px; text-decoration: none; border-radius: 3px; font-size: 12px;'>📥 ดาวน์โหลด</a>";
            echo "</td>";
            echo "</tr>";
        }
        
        echo "</tbody>";
        echo "</table>";
        echo "</div>";
    } else {
        echo "<p style='color: #666; text-align: center; padding: 20px;'>ไม่มีไฟล์สำรองข้อมูล</p>";
        echo "<p style='text-align: center;'>";
        echo "<a href='?action=backup' style='background: #28a745; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>💾 สำรองข้อมูลก่อน</a>";
        echo "</p>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
    
    // JavaScript for confirmation
    echo "<script>";
    echo "function confirmRestore(filename) {";
    echo "  if (confirm('ต้องการกู้คืนข้อมูลจากไฟล์ ' + filename + ' หรือไม่?\\n\\nข้อมูลปัจจุบันจะถูกเขียนทับทั้งหมด!')) {";
    echo "    window.location.href = '?action=restore&file=' + encodeURIComponent(filename);";
    echo "  }";
    echo "}";
    echo "</script>";
}

function optimizeDatabase() {
    global $pdo;
    
    echo "<h2>⚡ ปรับปรุงประสิทธิภาพฐานข้อมูล</h2>";
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>⚡ กำลังปรับปรุงประสิทธิภาพ...</h3>";
    
    try {
        $start = microtime(true);
        $results = [];
        
        // Get all tables
        $stmt = $pdo->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($tables as $table) {
            $stmt = $pdo->query("OPTIMIZE TABLE `{$table}`");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $results[] = [
                'table' => $table,
                'status' => $result['Msg_text'] ?? 'OK'
            ];
        }
        
        $time = round(microtime(true) - $start, 2);
        
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "✅ ปรับปรุงประสิทธิภาพเสร็จสิ้น<br>";
        echo "⏱️ เวลาที่ใช้: {$time} วินาที<br>";
        echo "📋 ตารางที่ปรับปรุง: " . count($tables) . " ตาราง";
        echo "</div>";
        
        echo "<h4>📊 รายละเอียดการปรับปรุง:</h4>";
        echo "<div style='max-height: 300px; overflow-y: auto;'>";
        echo "<table style='width: 100%; border-collapse: collapse;'>";
        echo "<thead>";
        echo "<tr style='background: #f8f9fa;'>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>ตาราง</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>สถานะ</th>";
        echo "</tr>";
        echo "</thead>";
        echo "<tbody>";
        
        foreach ($results as $result) {
            $statusColor = $result['status'] == 'OK' ? '#28a745' : '#ffc107';
            echo "<tr>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>{$result['table']}</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd; color: {$statusColor};'>{$result['status']}</td>";
            echo "</tr>";
        }
        
        echo "</tbody>";
        echo "</table>";
        echo "</div>";
        
    } catch (Exception $e) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage();
        echo "</div>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function checkDatabaseIntegrity() {
    global $pdo;
    
    echo "<h2>🔍 ตรวจสอบความถูกต้องของฐานข้อมูล</h2>";
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>🔍 กำลังตรวจสอบ...</h3>";
    
    try {
        $start = microtime(true);
        $results = [];
        $issues = 0;
        
        // Get all tables
        $stmt = $pdo->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($tables as $table) {
            $stmt = $pdo->query("CHECK TABLE `{$table}`");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $status = $result['Msg_text'] ?? 'Unknown';
            
            $results[] = [
                'table' => $table,
                'status' => $status,
                'ok' => $status == 'OK'
            ];
            
            if ($status != 'OK') {
                $issues++;
            }
        }
        
        $time = round(microtime(true) - $start, 2);
        
        if ($issues == 0) {
            echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
            echo "✅ ฐานข้อมูลมีความถูกต้อง<br>";
            echo "⏱️ เวลาที่ใช้: {$time} วินาที<br>";
            echo "📋 ตารางที่ตรวจสอบ: " . count($tables) . " ตาราง";
            echo "</div>";
        } else {
            echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
            echo "⚠️ พบปัญหา {$issues} ตาราง<br>";
            echo "⏱️ เวลาที่ใช้: {$time} วินาที<br>";
            echo "📋 ตารางที่ตรวจสอบ: " . count($tables) . " ตาราง";
            echo "</div>";
        }
        
        echo "<h4>📊 รายละเอียดการตรวจสอบ:</h4>";
        echo "<div style='max-height: 300px; overflow-y: auto;'>";
        echo "<table style='width: 100%; border-collapse: collapse;'>";
        echo "<thead>";
        echo "<tr style='background: #f8f9fa;'>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>ตาราง</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>สถานะ</th>";
        echo "</tr>";
        echo "</thead>";
        echo "<tbody>";
        
        foreach ($results as $result) {
            $statusColor = $result['ok'] ? '#28a745' : '#dc3545';
            $statusIcon = $result['ok'] ? '✅' : '❌';
            
            echo "<tr>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>{$result['table']}</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd; color: {$statusColor};'>{$statusIcon} {$result['status']}</td>";
            echo "</tr>";
        }
        
        echo "</tbody>";
        echo "</table>";
        echo "</div>";
        
    } catch (Exception $e) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage();
        echo "</div>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function viewTableData() {
    global $pdo;
    
    $table = $_GET['table'] ?? '';
    if (!$table) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่ได้ระบุชื่อตาราง";
        echo "</div>";
        return;
    }
    
    echo "<h2>👁️ ดูข้อมูลตาราง: {$table}</h2>";
    
    try {
        // Get table structure
        $stmt = $pdo->query("DESCRIBE `{$table}`");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get table data (limit 100 rows)
        $stmt = $pdo->query("SELECT * FROM `{$table}` LIMIT 100");
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get total count
        $stmt = $pdo->query("SELECT COUNT(*) FROM `{$table}`");
        $totalRows = $stmt->fetchColumn();
        
        echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
        echo "<h3>📊 ข้อมูลตาราง {$table}</h3>";
        echo "<p><strong>จำนวนแถวทั้งหมด:</strong> " . number_format($totalRows) . " แถว";
        if (count($data) < $totalRows) {
            echo " (แสดง " . count($data) . " แถวแรก)";
        }
        echo "</p>";
        
        if ($data) {
            echo "<div style='overflow-x: auto; max-height: 500px; overflow-y: auto;'>";
            echo "<table style='width: 100%; border-collapse: collapse; font-size: 14px;'>";
            echo "<thead style='position: sticky; top: 0; background: #f8f9fa;'>";
            echo "<tr>";
            
            foreach ($columns as $column) {
                echo "<th style='padding: 8px; border: 1px solid #ddd; text-align: left; white-space: nowrap;'>";
                echo $column['Field'];
                if ($column['Key'] == 'PRI') {
                    echo " 🔑";
                }
                echo "</th>";
            }
            
            echo "</tr>";
            echo "</thead>";
            echo "<tbody>";
            
            foreach ($data as $row) {
                echo "<tr>";
                foreach ($columns as $column) {
                    $value = $row[$column['Field']] ?? '';
                    if (strlen($value) > 50) {
                        $value = substr($value, 0, 50) . '...';
                    }
                    echo "<td style='padding: 8px; border: 1px solid #ddd; white-space: nowrap;'>" . htmlspecialchars($value) . "</td>";
                }
                echo "</tr>";
            }
            
            echo "</tbody>";
            echo "</table>";
            echo "</div>";
        } else {
            echo "<p style='color: #666; text-align: center; padding: 20px;'>ไม่มีข้อมูลในตาราง</p>";
        }
        
        echo "</div>";
        
        // Table structure
        echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
        echo "<h3>🏗️ โครงสร้างตาราง</h3>";
        echo "<div style='overflow-x: auto;'>";
        echo "<table style='width: 100%; border-collapse: collapse;'>";
        echo "<thead>";
        echo "<tr style='background: #f8f9fa;'>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>ฟิลด์</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>ประเภท</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: center;'>Null</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: center;'>Key</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Default</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Extra</th>";
        echo "</tr>";
        echo "</thead>";
        echo "<tbody>";
        
        foreach ($columns as $column) {
            echo "<tr>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'><strong>{$column['Field']}</strong></td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>{$column['Type']}</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd; text-align: center;'>{$column['Null']}</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd; text-align: center;'>{$column['Key']}</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>" . ($column['Default'] ?? 'NULL') . "</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>{$column['Extra']}</td>";
            echo "</tr>";
        }
        
        echo "</tbody>";
        echo "</table>";
        echo "</div>";
        echo "</div>";
        
    } catch (Exception $e) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage();
        echo "</div>";
    }
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=export_csv&table={$table}' style='background: #28a745; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px; margin-right: 10px;'>📥 Export CSV</a>";
    echo "<a href='?action=tables' style='background: #007bff; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px; margin-right: 10px;'>📋 ดูตารางอื่น</a>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function exportTableCSV() {
    global $pdo;
    
    $table = $_GET['table'] ?? '';
    if (!$table) {
        echo "❌ ไม่ได้ระบุชื่อตาราง";
        return;
    }
    
    try {
        $stmt = $pdo->query("SELECT * FROM `{$table}`");
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if ($data) {
            $filename = $table . '_' . date('Y-m-d_H-i-s') . '.csv';
            
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=' . $filename);
            
            $output = fopen('php://output', 'w');
            
            // Add BOM for UTF-8
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
            
            // Header row
            fputcsv($output, array_keys($data[0]));
            
            // Data rows
            foreach ($data as $row) {
                fputcsv($output, $row);
            }
            
            fclose($output);
            exit;
        } else {
            echo "❌ ไม่มีข้อมูลในตาราง";
        }
    } catch (Exception $e) {
        echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage();
    }
}

// Helper Functions
function checkDatabaseConnection() {
    global $pdo;
    
    try {
        $stmt = $pdo->query("SELECT DATABASE() as db, VERSION() as version");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return [
            'connected' => true,
            'database' => $result['db'],
            'server' => $_SERVER['SERVER_NAME'] ?? 'localhost',
            'version' => $result['version']
        ];
    } catch (Exception $e) {
        return [
            'connected' => false,
            'error' => $e->getMessage()
        ];
    }
}

function getTableCount() {
    global $pdo;
    
    try {
        $stmt = $pdo->query("SHOW TABLES");
        return $stmt->rowCount();
    } catch (Exception $e) {
        return 0;
    }
}

function getTableInfo($table) {
    global $pdo;
    
    try {
        // Get row count
        $stmt = $pdo->query("SELECT COUNT(*) FROM `{$table}`");
        $rows = $stmt->fetchColumn();
        
        // Get table size
        $stmt = $pdo->query("SELECT 
            ROUND(((data_length + index_length) / 1024 / 1024), 2) AS size_mb
            FROM information_schema.tables 
            WHERE table_schema = DATABASE() AND table_name = '{$table}'");
        $sizeResult = $stmt->fetch(PDO::FETCH_ASSOC);
        $size = ($sizeResult['size_mb'] ?? 0) * 1024 * 1024; // Convert to bytes
        
        return [
            'rows' => $rows,
            'size' => $size
        ];
    } catch (Exception $e) {
        return [
            'rows' => 0,
            'size' => 0
        ];
    }
}

function getDatabaseSize() {
    global $pdo;
    
    try {
        $stmt = $pdo->query("SELECT 
            ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb
            FROM information_schema.tables 
            WHERE table_schema = DATABASE()");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return ($result['size_mb'] ?? 0) * 1024 * 1024; // Convert to bytes
    } catch (Exception $e) {
        return 0;
    }
}

function getBackupFiles() {
    $backupDir = 'backups/';
    $files = [];
    
    if (is_dir($backupDir)) {
        $handle = opendir($backupDir);
        while (($file = readdir($handle)) !== false) {
            if ($file != '.' && $file != '..' && pathinfo($file, PATHINFO_EXTENSION) == 'sql') {
                $filepath = $backupDir . $file;
                $files[] = [
                    'name' => $file,
                    'path' => $filepath,
                    'size' => filesize($filepath),
                    'time' => filemtime($filepath)
                ];
            }
        }
        closedir($handle);
        
        // Sort by time (newest first)
        usort($files, function($a, $b) {
            return $b['time'] - $a['time'];
        });
    }
    
    return $files;
}

function performDatabaseBackup($filepath) {
    global $pdo;
    
    try {
        $start = microtime(true);
        
        // Get all tables
        $stmt = $pdo->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $sql = "-- Database Backup\n";
        $sql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
        $sql .= "-- Database: " . $pdo->query("SELECT DATABASE()")->fetchColumn() . "\n\n";
        
        $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";
        
        foreach ($tables as $table) {
            // Table structure
            $stmt = $pdo->query("SHOW CREATE TABLE `{$table}`");
            $createTable = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $sql .= "-- Table: {$table}\n";
            $sql .= "DROP TABLE IF EXISTS `{$table}`;\n";
            $sql .= $createTable['Create Table'] . ";\n\n";
            
            // Table data
            $stmt = $pdo->query("SELECT * FROM `{$table}`");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if ($rows) {
                $sql .= "-- Data for table {$table}\n";
                foreach ($rows as $row) {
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
        
        file_put_contents($filepath, $sql);
        
        $time = round(microtime(true) - $start, 2);
        
        return [
            'success' => true,
            'time' => $time,
            'tables' => count($tables)
        ];
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

function formatBytes($size, $precision = 2) {
    if ($size == 0) return '0 B';
    $base = log($size, 1024);
    $suffixes = array('B', 'KB', 'MB', 'GB', 'TB');
    return round(pow(1024, $base - floor($base)), $precision) . ' ' . $suffixes[floor($base)];
}

echo "<hr>";
echo "<p style='text-align: center; color: #666;'>Database Manager | " . date('Y-m-d H:i:s') . "</p>";
?>