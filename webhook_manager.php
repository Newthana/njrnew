<?php
/**
 * LINE Webhook Manager - จัดการ Webhook และการทดสอบ
 * ใช้สำหรับการตั้งค่า Webhook URL และทดสอบการเชื่อมต่อ
 */

define('SYSTEM_ACCESS', true);
require_once 'config/database.php';
require_once 'config/line_config.php';

echo "<h1>🔗 จัดการ LINE Webhook</h1>";
echo "<hr>";

$action = $_GET['action'] ?? 'menu';

switch ($action) {
    case 'menu':
        showWebhookMenu();
        break;
    case 'test_webhook':
        testWebhook();
        break;
    case 'check_ngrok':
        checkNgrok();
        break;
    case 'send_test':
        sendTestMessage();
        break;
    case 'view_logs':
        viewWebhookLogs();
        break;
    case 'clear_logs':
        clearWebhookLogs();
        break;
    default:
        showWebhookMenu();
}

function showWebhookMenu() {
    echo "<h2>🔗 เมนูจัดการ Webhook</h2>";
    
    // ตรวจสอบการตั้งค่า LINE
    $lineConfigStatus = checkLineConfig();
    
    echo "<div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin: 20px 0;'>";
    
    // การตั้งค่า LINE
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #007bff;'>⚙️ การตั้งค่า LINE</h3>";
    
    if ($lineConfigStatus['valid']) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
        echo "✅ การตั้งค่า LINE ถูกต้อง";
        echo "</div>";
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
        echo "❌ การตั้งค่า LINE ไม่ถูกต้อง<br>";
        echo "กรุณาตรวจสอบ CHANNEL_ACCESS_TOKEN และ CHANNEL_SECRET";
        echo "</div>";
    }
    
    echo "<p><strong>Channel Access Token:</strong><br>";
    echo "<code style='background: #f8f9fa; padding: 5px; border-radius: 3px; word-break: break-all;'>" . 
         (defined('CHANNEL_ACCESS_TOKEN') ? substr(CHANNEL_ACCESS_TOKEN, 0, 20) . '...' : 'ไม่ได้ตั้งค่า') . "</code></p>";
    
    echo "<p><strong>Channel Secret:</strong><br>";
    echo "<code style='background: #f8f9fa; padding: 5px; border-radius: 3px;'>" . 
         (defined('CHANNEL_SECRET') ? substr(CHANNEL_SECRET, 0, 10) . '...' : 'ไม่ได้ตั้งค่า') . "</code></p>";
    
    echo "</div>";
    
    // Webhook URL
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #28a745;'>🌐 Webhook URL</h3>";
    
    $currentUrl = getCurrentWebhookUrl();
    echo "<p><strong>URL ปัจจุบัน:</strong><br>";
    echo "<code style='background: #f8f9fa; padding: 5px; border-radius: 3px; word-break: break-all;'>{$currentUrl}</code></p>";
    
    echo "<div style='margin-top: 15px;'>";
    echo "<a href='?action=test_webhook' style='background: #007bff; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px; margin-right: 10px;'>🧪 ทดสอบ Webhook</a>";
    echo "<a href='?action=check_ngrok' style='background: #6f42c1; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px;'>🔍 ตรวจสอบ Ngrok</a>";
    echo "</div>";
    
    echo "</div>";
    
    // การทดสอบ
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #ffc107;'>🧪 การทดสอบ</h3>";
    
    echo "<p>ทดสอบการส่งข้อความและการทำงานของระบบ</p>";
    
    echo "<div style='margin-top: 15px;'>";
    echo "<a href='?action=send_test' style='background: #28a745; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px; margin-right: 10px;'>📤 ส่งข้อความทดสอบ</a>";
    echo "<a href='?action=view_logs' style='background: #17a2b8; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px;'>📋 ดู Logs</a>";
    echo "</div>";
    
    echo "</div>";
    
    // สถิติ
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #dc3545;'>📊 สถิติ</h3>";
    
    $stats = getWebhookStats();
    
    echo "<div style='display: grid; grid-template-columns: 1fr 1fr; gap: 10px;'>";
    echo "<div style='text-align: center; padding: 10px; background: #f8f9fa; border-radius: 4px;'>";
    echo "<div style='font-size: 24px; font-weight: bold; color: #007bff;'>{$stats['total_users']}</div>";
    echo "<div style='font-size: 12px; color: #666;'>ผู้ใช้ LINE ทั้งหมด</div>";
    echo "</div>";
    
    echo "<div style='text-align: center; padding: 10px; background: #f8f9fa; border-radius: 4px;'>";
    echo "<div style='font-size: 24px; font-weight: bold; color: #28a745;'>{$stats['active_users']}</div>";
    echo "<div style='font-size: 12px; color: #666;'>ผู้ใช้ที่ใช้งานอยู่</div>";
    echo "</div>";
    
    echo "<div style='text-align: center; padding: 10px; background: #f8f9fa; border-radius: 4px;'>";
    echo "<div style='font-size: 24px; font-weight: bold; color: #ffc107;'>{$stats['messages_today']}</div>";
    echo "<div style='font-size: 12px; color: #666;'>ข้อความวันนี้</div>";
    echo "</div>";
    
    echo "<div style='text-align: center; padding: 10px; background: #f8f9fa; border-radius: 4px;'>";
    echo "<div style='font-size: 24px; font-weight: bold; color: #dc3545;'>{$stats['errors_today']}</div>";
    echo "<div style='font-size: 12px; color: #666;'>ข้อผิดพลาดวันนี้</div>";
    echo "</div>";
    echo "</div>";
    
    echo "</div>";
    
    echo "</div>";
}

