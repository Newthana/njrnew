<?php
/**
 * LINE Webhook Helper Functions
 * ฟังก์ชันช่วยเหลือสำหรับ Webhook Handler
 */

/**
 * จัดการข้อความรูปภาพ
 */
function handleImageMessage($userId, $message, $lineAPI, $db) {
    // ตรวจสอบว่าอยู่ในกระบวนการแจ้งซ่อมหรือไม่
    $session = $db->selectOne(
        "SELECT * FROM user_sessions WHERE user_id = ? AND session_type = 'maintenance_request' ORDER BY updated_at DESC LIMIT 1",
        [$userId]
    );
    
    if ($session) {
        // บันทึกรูปภาพสำหรับการแจ้งซ่อม
        $sessionData = json_decode($session['session_data'], true) ?: [];
        $sessionData['image_id'] = $message['id'];
        
        $db->update(
            "UPDATE user_sessions SET session_data = ?, updated_at = NOW() WHERE user_id = ? AND session_type = 'maintenance_request'",
            [json_encode($sessionData), $userId]
        );
        
        $reply = [
            'type' => 'text',
            'text' => 'ได้รับรูปภาพแล้ว 📷\nกรุณาระบุรายละเอียดเพิ่มเติม'
        ];
    } else {
        $reply = [
            'type' => 'text',
            'text' => 'ขอบคุณสำหรับรูปภาพ 📷\nหากต้องการแจ้งซ่อม กรุณาพิมพ์ "แจ้งซ่อม"'
        ];
    }
    
    $lineAPI->pushMessage($userId, [$reply]);
}

/**
 * จัดการข้อความตำแหน่ง
 */
function handleLocationMessage($userId, $message, $lineAPI, $db) {
    $reply = [
        'type' => 'text',
        'text' => 'ขอบคุณสำหรับตำแหน่ง 📍\nเราได้รับข้อมูลแล้ว'
    ];
    
    $lineAPI->pushMessage($userId, $reply);
}

/**
 * จัดการรายงานรายรับ (Admin)
 */
function handleIncomeReport($userId, $user, $lineAPI, $db) {
    if (!$user || !$user['is_admin']) {
        $message = [
            'type' => 'text',
            'text' => 'คุณไม่มีสิทธิ์เข้าถึงข้อมูลนี้ 🚫'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        return;
    }
    
    // ดึงข้อมูลรายรับเดือนปัจจุบัน
    $currentMonth = date('Y-m');
    $income = $db->selectOne(
        "SELECT 
            COUNT(*) as total_payments,
            SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END) as total_received,
            SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END) as total_pending
         FROM payments 
         WHERE DATE_FORMAT(due_date, '%Y-%m') = ?",
        [$currentMonth]
    );
    
    $message = createIncomeReportFlexMessage($income, $currentMonth);
    $lineAPI->pushMessage($userId, [$message]);
}

/**
 * จัดการรายงานผู้ค้างชำระ (Admin)
 */
function handleOverdueReport($userId, $user, $lineAPI, $db) {
    if (!$user || !$user['is_admin']) {
        $message = [
            'type' => 'text',
            'text' => 'คุณไม่มีสิทธิ์เข้าถึงข้อมูลนี้ 🚫'
        ];
        $lineAPI->pushMessage($userId, [$message]);
    return;
    }
    
    // ดึงรายการผู้ค้างชำระ
    $overduePayments = $db->select(
        "SELECT t.name, r.room_number, p.payment_type, p.amount, p.due_date
         FROM payments p
         JOIN tenants t ON p.tenant_id = t.id
         JOIN rooms r ON t.room_id = r.id
         WHERE p.status = 'pending' AND p.due_date < CURDATE()
         ORDER BY p.due_date ASC
         LIMIT 10"
    );
    
    $message = createOverdueReportFlexMessage($overduePayments);
    $lineAPI->pushMessage($userId, [$message]);
}

/**
 * จัดการสถานะห้อง (Admin)
 */
function handleRoomStatus($userId, $user, $lineAPI, $db) {
    if (!$user || !$user['is_admin']) {
        $message = [
            'type' => 'text',
            'text' => 'คุณไม่มีสิทธิ์เข้าถึงข้อมูลนี้ 🚫'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        return;
    }
    
    // ดึงสถานะห้องทั้งหมด
    $roomStatus = $db->selectOne(
        "SELECT 
            COUNT(*) as total_rooms,
            SUM(CASE WHEN status = 'occupied' THEN 1 ELSE 0 END) as occupied,
            SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) as available,
            SUM(CASE WHEN status = 'maintenance' THEN 1 ELSE 0 END) as maintenance
         FROM rooms"
    );
    
    $message = createRoomStatusFlexMessage($roomStatus);
    $lineAPI->pushMessage($userId, [$message]);
}

/**
 * จัดการรายการซ่อม (Admin)
 */
function handleMaintenanceList($userId, $user, $lineAPI, $db) {
    if (!$user || !$user['is_admin']) {
        $message = [
            'type' => 'text',
            'text' => 'คุณไม่มีสิทธิ์เข้าถึงข้อมูลนี้ 🚫'
        ];
        $lineAPI->pushMessage($userId, [$message]);
    return;
    }
    
    // ดึงรายการแจ้งซ่อมล่าสุด
    $maintenanceList = $db->select(
        "SELECT m.*, t.name as tenant_name, r.room_number
         FROM maintenance_requests m
         JOIN tenants t ON m.tenant_id = t.id
         JOIN rooms r ON t.room_id = r.id
         WHERE m.status IN ('new', 'in_progress')
         ORDER BY m.created_at DESC
         LIMIT 5"
    );
    
    $message = createMaintenanceListFlexMessage($maintenanceList);
    $lineAPI->pushMessage($userId, $message);
}

/**
 * จัดการส่งแจ้งเตือน (Admin)
 */
function handleSendNotification($userId, $user, $lineAPI, $db) {
    if (!$user || !$user['is_admin']) {
        $message = [
            'type' => 'text',
            'text' => 'คุณไม่มีสิทธิ์เข้าถึงข้อมูลนี้ 🚫'
        ];
        $lineAPI->pushMessage($userId, $message);
        return;
    }
    
    $message = createNotificationMenuFlexMessage();
    $lineAPI->pushMessage($userId, [$message]);
}

