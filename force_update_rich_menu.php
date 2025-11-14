<?php
/**
 * สคริปต์แก้ไขปัญหา Rich Menu อัตโนมัติ
 * ใช้เมื่อ Rich Menu ไม่เปลี่ยนเป็น Tenant Menu หลังลงทะเบียน
 */

require_once 'config/database.php';
require_once 'line/rich_menu.php';

$db = Database::getInstance();
$richMenuManager = new RichMenuManager();

echo "=== แก้ไขปัญหา Rich Menu อัตโนมัติ ===\n";

// ดึงรายชื่อผู้ใช้ที่ลงทะเบียนแล้วแต่อาจยังไม่ได้ Rich Menu ที่ถูกต้อง
$registeredUsers = $db->select(
    "SELECT lu.line_user_id, lu.tenant_id, t.first_name, t.last_name, t.status 
     FROM line_users lu 
     JOIN tenants t ON lu.tenant_id = t.id 
     WHERE t.status = 'active' AND lu.line_user_id IS NOT NULL"
);

if (empty($registeredUsers)) {
    echo "ไม่พบผู้ใช้ที่ลงทะเบียนแล้ว\n";
    exit;
}

echo "พบผู้ใช้ที่ลงทะเบียนแล้ว: " . count($registeredUsers) . " คน\n\n";

foreach ($registeredUsers as $user) {
    echo "กำลังตรวจสอบ: {$user['first_name']} {$user['last_name']}\n";
    echo "LINE User ID: {$user['line_user_id']}\n";
    echo "Tenant ID: {$user['tenant_id']}\n";
    
    // ตรวจสอบ Rich Menu ปัจจุบันของผู้ใช้
    $currentMenuUrl = "https://api.line.me/v2/bot/user/{$user['line_user_id']}/richmenu";
    $headers = [
        'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN,
        'Content-Type: application/json'
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $currentMenuUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $currentMenuResponse = curl_exec($ch);
    $currentMenuHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($currentMenuHttpCode == 200) {
        $currentMenu = json_decode($currentMenuResponse, true);
        echo "Rich Menu ปัจจุบัน: {$currentMenu['richMenuId']}\n";
        
        // ตรวจสอบว่าเป็น Tenant Menu หรือไม่
        $reflection = new ReflectionClass($richMenuManager);
        $method = $reflection->getMethod('getRichMenuIdsByType');
        $method->setAccessible(true);
        $richMenuIds = $method->invoke($richMenuManager);
        if (isset($richMenuIds['tenant']) && $currentMenu['richMenuId'] === $richMenuIds['tenant']) {
            echo "✅ Rich Menu ถูกต้องแล้ว (Tenant Menu)\n";
        } else {
            echo "⚠️ Rich Menu ไม่ถูกต้อง กำลังแก้ไข...\n";
            
            // แก้ไขโดยเรียก autoAssignRichMenu
            $result = $richMenuManager->autoAssignRichMenu($user['line_user_id']);
            
            if ($result['success']) {
                echo "✅ แก้ไข Rich Menu สำเร็จ!\n";
            } else {
                echo "❌ แก้ไข Rich Menu ไม่สำเร็จ: {$result['message']}\n";
            }
        }
    } else {
        echo "⚠️ ไม่พบ Rich Menu ปัจจุบัน กำลังตั้งค่าใหม่...\n";
        
        // ตั้งค่า Rich Menu ใหม่
        $result = $richMenuManager->autoAssignRichMenu($user['line_user_id']);
        
        if ($result['success']) {
            echo "✅ ตั้งค่า Rich Menu สำเร็จ!\n";
        } else {
            echo "❌ ตั้งค่า Rich Menu ไม่สำเร็จ: {$result['message']}\n";
        }
    }
    
    echo "\n" . str_repeat('-', 50) . "\n\n";
}

echo "=== เสร็จสิ้นการแก้ไข ===\n";
echo "\n📋 คำแนะนำสำหรับผู้ใช้:\n";
echo "1. ลองส่งข้อความ 'help' หรือ 'เมนู' ใน LINE Bot\n";
echo "2. ปิด-เปิดแชท LINE ใหม่\n";
echo "3. หาก Rich Menu ยังไม่เปลี่ยน ให้รันสคริปต์นี้อีกครั้ง\n";
?>