<?php
require_once 'config/database.php';
require_once 'line/webhook.php';
require_once 'line/webhook_helpers.php';

// สร้าง database connection
$db = new Database();

// ทดสอบการลงทะเบียน - ขั้นตอนกรอกเบอร์โทร
$userId = 'U490f0175d322d2d8748e0bb296907906';
$phone = '0955592820';

// ตรวจสอบ session ปัจจุบัน
$session = $db->selectOne(
    "SELECT * FROM user_sessions WHERE user_id = ? ORDER BY updated_at DESC LIMIT 1",
    [$userId]
);

echo "Current Session:\n";
print_r($session);

if ($session) {
    $sessionData = json_decode($session['session_data'], true) ?: [];
    echo "\nSession Data:\n";
    print_r($sessionData);
    
    if (isset($sessionData['room_id'])) {
        // ตรวจสอบข้อมูลผู้เช่า
        $existingTenant = $db->selectOne(
            "SELECT * FROM tenants WHERE room_id = ? AND phone = ? AND status = 'active'",
            [$sessionData['room_id'], $phone]
        );
        
        echo "\nTenant Data:\n";
        print_r($existingTenant);
        
        if ($existingTenant) {
            echo "\nTenant found! Registration should proceed.\n";
        } else {
            echo "\nNo tenant found with room_id: {$sessionData['room_id']} and phone: {$phone}\n";
            
            // ดูข้อมูลผู้เช่าทั้งหมดในห้องนี้
            $allTenants = $db->select(
                "SELECT * FROM tenants WHERE room_id = ?",
                [$sessionData['room_id']]
            );
            echo "\nAll tenants in room {$sessionData['room_id']}:\n";
            print_r($allTenants);
        }
    }
} else {
    echo "\nNo active session found.\n";
}

// ตรวจสอบข้อมูลผู้ใช้ LINE
$lineUser = $db->selectOne(
    "SELECT * FROM line_users WHERE user_id = ?",
    [$userId]
);

echo "\nLINE User Data:\n";
print_r($lineUser);
?>