<?php
/**
 * Admin - แก้ไขสัญญาเช่า
 * Edit Contract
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
$success = '';

// ตรวจสอบ ID
$contract_id = $_GET['id'] ?? 0;
if (!$contract_id) {
    $_SESSION['error'] = 'ไม่พบข้อมูลสัญญาที่ต้องการแก้ไข';
    header('Location: index.php');
    exit;
}

// ดึงข้อมูลสัญญา
$contract = $db->selectOne("
    SELECT c.*, t.full_name as tenant_name, r.room_number
    FROM contracts c
    LEFT JOIN tenants t ON c.tenant_id = t.id
    LEFT JOIN rooms r ON c.room_id = r.id
    WHERE c.id = ?
", [$contract_id]);

if (!$contract) {
    $_SESSION['error'] = 'ไม่พบข้อมูลสัญญาที่ต้องการแก้ไข';
    header('Location: index.php');
    exit;
}

// ดึงข้อมูลผู้เช่าที่สามารถเลือกได้ (ผู้เช่าปัจจุบัน + ผู้เช่าที่ไม่มีสัญญาที่ใช้งาน)
$available_tenants = $db->select("
    SELECT t.* FROM tenants t 
    WHERE (t.id = ? OR t.id NOT IN (
        SELECT DISTINCT tenant_id FROM contracts 
        WHERE status = 'active' AND id != ?
    )) AND t.status = 'active'
    ORDER BY t.full_name
", [$contract['tenant_id'], $contract_id]);

// ดึงข้อมูลห้องที่สามารถเลือกได้ (ห้องปัจจุบัน + ห้องว่าง)
$available_rooms = $db->select("
    SELECT r.* FROM rooms r 
    WHERE (r.id = ? OR r.id NOT IN (
        SELECT DISTINCT room_id FROM contracts 
        WHERE status = 'active' AND id != ?
    )) AND r.status IN ('available', 'occupied')
    ORDER BY r.room_number
", [$contract['room_id'], $contract_id]);

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tenant_id = $_POST['tenant_id'] ?? '';
    $room_id = $_POST['room_id'] ?? '';
    $contract_number = trim($_POST['contract_number'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $monthly_rent = $_POST['monthly_rent'] ?? '';
    $deposit_amount = $_POST['deposit_amount'] ?? '';
    $deposit_paid = isset($_POST['deposit_paid']) ? 1 : 0;
    $status = $_POST['status'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    
    // Validation
    if (empty($tenant_id)) {
        $errors[] = 'กรุณาเลือกผู้เช่า';
    }
    
    if (empty($room_id)) {
        $errors[] = 'กรุณาเลือกห้อง';
    }
    
    if (empty($contract_number)) {
        $errors[] = 'กรุณากรอกหมายเลขสัญญา';
    }
    
    if (empty($start_date)) {
        $errors[] = 'กรุณาเลือกวันที่เริ่มสัญญา';
    }
    
    if (empty($end_date)) {
        $errors[] = 'กรุณาเลือกวันที่สิ้นสุดสัญญา';
    }
    
    if (empty($monthly_rent) || !is_numeric($monthly_rent) || $monthly_rent <= 0) {
        $errors[] = 'กรุณากรอกค่าเช่ารายเดือนที่ถูกต้อง';
    }
    
    if (empty($deposit_amount) || !is_numeric($deposit_amount) || $deposit_amount < 0) {
        $errors[] = 'กรุณากรอกจำนวนเงินประกันที่ถูกต้อง';
    }
    
    if (empty($status)) {
        $errors[] = 'กรุณาเลือกสถานะสัญญา';
    }
    
    // ตรวจสอบวันที่
    if (!empty($start_date) && !empty($end_date)) {
        if (strtotime($end_date) <= strtotime($start_date)) {
            $errors[] = 'วันที่สิ้นสุดต้องมากกว่าวันที่เริ่มสัญญา';
        }
    }
    
    // ตรวจสอบหมายเลขสัญญาซ้ำ
    if (!empty($contract_number) && $contract_number !== $contract['contract_number']) {
        $existing_contract = $db->selectOne("SELECT id FROM contracts WHERE contract_number = ? AND id != ?", [$contract_number, $contract_id]);
        if ($existing_contract) {
            $errors[] = 'หมายเลขสัญญานี้มีอยู่แล้ว';
        }
    }
    
    // ตรวจสอบผู้เช่ามีสัญญาที่ใช้งานอยู่หรือไม่ (ถ้าเปลี่ยนผู้เช่า)
    if (!empty($tenant_id) && $tenant_id != $contract['tenant_id']) {
        $existing_tenant_contract = $db->selectOne("SELECT id FROM contracts WHERE tenant_id = ? AND status = 'active' AND id != ?", [$tenant_id, $contract_id]);
        if ($existing_tenant_contract) {
            $errors[] = 'ผู้เช่านี้มีสัญญาที่ใช้งานอยู่แล้ว';
        }
    }
    
    // ตรวจสอบห้องมีสัญญาที่ใช้งานอยู่หรือไม่ (ถ้าเปลี่ยนห้อง)
    if (!empty($room_id) && $room_id != $contract['room_id']) {
        $existing_room_contract = $db->selectOne("SELECT id FROM contracts WHERE room_id = ? AND status = 'active' AND id != ?", [$room_id, $contract_id]);
        if ($existing_room_contract) {
            $errors[] = 'ห้องนี้มีสัญญาที่ใช้งานอยู่แล้ว';
        }
    }
    
    // บันทึกข้อมูล
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // เก็บข้อมูลเดิมไว้เปรียบเทียบ
            $old_room_id = $contract['room_id'];
            $old_tenant_id = $contract['tenant_id'];
            $old_status = $contract['status'];
            
            // อัปเดตสัญญา
            $contract_data = [
                'tenant_id' => $tenant_id,
                'room_id' => $room_id,
                'contract_number' => $contract_number,
                'start_date' => $start_date,
                'end_date' => $end_date,
                'monthly_rent' => $monthly_rent,
                'deposit_amount' => $deposit_amount,
                'deposit_paid' => $deposit_paid,
                'status' => $status,
                'notes' => $notes,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            $db->update('contracts', $contract_data, 'id = ?', [$contract_id]);
            
            // อัปเดตสถานะห้องเดิม (ถ้าเปลี่ยนห้อง)
            if ($old_room_id != $room_id) {
                $db->update('rooms', ['status' => 'available'], 'id = ?', [$old_room_id]);
            }
            
            // อัปเดตสถานะห้องใหม่
            if ($status === 'active') {
                $db->update('rooms', ['status' => 'occupied'], 'id = ?', [$room_id]);
            } elseif ($status === 'terminated' || $status === 'expired') {
                $db->update('rooms', ['status' => 'available'], 'id = ?', [$room_id]);
            }
            
            // อัปเดตสถานะผู้เช่าเดิม (ถ้าเปลี่ยนผู้เช่า)
            if ($old_tenant_id != $tenant_id) {
                $db->update('tenants', ['status' => 'inactive'], 'id = ?', [$old_tenant_id]);
            }
            
            // อัปเดตสถานะผู้เช่าใหม่
            if ($status === 'active') {
                $db->update('tenants', ['status' => 'active'], 'id = ?', [$tenant_id]);
            } elseif ($status === 'terminated' || $status === 'expired') {
                $db->update('tenants', ['status' => 'inactive'], 'id = ?', [$tenant_id]);
            }
            
            $db->commit();
            
            $_SESSION['success'] = 'แก้ไขข้อมูลสัญญาเรียบร้อยแล้ว';
            header('Location: index.php');
            exit;
            
        } catch (Exception $e) {
            $db->rollback();
            $errors[] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }
}

include '../../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-header">
                <h1><i class="fas fa-edit"></i> แก้ไขสัญญาเช่า</h1>
                <div class="page-actions">
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> กลับ
                    </a>
                </div>
            </div>
        </div>
    </div>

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

    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-file-contract"></i> แก้ไขข้อมูลสัญญาเช่า
                        <small class="text-light ms-2">#<?= htmlspecialchars($contract['contract_number']) ?></small>
                    </h5>
                </div>
                <div class="card-body">
                    <form method="POST" novalidate>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="tenant_id" class="form-label">
                                        ผู้เช่า <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="tenant_id" name="tenant_id" required>
                                        <option value="">เลือกผู้เช่า</option>
                                        <?php foreach ($available_tenants as $tenant): ?>
                                            <option value="<?= $tenant['id'] ?>" 
                                                    <?= ($_POST['tenant_id'] ?? $contract['tenant_id']) == $tenant['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($tenant['full_name']) ?> - <?= htmlspecialchars($tenant['phone']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="room_id" class="form-label">
                                        ห้อง <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="room_id" name="room_id" required>
                                        <option value="">เลือกห้อง</option>
                                        <?php foreach ($available_rooms as $room): ?>
                                            <option value="<?= $room['id'] ?>" 
                                                    data-rent="<?= $room['monthly_rent'] ?>"
                                                    <?= ($_POST['room_id'] ?? $contract['room_id']) == $room['id'] ? 'selected' : '' ?>>
                                                ห้อง <?= htmlspecialchars($room['room_number']) ?> - <?= number_format($room['monthly_rent']) ?> บาท/เดือน
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="contract_number" class="form-label">
                                        หมายเลขสัญญา <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" 
                                           class="form-control" 
                                           id="contract_number" 
                                           name="contract_number" 
                                           value="<?= htmlspecialchars($_POST['contract_number'] ?? $contract['contract_number']) ?>"
                                           placeholder="ตัวอย่าง: CT2024001"
                                           required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="status" class="form-label">
                                        สถานะสัญญา <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="status" name="status" required>
                                        <option value="">เลือกสถานะ</option>
                                        <option value="active" <?= ($_POST['status'] ?? $contract['status']) === 'active' ? 'selected' : '' ?>>
                                            ใช้งาน
                                        </option>
                                        <option value="terminated" <?= ($_POST['status'] ?? $contract['status']) === 'terminated' ? 'selected' : '' ?>>
                                            ยกเลิก
                                        </option>
                                        <option value="expired" <?= ($_POST['status'] ?? $contract['status']) === 'expired' ? 'selected' : '' ?>>
                                            หมดอายุ
                                        </option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="start_date" class="form-label">
                                        วันที่เริ่มสัญญา <span class="text-danger">*</span>
                                    </label>
                                    <input type="date" 
                                           class="form-control" 
                                           id="start_date" 
                                           name="start_date" 
                                           value="<?= htmlspecialchars($_POST['start_date'] ?? $contract['start_date']) ?>"
                                           required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="end_date" class="form-label">
                                        วันที่สิ้นสุดสัญญา <span class="text-danger">*</span>
                                    </label>
                                    <input type="date" 
                                           class="form-control" 
                                           id="end_date" 
                                           name="end_date" 
                                           value="<?= htmlspecialchars($_POST['end_date'] ?? $contract['end_date']) ?>"
                                           required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="monthly_rent" class="form-label">
                                        ค่าเช่ารายเดือน (บาท) <span class="text-danger">*</span>
                                    </label>
                                    <input type="number" 
                                           class="form-control" 
                                           id="monthly_rent" 
                                           name="monthly_rent" 
                                           value="<?= htmlspecialchars($_POST['monthly_rent'] ?? $contract['monthly_rent']) ?>"
                                           placeholder="0"
                                           min="0"
                                           step="0.01"
                                           required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="deposit_amount" class="form-label">
                                        เงินประกัน (บาท) <span class="text-danger">*</span>
                                    </label>
                                    <input type="number" 
                                           class="form-control" 
                                           id="deposit_amount" 
                                           name="deposit_amount" 
                                           value="<?= htmlspecialchars($_POST['deposit_amount'] ?? $contract['deposit_amount']) ?>"
                                           placeholder="0"
                                           min="0"
                                           step="0.01"
                                           required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">สถานะเงินประกัน</label>
                                    <div class="form-check">
                                        <input class="form-check-input" 
                                               type="checkbox" 
                                               id="deposit_paid" 
                                               name="deposit_paid" 
                                               value="1"
                                               <?= ($_POST['deposit_paid'] ?? $contract['deposit_paid']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="deposit_paid">
                                            ชำระเงินประกันแล้ว
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="notes" class="form-label">หมายเหตุ</label>
                            <textarea class="form-control" 
                                      id="notes" 
                                      name="notes" 
                                      rows="3"
                                      placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"><?= htmlspecialchars($_POST['notes'] ?? $contract['notes']) ?></textarea>
                        </div>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <a href="index.php" class="btn btn-secondary me-md-2">
                                <i class="fas fa-times"></i> ยกเลิก
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> บันทึกการแก้ไข
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid #dee2e6;
}

.page-header h1 {
    margin: 0;
    color: #495057;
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

.form-check-input:checked {
    background-color: #667eea;
    border-color: #667eea;
}
</style>

<script>
// Auto fill monthly rent when room is selected
document.getElementById('room_id').addEventListener('change', function() {
    const selectedOption = this.options[this.selectedIndex];
    const rent = selectedOption.getAttribute('data-rent');
    
    if (rent) {
        document.getElementById('monthly_rent').value = rent;
    }
});

// Auto hide alerts
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        const bsAlert = new bootstrap.Alert(alert);
        bsAlert.close();
    });
}, 5000);

// Form validation
document.addEventListener('DOMContentLoaded', function() {
    const form = document.querySelector('form');
    const startDate = document.getElementById('start_date');
    const endDate = document.getElementById('end_date');
    
    function validateDates() {
        if (startDate.value && endDate.value) {
            if (new Date(endDate.value) <= new Date(startDate.value)) {
                endDate.setCustomValidity('วันที่สิ้นสุดต้องมากกว่าวันที่เริ่มสัญญา');
            } else {
                endDate.setCustomValidity('');
            }
        }
    }
    
    startDate.addEventListener('change', validateDates);
    endDate.addEventListener('change', validateDates);
});
</script>

<?php include '../../includes/footer.php'; ?>