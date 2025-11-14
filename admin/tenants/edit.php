<?php
/**
 * Admin - แก้ไขข้อมูลผู้เช่า
 * Edit Tenant Information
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
$errors = [];
$success = false;

// ตรวจสอบ ID ผู้เช่า
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$tenant_id = intval($_GET['id']);

// ดึงข้อมูลผู้เช่า
$tenant = $db->selectOne(
    "SELECT t.*, r.room_number, r.room_type, r.monthly_rent, r.deposit
     FROM tenants t
     LEFT JOIN rooms r ON t.room_id = r.id
     WHERE t.id = ?",
    [$tenant_id]
);

if (!$tenant) {
    header('Location: index.php?error=tenant_not_found');
    exit;
}

// ดึงรายการห้องว่าง (รวมห้องปัจจุบันของผู้เช่า)
$available_rooms = $db->select(
    "SELECT id, room_number, room_type, monthly_rent, deposit 
     FROM rooms 
     WHERE status = 'available' OR id = ?
     ORDER BY CAST(room_number AS UNSIGNED)",
    [$tenant['room_id']]
);

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $id_card = trim($_POST['id_card'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $emergency_name = trim($_POST['emergency_name'] ?? '');
    $emergency_phone = trim($_POST['emergency_phone'] ?? '');
    $room_id = intval($_POST['room_id'] ?? 0);
    $move_in_date = $_POST['move_in_date'] ?? '';
    $contract_months = intval($_POST['contract_months'] ?? 12);
    $deposit_paid = floatval($_POST['deposit_amount'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    $status = $_POST['status'] ?? 'active';
    
    // Validation
    if (empty($first_name)) {
        $errors[] = 'กรุณากรอกชื่อ';
    }
    
    if (empty($last_name)) {
        $errors[] = 'กรุณากรอกนามสกุล';
    }
    
    if (empty($id_card)) {
        $errors[] = 'กรุณากรอกเลขบัตรประชาชน';
    } elseif (strlen($id_card) !== 13 || !ctype_digit($id_card)) {
        $errors[] = 'เลขบัตรประชาชนต้องเป็นตัวเลข 13 หลัก';
    }
    
    if (empty($phone)) {
        $errors[] = 'กรุณากรอกเบอร์โทรศัพท์';
    }
    
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
    }
    
    if ($room_id <= 0) {
        $errors[] = 'กรุณาเลือกห้อง';
    }
    
    if (empty($move_in_date)) {
        $errors[] = 'กรุณาเลือกวันที่เข้าพัก';
    }
    
    if ($contract_months < 1) {
        $errors[] = 'ระยะเวลาสัญญาต้องมากกว่า 0 เดือน';
    }
    
    // ตรวจสอบว่าเลขบัตรประชาชนซ้ำหรือไม่ (ยกเว้นผู้เช่าปัจจุบัน)
    if (empty($errors)) {
        $existing_tenant = $db->selectOne(
            "SELECT id FROM tenants WHERE id_card = ? AND id != ? AND status != 'inactive'",
            [$id_card, $tenant_id]
        );
        
        if ($existing_tenant) {
            $errors[] = 'เลขบัตรประชาชนนี้มีอยู่ในระบบแล้ว';
        }
    }
    
    // ตรวจสอบการเปลี่ยนห้อง
    $room_changed = ($room_id != $tenant['room_id']);
    if ($room_changed && empty($errors)) {
        $room_check = $db->selectOne(
            "SELECT status FROM rooms WHERE id = ?",
            [$room_id]
        );
        
        if (!$room_check || $room_check['status'] !== 'available') {
            $errors[] = 'ห้องที่เลือกไม่ว่างแล้ว';
        }
    }
    
    // บันทึกข้อมูล
    if (empty($errors)) {
        try {
            $db->getConnection()->beginTransaction();
            
            // คำนวณวันสิ้นสุดสัญญา
            $contract_end_date = date('Y-m-d', strtotime($move_in_date . ' + ' . $contract_months . ' months'));
            
            // อัพเดทข้อมูลผู้เช่า
            $update_result = $db->update(
                "UPDATE tenants SET 
                    first_name = ?, last_name = ?, id_card = ?, phone = ?, email = ?,
                    emergency_name = ?, emergency_phone = ?, room_id = ?,
                    move_in_date = ?, contract_end_date = ?, deposit_paid = ?,
                    notes = ?, status = ?, updated_at = NOW()
                 WHERE id = ?",
                [
                    $first_name, $last_name, $id_card, $phone, $email,
                    $emergency_name, $emergency_phone, $room_id,
                    $move_in_date, $contract_end_date, $deposit_paid,
                    $notes, $status, $tenant_id
                ]
            );
            
            if (!$update_result) {
                throw new Exception('ไม่สามารถอัพเดทข้อมูลผู้เช่าได้');
            }
            
            // จัดการการเปลี่ยนห้อง
            if ($room_changed) {
                // ปล่อยห้องเดิม
                $db->update(
                    "UPDATE rooms SET status = 'available', tenant_id = NULL WHERE id = ?",
                    [$tenant['room_id']]
                );
                
                // จองห้องใหม่
                $db->update(
                    "UPDATE rooms SET status = 'occupied', tenant_id = ? WHERE id = ?",
                    [$tenant_id, $room_id]
                );
                
                // บันทึกประวัติการย้ายห้อง
                $old_room = $db->selectOne("SELECT room_number FROM rooms WHERE id = ?", [$tenant['room_id']]);
                $new_room = $db->selectOne("SELECT room_number FROM rooms WHERE id = ?", [$room_id]);
                
                $db->insert(
                    "INSERT INTO tenant_history (tenant_id, action, details, created_at) 
                     VALUES (?, 'room_change', ?, NOW())",
                    [$tenant_id, "ย้ายจากห้อง {$old_room['room_number']} ไปห้อง {$new_room['room_number']}"]
                );
            }
            
            // บันทึกประวัติการแก้ไข
            $db->insert(
                "INSERT INTO tenant_history (tenant_id, action, details, created_at) 
                 VALUES (?, 'update', 'แก้ไขข้อมูลผู้เช่า', NOW())",
                [$tenant_id]
            );
            
            $db->getConnection()->commit();
            $success = true;
            
            // Redirect หลังจากบันทึกสำเร็จ
            header('Location: index.php?success=updated');
            exit;
            
        } catch (Exception $e) {
            $db->getConnection()->rollBack();
            $errors[] = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'แก้ไขข้อมูลผู้เช่า';
include '../../includes/header.php';
?>

<div class="edit-tenant">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>✏️ แก้ไขข้อมูลผู้เช่า</h1>
            <p>แก้ไขข้อมูลผู้เช่า: <strong><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></strong></p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="icon">🔙</i> กลับ
            </a>
        </div>
    </div>

    <!-- Current Info Card -->
    <div class="current-info-card">
        <div class="info-header">
            <h3>📋 ข้อมูลปัจจุบัน</h3>
        </div>
        <div class="info-content">
            <div class="info-row">
                <div class="info-item">
                    <strong>ห้อง:</strong> <?= htmlspecialchars($tenant['room_number'] ?? 'ไม่ระบุ') ?>
                </div>
                <div class="info-item">
                    <strong>สถานะ:</strong> 
                    <span class="status-badge status-<?= $tenant['status'] ?>">
                        <?php
                        $status_text = [
                            'active' => 'อยู่อาศัย',
                            'inactive' => 'ย้ายออก',
                            'pending' => 'รอเข้าพัก'
                        ];
                        echo $status_text[$tenant['status']] ?? $tenant['status'];
                        ?>
                    </span>
                </div>
                <div class="info-item">
                    <strong>วันที่เข้าพัก:</strong> <?= date('d/m/Y', strtotime($tenant['move_in_date'])) ?>
                </div>
                <div class="info-item">
                    <strong>สิ้นสุดสัญญา:</strong> <?= date('d/m/Y', strtotime($tenant['contract_end_date'])) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success">
            ✅ บันทึกข้อมูลเรียบร้อยแล้ว
        </div>
    <?php endif; ?>

    <!-- Edit Form -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">แก้ไขข้อมูลผู้เช่า</h5>
        </div>
        <div class="card-body">
            <form method="POST" class="needs-validation" novalidate>
                <!-- ข้อมูลส่วนตัว -->
                <div class="section-header">
                    <h6>👤 ข้อมูลส่วนตัว</h6>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="first_name" class="form-label">ชื่อ <span class="text-danger">*</span></label>
                        <input type="text" 
                               class="form-control" 
                               id="first_name" 
                               name="first_name" 
                               value="<?= htmlspecialchars($_POST['first_name'] ?? $tenant['first_name']) ?>"
                               maxlength="100"
                               required>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="last_name" class="form-label">นามสกุล <span class="text-danger">*</span></label>
                        <input type="text" 
                               class="form-control" 
                               id="last_name" 
                               name="last_name" 
                               value="<?= htmlspecialchars($_POST['last_name'] ?? $tenant['last_name']) ?>"
                               maxlength="100"
                               required>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="id_card" class="form-label">เลขบัตรประชาชน <span class="text-danger">*</span></label>
                        <input type="text" 
                               class="form-control" 
                               id="id_card" 
                               name="id_card" 
                               value="<?= htmlspecialchars($_POST['id_card'] ?? $tenant['id_card']) ?>"
                               maxlength="13"
                               pattern="[0-9]{13}"
                               required>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="phone" class="form-label">เบอร์โทรศัพท์ <span class="text-danger">*</span></label>
                        <input type="tel" 
                               class="form-control" 
                               id="phone" 
                               name="phone" 
                               value="<?= htmlspecialchars($_POST['phone'] ?? $tenant['phone']) ?>"
                               maxlength="20"
                               required>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="email" class="form-label">อีเมล</label>
                    <input type="email" 
                           class="form-control" 
                           id="email" 
                           name="email" 
                           value="<?= htmlspecialchars($_POST['email'] ?? $tenant['email']) ?>"
                           maxlength="100">
                </div>

                <!-- ข้อมูลผู้ติดต่อฉุกเฉิน -->
                <div class="section-header">
                    <h6>🚨 ข้อมูลผู้ติดต่อฉุกเฉิน</h6>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="emergency_name" class="form-label">ชื่อผู้ติดต่อฉุกเฉิน</label>
                        <input type="text" 
                               class="form-control" 
                               id="emergency_name" 
                               name="emergency_name" 
                               value="<?= htmlspecialchars($_POST['emergency_name'] ?? $tenant['emergency_name']) ?>"
                               maxlength="255">
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="emergency_phone" class="form-label">เบอร์โทรผู้ติดต่อฉุกเฉิน</label>
                        <input type="tel" 
                               class="form-control" 
                               id="emergency_phone" 
                               name="emergency_phone" 
                               value="<?= htmlspecialchars($_POST['emergency_phone'] ?? $tenant['emergency_phone']) ?>"
                               maxlength="20">
                    </div>
                </div>

                <!-- ข้อมูลห้องพักและสัญญา -->
                <div class="section-header">
                    <h6>🏠 ข้อมูลห้องพักและสัญญา</h6>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="room_id" class="form-label">ห้อง <span class="text-danger">*</span></label>
                        <select class="form-select" id="room_id" name="room_id" required>
                            <option value="">เลือกห้อง</option>
                            <?php foreach ($available_rooms as $room): ?>
                                <option value="<?= $room['id'] ?>" 
                                        <?= (($_POST['room_id'] ?? $tenant['room_id']) == $room['id']) ? 'selected' : '' ?>
                                        data-rent="<?= $room['monthly_rent'] ?>"
                                        data-deposit="<?= $room['deposit'] ?>">
                                    ห้อง <?= htmlspecialchars($room['room_number']) ?> 
                                    (<?= htmlspecialchars($room['room_type']) ?>) 
                                    - <?= number_format($room['monthly_rent']) ?> บาท/เดือน
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="status" class="form-label">สถานะ</label>
                        <select class="form-select" id="status" name="status">
                            <option value="active" <?= (($_POST['status'] ?? $tenant['status']) === 'active') ? 'selected' : '' ?>>อยู่อาศัย</option>
                            <option value="pending" <?= (($_POST['status'] ?? $tenant['status']) === 'pending') ? 'selected' : '' ?>>รอเข้าพัก</option>
                            <option value="inactive" <?= (($_POST['status'] ?? $tenant['status']) === 'inactive') ? 'selected' : '' ?>>ย้ายออก</option>
                        </select>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label for="move_in_date" class="form-label">วันที่เข้าพัก <span class="text-danger">*</span></label>
                        <input type="date" 
                               class="form-control" 
                               id="move_in_date" 
                               name="move_in_date" 
                               value="<?= $_POST['move_in_date'] ?? $tenant['move_in_date'] ?>"
                               required>
                    </div>
                    
                    <div class="col-md-4 mb-3">
                        <label for="contract_months" class="form-label">ระยะเวลาสัญญา (เดือน) <span class="text-danger">*</span></label>
                        <input type="number" 
                               class="form-control" 
                               id="contract_months" 
                               name="contract_months" 
                               value="<?= $_POST['contract_months'] ?? (int)((strtotime($tenant['contract_end_date']) - strtotime($tenant['move_in_date'])) / (30 * 24 * 60 * 60)) ?>"
                               min="1" 
                               max="60"
                               required>
                    </div>
                    
                    <div class="col-md-4 mb-3">
                        <label for="deposit_amount" class="form-label">เงินมัดจำที่ชำระ (บาท)</label>
                        <input type="number" 
                               class="form-control" 
                               id="deposit_amount" 
                               name="deposit_amount" 
                               value="<?= $_POST['deposit_amount'] ?? $tenant['deposit_paid'] ?>"
                               min="0" 
                               step="0.01">
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="notes" class="form-label">หมายเหตุ</label>
                    <textarea class="form-control" 
                              id="notes" 
                              name="notes" 
                              rows="3" 
                              maxlength="1000"><?= htmlspecialchars($_POST['notes'] ?? $tenant['notes']) ?></textarea>
                </div>

                <!-- ปุ่มบันทึก -->
                <div class="d-flex justify-content-end gap-2">
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> ยกเลิก
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> บันทึกการเปลี่ยนแปลง
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.edit-tenant {
    padding: 20px;
    max-width: 1200px;
    margin: 0 auto;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    padding: 20px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 12px;
    color: white;
}

.header-content h1 {
    margin: 0 0 5px 0;
    font-size: 2rem;
}

.header-content p {
    margin: 0;
    opacity: 0.9;
}

.current-info-card {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    margin-bottom: 20px;
    overflow: hidden;
}

.info-header {
    background: #f8f9fa;
    padding: 15px 20px;
    border-bottom: 1px solid #dee2e6;
}

.info-header h3 {
    margin: 0;
    font-size: 1.1rem;
    color: #495057;
}

.info-content {
    padding: 20px;
}

.info-row {
    display: flex;
    gap: 30px;
    flex-wrap: wrap;
}

.info-item {
    flex: 1;
    min-width: 200px;
}

.status-badge {
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 500;
}

.status-active {
    background: #d4edda;
    color: #155724;
}

.status-inactive {
    background: #f8d7da;
    color: #721c24;
}

.status-pending {
    background: #fff3cd;
    color: #856404;
}

.card {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border: none;
}

.card-header {
    background: #f8f9fa;
    padding: 20px;
    border-bottom: 1px solid #dee2e6;
    border-radius: 12px 12px 0 0;
}

.card-body {
    padding: 30px;
}

.section-header {
    margin: 30px 0 20px 0;
    padding-bottom: 10px;
    border-bottom: 2px solid #e9ecef;
}

.section-header:first-child {
    margin-top: 0;
}

.section-header h6 {
    margin: 0;
    color: #495057;
    font-size: 1.1rem;
    font-weight: 600;
}

.form-label {
    font-weight: 500;
    color: #495057;
    margin-bottom: 8px;
}

.form-control, .form-select {
    border: 2px solid #e9ecef;
    border-radius: 8px;
    padding: 12px 15px;
    font-size: 0.95rem;
    transition: all 0.3s ease;
}

.form-control:focus, .form-select:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
}

.btn {
    padding: 12px 24px;
    border-radius: 8px;
    font-weight: 500;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: none;
    cursor: pointer;
    transition: all 0.3s ease;
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
}

.btn-secondary {
    background: #6c757d;
    color: white;
}

.btn-secondary:hover {
    background: #5a6268;
    transform: translateY(-2px);
}

.alert {
    padding: 15px 20px;
    border-radius: 8px;
    margin-bottom: 20px;
    border: none;
}

.alert-danger {
    background: #f8d7da;
    color: #721c24;
}

.alert-success {
    background: #d4edda;
    color: #155724;
}

.text-danger {
    color: #dc3545 !important;
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        gap: 15px;
        text-align: center;
    }
    
    .info-row {
        flex-direction: column;
        gap: 15px;
    }
    
    .info-item {
        min-width: auto;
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

// ID Card formatting
document.getElementById('id_card').addEventListener('input', function(e) {
    this.value = this.value.replace(/\D/g, '').substring(0, 13);
});

// Phone formatting
document.getElementById('phone').addEventListener('input', function(e) {
    this.value = this.value.replace(/[^0-9-]/g, '');
});

document.getElementById('emergency_phone').addEventListener('input', function(e) {
    this.value = this.value.replace(/[^0-9-]/g, '');
});
</script>

<?php include '../../includes/footer.php'; ?>