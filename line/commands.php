<?php
/**
 * LINE Commands Handler
 * จัดการคำสั่งต่างๆ จาก LINE Bot
 */

define('SYSTEM_ACCESS', true);
require_once '../includes/init.php';
require_once 'config.php';
require_once 'line_api.php';

class LineCommands {
    private $db;
    private $lineAPI;
    
    public function __construct() {
        $this->db = Database::getInstance();
        $this->lineAPI = new LineAPI();
    }
    
    /**
     * จัดการคำสั่งจากผู้ใช้
     */
    public function handleCommand($userId, $message, $replyToken) {
        $message = trim($message);
        
        // ตรวจสอบว่าเป็นคำสั่งหรือไม่
        if (strpos($message, '/') === 0) {
            return $this->processSlashCommand($userId, $message, $replyToken);
        }
        
        // คำสั่งแบบธรรมดา
        $command = strtolower($message);
        
        switch ($command) {
            case 'เมนู':
            case 'menu':
                return $this->showMainMenu($userId, $replyToken);
                
            case 'ค่าใช้จ่าย':
            case 'บิล':
            case 'bill':
                return $this->showBillInquiry($userId, $replyToken);
                
            case 'แจ้งซ่อม':
            case 'ซ่อม':
            case 'maintenance':
                return $this->showMaintenanceForm($userId, $replyToken);
                
            case 'ติดต่อ':
            case 'contact':
                return $this->showContactInfo($userId, $replyToken);
                
            case 'ช่วยเหลือ':
            case 'help':
                return $this->showHelp($userId, $replyToken);
                
            case 'ข้อมูลห้อง':
            case 'ห้อง':
            case 'room':
                return $this->showRoomInfo($userId, $replyToken);
                
            case 'ตรวจสอบสถานะ':
            case 'สถานะ':
            case 'status':
                return $this->getUserStatus($userId, $replyToken);
                
            case 'แจ้งย้ายออก':
            case 'ย้ายออก':
            case 'moveout':
                return $this->showMoveOutForm($userId, $replyToken);
                
            default:
                return $this->handleUnknownCommand($userId, $message, $replyToken);
        }
    }
    
    /**
     * จัดการคำสั่งแบบ slash command
     */
    private function processSlashCommand($userId, $command, $replyToken) {
        $parts = explode(' ', $command, 2);
        $cmd = strtolower($parts[0]);
        $params = isset($parts[1]) ? $parts[1] : '';
        
        switch ($cmd) {
            case '/bill':
                return $this->getBillDetails($userId, $params, $replyToken);
                
            case '/maintenance':
                return $this->submitMaintenanceRequest($userId, $params, $replyToken);
                
            case '/register':
                return $this->registerUser($userId, $params, $replyToken);
                
            case '/status':
                return $this->getUserStatus($userId, $replyToken);
                
            case '/room':
                return $this->showRoomInfo($userId, $replyToken);
                
            case '/moveout':
                return $this->processMoveOutRequest($userId, $params, $replyToken);
                
            default:
                return $this->showHelp($userId, $replyToken);
        }
    }
    
    /**
     * แสดงเมนูหลัก
     */
    private function showMainMenu($userId, $replyToken) {
        $tenant = $this->getTenantByLineId($userId);
        
        if (!$tenant) {
            return $this->showRegistrationPrompt($userId, $replyToken);
        }
        
        // ตั้งค่า Rich Menu สำหรับสมาชิก (ในกรณีที่ยังไม่ได้ตั้ง)
        $this->lineAPI->manageUserRichMenu($userId, true);
        
        $flexMessage = $this->lineAPI->createMainMenuFlex($tenant);
        
        return $this->lineAPI->replyMessage($replyToken, [
            'type' => 'flex',
            'altText' => 'เมนูหลัก - ระบบจัดการหอพัก',
            'contents' => $flexMessage
        ]);
    }
    