/**
 * จัดการตั้งค่า (Admin)
 */
function handleSettings($userId, $user, $lineAPI, $db) {
    if (!$user || !$user['is_admin']) {
        $message = [
            'type' => 'text',
            'text' => 'คุณไม่มีสิทธิ์เข้าถึงข้อมูลนี้ 🚫'
        ];
        $lineAPI->pushMessage($userId, $message);
        return;
    }
    
    $message = createSettingsMenuFlexMessage();
    $lineAPI->pushMessage($userId, $message);
}

/**
 * สร้างฟอร์มลงทะเบียน
 */
function createRegistrationForm() {
    return [
        'type' => 'flex',
        'altText' => 'ฟอร์มลงทะเบียน',
        'contents' => [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '📝 ลงทะเบียนเข้าใช้งาน',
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
                        'text' => 'กรุณาระบุหมายเลขห้องของคุณ',
                        'size' => 'md',
                        'weight' => 'bold'
                    ],
                    [
                        'type' => 'text',
                        'text' => 'ตอบกลับด้วยหมายเลขห้อง เช่น "101" หรือ "A201"',
                        'size' => 'sm',
                        'color' => '#666666',
                        'margin' => 'sm',
                        'wrap' => true
                    ]
                ],
                'paddingAll' => '15px'
            ]
        ]
    ];
}

/**
 * สร้าง Flex Message สำหรับแสดงค่าใช้จ่าย
 */
function createExpenseFlexMessage($expenses, $user) {
    $contents = [
        [
            'type' => 'text',
            'text' => '💰 ค่าใช้จ่ายของคุณ',
            'weight' => 'bold',
            'size' => 'lg'
        ],
        [
            'type' => 'separator',
            'margin' => 'md'
        ]
    ];
    
    foreach ($expenses as $expense) {
        $statusColor = $expense['status'] === 'completed' ? '#66BB6A' : '#FF6B6B';
        $statusText = $expense['status'] === 'completed' ? 'ชำระแล้ว' : 'ยังไม่ชำระ';
        
        $contents[] = [
            'type' => 'box',
            'layout' => 'vertical',
            'contents' => [
                [
                    'type' => 'box',
                    'layout' => 'baseline',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => 'บิลเดือน ' . $expense['bill_month'] . '/' . $expense['bill_year'],
                            'size' => 'sm',
                            'weight' => 'bold',
                            'flex' => 3
                        ],
                        [
                            'type' => 'text',
                            'text' => number_format($expense['total_amount']) . ' บาท',
                            'size' => 'sm',
                            'align' => 'end',
                            'flex' => 2
                        ]
                    ]
                ],
                [
                    'type' => 'box',
                    'layout' => 'baseline',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => 'กำหนดชำระ: ' . date('d/m/Y', strtotime($expense['due_date'])),
                            'size' => 'xs',
                            'color' => '#666666',
                            'flex' => 3
                        ],
                        [
                            'type' => 'text',
                            'text' => $statusText,
                            'size' => 'xs',
                            'color' => $statusColor,
                            'align' => 'end',
                            'weight' => 'bold',
                            'flex' => 2
                        ]
                    ],
                    'margin' => 'xs'
                ]
            ],
            'margin' => 'md',
            'paddingAll' => '10px',
            'backgroundColor' => '#F8F9FA',
            'cornerRadius' => '5px'
        ];
    }
    
    return [
        'type' => 'flex',
        'altText' => 'ค่าใช้จ่าย',
        'contents' => [
            'type' => 'bubble',
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => $contents,
                'paddingAll' => '15px'
            ]
        ]
    ];
}

/**
 * สร้างฟอร์มแจ้งซ่อม
 */
