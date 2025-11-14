<?php
/**
 * LINE Notification System
 * ระบบแจ้งเตือนผ่าน LINE Official Account
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/line_api.php';
require_once __DIR__ . '/../config/database.php';

class LineNotification {
    private $lineAPI;
    private $db;
    
    public function __construct() {
        $this->lineAPI = new LineAPI();
        $this->db = Database::getInstance();
    }
    
    /**
     * ส่งแจ้งเตือนการชำระเงิน
     */
    public function sendPaymentReminder($tenantId, $amount, $dueDate, $type = 'monthly') {
        // ดึงข้อมูลผู้เช่า
        $tenant = $this->db->selectOne(
            "SELECT t.*, r.room_number, u.line_user_id 
             FROM tenants t 
             JOIN rooms r ON t.room_id = r.id 
             LEFT JOIN line_users u ON t.id = u.tenant_id 
             WHERE t.id = ?", 
            [$tenantId]
        );
        
        // สร้างชื่อเต็มจาก first_name และ last_name
        if ($tenant) {
            $tenant['name'] = trim($tenant['first_name'] . ' ' . $tenant['last_name']);
        }
        
        if (!$tenant || !$tenant['line_user_id']) {
            return ['success' => false, 'message' => 'ไม่พบข้อมูล LINE ของผู้เช่า'];
        }
        
        $typeText = [
            'monthly' => 'ค่าเช่าประจำเดือน',
            'electricity' => 'ค่าไฟฟ้า',
            'water' => 'ค่าน้ำ',
            'other' => 'ค่าใช้จ่ายอื่นๆ'
        ];
        
        $message = $this->createPaymentReminderFlex(
            $tenant['name'],
            $tenant['room_number'],
            $typeText[$type] ?? 'ค่าใช้จ่าย',
            $amount,
            $dueDate
        );
        
        $result = $this->lineAPI->pushMessage($tenant['line_user_id'], $message);
        
        // บันทึกประวัติการส่งแจ้งเตือน
        $this->logNotification(
            $tenant['line_user_id'],
            'payment_reminder',
            "แจ้งเตือนการชำระ {$typeText[$type]} จำนวน {$amount} บาท",
            $result['success'] ? 'sent' : 'failed'
        );
        
        return $result;
    }
    
    /**
     * ส่งแจ้งเตือนการแจ้งซ่อม
     */
    public function sendMaintenanceNotification($maintenanceId, $status = 'new') {
        // ดึงข้อมูลการแจ้งซ่อม
        $maintenance = $this->db->selectOne(
            "SELECT m.*, CONCAT(t.first_name, ' ', t.last_name) as tenant_name, r.room_number, 
                    u.line_user_id, a.name as admin_name
             FROM maintenance_requests m 
             JOIN tenants t ON m.tenant_id = t.id 
             JOIN rooms r ON t.room_id = r.id 
             LEFT JOIN line_users u ON t.id = u.tenant_id 
             LEFT JOIN admins a ON m.assigned_to = a.id
             WHERE m.id = ?", 
            [$maintenanceId]
        );
        
        if (!$maintenance) {
            return ['success' => false, 'message' => 'ไม่พบข้อมูลการแจ้งซ่อม'];
        }
        
        $statusText = [
            'new' => 'รับแจ้งแล้ว',
            'in_progress' => 'กำลังดำเนินการ',
            'completed' => 'เสร็จสิ้น',
            'cancelled' => 'ยกเลิก'
        ];
        
        $message = $this->createMaintenanceNotificationFlex(
            $maintenance['tenant_name'],
            $maintenance['room_number'],
            $maintenance['issue_type'],
            $maintenance['description'],
            $statusText[$status] ?? $status,
            $maintenance['admin_name'] ?? 'ยังไม่ระบุ',
            $maintenance['created_at']
        );
        
        $results = [];
        
        // ส่งให้ผู้เช่า (หากมี LINE)
        if ($maintenance['line_user_id']) {
            $result = $this->lineAPI->pushMessage($maintenance['line_user_id'], $message);
            $results['tenant'] = $result;
            
            $this->logNotification(
                $maintenance['line_user_id'],
                'maintenance_update',
                "อัพเดทสถานะการแจ้งซ่อม: {$statusText[$status]}",
                $result['success'] ? 'sent' : 'failed'
            );
        }
        
        // ส่งให้ผู้ดูแล (หากเป็นการแจ้งใหม่)
        if ($status === 'new') {
            $admins = $this->db->select(
                "SELECT u.line_user_id as user_id FROM line_users u WHERE u.is_admin = 1"
            );
            
            foreach ($admins as $admin) {
                $adminMessage = $this->createMaintenanceAlertFlex(
                    $maintenance['tenant_name'],
                    $maintenance['room_number'],
                    $maintenance['issue_type'],
                    $maintenance['description'],
                    $maintenance['created_at']
                );
                
                $result = $this->lineAPI->pushMessage($admin['user_id'], $adminMessage);
                $results['admin_' . $admin['user_id']] = $result;
                
                $this->logNotification(
                    $admin['user_id'],
                    'maintenance_alert',
                    "แจ้งเตือนการแจ้งซ่อมใหม่ ห้อง {$maintenance['room_number']}",
                    $result['success'] ? 'sent' : 'failed'
                );
            }
        }
        
        return $results;
    }
    
    /**
     * ส่งแจ้งเตือนการชำระเงินสำเร็จ
     */
    public function sendPaymentConfirmation($paymentId) {
        $payment = $this->db->selectOne(
            "SELECT p.*, CONCAT(t.first_name, ' ', t.last_name) as tenant_name, r.room_number, 
                    u.line_user_id
             FROM payments p 
             JOIN tenants t ON p.tenant_id = t.id 
             JOIN rooms r ON t.room_id = r.id 
             LEFT JOIN line_users u ON t.id = u.tenant_id 
             WHERE p.id = ?", 
            [$paymentId]
        );
        
        if (!$payment || !$payment['line_user_id']) {
            return ['success' => false, 'message' => 'ไม่พบข้อมูลการชำระเงิน'];
        }
        
        $message = $this->createPaymentConfirmationFlex(
            $payment['tenant_name'],
            $payment['room_number'],
            $payment['payment_type'],
            $payment['amount'],
            $payment['payment_date'],
            $payment['payment_method']
        );
        
        $result = $this->lineAPI->pushMessage($payment['line_user_id'], $message);
        
        $this->logNotification(
            $payment['line_user_id'],
            'payment_confirmation',
            "ยืนยันการชำระเงิน {$payment['payment_type']} จำนวน {$payment['amount']} บาท",
            $result['success'] ? 'sent' : 'failed'
        );
        
        return $result;
    }
    
    /**
     * ส่งแจ้งเตือนทั่วไป
     */
    public function sendGeneralNotification($message, $targetType = 'all', $targetIds = []) {
        $results = [];
        
        switch ($targetType) {
            case 'all':
                $users = $this->db->select("SELECT line_user_id as user_id FROM line_users WHERE status = 'active'");
                break;
            case 'tenants':
                $users = $this->db->select(
                    "SELECT u.line_user_id as user_id FROM line_users u 
                     JOIN tenants t ON u.tenant_id = t.id 
                     WHERE u.status = 'active'"
                );
                break;
            case 'admins':
                $users = $this->db->select(
                    "SELECT line_user_id as user_id FROM line_users WHERE is_admin = 1 AND status = 'active'"
                );
                break;
            case 'specific':
                $users = [];
                foreach ($targetIds as $id) {
                    $users[] = ['user_id' => $id];
                }
                break;
            default:
                return ['success' => false, 'message' => 'Invalid target type'];
        }
        
        foreach ($users as $user) {
            $result = $this->lineAPI->pushMessage($user['user_id'], [
                'type' => 'text',
                'text' => $message
            ]);
            
            $results[$user['user_id']] = $result;
            
            $this->logNotification(
                $user['user_id'],
                'general_notification',
                $message,
                $result['success'] ? 'sent' : 'failed'
            );
        }
        
        return $results;
    }
    
    /**
     * สร้าง Flex Message สำหรับแจ้งเตือนการชำระเงิน
     */
    private function createPaymentReminderFlex($tenantName, $roomNumber, $paymentType, $amount, $dueDate) {
        return [
            'type' => 'flex',
            'altText' => 'แจ้งเตือนการชำระเงิน',
            'contents' => [
                'type' => 'bubble',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => '🔔 แจ้งเตือนการชำระเงิน',
                            'weight' => 'bold',
                            'color' => '#FF6B6B',
                            'size' => 'lg'
                        ]
                    ],
                    'backgroundColor' => '#FFF5F5',
                    'paddingAll' => '15px'
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => "สวัสดี คุณ{$tenantName}",
                            'weight' => 'bold',
                            'size' => 'md',
                            'margin' => 'none'
                        ],
                        [
                            'type' => 'text',
                            'text' => "ห้อง {$roomNumber}",
                            'size' => 'sm',
                            'color' => '#666666',
                            'margin' => 'xs'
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
                                    'layout' => 'baseline',
                                    'contents' => [
                                        [
                                            'type' => 'text',
                                            'text' => 'รายการ:',
                                            'size' => 'sm',
                                            'color' => '#666666',
                                            'flex' => 2
                                        ],
                                        [
                                            'type' => 'text',
                                            'text' => $paymentType,
                                            'size' => 'sm',
                                            'weight' => 'bold',
                                            'flex' => 3
                                        ]
                                    ]
                                ],
                                [
                                    'type' => 'box',
                                    'layout' => 'baseline',
                                    'contents' => [
                                        [
                                            'type' => 'text',
                                            'text' => 'จำนวนเงิน:',
                                            'size' => 'sm',
                                            'color' => '#666666',
                                            'flex' => 2
                                        ],
                                        [
                                            'type' => 'text',
                                            'text' => number_format($amount) . ' บาท',
                                            'size' => 'sm',
                                            'weight' => 'bold',
                                            'color' => '#FF6B6B',
                                            'flex' => 3
                                        ]
                                    ],
                                    'margin' => 'sm'
                                ],
                                [
                                    'type' => 'box',
                                    'layout' => 'baseline',
                                    'contents' => [
                                        [
                                            'type' => 'text',
                                            'text' => 'กำหนดชำระ:',
                                            'size' => 'sm',
                                            'color' => '#666666',
                                            'flex' => 2
                                        ],
                                        [
                                            'type' => 'text',
                                            'text' => date('d/m/Y', strtotime($dueDate)),
                                            'size' => 'sm',
                                            'weight' => 'bold',
                                            'flex' => 3
                                        ]
                                    ],
                                    'margin' => 'sm'
                                ]
                            ],
                            'margin' => 'md'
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
                                'label' => 'ดูรายละเอียด',
                                'text' => 'ค่าใช้จ่าย'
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
     * สร้าง Flex Message สำหรับแจ้งเตือนการแจ้งซ่อม
     */
    private function createMaintenanceNotificationFlex($tenantName, $roomNumber, $issueType, $description, $status, $assignedTo, $createdAt) {
        $statusColor = [
            'รับแจ้งแล้ว' => '#FFA726',
            'กำลังดำเนินการ' => '#42A5F5',
            'เสร็จสิ้น' => '#66BB6A',
            'ยกเลิก' => '#EF5350'
        ];
        
        return [
            'type' => 'flex',
            'altText' => 'อัพเดทสถานะการแจ้งซ่อม',
            'contents' => [
                'type' => 'bubble',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => '🔧 สถานะการแจ้งซ่อม',
                            'weight' => 'bold',
                            'color' => '#FFFFFF',
                            'size' => 'lg'
                        ]
                    ],
                    'backgroundColor' => $statusColor[$status] ?? '#666666',
                    'paddingAll' => '15px'
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => "คุณ{$tenantName} ห้อง {$roomNumber}",
                            'weight' => 'bold',
                            'size' => 'md'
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
                                    'type' => 'text',
                                    'text' => 'ประเภท: ' . $issueType,
                                    'size' => 'sm',
                                    'margin' => 'sm'
                                ],
                                [
                                    'type' => 'text',
                                    'text' => 'รายละเอียด: ' . $description,
                                    'size' => 'sm',
                                    'wrap' => true,
                                    'margin' => 'sm'
                                ],
                                [
                                    'type' => 'text',
                                    'text' => 'สถานะ: ' . $status,
                                    'size' => 'sm',
                                    'weight' => 'bold',
                                    'color' => $statusColor[$status] ?? '#666666',
                                    'margin' => 'sm'
                                ],
                                [
                                    'type' => 'text',
                                    'text' => 'ผู้รับผิดชอบ: ' . $assignedTo,
                                    'size' => 'sm',
                                    'margin' => 'sm'
                                ]
                            ],
                            'margin' => 'md'
                        ]
                    ],
                    'paddingAll' => '15px'
                ]
            ]
        ];
    }
    
    /**
     * สร้าง Flex Message สำหรับแจ้งเตือนผู้ดูแลเมื่อมีการแจ้งซ่อมใหม่
     */
    private function createMaintenanceAlertFlex($tenantName, $roomNumber, $issueType, $description, $createdAt) {
        return [
            'type' => 'flex',
            'altText' => 'การแจ้งซ่อมใหม่',
            'contents' => [
                'type' => 'bubble',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => '🚨 การแจ้งซ่อมใหม่',
                            'weight' => 'bold',
                            'color' => '#FFFFFF',
                            'size' => 'lg'
                        ]
                    ],
                    'backgroundColor' => '#FF6B6B',
                    'paddingAll' => '15px'
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => "ห้อง {$roomNumber}",
                            'weight' => 'bold',
                            'size' => 'lg',
                            'color' => '#FF6B6B'
                        ],
                        [
                            'type' => 'text',
                            'text' => "ผู้แจ้ง: {$tenantName}",
                            'size' => 'sm',
                            'color' => '#666666',
                            'margin' => 'xs'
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
                                    'type' => 'text',
                                    'text' => 'ประเภท: ' . $issueType,
                                    'size' => 'sm',
                                    'weight' => 'bold'
                                ],
                                [
                                    'type' => 'text',
                                    'text' => $description,
                                    'size' => 'sm',
                                    'wrap' => true,
                                    'margin' => 'sm'
                                ],
                                [
                                    'type' => 'text',
                                    'text' => 'เวลา: ' . date('d/m/Y H:i', strtotime($createdAt)),
                                    'size' => 'xs',
                                    'color' => '#999999',
                                    'margin' => 'sm'
                                ]
                            ],
                            'margin' => 'md'
                        ]
                    ],
                    'paddingAll' => '15px'
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'horizontal',
                    'contents' => [
                        [
                            'type' => 'button',
                            'style' => 'primary',
                            'height' => 'sm',
                            'action' => [
                                'type' => 'message',
                                'label' => 'ดูรายละเอียด',
                                'text' => 'รายการซ่อม'
                            ],
                            'color' => '#4ECDC4',
                            'flex' => 1
                        ]
                    ],
                    'paddingAll' => '15px'
                ]
            ]
        ];
    }
    
    /**
     * สร้าง Flex Message สำหรับยืนยันการชำระเงิน
     */
    private function createPaymentConfirmationFlex($tenantName, $roomNumber, $paymentType, $amount, $paymentDate, $paymentMethod) {
        return [
            'type' => 'flex',
            'altText' => 'ยืนยันการชำระเงิน',
            'contents' => [
                'type' => 'bubble',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => '✅ ชำระเงินสำเร็จ',
                            'weight' => 'bold',
                            'color' => '#FFFFFF',
                            'size' => 'lg'
                        ]
                    ],
                    'backgroundColor' => '#66BB6A',
                    'paddingAll' => '15px'
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => "คุณ{$tenantName}",
                            'weight' => 'bold',
                            'size' => 'md'
                        ],
                        [
                            'type' => 'text',
                            'text' => "ห้อง {$roomNumber}",
                            'size' => 'sm',
                            'color' => '#666666',
                            'margin' => 'xs'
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
                                    'layout' => 'baseline',
                                    'contents' => [
                                        [
                                            'type' => 'text',
                                            'text' => 'รายการ:',
                                            'size' => 'sm',
                                            'color' => '#666666',
                                            'flex' => 2
                                        ],
                                        [
                                            'type' => 'text',
                                            'text' => $paymentType,
                                            'size' => 'sm',
                                            'weight' => 'bold',
                                            'flex' => 3
                                        ]
                                    ]
                                ],
                                [
                                    'type' => 'box',
                                    'layout' => 'baseline',
                                    'contents' => [
                                        [
                                            'type' => 'text',
                                            'text' => 'จำนวนเงิน:',
                                            'size' => 'sm',
                                            'color' => '#666666',
                                            'flex' => 2
                                        ],
                                        [
                                            'type' => 'text',
                                            'text' => number_format($amount) . ' บาท',
                                            'size' => 'sm',
                                            'weight' => 'bold',
                                            'color' => '#66BB6A',
                                            'flex' => 3
                                        ]
                                    ],
                                    'margin' => 'sm'
                                ],
                                [
                                    'type' => 'box',
                                    'layout' => 'baseline',
                                    'contents' => [
                                        [
                                            'type' => 'text',
                                            'text' => 'วันที่ชำระ:',
                                            'size' => 'sm',
                                            'color' => '#666666',
                                            'flex' => 2
                                        ],
                                        [
                                            'type' => 'text',
                                            'text' => date('d/m/Y', strtotime($paymentDate)),
                                            'size' => 'sm',
                                            'flex' => 3
                                        ]
                                    ],
                                    'margin' => 'sm'
                                ],
                                [
                                    'type' => 'box',
                                    'layout' => 'baseline',
                                    'contents' => [
                                        [
                                            'type' => 'text',
                                            'text' => 'วิธีชำระ:',
                                            'size' => 'sm',
                                            'color' => '#666666',
                                            'flex' => 2
                                        ],
                                        [
                                            'type' => 'text',
                                            'text' => $paymentMethod,
                                            'size' => 'sm',
                                            'flex' => 3
                                        ]
                                    ],
                                    'margin' => 'sm'
                                ]
                            ],
                            'margin' => 'md'
                        ]
                    ],
                    'paddingAll' => '15px'
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => 'ขอบคุณที่ชำระเงินตรงเวลา 🙏',
                            'size' => 'sm',
                            'color' => '#666666',
                            'align' => 'center'
                        ]
                    ],
                    'paddingAll' => '15px'
                ]
            ]
        ];
    }
    
    /**
     * บันทึกประวัติการส่งแจ้งเตือน
     */
    private function logNotification($userId, $type, $message, $status) {
        $this->db->insert(
            "INSERT INTO line_notifications (user_id, type, message, status, created_at) 
             VALUES (?, ?, ?, ?, NOW())",
            [$userId, $type, $message, $status]
        );
    }
    
    /**
     * ส่งแจ้งเตือนอัตโนมัติสำหรับการชำระเงินที่ใกล้ครบกำหนด
     */
    public function sendAutomaticPaymentReminders() {
        // ดึงรายการที่ใกล้ครบกำหนดชำระ (3 วันก่อน)
        $upcomingPayments = $this->db->select(
            "SELECT t.id as tenant_id, t.name, r.room_number, 
                    'monthly' as payment_type, r.monthly_rent as amount,
                    DATE_ADD(CURDATE(), INTERVAL 3 DAY) as due_date
             FROM tenants t 
             JOIN rooms r ON t.room_id = r.id 
             WHERE t.status = 'active' 
             AND DAY(CURDATE()) = 27"
        );
        
        $results = [];
        
        // ตรวจสอบว่า $upcomingPayments เป็น array หรือไม่
        if (is_array($upcomingPayments) && !empty($upcomingPayments)) {
            foreach ($upcomingPayments as $payment) {
                $result = $this->sendPaymentReminder(
                    $payment['tenant_id'],
                    $payment['amount'],
                    $payment['due_date'],
                    $payment['payment_type']
                );
                $results[] = $result;
            }
        }
        
        return count($results);
    }
    
    /**
     * ดึงประวัติการแจ้งเตือน
     */
    public function getNotificationHistory($userId = null, $limit = 50) {
        $sql = "SELECT * FROM line_notifications";
        $params = [];
        
        if ($userId) {
            $sql .= " WHERE user_id = ?";
            $params[] = $userId;
        }
        
        $sql .= " ORDER BY created_at DESC LIMIT ?";
        $params[] = $limit;
        
        return $this->db->select($sql, $params);
    }
}

/**
 * ฟังก์ชันช่วยเหลือสำหรับการส่งแจ้งเตือนแบบ Batch
 */
function sendBatchNotifications($notifications) {
    $lineNotification = new LineNotification();
    $results = [];
    
    foreach ($notifications as $notification) {
        switch ($notification['type']) {
            case 'payment_reminder':
                $result = $lineNotification->sendPaymentReminder(
                    $notification['tenant_id'],
                    $notification['amount'],
                    $notification['due_date'],
                    $notification['payment_type'] ?? 'monthly'
                );
                break;
                
            case 'maintenance_update':
                $result = $lineNotification->sendMaintenanceNotification(
                    $notification['maintenance_id'],
                    $notification['status']
                );
                break;
                
            case 'payment_confirmation':
                $result = $lineNotification->sendPaymentConfirmation(
                    $notification['payment_id']
                );
                break;
                
            case 'general':
                $result = $lineNotification->sendGeneralNotification(
                    $notification['message'],
                    $notification['target_type'] ?? 'all',
                    $notification['target_ids'] ?? []
                );
                break;
                
            default:
                $result = ['success' => false, 'message' => 'Unknown notification type'];
        }
        
        $results[] = $result;
    }
    
    return $results;
}
?>