<?php
require_once 'config/database.php';
require_once 'line/webhook.php';
require_once 'line/webhook_helpers.php';

// สร้าง database connection
$db = new Database();

// ทดสอบ getUserInfo
$userId = 'U490f0175d322d2d8748e0bb296907906';
$user = getUserInfo($userId, $db);

echo "User Info:\n";
print_r($user);

if ($user && $user['tenant_id']) {
    // ทดสอบการดึงข้อมูลห้อง
    $roomInfo = $db->selectOne(
        "SELECT t.*, r.*, r.room_type as room_type_name 
         FROM tenants t 
         JOIN rooms r ON t.room_id = r.id 
         WHERE t.id = ?",
        [$user['tenant_id']]
    );
    
    echo "\nRoom Info:\n";
    print_r($roomInfo);
    
    if ($roomInfo) {
        // ทดสอบการสร้าง Flex Message
        $message = createRoomInfoFlexMessage($roomInfo);
        echo "\nFlex Message:\n";
        echo json_encode($message, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
} else {
    echo "\nUser not found or no tenant_id\n";
}
?>