function createMaintenanceRequestForm() {
    return [
        'type' => 'flex',
        'altText' => 'แจ้งซ่อม',
        'contents' => [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '🔧 แจ้งซ่อมอุปกรณ์',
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
                        'text' => 'เลือกประเภทการซ่อม:',
                        'size' => 'md',
                        'weight' => 'bold'
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'vertical',
                        'contents' => [
                            [
                                'type' => 'button',
                                'style' => 'secondary',
                                'height' => 'sm',
                                'action' => [
                                    'type' => 'postback',
                                    'label' => '🚿 ระบบน้ำ',
                                    'data' => 'action=maintenance_type&type=water'
                                ]
                            ],
                            [
                                'type' => 'button',
                                'style' => 'secondary',
                                'height' => 'sm',
                                'action' => [
                                    'type' => 'postback',
                                    'label' => '⚡ ระบบไฟฟ้า',
                                    'data' => 'action=maintenance_type&type=electrical'
                                ],
                                'margin' => 'sm'
                            ],
                            [
                                'type' => 'button',
                                'style' => 'secondary',
                                'height' => 'sm',
                                'action' => [
                                    'type' => 'postback',
                                    'label' => '❄️ เครื่องปรับอากาศ',
                                    'data' => 'action=maintenance_type&type=aircon'
                                ],
                                'margin' => 'sm'
                            ],
                            [
                                'type' => 'button',
                                'style' => 'secondary',
                                'height' => 'sm',
                                'action' => [
                                    'type' => 'postback',
                                    'label' => '🚪 ประตู/หน้าต่าง',
                                    'data' => 'action=maintenance_type&type=door_window'
                                ],
                                'margin' => 'sm'
                            ],
                            [
                                'type' => 'button',
                                'style' => 'secondary',
                                'height' => 'sm',
                                'action' => [
                                    'type' => 'postback',
                                    'label' => '🔧 อื่นๆ',
                                    'data' => 'action=maintenance_type&type=other'
                                ],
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
 * สร้าง Flex Message สำหรับข้อมูลห้อง
 */
function createRoomInfoFlexMessage($roomInfo) {
    return [
        'type' => 'flex',
        'altText' => 'ข้อมูลห้องพัก',
        'contents' => [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '🏠 ข้อมูลห้องพัก',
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
                        'text' => 'ห้อง ' . $roomInfo['room_number'],
                        'weight' => 'bold',
                        'size' => 'xl',
                        'color' => '#4ECDC4'
                    ],
                    [
                        'type' => 'text',
                        'text' => $roomInfo['room_type_name'] ?: 'ห้องพัก',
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
                                        'text' => 'ผู้เช่า:',
                                        'size' => 'sm',
                                        'color' => '#666666',
                                        'flex' => 2
                                    ],
                                    [
                                        'type' => 'text',
                                        'text' => trim($roomInfo['first_name'] . ' ' . $roomInfo['last_name']),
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
                                        'text' => 'ค่าเช่า:',
                                        'size' => 'sm',
                                        'color' => '#666666',
                                        'flex' => 2
                                    ],
                                    [
                                        'type' => 'text',
                                        'text' => number_format($roomInfo['monthly_rent']) . ' บาท/เดือน',
                                        'size' => 'sm',
                                        'weight' => 'bold',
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
                                        'text' => 'วันที่เข้าพัก:',
                                        'size' => 'sm',
                                        'color' => '#666666',
                                        'flex' => 2
                                    ],
                                    [
                                        'type' => 'text',
                                        'text' => date('d/m/Y', strtotime($roomInfo['move_in_date'])),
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
            ]
        ]
    ];
}

/**
 * สร้าง Flex Message สำหรับสถานะ
 */
function createStatusFlexMessage($maintenanceStatus, $paymentStatus, $user) {
    // Debug log
    error_log('createStatusFlexMessage - maintenanceStatus: ' . print_r($maintenanceStatus, true));
    
    $contents = [
        [
            'type' => 'text',
            'text' => '📊 สถานะของคุณ',
            'weight' => 'bold',
            'size' => 'lg'
        ],
        [
            'type' => 'separator',
            'margin' => 'md'
        ]
    ];
    
    // แสดงสถานะการชำระเงิน
    if (!empty($paymentStatus)) {
        $contents[] = [
            'type' => 'text',
            'text' => '💰 การชำระเงินค้างชำระ',
            'weight' => 'bold',
            'size' => 'md',
            'margin' => 'md'
        ];
        
        foreach ($paymentStatus as $payment) {
            $contents[] = [
                'type' => 'box',
                'layout' => 'baseline',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => $payment['payment_type'],
                        'size' => 'sm',
                        'flex' => 2
                    ],
                    [
                        'type' => 'text',
                        'text' => number_format($payment['amount']) . ' บาท',
                        'size' => 'sm',
                        'color' => '#FF6B6B',
                        'weight' => 'bold',
                        'align' => 'end',
                        'flex' => 2
                    ]
                ],
                'margin' => 'sm'
            ];
        }
    }
    
    // แสดงสถานะการแจ้งซ่อม
    if (!empty($maintenanceStatus)) {
        $contents[] = [
            'type' => 'text',
            'text' => '🔧 การแจ้งซ่อมล่าสุด',
            'weight' => 'bold',
            'size' => 'md',
            'margin' => 'md'
        ];
        
        foreach ($maintenanceStatus as $maintenance) {
            // ตรวจสอบว่าข้อมูลไม่เป็น null
            if ((!isset($maintenance['category']) || $maintenance['category'] === null || $maintenance['category'] === '') && 
                (!isset($maintenance['status']) || $maintenance['status'] === null || $maintenance['status'] === '')) {
                continue;
            }
            
            $statusColor = [
                'new' => '#FFA726',
                'in_progress' => '#42A5F5',
                'completed' => '#66BB6A',
                'cancelled' => '#EF5350'
            ][$maintenance['status']] ?? '#666666';
            
            $contents[] = [
                'type' => 'box',
                'layout' => 'baseline',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => (isset($maintenance['category']) && $maintenance['category'] !== null && $maintenance['category'] !== '') ? $maintenance['category'] : 'ไม่ระบุ',
                        'size' => 'sm',
                        'flex' => 2
                    ],
                    [
                        'type' => 'text',
                        'text' => (isset($maintenance['status']) && $maintenance['status'] !== null && $maintenance['status'] !== '') ? $maintenance['status'] : 'ไม่ระบุ',
                        'size' => 'sm',
                        'color' => $statusColor,
                        'weight' => 'bold',
                        'align' => 'end',
                        'flex' => 1
                    ]
                ],
                'margin' => 'sm'
            ];
        }
    }
    
    if (empty($paymentStatus) && empty($maintenanceStatus)) {
        $contents[] = [
            'type' => 'text',
            'text' => '✅ ทุกอย่างเรียบร้อย\nไม่มีรายการค้างชำระหรือการแจ้งซ่อม',
            'size' => 'sm',
            'color' => '#66BB6A',
            'margin' => 'md',
            'wrap' => true
        ];
    }
    
    return [
        'type' => 'flex',
        'altText' => 'สถานะ',
        'contents' => [
            'type' => 'bubble',
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => $contents,
                'paddingAll' => '15px'
            ]
        ]
    ];
}

/**
 * สร้าง Flex Message สำหรับข้อมูลติดต่อ
 */
