<?php
/**
 * Admin - ระบบจัดการการแจ้งเตือน
 * Notifications Management
 */

define('SYSTEM_ACCESS', true);
require_once '../../includes/init.php';
require_once '../../includes/auth.php';
require_once '../../line/line_api.php';

// ตรวจสอบสิทธิ์
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../../login.php');
    exit;
}

$db = Database::getInstance();
$lineAPI = new LineAPI();
$errors = [];
$success = '';

// ดึงข้อมูลผู้เช่าที่มี LINE (ใช้ตาราง line_users)
$tenants_with_line = $db->select("
    SELECT t.*, CONCAT(t.first_name, ' ', t.last_name) as full_name, r.room_number, lu.line_user_id, lu.display_name
    FROM tenants t
    INNER JOIN line_users lu ON t.id = lu.tenant_id
    LEFT JOIN rooms r ON t.room_id = r.id
    WHERE t.status = 'active' 
    ORDER BY r.room_number, t.first_name, t.last_name
");
if (!is_array($tenants_with_line)) {
    $tenants_with_line = [];
}

// ดึงข้อมูลผู้เช่าที่ค้างชำระ (ใช้ตาราง line_users)
$overdue_tenants = $db->select("
    SELECT DISTINCT t.*, CONCAT(t.first_name, ' ', t.last_name) as full_name, r.room_number, lu.line_user_id, lu.display_name, COUNT(b.id) as overdue_bills
    FROM tenants t
    INNER JOIN bills b ON t.id = b.tenant_id
    INNER JOIN line_users lu ON t.id = lu.tenant_id
    LEFT JOIN rooms r ON t.room_id = r.id
    WHERE b.status = 'pending' 
    AND b.due_date < CURDATE()
    AND lu.line_user_id IS NOT NULL AND lu.line_user_id != ''
    GROUP BY t.id
    ORDER BY r.room_number
");
if (!is_array($overdue_tenants)) {
    $overdue_tenants = [];
}



// จัดการปุ่มแจ้งเตือนด่วน
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    try {
        if ($action === 'send_payment_reminder') {
            // ส่งแจ้งเตือนการชำระเงินให้ผู้ค้างชำระ
            $sent_count = 0;
            $failed_count = 0;
            
            foreach ($overdue_tenants as $tenant) {
                if (!empty($tenant['line_user_id'])) {
                    $message = "🔔 แจ้งเตือนการชำระเงิน\n\n";
                    $message .= "เรียน คุณ" . $tenant['full_name'] . "\n";
                    $message .= "ห้อง " . $tenant['room_number'] . "\n\n";
                    $message .= "ท่านมีค่าใช้จ่ายค้างชำระ " . $tenant['overdue_bills'] . " บิล\n";
                    $message .= "กรุณาชำระภายในวันที่กำหนด\n\n";
                    $message .= "ขอบคุณครับ/ค่ะ";
                    
                    $textMessage = $lineAPI->createTextMessage($message);
                    $result = $lineAPI->pushMessage($tenant['line_user_id'], [$textMessage]);
                    
                    if ($result['success'] ?? false) {
                        $sent_count++;
                        // บันทึกลงฐานข้อมูล
                        $notification_data = [
                            'tenant_id' => $tenant['id'],
                            'type' => 'bill_reminder',
                            'title' => 'แจ้งเตือนการชำระเงิน',
                            'message' => $message,
                            'status' => 'sent',
                            'sent_at' => date('Y-m-d H:i:s'),
                            'created_at' => date('Y-m-d H:i:s')
                        ];
                        $db->insert('notifications', $notification_data);
                    } else {
                        $failed_count++;
                    }
                }
            }
            
            if ($sent_count > 0) {
                $success = "ส่งแจ้งเตือนการชำระเงินสำเร็จ {$sent_count} คน";
                if ($failed_count > 0) {
                    $success .= " (ส่งไม่สำเร็จ {$failed_count} คน)";
                }
            } else {
                $errors[] = "ไม่สามารถส่งแจ้งเตือนได้";
            }
            
        } elseif ($action === 'send_maintenance_update') {
            // ดึงข้อมูลงานซ่อมบำรุงที่ค้างอยู่
            $maintenance_tenants = $db->select("
                SELECT DISTINCT t.*, r.room_number,
                       COUNT(m.id) as pending_requests
                FROM tenants t 
                LEFT JOIN contracts c ON t.id = c.tenant_id AND c.status = 'active'
                LEFT JOIN rooms r ON c.room_id = r.id
                LEFT JOIN maintenance_requests m ON t.id = m.tenant_id AND m.status IN ('pending', 'in_progress')
                WHERE t.line_user_id IS NOT NULL AND t.line_user_id != ''
                GROUP BY t.id
                HAVING pending_requests > 0
            ");
            
            $sent_count = 0;
            $failed_count = 0;
            
            foreach ($maintenance_tenants as $tenant) {
                $message = "🔧 อัพเดทสถานะการซ่อมบำรุง\n\n";
                $message .= "เรียน คุณ" . $tenant['full_name'] . "\n";
                $message .= "ห้อง " . $tenant['room_number'] . "\n\n";
                $message .= "ท่านมีงานซ่อมบำรุงค้างอยู่ " . $tenant['pending_requests'] . " งาน\n";
                $message .= "เรากำลังดำเนินการแก้ไข\n";
                $message .= "ขออภัยในความไม่สะดวก\n\n";
                $message .= "ขอบคุณครับ/ค่ะ";
                
                $textMessage = $lineAPI->createTextMessage($message);
                $result = $lineAPI->pushMessage($tenant['line_user_id'], $textMessage);
                
                if ($result['success'] ?? false) {
                    $sent_count++;
                    // บันทึกลงฐานข้อมูล
                    $notification_data = [
                        'tenant_id' => $tenant['id'],
                        'type' => 'maintenance',
                        'title' => 'อัพเดทการซ่อมบำรุง',
                        'message' => $message,
                        'status' => 'sent',
                        'sent_at' => date('Y-m-d H:i:s'),
                        'created_at' => date('Y-m-d H:i:s')
                    ];
                    $db->insert('notifications', $notification_data);
                } else {
                    $failed_count++;
                }
            }
            
            if ($sent_count > 0) {
                $success = "ส่งอัพเดทการซ่อมบำรุงสำเร็จ {$sent_count} คน";
                if ($failed_count > 0) {
                    $success .= " (ส่งไม่สำเร็จ {$failed_count} คน)";
                }
            } else {
                $errors[] = "ไม่มีงานซ่อมบำรุงค้างอยู่หรือไม่สามารถส่งได้";
            }
            
        } elseif ($action === 'send_general_announcement') {
            // ส่งประกาศทั่วไปให้ทุกคน
            $sent_count = 0;
            $failed_count = 0;
            
            $message = "📢 ประกาศจากผู้จัดการหอพัก\n\n";
            $message .= "เรียน ผู้เช่าทุกท่าน\n\n";
            $message .= "ขอแจ้งให้ทราบว่า หากมีข้อสงสัยหรือปัญหาใดๆ\n";
            $message .= "สามารถติดต่อผู้จัดการได้ตลอดเวลา\n\n";
            $message .= "ขอบคุณสำหรับความร่วมมือ\n";
            $message .= "ผู้จัดการหอพัก";
            
            foreach ($tenants_with_line as $tenant) {
                $textMessage = $lineAPI->createTextMessage($message);
                $result = $lineAPI->pushMessage($tenant['line_user_id'], $textMessage);
                
                if ($result['success'] ?? false) {
                    $sent_count++;
                    // บันทึกลงฐานข้อมูล
                    $notification_data = [
                        'tenant_id' => $tenant['id'],
                        'type' => 'announcement',
                        'title' => 'ประกาศทั่วไป',
                        'message' => $message,
                        'status' => 'sent',
                        'sent_at' => date('Y-m-d H:i:s'),
                        'created_at' => date('Y-m-d H:i:s')
                    ];
                    $db->insert('notifications', $notification_data);
                } else {
                    $failed_count++;
                }
            }
            
            if ($sent_count > 0) {
                $success = "ส่งประกาศทั่วไปสำเร็จ {$sent_count} คน";
                if ($failed_count > 0) {
                    $success .= " (ส่งไม่สำเร็จ {$failed_count} คน)";
                }
            } else {
                $errors[] = "ไม่สามารถส่งประกาศได้";
            }
        }
        
    } catch (Exception $e) {
        $errors[] = "เกิดข้อผิดพลาด: " . $e->getMessage();
    }
}

// จัดการการส่งข้อความ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'send_message') {
        $recipient_type = $_POST['recipient_type'] ?? '';
        $recipient_ids = $_POST['recipient_ids'] ?? [];
        $message_type = $_POST['message_type'] ?? '';
        $message_title = trim($_POST['message_title'] ?? '');
        $message_content = trim($_POST['message_content'] ?? '');
        $send_immediately = isset($_POST['send_immediately']);
        
        // Validation
        if (empty($recipient_type)) {
            $errors[] = 'กรุณาเลือกประเภทผู้รับ';
        }
        
        if (empty($recipient_ids) && $recipient_type !== 'all') {
            $errors[] = 'กรุณาเลือกผู้รับข้อความ';
        }
        
        if (empty($message_type)) {
            $errors[] = 'กรุณาเลือกประเภทข้อความ';
        }
        
        if (empty($message_title)) {
            $errors[] = 'กรุณากรอกหัวข้อข้อความ';
        }
        
        if (empty($message_content)) {
            $errors[] = 'กรุณากรอกเนื้อหาข้อความ';
        }
        
        if (empty($errors)) {
            try {
                // กำหนดผู้รับ
                $recipients = [];
                
                if ($recipient_type === 'all') {
                    // ส่งให้ทุกคน
                    $all_tenants  = $db->select(
                        "SELECT t.*, lu.line_user_id, lu.display_name FROM tenants t INNER JOIN line_users lu ON t.id = lu.tenant_id",
                        
                    );
                    foreach ($all_tenants as $tenant) {
                        $recipients[] = [
                            'user_id' => $tenant['id'],
                            'line_user_id' => $tenant['line_user_id'],
                            'name' => $tenant['first_name']
                        ];
                    }
                } elseif ($recipient_type === 'selected') {
                    // ส่งให้คนที่เลือก
                    $selected_tenants = $db->select(
                        "SELECT t.*, lu.line_user_id, lu.display_name FROM tenants t INNER JOIN line_users lu ON t.id = lu.tenant_id",
                        
                    );

                    foreach ($selected_tenants as $tenant) {
                        $recipients[] = [
                            'user_id' => $tenant['id'],
                            'line_user_id' => $tenant['line_user_id'],
                            'name' => $tenant['first_name']
                        ];

                    
                    }
                } elseif ($recipient_type === 'overdue') {
                    // ส่งให้คนที่ค้างชำระ
                    $overdue_tenants = $db->select("
                        SELECT DISTINCT t.* FROM tenants t
                        INNER JOIN bills b ON t.id = b.tenant_id
                        WHERE b.status = 'pending' 
                       
                        AND t.line_user_id IS NOT NULL
                    ");
                    foreach ($overdue_tenants as $tenant) {
                        $recipients[] = [
                            'user_id' => $tenant['id'],
                            'line_user_id' => $tenant['line_user_id'],
                            'name' => $tenant['first_name']
                        ];
                    }
                }
                
                if (empty($recipients)) {
                    $errors[] = 'ไม่พบผู้รับข้อความที่มี LINE User ID';
                } else {
                    $sent_count = 0;
                    $failed_count = 0;
                    
                    foreach ($recipients as $recipient) {
                        // สร้างข้อความ
                        $full_message = "📢 {$message_title}\n\n{$message_content}";
                        
                        if ($message_type === 'bill_reminder') {
                            $full_message .= "\n\n💰 กรุณาชำระค่าใช้จ่ายตามกำหนด";
                        } elseif ($message_type === 'maintenance') {
                            $full_message .= "\n\n🔧 ขอบคุณสำหรับการแจ้งซ่อม";
                        } elseif ($message_type === 'announcement') {
                            $full_message .= "\n\n📋 ประกาศจากผู้จัดการหอพัก";
                        }
                        
                        // ส่งข้อความ
                        $textMessage = $lineAPI->createTextMessage($full_message);
                        $result = $lineAPI->pushMessage($recipient['line_user_id'], [$textMessage]);
                        $success_status = $result['success'] ?? false;
                        if ($success_status) {
                            $sent_count++;
                            
                            // บันทึกประวัติการส่ง
                            $notification_data = [
                                'tenant_id' => $recipient['user_id'],
                                'type' => $message_type,
                                'title' => $message_title,
                                'message' => $message_content,
                                'status' => 'sent',
                                'sent_at' => date('Y-m-d H:i:s'),
                                'created_at' => date('Y-m-d H:i:s')
                            ];
                            $db->insert('notifications', $notification_data);
                        } else {
                            $failed_count++;
                            
                            // บันทึกประวัติการส่งที่ล้มเหลว
                            $notification_data = [
                                'tenant_id' => $recipient['user_id'],
                                'type' => $message_type,
                                'title' => $message_title,
                                'message' => $message_content,
                                'status' => 'failed',
                                'created_at' => date('Y-m-d H:i:s')
                            ];
                            $db->insert('notifications', $notification_data);
                        }
                    }
                    
                    if ($sent_count > 0) {
                        $success = "ส่งข้อความสำเร็จ {$sent_count} ข้อความ";
                        if ($failed_count > 0) {
                            $success .= " (ล้มเหลว {$failed_count} ข้อความ)";
                        }
                    } else {
                        $errors[] = 'ไม่สามารถส่งข้อความได้';
                    }
                }
                
            } catch (Exception $e) {
                $errors[] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
            }
        }
    }
}



// ดึงประวัติการส่งข้อความล่าสุด
$recent_notifications = $db->select("
    SELECT n.*, t.full_name as tenant_name, r.room_number
    FROM notifications n
    LEFT JOIN tenants t ON n.tenant_id = t.id
    LEFT JOIN contracts c ON t.id = c.tenant_id AND c.status = 'active'
    LEFT JOIN rooms r ON c.room_id = r.id
    ORDER BY n.created_at DESC
    LIMIT 20
");

// สถิติ
$stats = [
    'total_tenants_with_line' => count($tenants_with_line),
    'overdue_tenants' => count($overdue_tenants),
    'sent_today' => $db->selectOne("SELECT COUNT(*) as count FROM notifications WHERE DATE(created_at) = CURDATE() AND status = 'sent'")['count'] ?? 0,
    'failed_today' => $db->selectOne("SELECT COUNT(*) as count FROM notifications WHERE DATE(created_at) = CURDATE() AND status = 'failed'")['count'] ?? 0
];

include '../../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-header">
                <h1><i class="fas fa-bell"></i> ระบบจัดการการแจ้งเตือน</h1>
            </div>
        </div>
    </div>

    <!-- แสดงข้อความสำเร็จ -->
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- แสดงข้อผิดพลาด -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <h6><i class="fas fa-exclamation-triangle"></i> พบข้อผิดพลาด:</h6>
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- สถิติ -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon bg-primary">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-content">
                    <h3><?= number_format($stats['total_tenants_with_line']) ?></h3>
                    <p>ผู้เช่าที่มี LINE</p>
                </div>
            </div>
        </div>
   
    </div>

    <!-- ปุ่มแจ้งเตือนด่วน -->
 

    <div class="row">
        <!-- ส่งข้อความใหม่ -->
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-paper-plane"></i> ส่งข้อความแจ้งเตือน
                    </h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="notificationForm">
                        <input type="hidden" name="action" value="send_message">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="recipient_type" class="form-label">
                                        ประเภทผู้รับ <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="recipient_type" name="recipient_type" required>
                                        <option value="">เลือกประเภทผู้รับ</option>
                                        <option value="all">ทุกคน (<?= count($tenants_with_line) ?> คน)</option>
                                        <option value="selected">เลือกเอง</option>
                                        <option value="overdue">ค้างชำระ (<?= count($overdue_tenants) ?> คน)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="message_type" class="form-label">
                                        ประเภทข้อความ <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="message_type" name="message_type" required>
                                        <option value="">เลือกประเภทข้อความ</option>
                                        <option value="announcement">ประกาศทั่วไป</option>
                                        <option value="bill_reminder">แจ้งเตือนค่าใช้จ่าย</option>
                                        <option value="maintenance">เรื่องซ่อมบำรุง</option>
                                        <option value="other">อื่นๆ</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- เลือกผู้รับ -->
                        <div class="mb-3" id="recipient_selection" style="display: none;">
                            <label class="form-label">เลือกผู้รับข้อความ</label>
                            <div class="recipient-list">
                                <?php foreach ($tenants_with_line as $tenant): ?>
                                    <div class="form-check">
                                        <input class="form-check-input" 
                                               type="checkbox" 
                                               name="recipient_ids[]" 
                                               value="<?= $tenant['id'] ?>" 
                                               id="tenant_<?= $tenant['id'] ?>">
                                        <label class="form-check-label" for="tenant_<?= $tenant['id'] ?>">
                                            <?= htmlspecialchars($tenant['full_name']) ?>
                                            <?php if ($tenant['room_number']): ?>
                                                <small class="text-muted">(ห้อง <?= htmlspecialchars($tenant['room_number']) ?>)</small>
                                            <?php endif; ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="message_title" class="form-label">
                                หัวข้อข้อความ <span class="text-danger">*</span>
                            </label>
                            <input type="text" 
                                   class="form-control" 
                                   id="message_title" 
                                   name="message_title" 
                                   placeholder="ตัวอย่าง: แจ้งเตือนค่าใช้จ่ายประจำเดือน"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label for="message_content" class="form-label">
                                เนื้อหาข้อความ <span class="text-danger">*</span>
                            </label>
                            <textarea class="form-control" 
                                      id="message_content" 
                                      name="message_content" 
                                      rows="4"
                                      placeholder="กรอกเนื้อหาข้อความที่ต้องการส่ง..."
                                      required></textarea>
                            <div class="form-text">
                                ข้อความจะถูกส่งผ่าน LINE Bot
                            </div>
                        </div>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <button type="button" class="btn btn-secondary me-md-2" onclick="resetForm()">
                                <i class="fas fa-undo"></i> รีเซ็ต
                            </button>
                            <button type="submit" class="btn btn-primary" id="sendBtn">
                                <i class="fas fa-paper-plane"></i> ส่งข้อความ
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- ข้อมูลผู้ค้างชำระ -->
      
    </div>

    <!-- ประวัติการส่งข้อความ -->
   
</div>

<style>
.page-header {
    margin-bottom: 2rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid #dee2e6;
}

.page-header h1 {
    margin: 0;
    color: #495057;
}

.stat-card {
    background: white;
    border-radius: 10px;
    padding: 1.5rem;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    margin-bottom: 1rem;
}

.stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 1rem;
    color: white;
    font-size: 1.5rem;
}

.stat-content h3 {
    margin: 0;
    font-size: 2rem;
    font-weight: bold;
    color: #495057;
}

.stat-content p {
    margin: 0;
    color: #6c757d;
    font-size: 0.9rem;
}

.card {
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border: none;
    border-radius: 10px;
}

.card-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 10px 10px 0 0 !important;
}

