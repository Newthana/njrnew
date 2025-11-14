# คู่มือการใช้งาน LINE Official Account API

## ภาพรวม
คู่มือนี้จะแนะนำการตั้งค่าและใช้งาน LINE Official Account API สำหรับระบบจัดการหอพัก เพื่อให้ผู้เช่าสามารถตรวจสอบข้อมูล รับแจ้งเตือน และแจ้งปัญหาผ่าน LINE ได้

## ขั้นตอนการตั้งค่า LINE Official Account

### 1. สร้าง LINE Official Account
1. เข้าไปที่ [LINE Official Account Manager](https://manager.line.biz/)
2. เข้าสู่ระบบด้วยบัญชี LINE ของคุณ
3. คลิก "สร้างบัญชี" และกรอกข้อมูลหอพัก
4. เลือกประเภทบัญชี (แนะนำ: บัญชีธุรกิจ)
5. ยืนยันการสร้างบัญชี

### 2. ตั้งค่า LINE Developers Console
1. เข้าไปที่ [LINE Developers Console](https://developers.line.biz/)
2. เข้าสู่ระบบด้วยบัญชีเดียวกับ Official Account
3. สร้าง Provider ใหม่ (ถ้ายังไม่มี)
4. สร้าง Channel ประเภท "Messaging API"
5. กรอกข้อมูล Channel:
   - Channel name: ชื่อระบบจัดการหอพัก
   - Channel description: คำอธิบายระบบ
   - Category: Real Estate  
   - Subcategory: Property Management

### 3. การตั้งค่า Web hook
1. ในหน้า Channel Settings
2. เปิดใช้งาน "Use web hooks"
3. ตั้งค่า Web hook URL: `https://yourdomain.com/webhook.php`
4. เปิดใช้งาน "Redelivery"
5. บันทึกการตั้งค่า

### 4. รับ Channel Access Token และ Channel Secret
1. ในแท็บ "Messaging API"
2. คัดลอก "Channel access token" (long-lived)
3. ในแท็บ "Basic settings"
4. คัดลอก "Channel secret"

## โครงสร้างไฟล์ PHP สำหรับ LINE API

### ไฟล์หลัก
```
line/
├── config.php          # การตั้งค่า LINE API
├── webhook.php         # รับข้อความจาก LINE
├── line_api.php        # คลาสสำหรับเรียกใช้ LINE API
├── message_handler.php # จัดการข้อความและคำสั่ง
└── templates/          # Template ข้อความ
    ├── welcome.php
    ├── bill_info.php
    ├── room_info.php
    └── maintenance.php
```

## ตัวอย่างโค้ด PHP

### 1. ไฟล์ config.php
```php
<?php
// LINE API Configuration
define('LINE_CHANNEL_ACCESS_TOKEN', 'YOUR_CHANNEL_ACCESS_TOKEN');
define('LINE_CHANNEL_SECRET', 'YOUR_CHANNEL_SECRET');
define('LINE_API_URL', 'https://api.line.me/v2/bot/');

// Web hook verification
function verifySignature($body, $signature) {
    $hash = hash_hmac('sha256', $body, LINE_CHANNEL_SECRET, true);
    $expected = base64_encode($hash);
    return hash_equals($expected, $signature);
}
?>
```

### 2. ไฟล์ line_api.php
```php
<?php
class LineAPI {
    private $channelToken;
    private $apiUrl;
    
    public function __construct() {
        $this->channelToken = LINE_CHANNEL_ACCESS_TOKEN;
        $this->apiUrl = LINE_API_URL;
    }
    
    // ส่งข้อความตอบกลับ
    public function replyMessage($replyToken, $messages) {
        $url = $this->apiUrl . 'message/reply';
        $data = [
            'replyToken' => $replyToken,
            'messages' => $messages
        ];
        return $this->sendRequest($url, $data);
    }
    
    // ส่งข้อความแจ้งเตือน
    public function pushMessage($userId, $messages) {
        $url = $this->apiUrl . 'message/push';
        $data = [
            'to' => $userId,
            'messages' => $messages
        ];
        return $this->sendRequest($url, $data);
    }
    
    // ส่งข้อความหลายคน
    public function multicast($userIds, $messages) {
        $url = $this->apiUrl . 'message/multicast';
        $data = [
            'to' => $userIds,
            'messages' => $messages
        ];
        return $this->sendRequest($url, $data);
    }
    
    // ดึงข้อมูลโปรไฟล์ผู้ใช้
    public function getProfile($userId) {
        $url = $this->apiUrl . 'profile/' . $userId;
        return $this->sendGetRequest($url);
    }
    
    private function sendRequest($url, $data) {
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->channelToken
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return ['code' => $httpCode, 'result' => json_decode($result, true)];
    }
    
    private function sendGetRequest($url) {
        $headers = [
            'Authorization: Bearer ' . $this->channelToken
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return ['code' => $httpCode, 'result' => json_decode($result, true)];
    }
}
?>
```

### 3. ไฟล์ webhook.php
```php
<?php
require_once 'config.php';
require_once 'line_api.php';
require_once 'message_handler.php';
require_once '../config/database.php';

// รับข้อมูลจาก LINE
$input = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_LINE_SIGNATURE'] ?? '';

// ตรวจสอบ signature
if (!verifySignature($input, $signature)) {
    http_response_code(400);
    exit('Invalid signature');
}

$data = json_decode($input, true);

// บันทึก log
file_put_contents('webhook.log', date('Y-m-d H:i:s') . " - " . $input . "\n", FILE_APPEND);

// จัดการ events
if (isset($data['events'])) {
    $lineAPI = new LineAPI();
    $messageHandler = new MessageHandler($pdo, $lineAPI);
    
    foreach ($data['events'] as $event) {
        $messageHandler->handleEvent($event);
    }
}

http_response_code(200);
echo 'OK';
?>
```

## ประเภทข้อความที่รองรับ

### 1. ข้อความตัวอักษร (Text Message)
```php
$message = [
    'type' => 'text',
    'text' => 'สวัสดีครับ ยินดีต้อนรับสู่ระบบจัดการหอพัก'
];
```

### 2. Flex Message (สำหรับแสดงข้อมูลใบแจ้งหนี้)
```php
$flexMessage = [
    'type' => 'flex',
    'altText' => 'ใบแจ้งหนี้ประจำเดือน',
    'contents' => [
        'type' => 'bubble',
        'header' => [
            'type' => 'box',
            'layout' => 'vertical',
            'contents' => [
                [
                    'type' => 'text',
                    'text' => 'ใบแจ้งหนี้',
                    'weight' => 'bold',
                    'size' => 'xl',
                    'color' => '#ffffff'
                ]
            ],
            'backgroundColor' => '#007bff'
        ],
        'body' => [
            'type' => 'box',
            'layout' => 'vertical',
            'contents' => [
                [
                    'type' => 'text',
                    'text' => 'ห้อง: 101',
                    'size' => 'md',
                    'weight' => 'bold'
                ],
                [
                    'type' => 'text',
                    'text' => 'เดือน: มกราคม 2024',
                    'size' => 'sm',
                    'color' => '#666666'
                ],
                [
                    'type' => 'separator',
                    'margin' => 'md'
                ],
                [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'box',
                            'layout' => 'horizontal',
                            'contents' => [
                                [
                                    'type' => 'text',
                                    'text' => 'ค่าเช่า',
                                    'flex' => 1
                                ],
                                [
                                    'type' => 'text',
                                    'text' => '3,500 บาท',
                                    'align' => 'end'
                                ]
                            ]
                        ],
                        [
                            'type' => 'box',
                            'layout' => 'horizontal',
                            'contents' => [
                                [
                                    'type' => 'text',
                                    'text' => 'ค่าน้ำ',
                                    'flex' => 1
                                ],
                                [
                                    'type' => 'text',
                                    'text' => '180 บาท',
                                    'align' => 'end'
                                ]
                            ]
                        ],
                        [
                            'type' => 'box',
                            'layout' => 'horizontal',
                            'contents' => [
                                [
                                    'type' => 'text',
                                    'text' => 'ค่าไฟ',
                                    'flex' => 1
                                ],
                                [
                                    'type' => 'text',
                                    'text' => '320 บาท',
                                    'align' => 'end'
                                ]
                            ]
                        ],
                        [
                            'type' => 'separator',
                            'margin' => 'md'
                        ],
                        [
                            'type' => 'box',
                            'layout' => 'horizontal',
                            'contents' => [
                                [
                                    'type' => 'text',
                                    'text' => 'รวมทั้งสิ้น',
                                    'weight' => 'bold',
                                    'flex' => 1
                                ],
                                [
                                    'type' => 'text',
                                    'text' => '4,000 บาท',
                                    'weight' => 'bold',
                                    'align' => 'end',
                                    'color' => '#ff0000'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ]
];
```

### 3. Quick Reply (เมนูตัวเลือก)
```php
$quickReply = [
    'items' => [
        [
            'type' => 'action',
            'action' => [
                'type' => 'message',
                'label' => 'ดูใบแจ้งหนี้',
                'text' => 'bill'
            ]
        ],
        [
            'type' => 'action',
            'action' => [
                'type' => 'message',
                'label' => 'ข้อมูลห้องพัก',
                'text' => 'room'
            ]
        ],
        [
            'type' => 'action',
            'action' => [
                'type' => 'message',
                'label' => 'แจ้งซ่อม',
                'text' => 'maintenance'
            ]
        ]
    ]
];

$message = [
    'type' => 'text',
    'text' => 'เลือกเมนูที่ต้องการ',
    'quickReply' => $quickReply
];
```

## คำสั่งที่รองรับในระบบ

### คำสั่งพื้นฐาน
- `register` - ลงทะเบียนเชื่อมโยงบัญชี
- `bill` - ดูใบแจ้งหนี้ล่าสุด
- `room` - ดูข้อมูลห้องพัก
- `payment` - ดูประวัติการชำระเงิน
- `maintenance` - แจ้งซ่อม
- `help` - ดูคำสั่งทั้งหมด

### คำสั่งสำหรับแจ้งซ่อม
- `แจ้งซ่อม [รายละเอียด]` - แจ้งปัญหาที่ต้องซ่อม
- `สถานะซ่อม` - ดูสถานะการแจ้งซ่อม

## การทดสอบและ Debug

### 1. ทดสอบ Web hook
```bash
# ใช้ ngrok สำหรับทดสอบ local
ngrok http 80

# ตั้งค่า Web hook URL ใน LINE Console
https://your-ngrok-url.ngrok.io/webhook.php
```

### 2. ตรวจสอบ Log
```php
// เพิ่มใน webhook.php
error_log("LINE Web hook: " . $input);

// ดู log ใน error.log หรือ webhook.log
tail -f webhook.log
```

### 3. ทดสอบส่งข้อความ
```php
// ไฟล์ test_send.php
require_once 'line_api.php';

$lineAPI = new LineAPI();
$userId = 'USER_ID_FROM_WEBHOOK';
$message = [
    'type' => 'text',
    'text' => 'ทดสอบส่งข้อความ'
];

$result = $lineAPI->pushMessage($userId, [$message]);
var_dump($result);
```

## ข้อควรระวัง

1. **SSL Certificate**: Web hook URL ต้องใช้ HTTPS
2. **Response Time**: ต้องตอบกลับภายใน 30 วินาที
3. **Rate Limit**: จำกัดการส่งข้อความ 500 ข้อความต่อวินาที
4. **Message Size**: ข้อความไม่เกิน 5,000 ตัวอักษร
5. **Security**: เก็บ Channel Secret อย่างปลอดภัย

## การแจ้งเตือนอัตโนมัติ

### 1. แจ้งเตือนครบกำหนดชำระ
```php
// ไฟล์ cron_bill_reminder.php
// รันทุกวันเวลา 09:00
$sql = "SELECT b.*, t.first_name, t.last_name, lu.line_user_id 
        FROM bills b 
        JOIN tenants t ON b.tenant_id = t.id 
        JOIN line_users lu ON t.id = lu.tenant_id 
        WHERE b.status = 'pending' 
        AND b.due_date = CURDATE() + INTERVAL 1 DAY";

$stmt = $pdo->query($sql);
while ($bill = $stmt->fetch()) {
    $message = [
        'type' => 'text',
        'text' => "แจ้งเตือน: ใบแจ้งหนี้เดือน {$bill['bill_month']} จำนวน {$bill['total_amount']} บาท ครบกำหนดชำระพรุ่งนี้"
    ];
    
    $lineAPI->pushMessage($bill['line_user_id'], [$message]);
}
```

### 2. แจ้งเตือนการชำระเงินสำเร็จ
```php
// เพิ่มใน payment processing
$message = [
    'type' => 'text',
    'text' => "ขอบคุณครับ ได้รับการชำระเงินจำนวน {$amount} บาท เรียบร้อยแล้ว"
];

$lineAPI->pushMessage($lineUserId, [$message]);
```

## สรุป
คู่มือนี้ครอบคลุมการตั้งค่าและใช้งาน LINE Official Account API สำหรับระบบจัดการหอพัก รวมถึงตัวอย่างโค้ดและการใช้งานจริง สามารถนำไปปรับใช้ตามความต้องการของแต่ละหอพักได้