function createContactInfoFlexMessage() {
    return [
        'type' => 'flex',
        'altText' => 'ข้อมูลติดต่อ',
        'contents' => [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '📞 ข้อมูลติดต่อ',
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
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => '📱',
                                'size' => 'sm',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => '081-234-5678',
                                'size' => 'sm',
                                'flex' => 4
                            ]
                        ]
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => '📧',
                                'size' => 'sm',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => 'admin@dormitory.com',
                                'size' => 'sm',
                                'flex' => 4
                            ]
                        ],
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => '🕐',
                                'size' => 'sm',
                                'flex' => 1
                            ],
                            [
                                'type' => 'text',
                                'text' => 'จันทร์-ศุกร์ 8:00-17:00\nเสาร์-อาทิตย์ 9:00-15:00',
                                'size' => 'sm',
                                'flex' => 4,
                                'wrap' => true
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
                            'type' => 'uri',
                            'label' => 'โทรหาเรา',
                            'uri' => 'tel:0812345678'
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
 * สร้าง Flex Message สำหรับความช่วยเหลือ
 */
function createHelpFlexMessage() {
    return [
        'type' => 'flex',
        'altText' => 'ความช่วยเหลือ',
        'contents' => [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '❓ ความช่วยเหลือ',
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
                        'text' => 'คำสั่งที่ใช้ได้:',
                        'weight' => 'bold',
                        'size' => 'md'
                    ],
                    [
                        'type' => 'text',
                        'text' => '• ลงทะเบียน - ลงทะเบียนเข้าใช้งาน\n• ค่าใช้จ่าย - ดูค่าใช้จ่าย\n• แจ้งซ่อม - แจ้งซ่อมอุปกรณ์\n• ข้อมูลห้อง - ดูข้อมูลห้องพัก\n• สถานะ - ดูสถานะต่างๆ\n• ติดต่อ - ข้อมูลติดต่อ',
                        'size' => 'sm',
                        'color' => '#666666',
                        'margin' => 'md',
                        'wrap' => true
                    ],
                    [
                        'type' => 'separator',
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'text',
                        'text' => 'หรือใช้เมนูด้านล่างเพื่อความสะดวก',
                        'size' => 'sm',
                        'color' => '#666666',
                        'margin' => 'md'
                    ]
                ],
                'paddingAll' => '15px'
            ]
        ]
    ];
}

/**
 * ยืนยันการแจ้งซ่อม
 */
function confirmMaintenanceRequest($userId, $params, $lineAPI, $notification, $db) {
    // Implementation for confirming maintenance request
    $message = [
        'type' => 'text',
        'text' => 'ได้รับการแจ้งซ่อมแล้ว ✅\nเราจะดำเนินการโดยเร็วที่สุด'
    ];
    
    $lineAPI->pushMessage($userId, $message);
}

/**
 * ยกเลิกการแจ้งซ่อม
 */
function cancelMaintenanceRequest($userId, $params, $lineAPI, $db) {
    $message = [
        'type' => 'text',
        'text' => 'ยกเลิกการแจ้งซ่อมแล้ว ❌'
    ];
    
    $lineAPI->pushMessage($userId, $message);
}

/**
 * จัดการการเลือกประเภทการซ่อม
 */