.recipient-list {
    max-height: 200px;
    overflow-y: auto;
    border: 1px solid #dee2e6;
    border-radius: 5px;
    padding: 1rem;
}

.overdue-item {
    padding: 0.75rem 0;
    border-bottom: 1px solid #f8f9fa;
}

.overdue-item:last-child {
    border-bottom: none;
}

/* ปุ่มแจ้งเตือนด่วน */
.quick-notification-btn {
    height: 80px;
    border-radius: 10px;
    transition: all 0.3s ease;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.quick-notification-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
}

.quick-notification-btn i {
    font-size: 1.5rem;
    margin-bottom: 5px;
}

.quick-notification-btn small {
    font-size: 0.75rem;
    opacity: 0.8;
}

.btn-warning.quick-notification-btn {
    background: linear-gradient(135deg, #ffc107, #ff8f00);
    border: none;
    color: white;
}

.btn-info.quick-notification-btn {
    background: linear-gradient(135deg, #17a2b8, #0056b3);
    border: none;
    color: white;
}

.btn-primary.quick-notification-btn {
    background: linear-gradient(135deg, #007bff, #0056b3);
    border: none;
    color: white;
}

.form-label {
    font-weight: 600;
    color: #495057;
}

.text-danger {
    color: #dc3545 !important;
}

.btn {
    border-radius: 6px;
    font-weight: 500;
}

.form-control:focus,
.form-select:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
}

.table th {
    border-top: none;
    font-weight: 600;
    color: #495057;
}
</style>

<script>
// จัดการการแสดง/ซ่อนส่วนเลือกผู้รับ
document.getElementById('recipient_type').addEventListener('change', function() {
    const recipientSelection = document.getElementById('recipient_selection');
    const checkboxes = document.querySelectorAll('input[name="recipient_ids[]"]');
    
    if (this.value === 'selected') {
        recipientSelection.style.display = 'block';
        // ต้องเลือกอย่างน้อย 1 คน
        checkboxes.forEach(checkbox => {
            checkbox.required = true;
        });
    } else {
        recipientSelection.style.display = 'none';
        // ไม่ต้องเลือก
        checkboxes.forEach(checkbox => {
            checkbox.required = false;
            checkbox.checked = false;
        });
    }
});

// ฟังก์ชันรีเซ็ตฟอร์ม
function resetForm() {
    document.getElementById('notificationForm').reset();
    document.getElementById('recipient_selection').style.display = 'none';
}

// Auto hide alerts
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        const bsAlert = new bootstrap.Alert(alert);
        bsAlert.close();
    });
}, 5000);

// ป้องกันการส่งซ้ำ
document.getElementById('notificationForm').addEventListener('submit', function() {
    const sendBtn = document.getElementById('sendBtn');
    sendBtn.disabled = true;
    sendBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังส่ง...';
});
</script>

<?php include '../../includes/footer.php'; ?>