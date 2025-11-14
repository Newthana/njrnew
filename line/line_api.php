<?php
/**
 * LINE API Class
 * คลาสสำหรับจัดการ LINE Official Account API
 */

// กำหนด constant สำหรับการเข้าถึงระบบ
if (!defined('SYSTEM_ACCESS')) {
    define('SYSTEM_ACCESS', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../config/database.php';

class LineAPI {
    private $channelAccessToken;
    private $channelSecret;
    private $db;
    
    public function __construct() {
        $this->channelAccessToken = LINE_CHANNEL_ACCESS_TOKEN;
        $this->channelSecret = LINE_CHANNEL_SECRET;
        $this->db = Database::getInstance();
    }
    
    /**
     * ส่งข้อความตอบกลับ (Reply Message)
     */
    public function replyMessage($replyToken, $messages) {
        if (!is_array($messages)) {
            $messages = [$messages];
        }
        
        $data = [
            'replyToken' => $replyToken,
            'messages' => $messages
        ];
        
        return $this->sendRequest(LINE_REPLY_URL, $data);
    }
    
    /**
     * ส่งข้อความแจ้งเตือน (Push Message)
     */
    public function pushMessage($userId, $messages) {
        if (!is_array($messages)) {
            $messages = [$messages];
        }
        
        $data = [
            'to' => $userId,
            'messages' => $messages
        ];
        
        return $this->sendRequest(LINE_PUSH_URL, $data);
    }
    
    /**
     * ส่งข้อความข้อความธรรมดา
     */
    public function createTextMessage($text) {
        return [
            'type' => 'text',
            'text' => $text
        ];
    }
    
    /**
     * ส่งข้อความ Flex Message
     */
    public function createFlexMessage($altText, $contents) {
        return [
            'type' => 'flex',
            'altText' => $altText,
            'contents' => $contents
        ];
    }
    
    /**
     * สร้าง Quick Reply
     */
    public function createQuickReply($items) {
        return [
            'items' => $items
        ];
    }
    
    /**
     * สร้าง Quick Reply Item
     */
    public function createQuickReplyItem($label, $text) {
        return [
            'type' => 'action',
            'action' => [
                'type' => 'message',
                'label' => $label,
                'text' => $text
            ]
        ];
    }
    
    /**
     * ดึงข้อมูลโปรไฟล์ผู้ใช้
     */
    public function getUserProfile($userId) {
        $url = LINE_PROFILE_URL . $userId;
        return $this->sendRequest($url, null, 'GET');
    }
    
    /**
     * สร้าง Rich Menu
     */
    public function createRichMenu($richMenuData) {
        return $this->sendRequest(LINE_RICHMENU_URL, $richMenuData);
    }
    
    /**
     * ลิงก์ Rich Menu กับผู้ใช้
     */
    public function linkRichMenuToUser($userId, $richMenuId) {
        $url = LINE_RICHMENU_URL . '/' . $richMenuId . '/user/' . $userId;
        return $this->sendRequest($url, null, 'POST');
    }
    
    /**
     * ส่ง HTTP Request ไปยัง LINE API
     */
    private function sendRequest($url, $data = null, $method = 'POST') {
        $headers = getLineHeaders();
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        if ($method === 'POST' && $data) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        // Debug: บันทึกข้อมูลที่ส่ง
        if ($data) {
            error_log('LINE API Request Data: ' . json_encode($data, JSON_PRETTY_PRINT));
        }
        
        // บันทึก Log
        $logData = [
            'url' => $url,
            'method' => $method,
            'data' => $data,
            'response' => $response,
            'http_code' => $httpCode,
            'error' => $error
        ];
        
        if ($httpCode >= 400 || $error) {
            logLineActivity('API Error: ' . json_encode($logData), 'ERROR');
        } else {
            logLineActivity('API Success: ' . $url . ' (HTTP ' . $httpCode . ')');
        }
        
        return [
            'success' => ($httpCode >= 200 && $httpCode < 300),
            'http_code' => $httpCode,
            'response' => json_decode($response, true),
            'error' => $error
        ];
    }
    
    /**
     * สร้าง Rich Menu สำหรับผู้ใช้ที่ยังไม่ลงทะเบียน
     */
    public function createGuestRichMenu() {
        return [
            'size' => [
                'width' => 2500,
                'height' => 1686
            ],
            'selected' => false,
            'name' => 'Guest Menu',
            'chatBarText' => 'เมนู',
            'areas' => [
                [
                    'bounds' => [
                        'x' => 0,
                        'y' => 0,
                        'width' => 1250,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => '/register'
                    ]
                ],
                [
                    'bounds' => [
                        'x' => 1250,
                        'y' => 0,
                        'width' => 1250,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ช่วยเหลือ'
                    ]
                ],
                [
                    'bounds' => [
                        'x' => 0,
                        'y' => 843,
                        'width' => 2500,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ติดต่อ'
                    ]
                ]
            ]
        ];
    }

    /**
     * สร้าง Rich Menu สำหรับผู้ใช้ที่ลงทะเบียนแล้ว
     */
    public function createMemberRichMenu() {
        return [
            'size' => [
                'width' => 2500,
                'height' => 1686
            ],
            'selected' => false,
            'name' => 'Member Menu',
            'chatBarText' => 'เมนู',
            'areas' => [
                [
                    'bounds' => [
                        'x' => 0,
                        'y' => 0,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ค่าใช้จ่าย'
                    ]
                ],
                [
                    'bounds' => [
                        'x' => 833,
                        'y' => 0,
                        'width' => 834,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'แจ้งซ่อม'
                    ]
                ],
                [
                    'bounds' => [
                        'x' => 1667,
                        'y' => 0,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ข้อมูลห้อง'
                    ]
                ],
                [
                    'bounds' => [
                        'x' => 0,
                        'y' => 843,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ติดต่อ'
                    ]
                ],
                [
                    'bounds' => [
                        'x' => 833,
                        'y' => 843,
                        'width' => 834,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => '/status'
                    ]
                ],
                [
                    'bounds' => [
                        'x' => 1667,
                        'y' => 843,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ช่วยเหลือ'
                    ]
                ]
            ]
        ];
    }

    /**
     * สร้างเมนูหลักสำหรับผู้เช่า (Flex Message)
     */
    public function createMainMenuFlex($tenant = null) {
        return [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => 'เมนูหลัก',
                        'weight' => 'bold',
                        'size' => 'xl',
                        'color' => '#ffffff'
                    ]
                ],
                'backgroundColor' => '#3498db',
                'paddingAll' => '20px'
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'button',
                        'action' => [
                            'type' => 'message',
                            'label' => '💰 ตรวจสอบค่าใช้จ่าย',
                            'text' => 'ค่าใช้จ่าย'
                        ],
                        'style' => 'primary',
                        'margin' => 'sm'
                    ],
                    [
                        'type' => 'button',
                        'action' => [
                            'type' => 'message',
                            'label' => '🔧 แจ้งซ่อม',
                            'text' => 'แจ้งซ่อม'
                        ],
                        'style' => 'secondary',
                        'margin' => 'sm'
                    ],
                    [
                        'type' => 'button',
                        'action' => [
                            'type' => 'message',
                            'label' => '🏠 ข้อมูลห้องพัก',
                            'text' => 'ข้อมูลห้อง'
                        ],
                        'style' => 'secondary',
                        'margin' => 'sm'
                    ],
                    [
                        'type' => 'button',
                        'action' => [
                            'type' => 'message',
                            'label' => '📞 ติดต่อเจ้าของหอพัก',
                            'text' => 'ติดต่อ'
                        ],
                        'style' => 'secondary',
                        'margin' => 'sm'
                    ]
                ],
                'spacing' => 'sm',
                'paddingAll' => '20px'
            ]
        ];
    }
    
    /**
     * สร้าง Flex Message สำหรับแสดงค่าใช้จ่าย
     */
    public function createBillFlex($billData) {
        $statusColor = $billData['status'] === 'paid' ? '#27ae60' : '#e74c3c';
        $statusText = $billData['status'] === 'paid' ? 'ชำระแล้ว' : 'ยังไม่ชำระ';
        
        return [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => 'ใบแจ้งหนี้ประจำเดือน',
                        'weight' => 'bold',
                        'size' => 'xl',
                        'color' => '#ffffff'
                    ],
                    [
                        'type' => 'text',
                        'text' => $billData['month_year'],
                        'color' => '#ffffff',
                        'margin' => 'sm'
                    ]
                ],
                'backgroundColor' => '#3498db',
                'paddingAll' => '20px'
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'box',
                        'layout' => 'horizontal',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'ห้อง:',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => $billData['room_number'],
                                'flex' => 2,
                                'weight' => 'bold'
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
                                'text' => 'ค่าห้อง:',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => number_format($billData['room_rent']) . ' บาท',
                                'flex' => 2,
                                'align' => 'end'
                            ]
                        ],
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'horizontal',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'ค่าไฟ:',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => number_format($billData['electric_cost']) . ' บาท',
                                'flex' => 2,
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
                                'text' => 'ค่าน้ำ:',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => number_format($billData['water_cost']) . ' บาท',
                                'flex' => 2,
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
                                'text' => 'รวมทั้งสิ้น:',
                                'flex' => 1,
                                'weight' => 'bold',
                                'size' => 'lg'
                            ],
                            [
                                'type' => 'text',
                                'text' => number_format($billData['total_amount']) . ' บาท',
                                'flex' => 2,
                                'weight' => 'bold',
                                'size' => 'lg',
                                'align' => 'end',
                                'color' => '#e74c3c'
                            ]
                        ],
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'horizontal',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'สถานะ:',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => $statusText,
                                'flex' => 2,
                                'weight' => 'bold',
                                'align' => 'end',
                                'color' => $statusColor
                            ]
                        ],
                        'margin' => 'md'
                    ]
                ],
                'paddingAll' => '20px'
            ]
        ];
    }
    
    /**
     * บันทึกข้อมูลผู้ใช้ LINE
     */
    public function saveLineUser($userId, $displayName, $pictureUrl = null) {
        try {
            $stmt = $this->db->getConnection()->prepare("
                INSERT INTO line_users (line_user_id, display_name, picture_url, created_at) 
                VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                display_name = VALUES(display_name),
                picture_url = VALUES(picture_url),
                updated_at = NOW()
            ");
            
            return $stmt->execute([$userId, $displayName, $pictureUrl]);
        } catch (Exception $e) {
            logLineActivity('Error saving LINE user: ' . $e->getMessage(), 'ERROR');
            return false;
        }
    }
    
    /**
     * ดึงข้อมูลผู้เช่าจาก LINE User ID
     */
    public function getTenantByLineId($lineUserId) {
        try {
            $stmt = $this->db->getConnection()->prepare("
                SELECT t.*, r.room_number, lu.display_name
                FROM tenants t
                JOIN rooms r ON t.room_id = r.id
                JOIN line_users lu ON t.id = lu.tenant_id
                WHERE lu.line_user_id = ? AND t.status = 'active'
            ");
            
            $stmt->execute([$lineUserId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            logLineActivity('Error getting tenant by LINE ID: ' . $e->getMessage(), 'ERROR');
            return false;
        }
    }
    
    /**
     * ดึงใบแจ้งหนี้ล่าสุดของผู้เช่า
     */
    public function getLatestBill($tenantId) {
        try {
            $stmt = $this->db->getConnection()->prepare("
                SELECT b.*, r.room_number,
                       CONCAT(b.bill_month, '/', b.bill_year) as month_year
                FROM bills b
                JOIN tenants t ON b.tenant_id = t.id
                JOIN rooms r ON t.room_id = r.id
                WHERE b.tenant_id = ?
                ORDER BY b.bill_year DESC, b.bill_month DESC
                LIMIT 1
            ");
            
            $stmt->execute([$tenantId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Debug log
            error_log("getLatestBill for tenant {$tenantId}: " . ($result ? 'Found' : 'Not found'));
            if ($result) {
                error_log("Bill details: " . print_r($result, true));
            }
            
            return $result;
        } catch (Exception $e) {
            logLineActivity('Error getting latest bill: ' . $e->getMessage(), 'ERROR');
            return false;
        }
    }
    
    /**
     * บันทึกคำร้องซ่อม
     */
    public function saveMaintenanceRequest($tenantId, $description, $priority = 'medium') {
        try {
            $stmt = $this->db->getConnection()->prepare("
                INSERT INTO maintenance_requests 
                (tenant_id, description, priority, status, created_at) 
                VALUES (?, ?, ?, 'pending', NOW())
            ");
            
            return $stmt->execute([$tenantId, $description, $priority]);
        } catch (Exception $e) {
            logLineActivity('Error saving maintenance request: ' . $e->getMessage(), 'ERROR');
            return false;
        }
    }

    /**
     * สร้าง Flex Message สำหรับการลงทะเบียน
     */
    public function createRegistrationFlex() {
        return [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '🏠 ลงทะเบียนเข้าใช้งาน',
                        'weight' => 'bold',
                        'size' => 'xl',
                        'color' => '#ffffff'
                    ]
                ],
                'backgroundColor' => '#e74c3c',
                'paddingAll' => '20px'
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => 'ยินดีต้อนรับสู่ระบบหอพัก!',
                        'weight' => 'bold',
                        'size' => 'lg',
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'text',
                        'text' => 'กรุณาลงทะเบียนด้วยหมายเลขห้องของคุณเพื่อเข้าใช้งานระบบ',
                        'wrap' => true,
                        'margin' => 'md',
                        'color' => '#666666'
                    ],
                    [
                        'type' => 'separator',
                        'margin' => 'xl'
                    ],
                    [
                        'type' => 'text',
                        'text' => 'วิธีการลงทะเบียน:',
                        'weight' => 'bold',
                        'margin' => 'xl'
                    ],
                    [
                        'type' => 'text',
                        'text' => '1. พิมพ์ "/register หมายเลขห้อง"\n2. ตัวอย่าง: /register 101',
                        'wrap' => true,
                        'margin' => 'md',
                        'color' => '#666666'
                    ]
                ],
                'spacing' => 'sm',
                'paddingAll' => '20px'
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'button',
                        'action' => [
                            'type' => 'message',
                            'label' => '📝 ลงทะเบียน',
                            'text' => '/register'
                        ],
                        'style' => 'primary'
                    ],
                    [
                        'type' => 'button',
                        'action' => [
                            'type' => 'message',
                            'label' => '❓ ช่วยเหลือ',
                            'text' => 'ช่วยเหลือ'
                        ],
                        'style' => 'secondary',
                        'margin' => 'sm'
                    ]
                ],
                'spacing' => 'sm',
                'paddingAll' => '20px'
            ]
        ];
    }

    /**
     * สร้าง Flex Message สำหรับแสดงข้อมูลห้องพัก
     */
    public function createRoomInfoFlex($tenant) {
        return [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '🏠 ข้อมูลห้องพัก',
                        'weight' => 'bold',
                        'size' => 'xl',
                        'color' => '#ffffff'
                    ]
                ],
                'backgroundColor' => '#27ae60',
                'paddingAll' => '20px'
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'box',
                        'layout' => 'horizontal',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'ห้อง:',
                                'flex' => 1,
                                'weight' => 'bold'
                            ],
                            [
                                'type' => 'text',
                                'text' => $tenant['room_number'],
                                'flex' => 2,
                                'size' => 'lg',
                                'color' => '#3498db'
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
                                'text' => 'ชื่อ:',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => $tenant['first_name'] . ' ' . $tenant['last_name'],
                                'flex' => 2
                            ]
                        ],
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'horizontal',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'ประเภทห้อง:',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => $tenant['room_type'] ?? 'ไม่ระบุ',
                                'flex' => 2
                            ]
                        ],
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'horizontal',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'เบอร์โทร:',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => $tenant['phone'] ?? 'ไม่ระบุ',
                                'flex' => 2
                            ]
                        ],
                        'margin' => 'md'
                    ]
                ],
                'spacing' => 'sm',
                'paddingAll' => '20px'
            ]
        ];
    }

    /**
     * ลบ Rich Menu
     */
    public function deleteRichMenu($richMenuId) {
        $url = LINE_RICHMENU_URL . '/' . $richMenuId;
        return $this->sendRequest($url, null, 'DELETE');
    }
    
    /**
     * ดึงรายการ Rich Menu ทั้งหมด
     */
    public function getRichMenuList() {
        $url = LINE_RICHMENU_URL . '/list';
        return $this->sendRequest($url, null, 'GET');
    }

    /**
     * จัดการ Rich Menu ตามสถานะผู้ใช้
     */
    public function manageUserRichMenu($userId, $isRegistered = false) {
        require_once __DIR__ . '/rich_menu.php';
        $richMenuManager = new RichMenuManager();
        return $richMenuManager->autoAssignRichMenu($userId);
    }
}
?>