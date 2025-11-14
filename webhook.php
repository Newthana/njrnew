<?php
/**
 * LINE Webhook Handler สำหรับระบบจัดการหอพัก
 * รับและประมวลผลข้อความจาก LINE Official Account
 */

// ป้องกันการเข้าถึงไฟล์โดยตรง
define('SYSTEM_ACCESS', true);

// โหลดไฟล์ที่จำเป็น
require_once 'includes/init.php';
require_once 'line/config.php';
require_once 'line/line_api.php';

// ตั้งค่า header สำหรับ JSON response
header('Content-Type: application/json; charset=utf-8');

// ตรวจสอบ HTTP Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// รับข้อมูลจาก LINE
$input = file_get_contents('php://input');
$events = json_decode($input, true);

// ตรวจสอบ Signature
$signature = $_SERVER['HTTP_X_LINE_SIGNATURE'] ?? '';
if (!verifySignature($input, $signature)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid signature']);
    logLineActivity('webhook', 'Invalid signature received', 'error');
    exit;
}

// ตรวจสอบรูปแบบข้อมูล
if (!isset($events['events']) || !is_array($events['events'])) {
    http_response_code(200);
    echo json_encode(['status' => 'ok']);
    exit;
}

// สร้าง instance ของ LineAPI
try {
    $lineAPI = new LineAPI();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'System error']);
    logLineActivity('webhook', 'Failed to initialize LineAPI: ' . $e->getMessage(), 'error');
    exit;
}

// ประมวลผลแต่ละ event
foreach ($events['events'] as $event) {
    try {
        processEvent($lineAPI, $event);
    } catch (Exception $e) {
        logLineActivity('webhook', 'Error processing event: ' . $e->getMessage(), 'error');
        continue;
    }
}

// ส่ง response กลับ
http_response_code(200);
echo json_encode(['status' => 'ok']);

/**
 * ประมวลผล Event จาก LINE
 */
function processEvent($lineAPI, $event) {
    $eventType = $event['type'] ?? '';
    $userId = $event['source']['userId'] ?? '';
    
    if (empty($userId)) {
        return;
    }
    
    switch ($eventType) {
        case 'message':
            handleMessage($lineAPI, $event);
            break;
            
        case 'follow':
            handleFollow($lineAPI, $event);
            break;
            
        case 'unfollow':
            handleUnfollow($lineAPI, $event);
            break;
            
        case 'postback':
            handlePostback($lineAPI, $event);
            break;
            
        default:
            logLineActivity('webhook', "Unknown event type: {$eventType}", 'info');
            break;
    }
}

/**
 * จัดการข้อความ
 */
function handleMessage($lineAPI, $event) {
    $userId = $event['source']['userId'];
    $messageType = $event['message']['type'] ?? '';
    
    if ($messageType !== 'text') {
        $lineAPI->replyMessage($event['replyToken'], [
            'type' => 'text',
            'text' => 'ขออภัย ระบบรองรับเฉพาะข้อความตัวอักษรเท่านั้น'
        ]);
        return;
    }
    
    $text = trim($event['message']['text'] ?? '');
    
    // บันทึกข้อความ
    logLineActivity('message', "User {$userId}: {$text}", 'info');
    
    // ประมวลผลคำสั่ง
    processCommand($lineAPI, $event, $text);
}

/**
 * ประมวลผลคำสั่ง
 */
function processCommand($lineAPI, $event, $text) {
    $userId = $event['source']['userId'];
    $replyToken = $event['replyToken'];
    
    // แปลงข้อความเป็นตัวพิมพ์เล็ก
    $command = strtolower($text);
    
    // คำสั่งพื้นฐาน
    switch ($command) {
        case 'เมนู':
        case 'menu':
        case 'หน้าหลัก':
            $lineAPI->replyMessage($replyToken, $lineAPI->createMainMenuFlex());
            break;
            
        case 'ค่าใช้จ่าย':
        case 'บิล':
        case 'bill':
            handleBillInquiry($lineAPI, $replyToken, $userId);
            break;
            
        case 'แจ้งซ่อม':
        case 'ซ่อม':
        case 'maintenance':
            handleMaintenanceStart($lineAPI, $replyToken, $userId);
            break;
            
        case 'ติดต่อ':
        case 'contact':
            handleContact($lineAPI, $replyToken);
            break;
            
        case 'ช่วยเหลือ':
        case 'help':
            handleHelp($lineAPI, $replyToken);
            break;
            
        case 'ตรวจสอบสถานะ':
        case 'สถานะ':
        case 'status':
            handleStatus($lineAPI, $replyToken, $userId);
            break;
            
        default:
            // ตรวจสอบว่าเป็นการแจ้งซ่อมหรือไม่
            if (strpos($command, 'แจ้งซ่อม:') === 0) {
                handleMaintenanceReport($lineAPI, $replyToken, $userId, substr($text, 8));
            } else {
                handleUnknownCommand($lineAPI, $replyToken, $text);
            }
            break;
    }
}