function testWebhook() {
    echo "<h2>🧪 ทดสอบ Webhook</h2>";
    
    $webhookUrl = getCurrentWebhookUrl();
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>📡 ทดสอบการเชื่อมต่อ Webhook</h3>";
    echo "<p><strong>URL:</strong> <code>{$webhookUrl}</code></p>";
    
    // ทดสอบการเชื่อมต่อ
    $testResult = performWebhookTest($webhookUrl);
    
    if ($testResult['success']) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "✅ Webhook ทำงานปกติ<br>";
        echo "📊 Response Code: {$testResult['http_code']}<br>";
        echo "⏱️ Response Time: {$testResult['response_time']}ms";
        echo "</div>";
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ Webhook ไม่ทำงาน<br>";
        echo "📊 Error: {$testResult['error']}<br>";
        if (isset($testResult['http_code'])) {
            echo "📊 Response Code: {$testResult['http_code']}";
        }
        echo "</div>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function checkNgrok() {
    echo "<h2>🔍 ตรวจสอบ Ngrok</h2>";
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>🌐 สถานะ Ngrok</h3>";
    
    // ตรวจสอบ Ngrok API
    $ngrokStatus = checkNgrokStatus();
    
    if ($ngrokStatus['running']) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "✅ Ngrok กำลังทำงาน<br>";
        echo "🌐 Public URL: <code>{$ngrokStatus['public_url']}</code><br>";
        echo "🏠 Local URL: <code>{$ngrokStatus['local_url']}</code>";
        echo "</div>";
        
        echo "<h4>📋 Tunnels ที่ใช้งานอยู่:</h4>";
        echo "<div style='background: #f8f9fa; padding: 15px; border-radius: 4px; margin: 10px 0;'>";
        foreach ($ngrokStatus['tunnels'] as $tunnel) {
            echo "<div style='margin: 10px 0; padding: 10px; border: 1px solid #ddd; border-radius: 4px;'>";
            echo "<strong>Name:</strong> {$tunnel['name']}<br>";
            echo "<strong>Public URL:</strong> <code>{$tunnel['public_url']}</code><br>";
            echo "<strong>Local URL:</strong> <code>{$tunnel['config']['addr']}</code><br>";
            echo "<strong>Protocol:</strong> {$tunnel['proto']}";
            echo "</div>";
        }
        echo "</div>";
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ Ngrok ไม่ได้ทำงาน<br>";
        echo "📝 กรุณาเริ่มต้น Ngrok ด้วยคำสั่ง: <code>ngrok http 80</code>";
        echo "</div>";
        
        echo "<h4>📖 วิธีการใช้งาน Ngrok:</h4>";
        echo "<ol>";
        echo "<li>เปิด Terminal</li>";
        echo "<li>รันคำสั่ง: <code>ngrok http 80</code></li>";
        echo "<li>คัดลอก HTTPS URL ที่ได้</li>";
        echo "<li>ตั้งค่า Webhook URL ใน LINE Developer Console</li>";
        echo "</ol>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function sendTestMessage() {
    echo "<h2>📤 ส่งข้อความทดสอบ</h2>";
    
    if ($_POST['send_test'] ?? false) {
        $testUserId = $_POST['test_user_id'] ?? '';
        $testMessage = $_POST['test_message'] ?? 'ทดสอบข้อความจากระบบ';
        
        if ($testUserId) {
            $result = sendLineMessage($testUserId, $testMessage);
            
            if ($result) {
                echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
                echo "✅ ส่งข้อความทดสอบสำเร็จ";
                echo "</div>";
            } else {
                echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
                echo "❌ ไม่สามารถส่งข้อความได้";
                echo "</div>";
            }
        }
    }
    
    // แสดงฟอร์ม
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<form method='POST'>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<label style='display: block; margin-bottom: 5px; font-weight: bold;'>LINE User ID:</label>";
    echo "<input type='text' name='test_user_id' style='width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;' placeholder='ใส่ LINE User ID ที่ต้องการทดสอบ' required>";
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<label style='display: block; margin-bottom: 5px; font-weight: bold;'>ข้อความ:</label>";
    echo "<textarea name='test_message' rows='3' style='width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;' placeholder='ข้อความที่ต้องการส่ง'>ทดสอบข้อความจากระบบ</textarea>";
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<button type='submit' name='send_test' value='1' style='background: #28a745; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;'>📤 ส่งข้อความ</button>";
    echo "</div>";
    
    echo "</form>";
    echo "</div>";
    
    // แสดงรายการผู้ใช้ LINE
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>👥 ผู้ใช้ LINE ในระบบ</h3>";
    
    $lineUsers = getLineUsers();
    
    if ($lineUsers) {
        echo "<div style='max-height: 300px; overflow-y: auto;'>";
        echo "<table style='width: 100%; border-collapse: collapse;'>";
        echo "<thead>";
        echo "<tr style='background: #f8f9fa;'>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>ชื่อ</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>User ID</th>";
        echo "<th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>สถานะ</th>";
        echo "</tr>";
        echo "</thead>";
        echo "<tbody>";
        
        foreach ($lineUsers as $user) {
            echo "<tr>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>{$user['display_name']}</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'><code style='font-size: 12px;'>{$user['line_user_id']}</code></td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>";
            if ($user['status'] == 'active') {
                echo "<span style='color: #28a745;'>✅ ใช้งานอยู่</span>";
            } else {
                echo "<span style='color: #dc3545;'>❌ ไม่ใช้งาน</span>";
            }
            echo "</td>";
            echo "</tr>";
        }
        
        echo "</tbody>";
        echo "</table>";
        echo "</div>";
    } else {
        echo "<p style='color: #666; text-align: center; padding: 20px;'>ไม่มีผู้ใช้ LINE ในระบบ</p>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function viewWebhookLogs() {
    echo "<h2>📋 Webhook Logs</h2>";
    
    $logs = getWebhookLogs();
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<div style='display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;'>";
    echo "<h3 style='margin: 0;'>📋 Logs ล่าสุด</h3>";
    echo "<a href='?action=clear_logs' onclick='return confirm(\"ต้องการลบ logs ทั้งหมดหรือไม่?\")' style='background: #dc3545; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px;'>🗑️ ลบ Logs</a>";
    echo "</div>";
    
    if ($logs) {
        echo "<div style='max-height: 400px; overflow-y: auto; background: #f8f9fa; padding: 15px; border-radius: 4px;'>";
        foreach ($logs as $log) {
            $levelColor = getLogLevelColor($log['level']);
            echo "<div style='margin: 10px 0; padding: 10px; border-left: 4px solid {$levelColor}; background: white; border-radius: 4px;'>";
            echo "<div style='display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px;'>";
            echo "<span style='font-weight: bold; color: {$levelColor};'>[{$log['level']}]</span>";
            echo "<span style='font-size: 12px; color: #666;'>{$log['created_at']}</span>";
            echo "</div>";
            echo "<div style='font-family: monospace; font-size: 14px;'>{$log['message']}</div>";
            if ($log['data']) {
                echo "<details style='margin-top: 10px;'>";
                echo "<summary style='cursor: pointer; color: #007bff;'>ดูข้อมูลเพิ่มเติม</summary>";
                echo "<pre style='background: #f8f9fa; padding: 10px; border-radius: 4px; margin-top: 5px; font-size: 12px; overflow-x: auto;'>" . htmlspecialchars($log['data']) . "</pre>";
                echo "</details>";
            }
            echo "</div>";
        }
        echo "</div>";
    } else {
        echo "<p style='color: #666; text-align: center; padding: 20px;'>ไม่มี logs</p>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function clearWebhookLogs() {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("DELETE FROM webhook_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
        $stmt->execute();
        
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "✅ ลบ logs เก่าเรียบร้อยแล้ว";
        echo "</div>";
    } catch (Exception $e) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่สามารถลบ logs ได้: " . $e->getMessage();
        echo "</div>";
    }
    
    echo "<p><a href='?action=view_logs'>← กลับไปดู logs</a></p>";
}

