<?php
/**
 * Admin - เพิ่มสัญญาเช่าใหม่
 * Add New Contract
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

// ดึงข้อมูลผู้เช่าที่ยังไม่มีสัญญาที่ใช้งาน
$available_tenants = $db->select("
    SELECT t.* FROM tenants t 
    LEFT JOIN contracts c ON t.id = c.tenant_id AND c.status = 'active'
    WHERE c.id IS NULL AND t.status = 'active'
    ORDER BY t.full_name
");

// ดึงข้อมูลห้องที่ว่าง
$available_rooms = $db->select("
    SELECT r.* FROM rooms r 
    LEFT JOIN contracts c ON r.id = c.room_id AND c.status = 'active'
    WHERE c.id IS NULL AND r.status = 'available'
    ORDER BY r.room_number
");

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
    
    // ตรวจสอบวันที่
    if (!empty($start_date) && !empty($end_date)) {
        if (strtotime($end_date) <= strtotime($start_date)) {
            $errors[] = 'วันที่สิ้นสุดต้องมากกว่าวันที่เริ่มสัญญา';
        }
    }
    
    // ตรวจสอบหมายเลขสัญญาซ้ำ
    if (!empty($contract_number)) {
        $existing_contract = $db->selectOne("SELECT id FROM contracts WHERE contract_number = ?", [$contract_number]);
        if ($existing_contract) {
            $errors[] = 'หมายเลขสัญญานี้มีอยู่แล้ว';
        }
    }
    
    // ตรวจสอบผู้เช่ามีสัญญาที่ใช้งานอยู่หรือไม่
    if (!empty($tenant_id)) {
        $existing_tenant_contract = $db->selectOne("SELECT id FROM contracts WHERE tenant_id = ? AND status = 'active'", [$tenant_id]);
        if ($existing_tenant_contract) {
            $errors[] = 'ผู้เช่านี้มีสัญญาที่ใช้งานอยู่แล้ว';
        }
    }
    
    // ตรวจสอบห้องมีสัญญาที่ใช้งานอยู่หรือไม่
    if (!empty($room_id)) {
        $existing_room_contract = $db->selectOne("SELECT id FROM contracts WHERE room_id = ? AND status = 'active'", [$room_id]);
        if ($existing_room_contract) {
            $errors[] = 'ห้องนี้มีสัญญาที่ใช้งานอยู่แล้ว';
        }
    }
    
    // บันทึกข้อมูล
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // บันทึกสัญญา
            $contract_data = [
                'tenant_id' => $tenant_id,
                'room_id' => $room_id,
                'contract_number' => $contract_number,
                'start_date' => $start_date,
                'end_date' => $end_date,
                'monthly_rent' => $monthly_rent,
                'deposit_amount' => $deposit_amount,
                'deposit_paid' => $deposit_paid,
                'notes' => $notes,
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            $contract_id = $db->insert('contracts', $contract_data);
            
            // อัปเดตสถานะห้องเป็น occupied
            $db->update('rooms', ['status' => 'occupied'], 'id = ?', [$room_id]);
            
            // อัปเดตสถานะผู้เช่าเป็น active
            $db->update('tenants', ['status' => 'active'], 'id = ?', [$tenant_id]);
            
            $db->commit();
            
            $_SESSION['success'] = 'เพิ่มสัญญาเช่าใหม่เรียบร้อยแล้ว';
            header('Location: index.php');
            exit;
            
        } catch (Exception $e) {
            $db->rollback();
            $errors[] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }
}

// สร้างหมายเลขสัญญาอัตโนมัติ
$auto_contract_number = 'CT' . date('Y') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);

include '../../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-header">
                <h1><i class="fas fa-file-contract"></i> เพิ่มสัญญาเช่าใหม่</h1>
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

    <!-- ตรวจสอบข้อมูลที่จำเป็น -->
    <?php if (empty($available_tenants) || empty($available_rooms)): ?>
        <div class="alert alert-warning" role="alert">
            <h6><i class="fas fa-exclamation-triangle"></i> ไม่สามารถสร้างสัญญาได้</h6>
            <ul class="mb-0">
                <?php if (empty($available_tenants)): ?>
                    <li>ไม่มีผู้เช่าที่สามารถทำสัญญาได้ (ผู้เช่าทั้งหมดมีสัญญาที่ใช้งานอยู่แล้ว)</li>
                <?php endif; ?>
                <?php if (empty($available_rooms)): ?>
                    <li>ไม่มีห้องว่างที่สามารถทำสัญญาได้</li>
                <?php endif; ?>
            </ul>
            <hr>
            <div class="d-flex gap-2">
                <?php if (empty($available_tenants)): ?>
                    <a href="../tenants/add.php" class="btn btn-primary btn-sm">
                        <i class="fas fa-user-plus"></i> เพิ่มผู้เช่าใหม่
                    </a>
                <?php endif; ?>
                <?php if (empty($available_rooms)): ?>
                    <a href="../rooms/add.php" class="btn btn-success btn-sm">
                        <i class="fas fa-plus"></i> เพิ่มห้องใหม่
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-file-contract"></i> ข้อมูลสัญญาเช่าใหม่
                    </h5>
                </div>
                <div class="card-body">
                    <form method="POST" novalidate <?= (empty($available_tenants) || empty($available_rooms)) ? 'style="display:none;"' : '' ?>>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="tenant_id" class="form-label">
                                        ผู้เช่า <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="tenant_id" name="tenant_id" required>
                                        <option value="">เลือกผู้เช่า</option>
                                        <?php foreach ($available_tenants as $tenant): ?>
                                            <option value="<?= $tenant['id'] ?>" <?= ($_POST['tenant_id'] ?? '') == $tenant['id'] ? 'selected' : '' ?>>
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
                                                    <?= ($_POST['room_id'] ?? '') == $room['id'] ? 'selected' : '' ?>>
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
                                           value="<?= htmlspecialchars($_POST['contract_number'] ?? $auto_contract_number) ?>"
                                           placeholder="ตัวอย่าง: CT2024001"
                                           required>
                                    <div class="form-text">
                                        หมายเลขสัญญาต้องไม่ซ้ำกัน
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="monthly_rent" class="form-label">
                                        ค่าเช่ารายเดือน (บาท) <span class="text-danger">*</span>
                                    </label>
                                    <input type="number" 
                                           class="form-control" 
                                           id="monthly_rent" 
                                           name="monthly_rent" 
                                           value="<?= htmlspecialchars($_POST['monthly_rent'] ?? '') ?>"
                                           placeholder="0"
                                           min="0"
                                           step="0.01"
                                           required>
                                    <div class="form-text">
                                        จะถูกกรอกอัตโนมัติเมื่อเลือกห้อง
                                    </div>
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
                                           value="<?= htmlspecialchars($_POST['start_date'] ?? date('Y-m-d')) ?>"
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
                                           value="<?= htmlspecialchars($_POST['end_date'] ?? date('Y-m-d', strtotime('+1 year'))) ?>"
                                           required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="deposit_amount" class="form-label">
                                        เงินประกัน (บาท) <span class="text-danger">*</span>
                                    </label>
                                    <input type="number" 
                                           class="form-control" 
                                           id="deposit_amount" 
                                           name="deposit_amount" 
                                           value="<?= htmlspecialchars($_POST['deposit_amount'] ?? '') ?>"
                                           placeholder="0"
                                           min="0"
                                           step="0.01"
                                           required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">สถานะเงินประกัน</label>
                                    <div class="form-check">
                                        <input class="form-check-input" 
                                               type="checkbox" 
                                               id="deposit_paid" 
                                               name="deposit_paid" 
                                               value="1"
                                               <?= isset($_POST['deposit_paid']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="deposit_paid">
                                            ชำระเงินประกันแล้ว
                                        </label>
                                    </div>
                                    <div class="form-text">
                                        เลือกหากผู้เช่าชำระเงินประกันแล้ว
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
                                      placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                        </div>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <a href="index.php" class="btn btn-secondary me-md-2">
                                <i class="fas fa-times"></i> ยกเลิก
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> บันทึกสัญญา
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

.form-text {
    font-size: 0.875rem;
    color: #6c757d;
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