function handleMaintenanceTypeSelection($userId, $params, $lineAPI, $db) {
    $user = getUserInfo($userId, $db);
    
    if (!$user || !$user['tenant_id']) {
        $message = [
            'type' => 'text',
            'text' => 'กรุณาลงทะเบียนก่อนใช้งาน\nพิมพ์ "ลงทะเบียน" เพื่อเริ่มต้น'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        return;
    }
    
    $maintenanceType = $params['type'] ?? '';
    
    // แปลงประเภทให้ตรงกับ enum ในฐานข้อมูล
    $typeMapping = [
        'water' => 'plumbing',
        'electrical' => 'electrical', 
        'aircon' => 'air_conditioning',
        'door_window' => 'furniture',
        'other' => 'other'
    ];
    
    $typeNames = [
        'water' => '🚿 ระบบน้ำ',
        'electrical' => '⚡ ระบบไฟฟ้า',
        'aircon' => '❄️ เครื่องปรับอากาศ',
        'door_window' => '🚪 ประตู/หน้าต่าง',
        'other' => '🔧 อื่นๆ'
    ];
    
    $dbCategory = $typeMapping[$maintenanceType] ?? 'other';
    
    $typeName = $typeNames[$maintenanceType] ?? 'ไม่ระบุ';
    
    // อัพเดท session ด้วยประเภทการซ่อมที่เลือก
    $sessionData = json_encode([
        'maintenance_type' => $dbCategory,
        'type_name' => $typeName,
        'step' => 'description'
    ]);
    
    $db->insert(
        "INSERT INTO user_sessions (user_id, session_type, session_data, created_at) 
         VALUES (?, 'maintenance_request', ?, NOW()) 
         ON DUPLICATE KEY UPDATE 
         session_type = 'maintenance_request', 
         session_data = VALUES(session_data), 
         updated_at = NOW()",
        [$userId, $sessionData]
    );
    
    $message = [
        'type' => 'text',
        'text' => "คุณเลือก: {$typeName}\n\nกรุณาระบุรายละเอียดปัญหาที่พบ:\n\nตัวอย่าง:\n- น้ำไม่ไหล\n- หลอดไฟไม่ติด\n- แอร์เสียงดัง\n- ประตูเปิดไม่ได้"
    ];
    
    $lineAPI->pushMessage($userId, [$message]);
}

/**
 * ดูรายละเอียดการชำระเงิน
 */
function viewPaymentDetails($userId, $params, $lineAPI, $db) {
    $message = [
        'type' => 'text',
        'text' => 'รายละเอียดการชำระเงิน 💰'
    ];
    
    $lineAPI->pushMessage($userId, $message);
}

/**
 * จัดการขั้นตอนการลงทะเบียน
 */
function handleRegistrationStep($userId, $text, $session, $lineAPI, $db) {
    $sessionData = json_decode($session['session_data'], true) ?: [];
    $currentStep = $sessionData['step'] ?? 'room';
    
    try {
        if ($currentStep === 'room') {
            // ขั้นตอนที่ 1: รับหมายเลขห้อง
            $roomNumber = trim($text);
            
            if (empty($roomNumber)) {
                $message = [
                    'type' => 'text',
                    'text' => '❌ กรุณาระบุหมายเลขห้อง\n\nตัวอย่าง: 101, A201, B305'
                ];
                $lineAPI->pushMessage($userId, [$message]);
                return;
            }
            
            // ตรวจสอบว่ามีห้องนี้ในระบบหรือไม่
            $room = $db->selectOne(
                "SELECT r.*, r.room_type as room_type_name, r.monthly_rent as price 
                 FROM rooms r 
                 WHERE r.room_number = ?",
                [$roomNumber]
            );
            
            if (!$room) {
                $message = [
                    'type' => 'text',
                    'text' => "❌ ไม่พบห้อง {$roomNumber} ในระบบ\n\nกรุณาตรวจสอบหมายเลขห้องอีกครั้ง หรือติดต่อเจ้าหน้าที่"
                ];
                $lineAPI->pushMessage($userId, [$message]);
                return;
            }
            
            // ตรวจสอบว่าห้องว่างหรือไม่
            if ($room['status'] !== 'available') {
                $message = [
                    'type' => 'text',
                    'text' => "❌ ห้อง {$roomNumber} ไม่ว่าง\n\nสถานะปัจจุบัน: {$room['status']}\nกรุณาติดต่อเจ้าหน้าที่"
                ];
                $lineAPI->pushMessage($userId, [$message]);
                return;
            }
            
            // ขอข้อมูลเพิ่มเติม
            $message = [
                'type' => 'text',
                'text' => "✅ พบห้อง {$roomNumber}\n" .
                         "ประเภท: {$room['room_type_name']}\n" .
                         "ค่าเช่า: " . number_format($room['price']) . " บาท/เดือน\n\n" .
                         "📱 กรุณาระบุเบอร์โทรศัพท์ของคุณ\n" .
                         "ตัวอย่าง: 0812345678"
            ];
            
            // อัพเดท session ให้เก็บข้อมูลห้อง
            $newSessionData = json_encode([
                'step' => 'phone',
                'room_id' => $room['id'],
                'room_number' => $roomNumber
            ]);
            
            $db->update(
                "UPDATE user_sessions SET session_data = ?, updated_at = NOW() WHERE user_id = ?",
                [$newSessionData, $userId]
            );
            
            $lineAPI->pushMessage($userId, [$message]);
            
        } elseif ($currentStep === 'phone') {
            // ขั้นตอนที่ 2: รับเบอร์โทรและทำการลงทะเบียน
            $phone = trim($text);
            
            // ตรวจสอบรูปแบบเบอร์โทร
            if (!preg_match('/^0[0-9]{8,9}$/', $phone)) {
                $message = [
                    'type' => 'text',
                    'text' => '❌ รูปแบบเบอร์โทรไม่ถูกต้อง\n\nกรุณาระบุเบอร์โทร 10 หลัก\nตัวอย่าง: 0812345678'
                ];
                $lineAPI->pushMessage($userId, [$message]);
                return;
            }
            
            $roomId = $sessionData['room_id'];
            $roomNumber = $sessionData['room_number'];
            
            // ตรวจสอบว่ามีผู้เช่าในห้องนี้หรือไม่
            $existingTenant = $db->selectOne(
                "SELECT * FROM tenants WHERE room_id = ? AND phone = ? AND status = 'active'",
                [$roomId, $phone]
            );
            
            if (!$existingTenant) {
                $message = [
                    'type' => 'text',
                    'text' => "❌ ไม่พบข้อมูลผู้เช่าห้อง {$roomNumber} ที่มีเบอร์โทร {$phone}\n\nกรุณาตรวจสอบข้อมูลหรือติดต่อเจ้าหน้าที่"
                ];
                $lineAPI->pushMessage($userId, [$message]);
                return;
            }
            
            // ตรวจสอบว่าผู้เช่าคนนี้ลงทะเบียน LINE แล้วหรือไม่
            $existingLineUser = $db->selectOne(
                "SELECT * FROM line_users WHERE line_user_id != ? AND tenant_id = ?",
                [$userId, $existingTenant['id']]
            );
            
            if ($existingLineUser) {
                $message = [
                    'type' => 'text',
                    'text' => '❌ ผู้เช่าคนนี้ได้ลงทะเบียน LINE แล้ว\n\nหากมีปัญหา กรุณาติดต่อเจ้าหน้าที่'
                ];
                $lineAPI->pushMessage($userId, $message);
                return;
            }
            
            // อัพเดทข้อมูล LINE User
            $db->update(
                "UPDATE line_users SET tenant_id = ?, status = 'active', updated_at = NOW() WHERE line_user_id = ?",
                [$existingTenant['id'], $userId]
            );
            
            // ลบ session
            $db->delete(
                "DELETE FROM user_sessions WHERE user_id = ?",
                [$userId]
            );
            
            // ส่งข้อความยืนยัน
            $tenantName = trim($existingTenant['first_name'] . ' ' . $existingTenant['last_name']);
            $message = [
                'type' => 'text',
                'text' => "🎉 ลงทะเบียนสำเร็จ!\n\n" .
                         "👤 ชื่อ: {$tenantName}\n" .
                         "🏠 ห้อง: {$roomNumber}\n" .
                         "📱 เบอร์: {$phone}\n\n" .
                         "ตอนนี้คุณสามารถใช้งานระบบได้แล้ว ✅"
            ];
            
            $lineAPI->pushMessage($userId, [$message]);
            
            // ตั้งค่า Rich Menu สำหรับสมาชิก
            require_once __DIR__ . '/rich_menu.php';
            $richMenuManager = new RichMenuManager();
            $richMenuResult = $richMenuManager->autoAssignRichMenu($userId);
            
            if ($richMenuResult['success']) {
                logLineActivity('rich_menu_assigned', "Rich Menu assigned to user {$userId} after registration");
            } else {
                logLineActivity('rich_menu_error', "Failed to assign Rich Menu to user {$userId}: " . ($richMenuResult['message'] ?? 'Unknown error'), 'error');
            }
            
            logLineActivity('registration_success', "User {$userId} registered successfully as tenant {$existingTenant['id']}");
        }
        
    } catch (Exception $e) {
        $message = [
            'type' => 'text',
            'text' => '❌ เกิดข้อผิดพลาดในการลงทะเบียน\nกรุณาลองใหม่อีกครั้ง'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        
        logLineActivity('registration_error', "Registration error for user {$userId}: " . $e->getMessage(), 'error');
    }
}

/**
 * จัดการขั้นตอนการแจ้งซ่อม
 */
function handleMaintenanceRequestStep($userId, $text, $session, $lineAPI, $db) {
    $sessionData = json_decode($session['session_data'], true) ?: [];
    
    // ตรวจสอบว่ามีการเลือกประเภทการซ่อมแล้วหรือไม่
    if (!isset($sessionData['maintenance_type'])) {
        $message = [
            'type' => 'text',
            'text' => 'กรุณาเลือกประเภทการซ่อมก่อน\nพิมพ์ "แจ้งซ่อม" เพื่อเริ่มใหม่'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        return;
    }
    
    // รับรายละเอียดการซ่อม
    $description = trim($text);
    if (empty($description)) {
        $message = [
            'type' => 'text',
            'text' => 'กรุณาระบุรายละเอียดการซ่อม'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        return;
    }
    
    // ดึงข้อมูลผู้ใช้
    $user = getUserInfo($userId, $db);
    if (!$user || !$user['tenant_id']) {
        $message = [
            'type' => 'text',
            'text' => 'ไม่พบข้อมูลผู้ใช้ กรุณาลงทะเบียนใหม่'
        ];
        $lineAPI->pushMessage($userId, [$message]);
        return;
    }
    
    // บันทึกการแจ้งซ่อม
    $maintenanceType = $sessionData['maintenance_type'];
    $typeName = $sessionData['type_name'] ?? 'ไม่ระบุ';
    
    // สร้างเลขที่คำขอ
    $requestNumber = 'MR' . date('Ymd') . sprintf('%04d', rand(1, 9999));
    
    $requestId = $db->insert(
        "INSERT INTO maintenance_requests (tenant_id, request_number, title, description, category, priority, status, created_at) 
         VALUES (?, ?, ?, ?, ?, 'medium', 'pending', NOW())",
        [$user['tenant_id'], $requestNumber, $typeName, $description, $maintenanceType]
    );
    
    if ($requestId) {
        // ลบ session
        $db->delete(
            "DELETE FROM user_sessions WHERE user_id = ?",
            [$userId]
        );
        
        // ส่งข้อความยืนยัน
        $typeText = [
            'water' => 'น้ำประปา',
            'electric' => 'ไฟฟ้า',
            'air' => 'เครื่องปรับอากาศ',
            'furniture' => 'เฟอร์นิเจอร์',
            'other' => 'อื่นๆ'
        ];
        
        $message = [
            'type' => 'text',
            'text' => "✅ บันทึกการแจ้งซ่อมเรียบร้อยแล้ว\n\n" .
                     "🔧 ประเภท: " . ($typeText[$maintenanceType] ?? $maintenanceType) . "\n" .
                     "📝 รายละเอียด: {$description}\n" .
                     "📋 หมายเลขคำขอ: #{$requestId}\n\n" .
                     "เจ้าหน้าที่จะติดต่อกลับภายใน 24 ชั่วโมง"
        ];
        
        $lineAPI->pushMessage($userId, [$message]);
        
        // แจ้งเตือนแอดมิน (ถ้ามี)
         // notifyAdminNewMaintenance($userId, $user, $maintenanceType, $description, $requestId, $db);
        
    } else {
        $message = [
            'type' => 'text',
            'text' => 'เกิดข้อผิดพลาดในการบันทึกข้อมูล\nกรุณาลองใหม่อีกครั้ง'
        ];
        $lineAPI->pushMessage($userId, [$message]);
    }
}

// Additional Flex Message creators for admin functions

function createIncomeReportFlexMessage($income, $month) {
    return [
        'type' => 'flex',
        'altText' => 'รายงานรายรับ',
        'contents' => [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '📊 รายงานรายรับ',
                        'weight' => 'bold',
                        'color' => '#FFFFFF',
                        'size' => 'lg'
                    ],
                    [
                        'type' => 'text',
                        'text' => 'เดือน ' . date('m/Y', strtotime($month . '-01')),
                        'color' => '#FFFFFF',
                        'size' => 'sm'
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
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'รายรับทั้งหมด:',
                                'size' => 'sm',
                                'flex' => 2
                            ],
                            [
                                'type' => 'text',
                                'text' => number_format($income['total_received']) . ' บาท',
                                'size' => 'sm',
                                'weight' => 'bold',
                                'color' => '#66BB6A',
                                'align' => 'end',
                                'flex' => 2
                            ]
                        ]
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'ค้างชำระ:',
                                'size' => 'sm',
                                'flex' => 2
                            ],
                            [
                                'type' => 'text',
                                'text' => number_format($income['total_pending']) . ' บาท',
                                'size' => 'sm',
                                'weight' => 'bold',
                                'color' => '#FF6B6B',
                                'align' => 'end',
                                'flex' => 2
                            ]
                        ],
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'จำนวนรายการ:',
                                'size' => 'sm',
                                'flex' => 2
                            ],
                            [
                                'type' => 'text',
                                'text' => $income['total_payments'] . ' รายการ',
                                'size' => 'sm',
                                'align' => 'end',
                                'flex' => 2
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

function createOverdueReportFlexMessage($overduePayments) {
    $contents = [
        [
            'type' => 'text',
            'text' => '⚠️ ผู้ค้างชำระ',
            'weight' => 'bold',
            'size' => 'lg',
            'color' => '#FF6B6B'
        ]
    ];
    
    if (empty($overduePayments)) {
        $contents[] = [
            'type' => 'text',
            'text' => '✅ ไม่มีผู้ค้างชำระ',
            'size' => 'md',
            'color' => '#66BB6A',
            'margin' => 'md'
        ];
    } else {
        $contents[] = [
            'type' => 'separator',
            'margin' => 'md'
        ];
        
        foreach ($overduePayments as $payment) {
            $contents[] = [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => 'ห้อง ' . $payment['room_number'] . ' - ' . $payment['name'],
                        'weight' => 'bold',
                        'size' => 'sm'
                    ],
                    [
                        'type' => 'text',
                        'text' => $payment['payment_type'] . ': ' . number_format($payment['amount']) . ' บาท',
                        'size' => 'xs',
                        'color' => '#666666'
                    ],
                    [
                        'type' => 'text',
                        'text' => 'เกินกำหนด: ' . date('d/m/Y', strtotime($payment['due_date'])),
                        'size' => 'xs',
                        'color' => '#FF6B6B'
                    ]
                ],
                'margin' => 'md',
                'paddingAll' => '10px',
                'backgroundColor' => '#FFF5F5',
                'cornerRadius' => '5px'
            ];
        }
    }
    
    return [
        'type' => 'flex',
        'altText' => 'ผู้ค้างชำระ',
        'contents' => [
            'type' => 'bubble',
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => $contents,
                'paddingAll' => '15px'
            ]
        ]
    ];
}