// Helper Functions
function checkLineConfig() {
    return [
        'valid' => defined('CHANNEL_ACCESS_TOKEN') && defined('CHANNEL_SECRET') && 
                  !empty(CHANNEL_ACCESS_TOKEN) && !empty(CHANNEL_SECRET)
    ];
}

function getCurrentWebhookUrl() {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $path = dirname($_SERVER['REQUEST_URI']);
    return $protocol . '://' . $host . $path . '/webhook.php';
}

function performWebhookTest($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['test' => true]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    
    $start = microtime(true);
    $response = curl_exec($ch);
    $responseTime = round((microtime(true) - $start) * 1000);
    
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    return [
        'success' => $httpCode == 200 && empty($error),
        'http_code' => $httpCode,
        'response_time' => $responseTime,
        'error' => $error
    ];
}

function checkNgrokStatus() {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'http://localhost:4040/api/tunnels');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode == 200 && $response) {
        $data = json_decode($response, true);
        $tunnels = $data['tunnels'] ?? [];
        
        $result = [
            'running' => true,
            'tunnels' => $tunnels,
            'public_url' => '',
            'local_url' => ''
        ];
        
        foreach ($tunnels as $tunnel) {
            if ($tunnel['proto'] == 'https') {
                $result['public_url'] = $tunnel['public_url'];
                $result['local_url'] = $tunnel['config']['addr'];
                break;
            }
        }
        
        return $result;
    }
    
    return ['running' => false];
}