    /**
     * แสดงข้อมูลค่าใช้จ่าย
     */
    private function showBillInquiry($userId, $replyToken) {
        $tenant = $this->getTenantByLineId($userId);
        
        if (!$tenant) {
            return $this->showRegistrationPrompt($userId, $replyToken);
        }
        
        // ดึงบิลล่าสุด
        $latestBill = $this->getLatestBill($tenant['id']);
        
        if (!$latestBill) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '🧾 ไม่พบข้อมูลค่าใช้จ่าย\n\nหากคุณเพิ่งเข้าพัก กรุณารอการออกใบแจ้งหนี้ หรือติดต่อเจ้าหน้าที่'
            ]);
        }
        
        $flexMessage = $this->lineAPI->createBillFlex($latestBill, $tenant);
        
        return $this->lineAPI->replyMessage($replyToken, [
            'type' => 'flex',
            'altText' => 'ใบแจ้งหนี้ค่าใช้จ่าย',
            'contents' => $flexMessage
        ]);
    }
    
    /**
     * แสดงฟอร์มแจ้งซ่อม
     */
    private function showMaintenanceForm($userId, $replyToken) {
        $tenant = $this->getTenantByLineId($userId);
        
        if (!$tenant) {
            return $this->showRegistrationPrompt($userId, $replyToken);
        }
        
        $quickReply = [
            'items' => [
                [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => '🚿 ปัญหาน้ำ',
                        'text' => '/maintenance ปัญหาเกี่ยวกับน้ำ - '
                    ]
                ],
                [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => '⚡ ปัญหาไฟฟ้า',
                        'text' => '/maintenance ปัญหาเกี่ยวกับไฟฟ้า - '
                    ]
                ],
                [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => '🌡️ แอร์',
                        'text' => '/maintenance ปัญหาเครื่องปรับอากาศ - '
                    ]
                ],
                [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => '🚪 ประตู/หน้าต่าง',
                        'text' => '/maintenance ปัญหาประตูหรือหน้าต่าง - '
                    ]
                ],
                [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => '🔧 อื่นๆ',
                        'text' => '/maintenance อื่นๆ - '
                    ]
                ]
            ]
        ];
        
        return $this->lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => '🔧 แจ้งซ่อม\n\nกรุณาเลือกประเภทปัญหา หรือพิมพ์:\n/maintenance [รายละเอียดปัญหา]\n\nตัวอย่าง:\n/maintenance ก๊อกน้ำในห้องน้ำรั่ว',
            'quickReply' => $quickReply
        ]);
    }
    
    /**
     * แสดงข้อมูลติดต่อ
     */
    private function showContactInfo($userId, $replyToken) {
        $contactText = "📞 ข้อมูลติดต่อ\n\n";
        $contactText .= "🏢 " . DORM_NAME . "\n";
        $contactText .= "📍 " . DORM_ADDRESS . "\n";
        $contactText .= "☎️ " . DORM_PHONE . "\n";
        $contactText .= "📧 " . DORM_EMAIL . "\n\n";
        $contactText .= "⏰ เวลาทำการ: 08:00 - 20:00 น.\n";
        $contactText .= "🚨 กรณีฉุกเฉิน: " . DORM_PHONE;
        
        return $this->lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => $contactText
        ]);
    }
    
    /**
     * แสดงคำแนะนำการใช้งาน
     */
    private function showHelp($userId, $replyToken) {
        $helpText = "ℹ️ คำแนะนำการใช้งาน\n\n";
        $helpText .= "📋 คำสั่งพื้นฐาน:\n";
        $helpText .= "• เมนู - แสดงเมนูหลัก\n";
        $helpText .= "• ค่าใช้จ่าย - ดูใบแจ้งหนี้\n";
        $helpText .= "• แจ้งซ่อม - แจ้งปัญหาการซ่อมแซม\n";
        $helpText .= "• ข้อมูลห้อง - ดูข้อมูลห้องพัก\n";
        $helpText .= "• ติดต่อ - ข้อมูลติดต่อหอพัก\n";
        $helpText .= "• ช่วยเหลือ - แสดงคำแนะนำนี้\n\n";
        $helpText .= "⚡ คำสั่งขั้นสูง:\n";
        $helpText .= "• /bill [เดือน] - ดูบิลเดือนที่ระบุ\n";
        $helpText .= "• /maintenance [รายละเอียด] - แจ้งซ่อม\n";
        $helpText .= "• /room - ดูข้อมูลห้องพัก\n";
        $helpText .= "• /status - ตรวจสอบสถานะ\n\n";
        $helpText .= "💡 หากต้องการความช่วยเหลือเพิ่มเติม\nกรุณาติดต่อเจ้าหน้าที่";
        
        return $this->lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => $helpText
        ]);
    }
    
    /**
     * แสดงข้อมูลห้องพัก
     */
    private function showRoomInfo($userId, $replyToken) {
        $tenant = $this->getTenantByLineId($userId);
        
        if (!$tenant) {
            return $this->showRegistrationPrompt($userId, $replyToken);
        }
        
        $flexMessage = $this->lineAPI->createRoomInfoFlex($tenant);
        
        return $this->lineAPI->replyMessage($replyToken, [
            'type' => 'flex',
            'altText' => 'ข้อมูลห้องพัก',
            'contents' => $flexMessage
        ]);
    }
    
    /**
     * ดึงรายละเอียดบิลตามเดือน
     */
    private function getBillDetails($userId, $params, $replyToken) {
        $tenant = $this->getTenantByLineId($userId);
        
        if (!$tenant) {
            return $this->showRegistrationPrompt($userId, $replyToken);
        }
        
        // ถ้าไม่ระบุเดือน ให้แสดงบิลล่าสุด
        if (empty($params)) {
            return $this->showBillInquiry($userId, $replyToken);
        }
        
        // แปลงเดือนที่ระบุ
        $monthYear = $this->parseMonthYear($params);
        
        if (!$monthYear) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ รูปแบบเดือนไม่ถูกต้อง\n\nใช้รูปแบบ: /bill มกราคม หรือ /bill 1/2567'
            ]);
        }
        
        $bill = $this->getBillByMonthYear($tenant['id'], $monthYear['month'], $monthYear['year']);
        
        if (!$bill) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '🧾 ไม่พบข้อมูลค่าใช้จ่ายสำหรับเดือนที่ระบุ'
            ]);
        }
        
        $flexMessage = $this->lineAPI->createBillFlex($bill, $tenant);
        
        return $this->lineAPI->replyMessage($replyToken, [
            'type' => 'flex',
            'altText' => 'ใบแจ้งหนี้ค่าใช้จ่าย',
            'contents' => $flexMessage
        ]);
    }
    
    /**
     * ส่งคำขอแจ้งซ่อม
     */
    private function submitMaintenanceRequest($userId, $description, $replyToken) {
        $tenant = $this->getTenantByLineId($userId);
        
        if (!$tenant) {
            return $this->showRegistrationPrompt($userId, $replyToken);
        }
        
        if (empty($description)) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ กรุณาระบุรายละเอียดปัญหา\n\nตัวอย่าง: /maintenance ก๊อกน้ำในห้องน้ำรั่ว'
            ]);
        }
        
        try {
            // บันทึกคำขอแจ้งซ่อม
            $requestId = $this->saveMaintenanceRequest($tenant['id'], $description);
            
            if ($requestId) {
                // ส่งการแจ้งเตือนไปยัง Admin
                $this->notifyAdminMaintenance($tenant, $description, $requestId);
                
                return $this->lineAPI->replyMessage($replyToken, [
                    'type' => 'text',
                    'text' => "✅ แจ้งซ่อมเรียบร้อย\n\n📋 หมายเลขคำขอ: #{$requestId}\n🏠 ห้อง: {$tenant['room_number']}\n📝 รายละเอียด: {$description}\n\n⏰ เจ้าหน้าที่จะติดต่อกลับภายใน 24 ชั่วโมง"
                ]);
            } else {
                throw new Exception('ไม่สามารถบันทึกคำขอได้');
            }
            
        } catch (Exception $e) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ เกิดข้อผิดพลาดในการแจ้งซ่อม\nกรุณาลองใหม่อีกครั้ง หรือติดต่อเจ้าหน้าที่'
            ]);
        }
    }
    
    /**
     * ลงทะเบียนผู้ใช้
     */
    private function registerUser($userId, $params, $replyToken) {
        if (empty($params)) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '📝 การลงทะเบียน\n\nใช้รูปแบบ: /register [หมายเลขห้อง] [เบอร์โทร]\n\nตัวอย่าง: /register 101 0812345678'
            ]);
        }
        
        $parts = explode(' ', $params);
        if (count($parts) < 2) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ ข้อมูลไม่ครบถ้วน\n\nใช้รูปแบบ: /register [หมายเลขห้อง] [เบอร์โทร]'
            ]);
        }
        
        $roomNumber = $parts[0];
        $phone = $parts[1];
        
        try {
            // ตรวจสอบว่ามีผู้เช่าในห้องนี้หรือไม่
            $tenant = $this->db->selectOne(
                "SELECT t.*, r.room_number 
                 FROM tenants t 
                 LEFT JOIN rooms r ON t.room_id = r.id 
                 WHERE r.room_number = ? AND t.phone = ? AND t.status = 'active'",
                [$roomNumber, $phone]
            );
            
            if (!$tenant) {
                return $this->lineAPI->replyMessage($replyToken, [
                    'type' => 'text',
                    'text' => '❌ ไม่พบข้อมูลผู้เช่า\n\nกรุณาตรวจสอบหมายเลขห้องและเบอร์โทรศัพท์ หรือติดต่อเจ้าหน้าที่'
                ]);
            }
            
            // ตรวจสอบว่าเคยลงทะเบียน LINE แล้วหรือไม่
            if (!empty($tenant['line_user_id'])) {
                return $this->lineAPI->replyMessage($replyToken, [
                    'type' => 'text',
                    'text' => '⚠️ ห้องนี้ได้ลงทะเบียน LINE แล้ว\n\nหากมีปัญหา กรุณาติดต่อเจ้าหน้าที่'
                ]);
            }
            
            // บันทึกข้อมูล LINE User
            $existingLineUser = $this->db->selectOne(
                "SELECT id FROM line_users WHERE tenant_id = ?",
                [$tenant['id']]
            );
            
            if ($existingLineUser) {
                // อัพเดทข้อมูล LINE User ที่มีอยู่
                $this->db->update(
                    "UPDATE line_users SET line_user_id = ?, status = 'active', updated_at = NOW() WHERE tenant_id = ?",
                    [$userId, $tenant['id']]
                );
            } else {
                // สร้างข้อมูล LINE User ใหม่
                $this->db->insert(
                    "INSERT INTO line_users (tenant_id, line_user_id, status, created_at, updated_at) VALUES (?, ?, 'active', NOW(), NOW())",
                    [$tenant['id'], $userId]
                );
            }
            
            // บันทึกประวัติ (ถ้ามีตาราง tenant_history)
            // $this->db->insert(
            //     "INSERT INTO tenant_history (tenant_id, action, description, created_at) 
            //      VALUES (?, 'line_registered', 'ลงทะเบียน LINE Bot', NOW())",
            //     [$tenant['id']]
            // );
            
            // ตั้งค่า Rich Menu สำหรับสมาชิก
            $this->lineAPI->manageUserRichMenu($userId, true);
            
            // ส่งข้อความยืนยันและแสดงเมนูหลัก
            $successMessage = "✅ ลงทะเบียนเรียบร้อย\n\n👤 ชื่อ: {$tenant['first_name']} {$tenant['last_name']}\n🏠 ห้อง: {$tenant['room_number']}\n\n🎉 ยินดีต้อนรับสู่ระบบ LINE Bot";
            
            $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => $successMessage
            ]);
            
            // ส่งเมนูหลักตามมา
            $flexMessage = $this->lineAPI->createMainMenuFlex($tenant);
            
            return $this->lineAPI->pushMessage($userId, [
                'type' => 'flex',
                'altText' => 'เมนูหลัก - ระบบจัดการหอพัก',
                'contents' => $flexMessage
            ]);
            
        } catch (Exception $e) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ เกิดข้อผิดพลาดในการลงทะเบียน\nกรุณาลองใหม่อีกครั้ง หรือติดต่อเจ้าหน้าที่'
            ]);
        }
    }
    
    /**
     * ตรวจสอบสถานะผู้ใช้
     */
    private function getUserStatus($userId, $replyToken) {
        $tenant = $this->getTenantByLineId($userId);
        
        if (!$tenant) {
            return $this->showRegistrationPrompt($userId, $replyToken);
        }
        
        // ดึงข้อมูลเพิ่มเติม
        $latestBill = $this->getLatestBill($tenant['id']);
        $pendingMaintenance = $this->getPendingMaintenanceCount($tenant['id']);
        
        $statusText = "📊 สถานะของคุณ\n\n";
        $statusText .= "👤 ชื่อ: {$tenant['first_name']} {$tenant['last_name']}\n";
        $statusText .= "🏠 ห้อง: {$tenant['room_number']} ({$tenant['room_type']})\n";
        $statusText .= "📞 เบอร์: {$tenant['phone']}\n";
        $statusText .= "📅 เข้าพัก: " . date('d/m/Y', strtotime($tenant['move_in_date'])) . "\n\n";
        
        if ($latestBill) {
            $statusText .= "💰 บิลล่าสุด:\n";
            $billDate = DateTime::createFromFormat('Y-m', $latestBill['bill_month']);
            $statusText .= "• เดือน: " . ($billDate ? $billDate->format('F Y') : $latestBill['bill_month']) . "\n";
            $statusText .= "• ยอดรวม: " . number_format($latestBill['total_amount'], 2) . " บาท\n";
            $statusText .= "• สถานะ: " . $this->getBillStatusText($latestBill['status']) . "\n\n";
        }
        
        if ($pendingMaintenance > 0) {
            $statusText .= "🔧 คำขอแจ้งซ่อมที่รอดำเนินการ: {$pendingMaintenance} รายการ\n";
        }
        
        return $this->lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => $statusText
        ]);
    }
    
    /**
     * จัดการคำสั่งที่ไม่รู้จัก
     */
    private function handleUnknownCommand($userId, $message, $replyToken) {
        $tenant = $this->getTenantByLineId($userId);
        
        if (!$tenant) {
            return $this->showRegistrationPrompt($userId, $replyToken);
        }
        
        $quickReply = [
            'items' => [
                [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => '📋 เมนู',
                        'text' => 'เมนู'
                    ]
                ],
                [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => '💰 ค่าใช้จ่าย',
                        'text' => 'ค่าใช้จ่าย'
                    ]
                ],
                [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => '🔧 แจ้งซ่อม',
                        'text' => 'แจ้งซ่อม'
                    ]
                ],
                [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => 'ℹ️ ช่วยเหลือ',
                        'text' => 'ช่วยเหลือ'
                    ]
                ]
            ]
        ];
        
        return $this->lineAPI->replyMessage($replyToken, [
            'type' => 'text',
            'text' => '🤔 ขออภัย ไม่เข้าใจคำสั่งที่คุณส่งมา\n\nกรุณาเลือกจากเมนูด้านล่าง หรือพิมพ์ "ช่วยเหลือ" เพื่อดูคำแนะนำ',
            'quickReply' => $quickReply
        ]);
    }
    
    /**
     * แสดงข้อความให้ลงทะเบียน
     */
    private function showRegistrationPrompt($userId, $replyToken) {
        // ตั้งค่า Rich Menu สำหรับผู้ใช้ที่ยังไม่ลงทะเบียน
        $this->lineAPI->manageUserRichMenu($userId, false);
        
        // ส่ง Flex Message สำหรับการลงทะเบียน
        $flexMessage = $this->lineAPI->createRegistrationFlex();
        
        return $this->lineAPI->replyMessage($replyToken, [
            'type' => 'flex',
            'altText' => 'ลงทะเบียนเข้าใช้งานระบบ',
            'contents' => $flexMessage
        ]);
    }
    
    // Helper Methods
    
    private function getTenantByLineId($lineUserId) {
        return $this->db->selectOne(
            "SELECT t.*, r.room_number, r.room_type 
             FROM tenants t 
             LEFT JOIN rooms r ON t.room_id = r.id 
             LEFT JOIN line_users lu ON t.id = lu.tenant_id 
             WHERE lu.user_id = ? AND t.status = 'active' AND lu.status = 'active'",
            [$lineUserId]
        );
    }
    
    private function getLatestBill($tenantId) {
        return $this->db->selectOne(
            "SELECT b.*, CONCAT(b.bill_month, '/', b.bill_year) as month_year
             FROM bills b
             WHERE b.tenant_id = ? 
             ORDER BY b.bill_year DESC, b.bill_month DESC 
             LIMIT 1",
            [$tenantId]
        );
    }
    
    private function getBillByMonthYear($tenantId, $month, $year) {
        $billMonth = sprintf('%04d-%02d', $year, $month);
        return $this->db->selectOne(
            "SELECT * FROM bills 
             WHERE tenant_id = ? AND bill_month = ?",
            [$tenantId, $billMonth]
        );
    }
    
    private function saveMaintenanceRequest($tenantId, $description) {
        return $this->db->insert(
            "INSERT INTO maintenance_requests (tenant_id, description, status, priority, created_at) 
             VALUES (?, ?, 'pending', 'normal', NOW())",
            [$tenantId, $description]
        );
    }
    
    private function getPendingMaintenanceCount($tenantId) {
        $result = $this->db->selectOne(
            "SELECT COUNT(*) as count FROM maintenance_requests 
             WHERE tenant_id = ? AND status IN ('pending', 'in_progress')",
            [$tenantId]
        );
        return $result ? $result['count'] : 0;
    }
    
    private function parseMonthYear($input) {
        $input = trim($input);
        
        // รูปแบบ มกราคม, ม.ค., January
        $months = [
            'มกราคม' => 1, 'ม.ค.' => 1, 'january' => 1, 'jan' => 1,
            'กุมภาพันธ์' => 2, 'ก.พ.' => 2, 'february' => 2, 'feb' => 2,
            'มีนาคม' => 3, 'มี.ค.' => 3, 'march' => 3, 'mar' => 3,
            'เมษายน' => 4, 'เม.ย.' => 4, 'april' => 4, 'apr' => 4,
            'พฤษภาคม' => 5, 'พ.ค.' => 5, 'may' => 5,
            'มิถุนายน' => 6, 'มิ.ย.' => 6, 'june' => 6, 'jun' => 6,
            'กรกฎาคม' => 7, 'ก.ค.' => 7, 'july' => 7, 'jul' => 7,
            'สิงหาคม' => 8, 'ส.ค.' => 8, 'august' => 8, 'aug' => 8,
            'กันยายน' => 9, 'ก.ย.' => 9, 'september' => 9, 'sep' => 9,
            'ตุลาคม' => 10, 'ต.ค.' => 10, 'october' => 10, 'oct' => 10,
            'พฤศจิกายน' => 11, 'พ.ย.' => 11, 'november' => 11, 'nov' => 11,
            'ธันวาคม' => 12, 'ธ.ค.' => 12, 'december' => 12, 'dec' => 12
        ];
        
        $currentYear = date('Y');
        
        // รูปแบบ 1/2567, 01/2024
        if (preg_match('/^(\d{1,2})\/(\d{4})$/', $input, $matches)) {
            return [
                'month' => intval($matches[1]),
                'year' => intval($matches[2])
            ];
        }
        
        // รูปแบบชื่อเดือน
        $input = strtolower($input);
        foreach ($months as $monthName => $monthNum) {
            if (strpos($input, $monthName) !== false) {
                return [
                    'month' => $monthNum,
                    'year' => $currentYear
                ];
            }
        }
        
        return null;
    }
    
    private function getBillStatusText($status) {
        $statusTexts = [
            'pending' => '⏳ รอชำระ',
            'partial' => '🔄 ชำระบางส่วน',
            'paid' => '✅ ชำระครบ',
            'overdue' => '⚠️ เกินกำหนด'
        ];
        
        return $statusTexts[$status] ?? $status;
    }
    
    /**
     * แสดงฟอร์มแจ้งความประสงค์ย้ายออก
     */
    private function showMoveOutForm($userId, $replyToken) {
        // ตรวจสอบว่าผู้ใช้ลงทะเบียนแล้วหรือไม่
        $tenant = $this->db->selectOne(
            "SELECT t.*, r.room_number 
             FROM tenants t 
             JOIN rooms r ON t.room_id = r.id 
             JOIN line_users lu ON t.id = lu.tenant_id 
             WHERE lu.line_user_id = ? AND t.status = 'active'",
            [$userId]
        );
        
        if (!$tenant) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ ไม่พบข้อมูลการลงทะเบียน\n\nกรุณาลงทะเบียนก่อนใช้งาน\nพิมพ์: /register <เลขห้อง>'
            ]);
        }
        
        // ตรวจสอบว่ามีคำขอย้ายออกที่รออยู่หรือไม่
        $existingRequest = $this->db->selectOne(
            "SELECT * FROM move_out_requests 
             WHERE tenant_id = ? AND status = 'pending'",
            [$tenant['id']]
        );
        
        if ($existingRequest) {
            $requestDate = date('d/m/Y', strtotime($existingRequest['requested_move_out_date']));
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => "⚠️ คุณมีคำขอย้ายออกที่รออยู่แล้ว\n\n📅 วันที่ขอย้ายออก: {$requestDate}\n📝 เหตุผล: {$existingRequest['reason']}\n\n⏳ สถานะ: รอการอนุมัติ\n\nหากต้องการแก้ไข กรุณาติดต่อเจ้าหน้าที่"
            ]);
        }
        
        // สร้าง Flex Message สำหรับฟอร์มแจ้งย้ายออก
        $flexMessage = [
            'type' => 'flex',
            'altText' => 'แจ้งความประสงค์ย้ายออก',
            'contents' => [
                'type' => 'bubble',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => '📦 แจ้งความประสงค์ย้ายออก',
                            'weight' => 'bold',
                            'size' => 'lg',
                            'color' => '#FF6B6B'
                        ]
                    ],
                    'backgroundColor' => '#FFF5F5',
                    'paddingAll' => '20px'
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'box',
                            'layout' => 'vertical',
                            'contents' => [
                                [
                                    'type' => 'text',
                                    'text' => '👤 ข้อมูลผู้เช่า',
                                    'weight' => 'bold',
                                    'color' => '#333333',
                                    'margin' => 'md'
                                ],
                                [
                                    'type' => 'text',
                                    'text' => "ชื่อ: {$tenant['first_name']} {$tenant['last_name']}",
                                    'size' => 'sm',
                                    'color' => '#666666',
                                    'margin' => 'sm'
                                ],
                                [
                                    'type' => 'text',
                                    'text' => "ห้อง: {$tenant['room_number']}",
                                    'size' => 'sm',
                                    'color' => '#666666',
                                    'margin' => 'sm'
                                ]
                            ]
                        ],
                        [
                            'type' => 'separator',
                            'margin' => 'lg'
                        ],
                        [
                            'type' => 'text',
                            'text' => '📋 วิธีการแจ้งย้ายออก',
                            'weight' => 'bold',
                            'color' => '#333333',
                            'margin' => 'lg'
                        ],
                        [
                            'type' => 'text',
                            'text' => 'พิมพ์: /moveout <วันที่> <เหตุผล>\n\nตัวอย่าง:\n/moveout 2024-12-31 ย้ายไปทำงานต่างจังหวัด',
                            'size' => 'sm',
                            'color' => '#666666',
                            'wrap' => true,
                            'margin' => 'md'
                        ]
                    ]
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => '💡 หมายเหตุ: ควรแจ้งล่วงหน้าอย่างน้อย 30 วัน',
                            'size' => 'xs',
                            'color' => '#999999',
                            'wrap' => true
                        ]
                    ],
                    'backgroundColor' => '#F8F9FA',
                    'paddingAll' => '15px'
                ]
            ]
        ];
        
        return $this->lineAPI->replyMessage($replyToken, $flexMessage);
    }
    
    /**
     * จัดการคำขอย้ายออก
     */
    private function processMoveOutRequest($userId, $params, $replyToken) {
        // ตรวจสอบว่าผู้ใช้ลงทะเบียนแล้วหรือไม่
        $tenant = $this->db->selectOne(
            "SELECT t.*, r.room_number 
             FROM tenants t 
             JOIN rooms r ON t.room_id = r.id 
             JOIN line_users lu ON t.id = lu.tenant_id 
             WHERE lu.line_user_id = ? AND t.status = 'active'",
            [$userId]
        );
        
        if (!$tenant) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ ไม่พบข้อมูลการลงทะเบียน\n\nกรุณาลงทะเบียนก่อนใช้งาน\nพิมพ์: /register <เลขห้อง>'
            ]);
        }
        
        // ตรวจสอบพารามิเตอร์
        if (empty($params)) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ กรุณาระบุวันที่และเหตุผล\n\nรูปแบบ: /moveout <วันที่> <เหตุผล>\n\nตัวอย่าง:\n/moveout 2024-12-31 ย้ายไปทำงานต่างจังหวัด'
            ]);
        }
        
        // แยกพารามิเตอร์
        $paramParts = explode(' ', $params, 2);
        if (count($paramParts) < 2) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ กรุณาระบุทั้งวันที่และเหตุผล\n\nรูปแบบ: /moveout <วันที่> <เหตุผล>\n\nตัวอย่าง:\n/moveout 2024-12-31 ย้ายไปทำงานต่างจังหวัด'
            ]);
        }
        
        $moveOutDate = trim($paramParts[0]);
        $reason = trim($paramParts[1]);
        
        // ตรวจสอบรูปแบบวันที่
        $dateObj = DateTime::createFromFormat('Y-m-d', $moveOutDate);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $moveOutDate) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ รูปแบบวันที่ไม่ถูกต้อง\n\nกรุณาใช้รูปแบบ: YYYY-MM-DD\n\nตัวอย่าง: 2024-12-31'
            ]);
        }
        
        // ตรวจสอบว่าวันที่ไม่เป็นอดีต
        $today = new DateTime();
        if ($dateObj <= $today) {
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ วันที่ย้ายออกต้องเป็นวันในอนาคต\n\nกรุณาเลือกวันที่หลังจากวันนี้'
            ]);
        }
        
        // ตรวจสอบว่ามีคำขอที่รออยู่หรือไม่
        $existingRequest = $this->db->selectOne(
            "SELECT * FROM move_out_requests 
             WHERE tenant_id = ? AND status = 'pending'",
            [$tenant['id']]
        );
        
        if ($existingRequest) {
            $requestDate = date('d/m/Y', strtotime($existingRequest['requested_move_out_date']));
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => "⚠️ คุณมีคำขอย้ายออกที่รออยู่แล้ว\n\n📅 วันที่ขอย้ายออก: {$requestDate}\n📝 เหตุผล: {$existingRequest['reason']}\n\n⏳ สถานะ: รอการอนุมัติ\n\nหากต้องการแก้ไข กรุณาติดต่อเจ้าหน้าที่"
            ]);
        }
        
        // บันทึกคำขอย้ายออก
         try {
             $this->db->insert(
                 "INSERT INTO move_out_requests (tenant_id, requested_move_out_date, reason, status, created_at) 
                  VALUES (?, ?, ?, 'pending', NOW())",
                 [$tenant['id'], $moveOutDate, $reason]
             );
            
            // แจ้งเตือนไปยัง Admin
            $this->notifyAdminMoveOut($tenant, $moveOutDate, $reason);
            
            // ส่งข้อความยืนยัน
            $displayDate = $dateObj->format('d/m/Y');
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => "✅ ส่งคำขอย้ายออกเรียบร้อยแล้ว\n\n👤 ผู้เช่า: {$tenant['first_name']} {$tenant['last_name']}\n🏠 ห้อง: {$tenant['room_number']}\n📅 วันที่ขอย้ายออก: {$displayDate}\n📝 เหตุผล: {$reason}\n\n⏳ สถานะ: รอการอนุมัติจากเจ้าหน้าที่\n\n💡 เจ้าหน้าที่จะติดต่อกลับภายใน 1-2 วันทำการ"
            ]);
            
        } catch (Exception $e) {
            error_log("Move out request error: " . $e->getMessage());
            return $this->lineAPI->replyMessage($replyToken, [
                'type' => 'text',
                'text' => '❌ เกิดข้อผิดพลาดในการส่งคำขอ\n\nกรุณาลองใหม่อีกครั้ง หรือติดต่อเจ้าหน้าที่'
            ]);
        }
    }
    
    /**
     * แจ้งเตือนไปยัง Admin เมื่อมีคำขอย้ายออก
     */
    private function notifyAdminMoveOut($tenant, $moveOutDate, $reason) {
        // ดึงรายการ Admin LINE IDs
        $adminIds = $this->db->select(
            "SELECT line_user_id FROM line_users WHERE is_admin = 1 AND status = 'active'"
        );
        
        if (empty($adminIds)) {
            return;
        }
        
        $displayDate = date('d/m/Y', strtotime($moveOutDate));
        $message = [
            'type' => 'text',
            'text' => "🚨 แจ้งเตือน: คำขอย้ายออกใหม่\n\n👤 ผู้เช่า: {$tenant['first_name']} {$tenant['last_name']}\n🏠 ห้อง: {$tenant['room_number']}\n📅 วันที่ขอย้ายออก: {$displayDate}\n📝 เหตุผล: {$reason}\n\n⚡ กรุณาตรวจสอบและอนุมัติในระบบ Admin"
        ];
        
        foreach ($adminIds as $admin) {
            try {
                $this->lineAPI->pushMessage($admin['line_user_id'], $message);
            } catch (Exception $e) {
                error_log("Failed to notify admin {$admin['line_user_id']}: " . $e->getMessage());
            }
        }
    }
    
    private function notifyAdminMaintenance($tenant, $description, $requestId) {
        // ส่งการแจ้งเตือนไปยัง Admin (ถ้ามี LINE Admin)
        $adminMessage = "🔧 แจ้งซ่อมใหม่\n\n";
        $adminMessage .= "📋 หมายเลข: #{$requestId}\n";
        $adminMessage .= "👤 ผู้แจ้ง: {$tenant['first_name']} {$tenant['last_name']}\n";
        $adminMessage .= "🏠 ห้อง: {$tenant['room_number']}\n";
        $adminMessage .= "📞 เบอร์: {$tenant['phone']}\n";
        $adminMessage .= "📝 รายละเอียด: {$description}\n";
        $adminMessage .= "⏰ เวลา: " . date('d/m/Y H:i:s');
        
        // TODO: ส่งไปยัง Admin LINE หรือ Notification system
        // logActivity('maintenance_notification', $adminMessage);
        
        // บันทึกลงไฟล์ log แทน
        if (defined('LOG_MAINTENANCE') && LOG_MAINTENANCE) {
            error_log("[MAINTENANCE] " . $adminMessage, 3, '../logs/maintenance.log');
        }
    }
}

?>