function createRoomStatusFlexMessage($roomStatus) {
    return [
        'type' => 'flex',
        'altText' => 'สถานะห้อง',
        'contents' => [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '🏠 สถานะห้องพัก',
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
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'ห้องทั้งหมด:',
                                'size' => 'sm',
                                'flex' => 2
                            ],
                            [
                                'type' => 'text',
                                'text' => $roomStatus['total_rooms'] . ' ห้อง',
                                'size' => 'sm',
                                'weight' => 'bold',
                                'align' => 'end',
                                'flex' => 2
                            ]
                        ]
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'ห้องที่มีผู้เช่า:',
                                'size' => 'sm',
                                'flex' => 2
                            ],
                            [
                                'type' => 'text',
                                'text' => $roomStatus['occupied'] . ' ห้อง',
                                'size' => 'sm',
                                'weight' => 'bold',
                                'color' => '#66BB6A',
                                'align' => 'end',
                                'flex' => 2
                            ]
                        ],
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'ห้องว่าง:',
                                'size' => 'sm',
                                'flex' => 2
                            ],
                            [
                                'type' => 'text',
                                'text' => $roomStatus['available'] . ' ห้อง',
                                'size' => 'sm',
                                'weight' => 'bold',
                                'color' => '#4ECDC4',
                                'align' => 'end',
                                'flex' => 2
                            ]
                        ],
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'ห้องซ่อมแซม:',
                                'size' => 'sm',
                                'flex' => 2
                            ],
                            [
                                'type' => 'text',
                                'text' => $roomStatus['maintenance'] . ' ห้อง',
                                'size' => 'sm',
                                'weight' => 'bold',
                                'color' => '#FF6B6B',
                                'align' => 'end',
                                'flex' => 2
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

function createMaintenanceListFlexMessage($maintenanceList) {
    $contents = [
        [
            'type' => 'text',
            'text' => '🔧 รายการแจ้งซ่อม',
            'weight' => 'bold',
            'size' => 'lg'
        ]
    ];
    
    if (empty($maintenanceList)) {
        $contents[] = [
            'type' => 'text',
            'text' => '✅ ไม่มีรายการแจ้งซ่อม',
            'size' => 'md',
            'color' => '#66BB6A',
            'margin' => 'md'
        ];
    } else {
        $contents[] = [
            'type' => 'separator',
            'margin' => 'md'
        ];
        
        foreach ($maintenanceList as $maintenance) {
            $statusColor = [
                'new' => '#FFA726',
                'in_progress' => '#42A5F5',
                'completed' => '#66BB6A'
            ][$maintenance['status']] ?? '#666666';
            
            $contents[] = [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'box',
                        'layout' => 'baseline',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => 'ห้อง ' . $maintenance['room_number'],
                                'weight' => 'bold',
                                'size' => 'sm',
                                'flex' => 2
                            ],
                            [
                                'type' => 'text',
                                'text' => $maintenance['status'],
                                'size' => 'xs',
                                'color' => $statusColor,
                                'weight' => 'bold',
                                'align' => 'end',
                                'flex' => 1
                            ]
                        ]
                    ],
                    [
                        'type' => 'text',
                        'text' => $maintenance['issue_type'] . ': ' . $maintenance['description'],
                        'size' => 'xs',
                        'color' => '#666666',
                        'wrap' => true
                    ]
                ],
                'margin' => 'md',
                'paddingAll' => '10px',
                'backgroundColor' => '#F8F9FA',
                'cornerRadius' => '5px'
            ];
        }
    }
    
    return [
        'type' => 'flex',
        'altText' => 'รายการแจ้งซ่อม',
        'contents' => [
            'type' => 'bubble',
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => $contents,
                'paddingAll' => '15px'
            ]
        ]
    ];
}