function sendLineMessage($userId, $message) {
    if (!defined('CHANNEL_ACCESS_TOKEN')) {
        return false;
    }
    
    $data = [
        'to' => $userId,
        'messages' => [[
            'type' => 'text',
            'text' => $message
        ]]
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/message/push');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . CHANNEL_ACCESS_TOKEN
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return $httpCode == 200;
}

function getLineUsers() {
    global $pdo;
    
    try {
        $stmt = $pdo->query("SELECT display_name, line_user_id, status FROM line_users WHERE line_user_id IS NOT NULL ORDER BY display_name");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

function getWebhookStats() {
    global $pdo;
    
    try {
        $stats = [
            'total_users' => 0,
            'active_users' => 0,
            'messages_today' => 0,
            'errors_today' => 0
        ];
        
        // Total LINE users
        $stmt = $pdo->query("SELECT COUNT(*) FROM line_users WHERE line_user_id IS NOT NULL");
        $stats['total_users'] = $stmt->fetchColumn();
        
        // Active users
        $stmt = $pdo->query("SELECT COUNT(*) FROM line_users WHERE status = 'active' AND line_user_id IS NOT NULL");
        $stats['active_users'] = $stmt->fetchColumn();
        
        // Messages today (if webhook_logs table exists)
        $stmt = $pdo->query("SHOW TABLES LIKE 'webhook_logs'");
        if ($stmt->rowCount() > 0) {
            $stmt = $pdo->query("SELECT COUNT(*) FROM webhook_logs WHERE DATE(created_at) = CURDATE() AND level = 'info'");
            $stats['messages_today'] = $stmt->fetchColumn();
            
            $stmt = $pdo->query("SELECT COUNT(*) FROM webhook_logs WHERE DATE(created_at) = CURDATE() AND level = 'error'");
            $stats['errors_today'] = $stmt->fetchColumn();
        }
        
        return $stats;
    } catch (Exception $e) {
        return [
            'total_users' => 0,
            'active_users' => 0,
            'messages_today' => 0,
            'errors_today' => 0
        ];
    }
}

function getWebhookLogs($limit = 50) {
    global $pdo;
    
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'webhook_logs'");
        if ($stmt->rowCount() == 0) {
            return [];
        }
        
        $stmt = $pdo->prepare("SELECT * FROM webhook_logs ORDER BY created_at DESC LIMIT ?");
        $stmt->execute([$limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

function getLogLevelColor($level) {
    switch (strtolower($level)) {
        case 'error': return '#dc3545';
        case 'warning': return '#ffc107';
        case 'info': return '#17a2b8';
        case 'debug': return '#6c757d';
        default: return '#007bff';
    }
}

echo "<hr>";
echo "<p style='text-align: center; color: #666;'>LINE Webhook Manager | " . date('Y-m-d H:i:s') . "</p>";
?>