/**
 * จัดการการ Follow
 */
function handleFollow($lineAPI, $event) {
    $userId = $event['source']['userId'];
    
    // ดึงข้อมูลผู้ใช้จาก LINE
    $profile = $lineAPI->getUserProfile($userId);
    
    if ($profile) {
        // บันทึกข้อมูลผู้ใช้
        $lineAPI->saveLineUser(
            $userId, 
            $profile['displayName'] ?? 'Unknown',
            $profile['pictureUrl'] ?? null
        );
        
        // ส่งข้อความต้อนรับ
        $welcomeMessage = [
            'type' => 'text',
            'text' => "สวัสดี {$profile['displayName']}! 👋\n\nยินดีต้อนรับสู่ระบบจัดการหอพัก\n\nคุณสามารถใช้คำสั่งต่อไปนี้:\n• พิมพ์ 'เมนู' เพื่อดูเมนูหลัก\n• พิมพ์ 'ค่าใช้จ่าย' เพื่อดูบิล\n• พิมพ์ 'แจ้งซ่อม' เพื่อแจ้งปัญหา\n• พิมพ์ 'ช่วยเหลือ' เพื่อดูคำแนะนำ"
        ];
        
        $lineAPI->replyMessage($event['replyToken'], $welcomeMessage);
        
        logLineActivity('follow', "New follower: {$userId} ({$profile['displayName']})", 'info');
    }
}

/**
 * จัดการการ Unfollow
 */
function handleUnfollow($lineAPI, $event) {
    $userId = $event['source']['userId'];
    logLineActivity('unfollow', "User unfollowed: {$userId}", 'info');
}

/**
 * จัดการ Postback
 */
function handlePostback($lineAPI, $event) {
    $userId = $event['source']['userId'];
    $data = $event['postback']['data'] ?? '';
    $replyToken = $event['replyToken'];
    
    // แยกข้อมูล postback
    parse_str($data, $params);
    $action = $params['action'] ?? '';
    
    switch ($action) {
        case 'view_bill':
            handleBillInquiry($lineAPI, $replyToken, $userId);
            break;
            
        case 'maintenance':
            handleMaintenanceStart($lineAPI, $replyToken, $userId);
            break;
            
        case 'contact':
            handleContact($lineAPI, $replyToken);
            break;
            
        default:
            $lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => 'ขออภัย ไม่สามารถประมวลผลคำสั่งนี้ได้'
            ]);
            break;
    }
}

/**
 * จัดการคำถามเกี่ยวกับค่าใช้จ่าย
 */
function handleBillInquiry($lineAPI, $replyToken, $userId) {
    // ค้นหาข้อมูลผู้เช่า
    $tenant = $lineAPI->getTenantByLineId($userId);
    
    if (!$tenant) {
        $lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => 'ขออภัย ไม่พบข้อมูลของคุณในระบบ\nกรุณาติดต่อเจ้าของหอพักเพื่อลงทะเบียน LINE ID ของคุณ'
        ]);
        return;
    }
    
    // ดึงข้อมูลบิลล่าสุด
    $bill = $lineAPI->getLatestBill($tenant['id']);
    
    if (!$bill) {
        $lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => "สวัสดี {$tenant['first_name']} {$tenant['last_name']}\nห้อง {$tenant['room_number']}\n\nยังไม่มีข้อมูลค่าใช้จ่ายในระบบ"
        ]);
        return;
    }
    
    // สร้าง Flex Message แสดงบิล
    $flexMessage = $lineAPI->createBillFlex($tenant, $bill);
    $lineAPI->replyMessage($replyToken, $flexMessage);
}

/**
 * เริ่มต้นการแจ้งซ่อม
 */
function handleMaintenanceStart($lineAPI, $replyToken, $userId) {
    $tenant = $lineAPI->getTenantByLineId($userId);
    
    if (!$tenant) {
        $lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => 'ขออภัย ไม่พบข้อมูลของคุณในระบบ\nกรุณาติดต่อเจ้าของหอพักเพื่อลงทะเบียน LINE ID ของคุณ'
        ]);
        return;
    }
    
    $lineAPI->replyMessage($replyToken, [
        'type' => 'text',
        'text' => "กรุณาระบุรายละเอียดการแจ้งซ่อม\nโดยพิมพ์ในรูปแบบ:\n\nแจ้งซ่อม: [รายละเอียด]\n\nตัวอย่าง:\nแจ้งซ่อม: ก๊อกน้ำในห้องน้ำรั่ว"
    ]);
}

/**
 * บันทึกการแจ้งซ่อม
 */