function createNotificationMenuFlexMessage() {
    return [
        'type' => 'flex',
        'altText' => 'เมนูส่งแจ้งเตือน',
        'contents' => [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '📢 ส่งแจ้งเตือน',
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
                        'text' => 'เลือกประเภทการแจ้งเตือน:',
                        'size' => 'md',
                        'weight' => 'bold'
                    ],
                    [
                        'type' => 'button',
                        'style' => 'secondary',
                        'height' => 'sm',
                        'action' => [
                            'type' => 'postback',
                            'label' => '💰 แจ้งเตือนการชำระเงิน',
                            'data' => 'action=send_notification&type=payment'
                        ],
                        'margin' => 'md'
                    ],
                    [
                        'type' => 'button',
                        'style' => 'secondary',
                        'height' => 'sm',
                        'action' => [
                            'type' => 'postback',
                            'label' => '📢 ประกาศทั่วไป',
                            'data' => 'action=send_notification&type=general'
                        ],
                        'margin' => 'sm'
                    ]
                ],
                'paddingAll' => '15px'
            ]
        ]
    ];
}

function createSettingsMenuFlexMessage() {
    return [
        'type' => 'flex',
        'altText' => 'เมนูตั้งค่า',
        'contents' => [
            'type' => 'bubble',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '⚙️ ตั้งค่าระบบ',
                        'weight' => 'bold',
                        'color' => '#FFFFFF',
                        'size' => 'lg'
                    ]
                ],
                'backgroundColor' => '#666666',
                'paddingAll' => '15px'
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => 'เข้าสู่ระบบจัดการผ่านเว็บไซต์เพื่อตั้งค่าต่างๆ',
                        'size' => 'sm',
                        'wrap' => true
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
                            'type' => 'uri',
                            'label' => 'เข้าสู่ระบบจัดการ',
                            'uri' => 'https://your-domain.com/admin/login.php'
                        ],
                        'color' => '#666666'
                    ]
                ],
                'paddingAll' => '15px'
            ]
        ]
    ];
}

