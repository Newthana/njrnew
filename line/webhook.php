<?php
/**
 * LINE Webhook Handler
 * จัดการ Webhook Events จาก LINE Official Account
 */
if (!defined('SYSTEM_ACCESS')) {
    define('SYSTEM_ACCESS', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/line_api.php';
require_once __DIR__ . '/rich_menu.php';
require_once __DIR__ . '/notification.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/webhook_helpers.php';

// ตั้งค่า Header
header('Content-Type: application/json');

// รับข้อมูลจาก LINE
$input = file_get_contents('php://input');
$events = json_decode($input, true);

// ตรวจสอบ Signature (ปิดชั่วคราวเพื่อทดสอบ)
$signature = $_SERVER['HTTP_X_LINE_SIGNATURE'] ?? '';
// if (!verifySignature($input, $signature)) {
//     http_response_code(400);
//     exit('Invalid signature');
// }

// สร้าง Instance ของ Classes
$lineAPI = new LineAPI();
$richMenuManager = new RichMenuManager();
$notification = new LineNotification();
$db = Database::getInstance();

// ประมวลผล Events
if (isset($events['events'])) {
    foreach ($events['events'] as $event) {
        handleEvent($event, $lineAPI, $richMenuManager, $notification, $db);
    }
}

http_response_code(200);
echo json_encode(['status' => 'success']);

/**
 * จัดการ Event แต่ละประเภท
 */
function handleEvent($event, $lineAPI, $richMenuManager, $notification, $db) {
    $userId = $event['source']['userId'] ?? null;
    print_r("user_id: " . $userId);
    if (!$userId) {
        return;
    }
    
    // บันทึก Event Log
    logEvent($event);
    
    switch ($event['type']) {
        case 'message':
            handleMessageEvent($event, $lineAPI, $richMenuManager, $notification, $db);
            break;
            
        case 'follow':
            handleFollowEvent($event, $lineAPI, $richMenuManager, $db);
            break;
            
        case 'unfollow':
            handleUnfollowEvent($event, $db);
            break;
            
        case 'postback':
            handlePostbackEvent($event, $lineAPI, $notification, $db);
            break;
            
        case 'join':
            handleJoinEvent($event, $lineAPI, $richMenuManager, $db);
            break;
            
        default:
            // Log unknown event type
            logLineActivity('unknown_event', 'Unknown event type: ' . $event['type'], 'warning');
    }
}

/**
 * จัดการ Message Events
 */
function handleMessageEvent($event, $lineAPI, $richMenuManager, $notification, $db) {
    $userId = $event['source']['userId'];
    $messageType = $event['message']['type'];
    
    if ($messageType === 'text') {
        $text = trim($event['message']['text']);
        handleTextMessage($userId, $text, $lineAPI, $richMenuManager, $notification, $db);
    } elseif ($messageType === 'image') {
        handleImageMessage($userId, $event['message'], $lineAPI, $db);
    } elseif ($messageType === 'location') {
        handleLocationMessage($userId, $event['message'], $lineAPI, $db);
    }
}

/**
 * จัดการข้อความ Text
 */
function handleTextMessage($userId, $text, $lineAPI, $richMenuManager, $notification, $db) {
    // ตรวจสอบผู้ใช้ในระบบ
    $user = getUserInfo($userId, $db);
    
    switch ($text) {
        case 'ลงทะเบียน':
            handleRegistration($userId, $lineAPI, $db);
            break;
            
        case 'ค่าใช้จ่าย':
            handleExpenseInquiry($userId, $user, $lineAPI, $db);
            break;
            
        case 'แจ้งซ่อม':
            handleMaintenanceRequest($userId, $user, $lineAPI, $db);
            break;
            
        case 'ข้อมูลห้อง':
            handleRoomInfo($userId, $user, $lineAPI, $db);
            break;
            
        case 'สถานะ':
            handleStatusInquiry($userId, $user, $lineAPI, $db);
            break;
            
        case 'ติดต่อ':
            handleContactInfo($userId, $lineAPI, $db);
            break;
            
        case 'ช่วยเหลือ':
        case 'help':
        case 'Help':
        case 'HELP':
            handleHelp($userId, $lineAPI, $db);
            break;
            
        // Admin Commands
        case 'รายงานรายรับ':
            handleIncomeReport($userId, $user, $lineAPI, $db);
            break;
            
        case 'ผู้ค้างชำระ':
            handleOverdueReport($userId, $user, $lineAPI, $db);
            break;
            
        case 'สถานะห้อง':
            handleRoomStatus($userId, $user, $lineAPI, $db);
            break;
            
        case 'รายการซ่อม':
            handleMaintenanceList($userId, $user, $lineAPI, $db);
            break;
            
        case 'ส่งแจ้งเตือน':
            handleSendNotification($userId, $user, $lineAPI, $db);
            break;
            
        case 'ตั้งค่า':
            handleSettings($userId, $user, $lineAPI, $db);
            break;
            
        case 'เมนู':
        case 'menu':
        case 'Menu':
        case 'MENU':
            // แสดงเมนูและอัปเดต Rich Menu
            $richMenuManager->autoAssignRichMenu($userId);
            handleHelp($userId, $lineAPI, $db);
            break;
            
        default:
            // ตรวจสอบว่าเป็นการตอบกลับในบทสนทนา
            handleConversation($userId, $text, $user, $lineAPI, $db);
    }
}

/**
 * จัดการข้อมูลหอพัก
 */
function handleDormitoryInfo($userId, $lineAPI, $db, $replyToken = null) {
    $message = [
        'type' => 'text',
        'text' => "📋 ข้อมูลหอพัก\n\n" .
                 "🏢 ชื่อ: ระบบจัดการหอพัก\n" .
                 "📍 ที่อยู่: [ที่อยู่หอพัก]\n" .
                 "📞 โทร: [เบอร์โทรศัพท์]\n" .
                 "⏰ เวลาทำการ: 08:00-20:00\n" .
                 "💰 ค่าเช่า: ตามประเภทห้อง\n" .
                 "💡 ค่าไฟ: 8 บาท/หน่วย\n" .
                 "💧 ค่าน้ำ: 18 บาท/หน่วย\n\n" .
                 "หากต้องการข้อมูลเพิ่มเติม กรุณาติดต่อเจ้าหน้าที่"
    ];
    
    if ($replyToken) {
        $lineAPI->replyMessage($replyToken, [$message]);
    } else {
        $lineAPI->pushMessage($userId, [$message]);
    }
    
    logLineActivity('info_request', "User {$userId} requested dormitory info");
}

/**
 * จัดการการสอบถามห้องพัก
 */
function handleRoomInquiry($userId, $lineAPI, $db, $replyToken = null) {
    // ตรวจสอบผู้ใช้ในระบบ
    $user = getUserInfo($userId, $db);
    
    if (!$user) {
        $message = [
            'type' => 'text',
            'text' => "❌ กรุณาลงทะเบียนก่อนเพื่อดูข้อมูลห้องพัก\n\nกดปุ่ม 'ลงทะเบียน' เพื่อเริ่มต้น"
        ];
    } else {
        // ดึงข้อมูลห้องว่าง
        $availableRooms = $db->select(
            "SELECT r.*, r.room_type as room_type_name, r.monthly_rent as price 
             FROM rooms r 
             WHERE r.status = 'available' 
             ORDER BY r.room_number"
        );
        
        if (empty($availableRooms)) {
            $message = [
                'type' => 'text',
                'text' => "😔 ขออภัย ขณะนี้ไม่มีห้องว่าง\n\nกรุณาติดต่อเจ้าหน้าที่เพื่อสอบถามเพิ่มเติม"
            ];
        } else {
            $roomList = "🏠 ห้องพักว่าง\n\n";
            foreach ($availableRooms as $room) {
                $roomList .= "🚪 ห้อง {$room['room_number']}\n";
                $roomList .= "📋 ประเภท: {$room['room_type_name']}\n";
                $roomList .= "💰 ค่าเช่า: " . number_format($room['price']) . " บาท/เดือน\n";
                $roomList .= "\n";
            }
            $roomList .= "สนใจติดต่อเจ้าหน้าที่เพื่อเข้าชม";
            
            $message = [
                'type' => 'text',
                'text' => $roomList
            ];
        }
    }
    
    if ($replyToken) {
        $lineAPI->replyMessage($replyToken, $message);
    } else {
        $lineAPI->pushMessage($userId, [$message]);
    }
    
    logLineActivity('room_inquiry', "User {$userId} inquired about available rooms");
}

/**
 * จัดการการลงทะเบียน
 */
function handleRegistration($userId, $lineAPI, $db, $replyToken = null) {
    // ตรวจสอบว่าลงทะเบียนแล้วหรือไม่ (ต้องมี tenant_id)
    $existingUser = $db->selectOne(
        "SELECT * FROM line_users WHERE user_id = ? AND tenant_id IS NOT NULL", 
        [$userId]
    );
    
    if ($existingUser) {
        $message = [
            'type' => 'text',
            'text' => 'คุณได้ลงทะเบียนในระบบแล้ว ✅\n\nหากต้องการความช่วยเหลือ กรุณาพิมพ์ "ช่วยเหลือ"'
        ];
    } else {
        // เริ่มกระบวนการลงทะเบียน
        $message = createRegistrationForm();
        
        // บันทึกสถานะการลงทะเบียน (อัพเดทหรือสร้างใหม่)
        $db->query(
            "INSERT INTO line_users (user_id, line_user_id, status, created_at) VALUES (?, ?, 'registering', NOW()) 
             ON DUPLICATE KEY UPDATE status = 'registering', updated_at = NOW()",
            [$userId, $userId]
        );
        
        // สร้าง session สำหรับการลงทะเบียน
        $sessionData = json_encode(['step' => 'room']);
        $db->query(
            "INSERT INTO user_sessions (user_id, session_type, session_data, created_at) 
             VALUES (?, 'registering', ?, NOW()) 
             ON DUPLICATE KEY UPDATE 
             session_type = 'registering', 
             session_data = ?, 
             updated_at = NOW()",
            [$userId, $sessionData, $sessionData]
        );
    }
    
    if ($replyToken) {
        $lineAPI->replyMessage($replyToken, $message);
    } else {
        $lineAPI->pushMessage($userId, [$message]);
    }
    
    logLineActivity('registration_request', "User {$userId} requested registration");
}

/**
 * จัดการข้อมูลการติดต่อ
 */
function handleContactInfo($userId, $lineAPI, $db, $replyToken = null) {
    $message = [
        'type' => 'text',
        'text' => "📞 ข้อมูลการติดต่อ\n\n" .
                 "🏢 ระบบจัดการหอพัก\n" .
                 "📱 LINE: @dormitory\n" .
                 "📞 โทรศัพท์: 02-xxx-xxxx\n" .
                 "📧 อีเมล: info@dormitory.com\n" .
                 "📍 ที่อยู่: [ที่อยู่หอพัก]\n\n" .
                 "⏰ เวลาทำการ:\n" .
                 "จันทร์-ศุกร์: 08:00-20:00\n" .
                 "เสาร์-อาทิตย์: 09:00-18:00\n\n" .
                 "🚨 กรณีฉุกเฉิน: 08x-xxx-xxxx (24 ชม.)"
    ];
    
    if ($replyToken) {
        $lineAPI->pushMessage($userId, [$message]);
    } else {
        $lineAPI->pushMessage($userId, [$message]);
    }
    
    logLineActivity('contact_request', "User {$userId} requested contact info");
}

/**
 * จัดการคำขอความช่วยเหลือ
 */
function handleHelp($userId, $lineAPI, $db, $replyToken = null) {
    $message = [
        'type' => 'text',
        'text' => "❓ วิธีใช้งานระบบ\n\n" .
                 "📋 เมนูหลัก:\n" .
                 "• ลงทะเบียน - สมัครเข้าพักหอ\n" .
                 "• ติดต่อ - ข้อมูลการติดต่อ\n" .
                 "• ข้อมูลหอพัก - รายละเอียดหอพัก\n" .
                 "• ห้องพัก - ดูห้องว่าง\n" .
                 "• ช่วยเหลือ - คู่มือการใช้งาน\n\n" .
                 "💬 คำสั่งพิเศษ:\n" .
                 "• พิมพ์ 'ลงทะเบียน' - เริ่มลงทะเบียน\n" .
                 "• พิมพ์ 'ค่าใช้จ่าย' - ดูค่าใช้จ่าย\n" .
                 "• พิมพ์ 'แจ้งซ่อม' - แจ้งปัญหา\n" .
                 "• พิมพ์ 'สถานะ' - ตรวจสอบสถานะ\n\n" .
                 "❓ ต้องการความช่วยเหลือเพิ่มเติม?\n" .
                 "กรุณาติดต่อเจ้าหน้าที่"
    ];
    
    if ($replyToken) {
        $lineAPI->replyMessage($replyToken, [$message]);
    } else {
        $lineAPI->pushMessage($userId, [$message]);
    }
    
    logLineActivity('help_request', "User {$userId} requested help");
}

/**
 * จัดการการสอบถามค่าใช้จ่าย
 */
function handleExpenseInquiry($userId, $user, $lineAPI, $db) {
    error_log("handleExpenseInquiry called for user: " . $userId);
    if (!$user || !$user['tenant_id']) {
        $message = [
            'type' => 'text',
            'text' => 'กรุณาลงทะเบียนก่อนใช้งาน\nพิมพ์ "ลงทะเบียน" เพื่อเริ่มต้น'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        return;
    }
    
    // ดึงข้อมูลค่าใช้จ่ายล่าสุด
    $expenses = $db->select(
        "SELECT * FROM bills 
         WHERE tenant_id = ? 
         ORDER BY due_date DESC 
         LIMIT 5",
        [$user['tenant_id']]
    );
    
    error_log("Expenses data: " . print_r($expenses, true));
    
    if (empty($expenses)) {
        $message = [
            'type' => 'text',
            'text' => 'ไม่พบข้อมูลค่าใช้จ่าย 📋'
        ];
    } else {
        $message = createExpenseFlexMessage($expenses, $user);
    }
    
    $lineAPI->pushMessage($userId, [$message]);
}

/**
 * จัดการการแจ้งซ่อม
 */
function handleMaintenanceRequest($userId, $user, $lineAPI, $db) {
    if (!$user || !$user['tenant_id']) {
        $message = [
            'type' => 'text',
            'text' => 'กรุณาลงทะเบียนก่อนใช้งาน\nพิมพ์ "ลงทะเบียน" เพื่อเริ่มต้น'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        return;
    }
    
    $message = createMaintenanceRequestForm();
    
    // บันทึกสถานะการแจ้งซ่อม
    $db->insert(
        "INSERT INTO user_sessions (user_id, session_type, session_data, created_at) 
         VALUES (?, 'maintenance_request', '{}', NOW()) 
         ON DUPLICATE KEY UPDATE 
         session_type = 'maintenance_request', 
         session_data = '{}', 
         updated_at = NOW()",
        [$userId]
    );
    
    $lineAPI->pushMessage($userId, [$message]);
}

/**
 * จัดการข้อมูลห้อง
 */
function handleRoomInfo($userId, $user, $lineAPI, $db) {
    if (!$user || !$user['tenant_id']) {
        $message = [
            'type' => 'text',
            'text' => 'กรุณาลงทะเบียนก่อนใช้งาน\nพิมพ์ "ลงทะเบียน" เพื่อเริ่มต้น'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        return;
    }
    
    // ดึงข้อมูลห้องและผู้เช่า
    $roomInfo = $db->selectOne(
        "SELECT t.*, r.*, r.room_type as room_type_name 
         FROM tenants t 
         JOIN rooms r ON t.room_id = r.id 
         WHERE t.id = ?",
        [$user['tenant_id']]
    );
    
    if ($roomInfo) {
        $message = createRoomInfoFlexMessage($roomInfo);
    } else {
        $message = [
            'type' => 'text',
            'text' => 'ไม่พบข้อมูลห้องพัก 🏠'
        ];
    }
    
    $lineAPI->pushMessage($userId, [$message]);
}

/**
 * จัดการการสอบถามสถานะ
 */
function handleStatusInquiry($userId, $user, $lineAPI, $db) {
    if (!$user || !$user['tenant_id']) {
        $message = [
            'type' => 'text',
            'text' => 'กรุณาลงทะเบียนก่อนใช้งาน\nพิมพ์ "ลงทะเบียน" เพื่อเริ่มต้น'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        return;
    }
    
    // ดึงสถานะการแจ้งซ่อมล่าสุด
    $maintenanceStatus = $db->select(
        "SELECT id, tenant_id, title, description, category, status, priority, created_at, updated_at 
         FROM maintenance_requests 
         WHERE tenant_id = ? 
         ORDER BY created_at DESC 
         LIMIT 3",
        [$user['tenant_id']]
    );
    
    // ดึงสถานะการชำระเงินล่าสุด
    $paymentStatus = $db->select(
        "SELECT * FROM payments 
         WHERE tenant_id = ? AND status = 'pending' 
         ORDER BY due_date ASC 
         LIMIT 3",
        [$user['tenant_id']]
    );
    
    $message = createStatusFlexMessage($maintenanceStatus, $paymentStatus, $user);
    $lineAPI->pushMessage($userId, [$message]);
}

// ฟังก์ชัน handleContactInfo และ handleHelp ถูกย้ายไปด้านบนแล้ว

/**
 * จัดการ Follow Event
 */
function handleFollowEvent($event, $lineAPI, $richMenuManager, $db) {
    $userId = $event['source']['userId'];
    
    // ดึงข้อมูลโปรไฟล์ผู้ใช้
    $profile = $lineAPI->getUserProfile($userId);
    
    // บันทึกผู้ใช้ใหม่
    $db->insert(
        "INSERT INTO line_users (user_id, line_user_id, display_name, picture_url, status, created_at) 
         VALUES (?, ?, ?, ?, 'active', NOW()) 
         ON DUPLICATE KEY UPDATE 
         display_name = VALUES(display_name), 
         picture_url = VALUES(picture_url), 
         status = 'active', 
         updated_at = NOW()",
        [
            $userId,
            $userId, // line_user_id เป็นค่าเดียวกับ user_id
            $profile['displayName'] ?? '',
            $profile['pictureUrl'] ?? ''
        ]
    );
    
    // ส่งข้อความต้อนรับ
    $welcomeMessage = createWelcomeMessage($profile['displayName'] ?? 'ผู้ใช้');
    $lineAPI->pushMessage($userId, [$welcomeMessage]);
    
    // ตั้งค่า Rich Menu
    $richMenuManager->autoAssignRichMenu($userId);
    
    logLineActivity('user_follow', "User {$userId} followed the account");
}

/**
 * จัดการ Unfollow Event
 */
function handleUnfollowEvent($event, $db) {
    $userId = $event['source']['userId'];
    
    // อัพเดทสถานะผู้ใช้
    $db->update(
        "UPDATE line_users SET status = 'inactive', updated_at = NOW() WHERE user_id = ?",
        [$userId]
    );
    
    logLineActivity('user_unfollow', "User {$userId} unfollowed the account");
}

/**
 * จัดการ Postback Event
 */
function handlePostbackEvent($event, $lineAPI, $notification, $db) {
    $userId = $event['source']['userId'];
    $data = $event['postback']['data'];
    
    // แยกข้อมูล Postback
    parse_str($data, $params);
    
    switch ($params['action'] ?? '') {
        case 'register':
            handleRegistration($userId, $lineAPI, $db, $event['replyToken']);
            break;
            
        case 'contact':
            handleContactInfo($userId, $lineAPI, $db, $event['replyToken']);
            break;
            
        case 'info':
            handleDormitoryInfo($userId, $lineAPI, $db, $event['replyToken']);
            break;
            
        case 'rooms':
            handleRoomInquiry($userId, $lineAPI, $db, $event['replyToken']);
            break;
            
        case 'help':
            handleHelp($userId, $lineAPI, $db, $event['replyToken']);
            break;
            
        case 'confirm_maintenance':
            confirmMaintenanceRequest($userId, $params, $lineAPI, $notification, $db);
            break;
            
        case 'cancel_maintenance':
            cancelMaintenanceRequest($userId, $params, $lineAPI, $db);
            break;
            
        case 'view_payment':
            viewPaymentDetails($userId, $params, $lineAPI, $db);
            break;
            
        case 'register_step':
            // ดึง session ปัจจุบัน
            $session = $db->selectOne(
                "SELECT * FROM user_sessions WHERE user_id = ? ORDER BY updated_at DESC LIMIT 1",
                [$userId]
            );
            handleRegistrationStep($userId, $params['text'] ?? '', $session, $lineAPI, $db);
            break;
            
        case 'maintenance_type':
            handleMaintenanceTypeSelection($userId, $params, $lineAPI, $db);
            break;
            
        case 'send_notification':
            handleSendNotificationAction($userId, $params, $lineAPI, $notification, $db);
            break;
            
        default:
            logLineActivity('unknown_postback', "Unknown postback action: {$data}", 'warning');
    }
}

/**
 * จัดการ Join Event (เมื่อเข้าร่วมกลุ่ม)
 */
function handleJoinEvent($event, $lineAPI, $richMenuManager, $db) {
    $groupId = $event['source']['groupId'] ?? $event['source']['roomId'] ?? null;
    
    if ($groupId) {
        $message = [
            'type' => 'text',
            'text' => 'สวัสดีครับ! 👋\n\nขอบคุณที่เชิญ Bot เข้าร่วมกลุ่ม\nผมพร้อมช่วยเหลือเรื่องการจัดการหอพักครับ\n\nพิมพ์ "ช่วยเหลือ" เพื่อดูคำสั่งที่ใช้ได้'
        ];
        
        $lineAPI->replyMessage($event['replyToken'], $message);
        
        logLineActivity('group_join', "Bot joined group/room: {$groupId}");
    }
}

/**
 * จัดการบทสนทนา
 */
function handleConversation($userId, $text, $user, $lineAPI, $db) {
    // ตรวจสอบ Session ปัจจุบัน
    $session = $db->selectOne(
        "SELECT * FROM user_sessions WHERE user_id = ? ORDER BY updated_at DESC LIMIT 1",
        [$userId]
    );
    
    if ($session) {
        switch ($session['session_type']) {
            case 'maintenance_request':
                handleMaintenanceRequestStep($userId, $text, $session, $lineAPI, $db);
                break;
                
            case 'registering':
                handleRegistrationStep($userId, $text, $session, $lineAPI, $db);
                break;
                
            case 'general_notification':
                handleGeneralNotificationMessage($userId, $text, $session, $lineAPI, $db);
                break;
                
            default:
                sendDefaultResponse($userId, $text, $lineAPI);
        }
    } else {
        sendDefaultResponse($userId, $text, $lineAPI);
    }
}

/**
 * ส่งการตอบกลับเริ่มต้น
 */
function sendDefaultResponse($userId, $text, $lineAPI) {
    $message = [
        'type' => 'text',
        'text' => "ขออภัย ผมไม่เข้าใจคำสั่ง \"{$text}\" 😅\n\nกรุณาใช้เมนูด้านล่าง หรือพิมพ์ \"ช่วยเหลือ\" เพื่อดูคำสั่งที่ใช้ได้"
    ];
    
    $lineAPI->pushMessage($userId, $message);
}

/**
 * ดึงข้อมูลผู้ใช้
 */
function getUserInfo($userId, $db) {
    return $db->selectOne(
        "SELECT u.*, t.id as tenant_id, CONCAT(t.first_name, ' ', t.last_name) as tenant_name, t.room_id 
         FROM line_users u 
         LEFT JOIN tenants t ON u.tenant_id = t.id 
         WHERE u.user_id = ?",
        [$userId]
    );
}

/**
 * สร้างข้อความต้อนรับ
 */
function createWelcomeMessage($displayName) {
    return [
        'type' => 'flex',
        'altText' => 'ยินดีต้อนรับ',
        'contents' => [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '🏠 ยินดีต้อนรับ',
                        'weight' => 'bold',
                        'color' => '#FFFFFF',
                        'size' => 'lg'
                    ]
                ],
                'backgroundColor' => '#4ECDC4',
                'paddingAll' => '15px'
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => "สวัสดี คุณ{$displayName}",
                        'weight' => 'bold',
                        'size' => 'md'
                    ],
                    [
                        'type' => 'text',
                        'text' => 'ยินดีต้อนรับสู่ระบบจัดการหอพัก',
                        'size' => 'sm',
                        'color' => '#666666',
                        'margin' => 'sm'
                    ],
                    [
                        'type' => 'separator',
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'text',
                        'text' => 'คุณสามารถใช้งานได้ดังนี้:',
                        'size' => 'sm',
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'text',
                        'text' => '• ตรวจสอบค่าใช้จ่าย\n• แจ้งซ่อมอุปกรณ์\n• ดูข้อมูลห้องพัก\n• ติดต่อผู้ดูแล',
                        'size' => 'sm',
                        'color' => '#666666',
                        'margin' => 'sm'
                    ]
                ],
                'paddingAll' => '15px'
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'button',
                        'style' => 'primary',
                        'height' => 'sm',
                        'action' => [
                            'type' => 'message',
                            'label' => 'เริ่มใช้งาน',
                            'text' => 'ลงทะเบียน'
                        ],
                        'color' => '#4ECDC4'
                    ]
                ],
                'paddingAll' => '15px'
            ]
        ]
    ];
}

/**
 * บันทึก Event Log
 */
function logEvent($event) {
    $logData = [
        'timestamp' => date('Y-m-d H:i:s'),
        'type' => $event['type'],
        'user_id' => $event['source']['userId'] ?? 'unknown',
        'event_data' => $event
    ];
    
    $logFile = __DIR__ . '/../logs/webhook_' . date('Y-m-d') . '.log';
    $logMessage = json_encode($logData) . PHP_EOL;
    
    // สร้างโฟลเดอร์ logs หากไม่มี
    $logDir = dirname($logFile);
    if (!file_exists($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
}

/**
 * ตรวจสอบ Signature
 */
function verifySignature($body, $signature) {
    $hash = hash_hmac('sha256', $body, LINE_CHANNEL_SECRET, true);
    $expected = base64_encode($hash);
    return hash_equals($expected, $signature);
}


?>