function handleMaintenanceReport($lineAPI, $replyToken, $userId, $description) {
    $tenant = $lineAPI->getTenantByLineId($userId);
    
    if (!$tenant) {
        $lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => 'ขออภัย ไม่พบข้อมูลของคุณในระบบ'
        ]);
        return;
    }
    
    $description = trim($description);
    if (empty($description)) {
        $lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => 'กรุณาระบุรายละเอียดการแจ้งซ่อม'
        ]);
        return;
    }
    
    // บันทึกการแจ้งซ่อม
    $requestId = $lineAPI->saveMaintenanceRequest($tenant['id'], $description);
    
    if ($requestId) {
        $lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => "✅ บันทึกการแจ้งซ่อมเรียบร้อยแล้ว\n\nหมายเลขคำขอ: #{$requestId}\nห้อง: {$tenant['room_number']}\nรายละเอียด: {$description}\n\nเจ้าหน้าที่จะติดต่อกลับโดยเร็วที่สุด"
        ]);
        
        // แจ้งเตือนไปยังแอดมิน (ถ้ามี)
        notifyAdminNewMaintenance($lineAPI, $tenant, $description, $requestId);
    } else {
        $lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => 'ขออภัย เกิดข้อผิดพลาดในการบันทึกข้อมูล\nกรุณาลองใหม่อีกครั้ง'
        ]);
    }
}

/**
 * จัดการคำสั่งตรวจสอบสถานะ
 */
function handleStatus($lineAPI, $replyToken, $userId) {
    require_once 'line/commands.php';
    $commands = new LineCommands();
    $commands->handleCommand($userId, 'สถานะ', $replyToken);
}

/**
 * จัดการข้อมูลติดต่อ
 */
function handleContact($lineAPI, $replyToken) {
    $contactInfo = [
        'type' => 'text',
        'text' => "📞 ข้อมูลติดต่อ\n\n🏢 " . DORM_NAME . "\n📍 " . DORM_ADDRESS . "\n☎️ โทร: " . DORM_PHONE . "\n📧 อีเมล: " . DORM_EMAIL . "\n\n⏰ เวลาทำการ:\nจันทร์-ศุกร์ 8:00-18:00\nเสาร์-อาทิตย์ 9:00-17:00"
    ];
    
    $lineAPI->replyMessage($replyToken, $contactInfo);
}

/**
 * จัดการคำสั่งช่วยเหลือ
 */
function handleHelp($lineAPI, $replyToken) {
    $helpText = [
        'type' => 'text',
        'text' => "🆘 คำสั่งที่ใช้ได้:\n\n📋 เมนู - แสดงเมนูหลัก\n💰 ค่าใช้จ่าย - ดูบิลค่าใช้จ่าย\n🔧 แจ้งซ่อม - แจ้งปัญหาการซ่อมแซม\n📞 ติดต่อ - ข้อมูลติดต่อหอพัก\n❓ ช่วยเหลือ - แสดงคำแนะนำนี้\n\n💡 วิธีใช้:\n• พิมพ์คำสั่งที่ต้องการ\n• หรือกดปุ่มในเมนู\n\nหากมีปัญหาการใช้งาน\nกรุณาติดต่อเจ้าหน้าที่"
    ];
    
    $lineAPI->replyMessage($replyToken, $helpText);
}

/**
 * จัดการคำสั่งที่ไม่รู้จัก
 */
function handleUnknownCommand($lineAPI, $replyToken, $text) {
    $response = [
        'type' => 'text',
        'text' => "ขออภัย ไม่เข้าใจคำสั่ง '{$text}'\n\nพิมพ์ 'เมนู' เพื่อดูคำสั่งที่ใช้ได้\nหรือพิมพ์ 'ช่วยเหลือ' เพื่อดูคำแนะนำ"
    ];
    
    $lineAPI->replyMessage($replyToken, $response);
}

/**
 * แจ้งเตือนแอดมินเมื่อมีการแจ้งซ่อมใหม่
 */
function notifyAdminNewMaintenance($lineAPI, $tenant, $description, $requestId) {
    // ดึงรายการ LINE ID ของแอดมิน
    $db = Database::getInstance();
    $admins = $db->select(
        "SELECT line_user_id FROM line_users lu 
         JOIN users u ON lu.line_user_id = u.line_user_id 
         WHERE u.role = 'admin' AND lu.line_user_id IS NOT NULL"
    );
    
    if ($admins) {
        $message = [
            'type' => 'text',
            'text' => "🔧 การแจ้งซ่อมใหม่\n\nหมายเลข: #{$requestId}\nห้อง: {$tenant['room_number']}\nผู้แจ้ง: {$tenant['first_name']} {$tenant['last_name']}\nรายละเอียด: {$description}\n\nเวลา: " . date('d/m/Y H:i')
        ];
        
        foreach ($admins as $admin) {
            $lineAPI->pushMessage($admin['line_user_id'], $message);
        }
    }
}

?>