/**
 * จัดการการส่งแจ้งเตือนจาก Postback
 */
function handleSendNotificationAction($userId, $params, $lineAPI, $notification, $db) {
    // ตรวจสอบสิทธิ์ Admin
    $user = getUserInfo($userId, $db);
    if (!$user || !$user['is_admin']) {
        $message = [
            'type' => 'text',
            'text' => 'คุณไม่มีสิทธิ์เข้าถึงข้อมูลนี้ 🚫'
        ];
        $lineAPI->pushMessage($userId, $message);
        return;
    }
    
    $notificationType = $params['type'] ?? 'general';
    
    switch ($notificationType) {
        case 'payment':
            handlePaymentNotificationRequest($userId, $lineAPI, $notification, $db);
            break;
            
        case 'general':
            handleGeneralNotificationRequest($userId, $lineAPI, $notification, $db);
            break;
            
        default:
            $message = [
                'type' => 'text',
                'text' => 'ประเภทการแจ้งเตือนไม่ถูกต้อง'
            ];
            $lineAPI->pushMessage($userId, $message);
    }
}

/**
 * จัดการคำขอส่งแจ้งเตือนการชำระเงิน
 */
function handlePaymentNotificationRequest($userId, $lineAPI, $notification, $db) {
    // ดึงรายการผู้เช่าที่ค้างชำระ
    $overduePayments = $db->select(
        "SELECT t.*, r.room_number, 
                COALESCE(SUM(CASE WHEN b.status = 'unpaid' THEN b.total_amount ELSE 0 END), 0) as total_overdue
         FROM tenants t 
         JOIN rooms r ON t.room_id = r.id 
         LEFT JOIN bills b ON t.id = b.tenant_id 
         WHERE t.line_user_id IS NOT NULL 
         GROUP BY t.id 
         HAVING total_overdue > 0
         ORDER BY total_overdue DESC"
    );
    
    if (empty($overduePayments)) {
        $message = [
            'type' => 'text',
            'text' => '✅ ไม่มีผู้เช่าที่ค้างชำระในขณะนี้'
        ];
        $lineAPI->pushMessage($userId, $message);
        return;
    }
    
    $sentCount = 0;
    foreach ($overduePayments as $tenant) {
        $result = $notification->sendPaymentReminder(
            $tenant['line_user_id'],
            $tenant['first_name'] . ' ' . $tenant['last_name'],
            $tenant['room_number'],
            'ค่าเช่าและค่าใช้จ่าย',
            $tenant['total_overdue'],
            date('Y-m-d', strtotime('+7 days'))
        );
        
        if ($result) {
            $sentCount++;
        }
    }
    
    $message = [
        'type' => 'text',
        'text' => "📤 ส่งแจ้งเตือนการชำระเงินแล้ว\n\n" .
                 "✅ ส่งสำเร็จ: {$sentCount} ราย\n" .
                 "📊 ทั้งหมด: " . count($overduePayments) . " ราย"
    ];
    
    $lineAPI->pushMessage($userId, $message);
}

/**
 * จัดการคำขอส่งประกาศทั่วไป
 */
function handleGeneralNotificationRequest($userId, $lineAPI, $notification, $db) {
    $message = [
        'type' => 'text',
        'text' => "📝 การส่งประกาศทั่วไป\n\n" .
                 "กรุณาพิมพ์ข้อความที่ต้องการส่งให้ผู้เช่าทุกคน\n\n" .
                 "💡 เคล็ดลับ: ข้อความควรชัดเจนและกระชับ"
    ];
    
    $lineAPI->pushMessage($userId, $message);
    
    // บันทึก session สำหรับรอรับข้อความ
    $db->insert(
        "INSERT INTO user_sessions (user_id, session_type, session_data, created_at, updated_at) 
         VALUES (?, 'general_notification', '{}', NOW(), NOW()) 
         ON DUPLICATE KEY UPDATE 
         session_type = VALUES(session_type), 
         session_data = VALUES(session_data), 
         updated_at = NOW()",
        [$userId]
    );
}

/**
 * จัดการข้อความประกาศทั่วไปจาก Admin
 */
function handleGeneralNotificationMessage($userId, $text, $session, $lineAPI, $db) {
    // ตรวจสอบสิทธิ์ Admin
    $user = getUserInfo($userId, $db);
    if (!$user || !$user['is_admin']) {
        $message = [
            'type' => 'text',
            'text' => 'คุณไม่มีสิทธิ์เข้าถึงข้อมูลนี้ 🚫'
        ];
        $lineAPI->pushMessage($userId, $message);
        return;
    }
    
    $messageText = trim($text);
    if (empty($messageText)) {
        $message = [
            'type' => 'text',
            'text' => 'กรุณาระบุข้อความที่ต้องการส่ง'
        ];
        $lineAPI->pushMessage($userId, $message);
        return;
    }
    
    // ส่งประกาศให้ผู้เช่าทุกคน
    $tenants = $db->select(
        "SELECT line_user_id FROM tenants WHERE line_user_id IS NOT NULL AND line_user_id != ''"
    );
    
    $sentCount = 0;
    foreach ($tenants as $tenant) {
        $result = $lineAPI->pushMessage($tenant['line_user_id'], [
            'type' => 'text',
            'text' => "📢 ประกาศจากผู้จัดการหอพัก\n\n" . $messageText
        ]);
        
        if ($result) {
            $sentCount++;
        }
    }
    
    // ส่งผลลัพธ์กลับให้ Admin
    $confirmMessage = [
        'type' => 'text',
        'text' => "✅ ส่งประกาศเรียบร้อยแล้ว\n\n" .
                 "📊 สถิติการส่ง:\n" .
                 "• ส่งสำเร็จ: {$sentCount} คน\n" .
                 "• ข้อความ: {$messageText}"
    ];
    
    $lineAPI->pushMessage($userId, $confirmMessage);
    
    // ลบ session
    $db->delete(
        "DELETE FROM user_sessions WHERE user_id = ? AND session_type = 'general_notification'",
        [$userId]
    );
}

?>