<?php
/**
 * Admin - ระบบตั้งค่า
 * Settings Management
 */

define('SYSTEM_ACCESS', true);
require_once '../../includes/init.php';
require_once '../../includes/auth.php';

// ตรวจสอบสิทธิ์
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../../login.php');
    exit;
}

$db = Database::getInstance();

// จัดการการบันทึกการตั้งค่า
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_general'])) {
        // บันทึกการตั้งค่าทั่วไป
        $dormitory_name = trim($_POST['dormitory_name'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $tax_id = trim($_POST['tax_id'] ?? '');
        $website = trim($_POST['website'] ?? '');
        
        // ตรวจสอบข้อมูล
        $errors = [];
        if (empty($dormitory_name)) {
            $errors[] = 'กรุณากรอกชื่อหอพัก';
        }
        
        if (empty($errors)) {
            try {
                // ตรวจสอบว่ามีการตั้งค่าอยู่แล้วหรือไม่
                $existing = $db->selectOne("SELECT id FROM settings WHERE id = 1");
                
                if ($existing) {
                    // อัพเดท
                    $db->update('settings', [
                        'dormitory_name' => $dormitory_name,
                        'address' => $address,
                        'phone' => $phone,
                        'email' => $email,
                        'tax_id' => $tax_id,
                        'website' => $website,
                        'updated_at' => date('Y-m-d H:i:s')
                    ], 'id = 1');
                } else {
                    // เพิ่มใหม่
                    $db->insert('settings', [
                        'id' => 1,
                        'dormitory_name' => $dormitory_name,
                        'address' => $address,
                        'phone' => $phone,
                        'email' => $email,
                        'tax_id' => $tax_id,
                        'website' => $website,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                }
                
                $_SESSION['success'] = 'บันทึกการตั้งค่าทั่วไปเรียบร้อยแล้ว';
            } catch (Exception $e) {
                $_SESSION['error'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
            }
        } else {
            $_SESSION['error'] = implode('<br>', $errors);
        }
        
        header('Location: index.php');
        exit;
    }
    
    if (isset($_POST['save_line'])) {
        // บันทึกการตั้งค่า LINE
        $line_channel_access_token = trim($_POST['line_channel_access_token'] ?? '');
        $line_channel_secret = trim($_POST['line_channel_secret'] ?? '');
        $line_webhook_url = trim($_POST['line_webhook_url'] ?? '');
        $line_enabled = isset($_POST['line_enabled']) ? 1 : 0;
        
        try {
            $existing = $db->selectOne("SELECT id FROM settings WHERE id = 1");
            
            if ($existing) {
                $db->update('settings', [
                    'line_channel_access_token' => $line_channel_access_token,
                    'line_channel_secret' => $line_channel_secret,
                    'line_webhook_url' => $line_webhook_url,
                    'line_enabled' => $line_enabled,
                    'updated_at' => date('Y-m-d H:i:s')
                ], 'id = 1');
            } else {
                $db->insert('settings', [
                    'id' => 1,
                    'line_channel_access_token' => $line_channel_access_token,
                    'line_channel_secret' => $line_channel_secret,
                    'line_webhook_url' => $line_webhook_url,
                    'line_enabled' => $line_enabled,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            }
            
            $_SESSION['success'] = 'บันทึกการตั้งค่า LINE เรียบร้อยแล้ว';
        } catch (Exception $e) {
            $_SESSION['error'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
        
        header('Location: index.php');
        exit;
    }
    
    if (isset($_POST['save_notification'])) {
        // บันทึกการตั้งค่าการแจ้งเตือน
        $notification_rent_due_days = intval($_POST['notification_rent_due_days'] ?? 3);
        $notification_overdue_days = intval($_POST['notification_overdue_days'] ?? 1);
        $notification_maintenance_enabled = isset($_POST['notification_maintenance_enabled']) ? 1 : 0;
        $notification_payment_enabled = isset($_POST['notification_payment_enabled']) ? 1 : 0;
        
        try {
            $existing = $db->selectOne("SELECT id FROM settings WHERE id = 1");
            
            if ($existing) {
                $db->update('settings', [
                    'notification_rent_due_days' => $notification_rent_due_days,
                    'notification_overdue_days' => $notification_overdue_days,
                    'notification_maintenance_enabled' => $notification_maintenance_enabled,
                    'notification_payment_enabled' => $notification_payment_enabled,
                    'updated_at' => date('Y-m-d H:i:s')
                ], 'id = 1');
            } else {
                $db->insert('settings', [
                    'id' => 1,
                    'notification_rent_due_days' => $notification_rent_due_days,
                    'notification_overdue_days' => $notification_overdue_days,
                    'notification_maintenance_enabled' => $notification_maintenance_enabled,
                    'notification_payment_enabled' => $notification_payment_enabled,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            }
            
            $_SESSION['success'] = 'บันทึกการตั้งค่าการแจ้งเตือนเรียบร้อยแล้ว';
        } catch (Exception $e) {
            $_SESSION['error'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
        
        header('Location: index.php');
        exit;
    }
}

// ดึงข้อมูลการตั้งค่าปัจจุบัน
$settings = $db->selectOne("SELECT * FROM settings WHERE id = 1") ?? [];

// ข้อมูลสถิติระบบ
$stats = [
    'total_rooms' => $db->selectOne("SELECT COUNT(*) as count FROM rooms")['count'] ?? 0,
    'occupied_rooms' => $db->selectOne("SELECT COUNT(*) as count FROM rooms WHERE status = 'occupied'")['count'] ?? 0,
    'total_tenants' => $db->selectOne("SELECT COUNT(*) as count FROM tenants WHERE status = 'active'")['count'] ?? 0,
    'pending_maintenance' => $db->selectOne("SELECT COUNT(*) as count FROM maintenance_requests WHERE status IN ('pending', 'in_progress')")['count'] ?? 0,
    'overdue_payments' => $db->selectOne("SELECT COUNT(*) as count FROM payments WHERE status = 'pending' AND payment_date < CURDATE()")['count'] ?? 0
];

$pageTitle = 'ตั้งค่าระบบ';
include '../../includes/header.php';
?>

<div class="settings-page">
    <!-- Header -->
    <div class="page-header">
        <div class="header-content">
            <h1>⚙️ ตั้งค่าระบบ</h1>
            <p>จัดการการตั้งค่าทั่วไป, LINE Integration และการแจ้งเตือน</p>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i> <?= $_SESSION['success'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle"></i> <?= $_SESSION['error'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <!-- System Overview -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">📊 ภาพรวมระบบ</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-2 col-sm-4 col-6">
                            <div class="stat-card">
                                <div class="stat-icon bg-primary">
                                    <i class="fas fa-door-open"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?= number_format($stats['total_rooms']) ?></h3>
                                    <p>ห้องทั้งหมด</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-2 col-sm-4 col-6">
                            <div class="stat-card">
                                <div class="stat-icon bg-success">
                                    <i class="fas fa-home"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?= number_format($stats['occupied_rooms']) ?></h3>
                                    <p>ห้องที่มีผู้เช่า</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-2 col-sm-4 col-6">
                            <div class="stat-card">
                                <div class="stat-icon bg-info">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?= number_format($stats['total_tenants']) ?></h3>
                                    <p>ผู้เช่าทั้งหมด</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-2 col-sm-4 col-6">
                            <div class="stat-card">
                                <div class="stat-icon bg-warning">
                                    <i class="fas fa-tools"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?= number_format($stats['pending_maintenance']) ?></h3>
                                    <p>งานซ่อมรอดำเนินการ</p>
                                </div>
                            </div>
                        </div>
                        
                       
                        
                        <div class="col-md-2 col-sm-4 col-6">
                            <div class="stat-card">
                                <div class="stat-icon bg-secondary">
                                    <i class="fas fa-cog"></i>
                                </div>
                                <div class="stat-info">
                                    <h3>v1.0</h3>
                                    <p>เวอร์ชันระบบ</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Settings Tabs -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" id="settingsTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="general-tab" data-bs-toggle="tab" data-bs-target="#general" type="button" role="tab">
                                <i class="fas fa-cog"></i> ตั้งค่าทั่วไป
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="line-tab" data-bs-toggle="tab" data-bs-target="#line" type="button" role="tab">
                                <i class="fab fa-line"></i> LINE Integration
                            </button>
                        </li>
                        
                    </ul>
                </div>
                
                <div class="card-body">
                    <div class="tab-content" id="settingsTabsContent">
                        <!-- General Settings -->
                        <div class="tab-pane fade show active" id="general" role="tabpanel">
                            <form method="POST" class="needs-validation" novalidate>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="dormitory_name" class="form-label">ชื่อหอพัก <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="dormitory_name" name="dormitory_name" 
                                                   value="<?= htmlspecialchars($settings['dormitory_name'] ?? '') ?>" required>
                                            <div class="invalid-feedback">กรุณากรอกชื่อหอพัก</div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="phone" class="form-label">เบอร์โทรศัพท์</label>
                                            <input type="tel" class="form-control" id="phone" name="phone" 
                                                   value="<?= htmlspecialchars($settings['phone'] ?? '') ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="email" class="form-label">อีเมล</label>
                                            <input type="email" class="form-control" id="email" name="email" 
                                                   value="<?= htmlspecialchars($settings['email'] ?? '') ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="address" class="form-label">ที่อยู่</label>
                                            <textarea class="form-control" id="address" name="address" rows="3"><?= htmlspecialchars($settings['address'] ?? '') ?></textarea>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="tax_id" class="form-label">เลขประจำตัวผู้เสียภาษี</label>
                                            <input type="text" class="form-control" id="tax_id" name="tax_id" 
                                                   value="<?= htmlspecialchars($settings['tax_id'] ?? '') ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="website" class="form-label">เว็บไซต์</label>
                                            <input type="url" class="form-control" id="website" name="website" 
                                                   value="<?= htmlspecialchars($settings['website'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="text-end">
                                    <button type="submit" name="save_general" class="btn btn-primary">
                                        <i class="fas fa-save"></i> บันทึกการตั้งค่าทั่วไป
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- LINE Settings -->
                        <div class="tab-pane fade" id="line" role="tabpanel">
                            <form method="POST" class="needs-validation" novalidate>
                                <div class="row">
                                    <div class="col-12">
                                        <div class="alert alert-info">
                                            <i class="fas fa-info-circle"></i>
                                            <strong>คำแนะนำ:</strong> สำหรับการตั้งค่า LINE Bot กรุณาไปที่ 
                                            <a href="https://developers.line.biz/" target="_blank">LINE Developers Console</a> 
                                            เพื่อสร้าง Channel และรับ Access Token
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="line_enabled" name="line_enabled" 
                                                       <?= !empty($settings['line_enabled']) ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="line_enabled">
                                                    เปิดใช้งาน LINE Integration
                                                </label>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="line_channel_access_token" class="form-label">Channel Access Token</label>
                                            <input type="password" class="form-control" id="line_channel_access_token" name="line_channel_access_token" 
                                                   value="<?= htmlspecialchars($settings['line_channel_access_token'] ?? '') ?>">
                                            <div class="form-text">Token สำหรับการเชื่อมต่อกับ LINE API</div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="line_channel_secret" class="form-label">Channel Secret</label>
                                            <input type="password" class="form-control" id="line_channel_secret" name="line_channel_secret" 
                                                   value="<?= htmlspecialchars($settings['line_channel_secret'] ?? '') ?>">
                                            <div class="form-text">Secret สำหรับการยืนยันตัวตน</div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="line_webhook_url" class="form-label">Webhook URL</label>
                                            <input type="url" class="form-control" id="line_webhook_url" name="line_webhook_url" 
                                                   value="<?= htmlspecialchars($settings['line_webhook_url'] ?? '') ?>">
                                            <div class="form-text">URL สำหรับรับข้อความจาก LINE</div>
                                        </div>
                                        
                                        <div class="alert alert-warning">
                                            <i class="fas fa-exclamation-triangle"></i>
                                            <strong>หมายเหตุ:</strong> ข้อมูลเหล่านี้เป็นความลับ กรุณาเก็บรักษาไว้อย่างปลอดภัย
                                        </div>
                                        
                                        <div class="card">
                                            <div class="card-header">
                                                <h6 class="mb-0">🔗 ลิงก์สำคัญ</h6>
                                            </div>
                                            <div class="card-body">
                                                <p><strong>Webhook URL:</strong><br>
                                                <code><?= $_SERVER['HTTP_HOST'] ?>/projectLinebook/line/webhook.php</code></p>
                                                
                                                <p><strong>Rich Menu URL:</strong><br>
                                                <code><?= $_SERVER['HTTP_HOST'] ?>/projectLinebook/line/rich_menu.php</code></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="text-end">
                                    <button type="submit" name="save_line" class="btn btn-success">
                                        <i class="fab fa-line"></i> บันทึกการตั้งค่า LINE
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Notification Settings -->
                        <div class="tab-pane fade" id="notification" role="tabpanel">
                            <form method="POST" class="needs-validation" novalidate>
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6 class="mb-3">⏰ การแจ้งเตือนค่าเช่า</h6>
                                        
                                        <div class="mb-3">
                                            <label for="notification_rent_due_days" class="form-label">แจ้งเตือนก่อนครบกำหนด (วัน)</label>
                                            <input type="number" class="form-control" id="notification_rent_due_days" name="notification_rent_due_days" 
                                                   value="<?= htmlspecialchars($settings['notification_rent_due_days'] ?? '3') ?>" min="1" max="30">
                                            <div class="form-text">แจ้งเตือนผู้เช่าก่อนครบกำหนดชำระค่าเช่า</div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="notification_overdue_days" class="form-label">แจ้งเตือนค้างชำระ (วัน)</label>
                                            <input type="number" class="form-control" id="notification_overdue_days" name="notification_overdue_days" 
                                                   value="<?= htmlspecialchars($settings['notification_overdue_days'] ?? '1') ?>" min="1" max="30">
                                            <div class="form-text">แจ้งเตือนเมื่อค้างชำระเกินกำหนด</div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <h6 class="mb-3">🔔 การแจ้งเตือนอื่นๆ</h6>
                                        
                                        <div class="mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="notification_maintenance_enabled" name="notification_maintenance_enabled" 
                                                       <?= !empty($settings['notification_maintenance_enabled']) ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="notification_maintenance_enabled">
                                                    แจ้งเตือนงานซ่อมบำรุง
                                                </label>
                                            </div>
                                            <div class="form-text">แจ้งเตือนเมื่อมีการแจ้งซ่อมใหม่หรืออัพเดทสถานะ</div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="notification_payment_enabled" name="notification_payment_enabled" 
                                                       <?= !empty($settings['notification_payment_enabled']) ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="notification_payment_enabled">
                                                    แจ้งเตือนการชำระเงิน
                                                </label>
                                            </div>
                                            <div class="form-text">แจ้งเตือนเมื่อมีการชำระเงินเสร็จสิ้น</div>
                                        </div>
                                        
                                        <div class="alert alert-info">
                                            <i class="fas fa-info-circle"></i>
                                            <strong>หมายเหตุ:</strong> การแจ้งเตือนจะทำงานผ่าน LINE Bot เมื่อเปิดใช้งาน LINE Integration
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="text-end">
                                    <button type="submit" name="save_notification" class="btn btn-warning">
                                        <i class="fas fa-bell"></i> บันทึกการตั้งค่าการแจ้งเตือน
                                    </button>
                                </div>
                            </form>
                        </div>

               
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.settings-page {
    padding: 20px;
}

.page-header {
    margin-bottom: 30px;
    padding-bottom: 20px;
    border-bottom: 1px solid #dee2e6;
}

.page-header h1 {
    margin: 0;
    color: #2c3e50;
    font-size: 2rem;
}

.page-header p {
    margin: 5px 0 0 0;
    color: #6c757d;
}

.stat-card {
    display: flex;
    align-items: center;
    padding: 15px;
    background: white;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    margin-bottom: 15px;
}

.stat-icon {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
    color: white;
    font-size: 1.2rem;
}

.stat-info h3 {
    margin: 0;
    font-size: 1.5rem;
    font-weight: 700;
    color: #2c3e50;
}

.stat-info p {
    margin: 0;
    font-size: 0.9rem;
    color: #6c757d;
}

.card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
}

.card-header {
    background: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
    border-radius: 15px 15px 0 0 !important;
}

.nav-tabs .nav-link {
    border: none;
    color: #6c757d;
    font-weight: 500;
}

.nav-tabs .nav-link.active {
    background: white;
    color: #495057;
    border-bottom: 3px solid #007bff;
}

.form-control, .form-select {
    border-radius: 8px;
    border: 1px solid #dee2e6;
}

.form-control:focus, .form-select:focus {
    border-color: #80bdff;
    box-shadow: 0 0 0 0.2rem rgba(0,123,255,.25);
}

.btn {
    border-radius: 8px;
    font-weight: 500;
}

.alert {
    border-radius: 10px;
    border: none;
}

@media (max-width: 768px) {
    .stat-card {
        flex-direction: column;
        text-align: center;
    }
    
    .stat-icon {
        margin-right: 0;
        margin-bottom: 10px;
    }
}
</style>

<script>
// Form validation
(function() {
    'use strict';
    window.addEventListener('load', function() {
        var forms = document.getElementsByClassName('needs-validation');
        var validation = Array.prototype.filter.call(forms, function(form) {
            form.addEventListener('submit', function(event) {
                if (form.checkValidity() === false) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            }, false);
        });
    }, false);
})();

// Auto hide alerts
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        if (alert.classList.contains('alert-success')) {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        }
    });
}, 5000);

// Toggle password visibility
function togglePassword(inputId) {
    const input = document.getElementById(inputId);
    const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
    input.setAttribute('type', type);
}
</script>

<?php include '../../includes/footer.php'; ?>