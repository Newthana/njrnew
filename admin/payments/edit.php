<?php
/**
 * Admin - แก้ไขการชำระเงิน
 * Edit Payment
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

// รับ ID การชำระเงิน
$payment_id = intval($_GET['id'] ?? 0);
if (!$payment_id) {
    $_SESSION['error'] = 'ไม่พบข้อมูลการชำระเงิน';
    header('Location: index.php');
    exit;
}

// ดึงข้อมูลการชำระเงิน
$payment = $db->selectOne(
    "SELECT 
        p.*,
        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
        r.room_number,
        r.room_type
     FROM payments p
     LEFT JOIN tenants t ON p.tenant_id = t.id
     LEFT JOIN rooms r ON t.room_id = r.id
     WHERE p.id = ?",
    [$payment_id]
);

if (!$payment) {
    $_SESSION['error'] = 'ไม่พบข้อมูลการชำระเงิน';
    header('Location: index.php');
    exit;
}

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = floatval($_POST['amount']);
    $payment_date = $_POST['payment_date'];
    $payment_method = trim($_POST['payment_method']);
    $status = $_POST['status'];
    $notes = trim($_POST['notes']);
    
    $errors = [];
    
    // ตรวจสอบข้อมูล
    
    if ($amount <= 0) {
        $errors[] = 'กรุณาระบุจำนวนเงินที่ถูกต้อง';
    }
    
    if (empty($payment_date)) {
        $errors[] = 'กรุณาระบุวันที่ชำระเงิน';
    } else {
        // ตรวจสอบรูปแบบวันที่
        $date = DateTime::createFromFormat('Y-m-d', $payment_date);
        if (!$date || $date->format('Y-m-d') !== $payment_date) {
            $errors[] = 'รูปแบบวันที่ไม่ถูกต้อง';
        }
    }
    
    if (empty($payment_method)) {
        $errors[] = 'กรุณาระบุวิธีการชำระเงิน';
    }
    
    if (empty($status)) {
        $errors[] = 'กรุณาเลือกสถานะการชำระเงิน';
    }
    
    if (empty($description)) {
        $errors[] = 'กรุณาระบุรายละเอียดการชำระเงิน';
    }
    
    // หากไม่มีข้อผิดพลาด ให้อัพเดทข้อมูล
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // อัพเดทข้อมูลการชำระเงิน
            $db->update('payments', [
                'payment_date' => $payment_date,
                'amount' => $amount,
                'payment_method' => $payment_method,
                'status' => $status,
                'notes' => $notes,
                'updated_at' => date('Y-m-d H:i:s')
            ], ['id' => $payment_id]);
            
            $db->commit();
            $_SESSION['success'] = 'อัพเดทข้อมูลการชำระเงินเรียบร้อยแล้ว';
            header('Location: index.php');
            exit;
            
        } catch (Exception $e) {
            $db->rollback();
            $errors[] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }
    
    // หากมีข้อผิดพลาด ให้อัพเดทข้อมูลในฟอร์ม
    $payment['tenant_id'] = $tenant_id;
    $payment['payment_type'] = $payment_type;
    $payment['amount'] = $amount;
    $payment['payment_date'] = $payment_date;
    $payment['payment_method'] = $payment_method;
    $payment['status'] = $status;
    $payment['description'] = $description;
    $payment['notes'] = $notes;
}

// ดึงรายการผู้เช่าที่ยังอยู่
$tenants = $db->select(
    "SELECT 
        t.id,
        CONCAT(t.first_name, ' ', t.last_name) as full_name,
        r.room_number,
        r.room_type
     FROM tenants t
     LEFT JOIN rooms r ON t.room_id = r.id
     WHERE t.status = 'active'
     ORDER BY r.room_number, t.first_name"
);

$pageTitle = 'แก้ไขการชำระเงิน';
include '../../includes/header.php';
?>

<div class="edit-payment">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>✏️ แก้ไขการชำระเงิน</h1>
            <p>แก้ไขข้อมูลการชำระเงิน เลขที่ใบเสร็จ: <strong><?= htmlspecialchars($payment['receipt_number']) ?></strong></p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
            <?php if ($payment['status'] === 'completed'): ?>
                <a href="receipt.php?id=<?= $payment['id'] ?>" class="btn btn-success" target="_blank">
                    <i class="fas fa-print"></i> พิมพ์ใบเสร็จ
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle"></i>
            <strong>เกิดข้อผิดพลาด:</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Payment Info Card -->
    <div class="card mb-4">
        <div class="card-header">
            <h6 class="card-title mb-0">📄 ข้อมูลใบเสร็จ</h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4">
                    <strong>เลขที่ใบเสร็จ:</strong><br>
                    <span class="text-primary"><?= htmlspecialchars($payment['receipt_number']) ?></span>
                </div>
                <div class="col-md-4">
                    <strong>วันที่สร้าง:</strong><br>
                    <?= date('d/m/Y H:i', strtotime($payment['created_at'])) ?>
                </div>
                <div class="col-md-4">
                    <strong>อัพเดทล่าสุด:</strong><br>
                    <?= date('d/m/Y H:i', strtotime($payment['updated_at'])) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Form -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">📝 แก้ไขข้อมูลการชำระเงิน</h5>
        </div>
        <div class="card-body">
            <form method="POST" id="paymentForm">
                <div class="row">
                    <!-- ผู้เช่า -->
                    <div class="col-md-6 mb-3">
                        <label for="tenant_id" class="form-label required">ผู้เช่า</label>
                        <select name="tenant_id" id="tenant_id" class="form-select" required>
                            <option value="">เลือกผู้เช่า</option>
                            <?php foreach ($tenants as $tenant): ?>
                                <option value="<?= $tenant['id'] ?>" 
                                        <?= ($payment['tenant_id'] == $tenant['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($tenant['full_name']) ?>
                                    <?php if ($tenant['room_number']): ?>
                                        - ห้อง <?= htmlspecialchars($tenant['room_number']) ?>
                                        (<?= htmlspecialchars($tenant['room_type']) ?>)
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- ประเภทการชำระเงิน -->
                    <div class="col-md-6 mb-3">
                        <label for="payment_type" class="form-label required">ประเภทการชำระเงิน</label>
                        <select name="payment_type" id="payment_type" class="form-select" required>
                            <option value="">เลือกประเภท</option>
                            <option value="rent" <?= ($payment['payment_type'] === 'rent') ? 'selected' : '' ?>>ค่าเช่า</option>
                            <option value="utilities" <?= ($payment['payment_type'] === 'utilities') ? 'selected' : '' ?>>ค่าสาธารณูปโภค</option>
                            <option value="deposit" <?= ($payment['payment_type'] === 'deposit') ? 'selected' : '' ?>>เงินมัดจำ</option>
                            <option value="other" <?= ($payment['payment_type'] === 'other') ? 'selected' : '' ?>>อื่นๆ</option>
                        </select>
                    </div>
                </div>
                
                <div class="row">
                    <!-- จำนวนเงิน -->
                    <div class="col-md-6 mb-3">
                        <label for="amount" class="form-label required">จำนวนเงิน (บาท)</label>
                        <div class="input-group">
                            <span class="input-group-text">฿</span>
                            <input type="number" name="amount" id="amount" class="form-control" 
                                   step="0.01" min="0" required
                                   value="<?= htmlspecialchars($payment['amount']) ?>"
                                   placeholder="0.00">
                        </div>
                    </div>
                    
                    <!-- วันที่ชำระเงิน -->
                    <div class="col-md-6 mb-3">
                        <label for="payment_date" class="form-label required">วันที่ชำระเงิน</label>
                        <input type="date" name="payment_date" id="payment_date" class="form-control" required
                               value="<?= htmlspecialchars($payment['payment_date']) ?>">
                    </div>
                </div>
                
                <div class="row">
                    <!-- วิธีการชำระเงิน -->
                    <div class="col-md-6 mb-3">
                        <label for="payment_method" class="form-label required">วิธีการชำระเงิน</label>
                        <select name="payment_method" id="payment_method" class="form-select" required>
                            <option value="">เลือกวิธีการชำระ</option>
                            <option value="cash" <?= ($payment['payment_method'] === 'cash') ? 'selected' : '' ?>>เงินสด</option>
                            <option value="bank_transfer" <?= ($payment['payment_method'] === 'bank_transfer') ? 'selected' : '' ?>>โอนเงิน</option>
                            <option value="mobile_banking" <?= ($payment['payment_method'] === 'mobile_banking') ? 'selected' : '' ?>>Mobile Banking</option>
                            <option value="promptpay" <?= ($payment['payment_method'] === 'promptpay') ? 'selected' : '' ?>>PromptPay</option>
                            <option value="credit_card" <?= ($payment['payment_method'] === 'credit_card') ? 'selected' : '' ?>>บัตรเครดิต</option>
                            <option value="other" <?= ($payment['payment_method'] === 'other') ? 'selected' : '' ?>>อื่นๆ</option>
                        </select>
                    </div>
                    
                    <!-- สถานะ -->
                    <div class="col-md-6 mb-3">
                        <label for="status" class="form-label required">สถานะการชำระเงิน</label>
                        <select name="status" id="status" class="form-select" required>
                            <option value="">เลือกสถานะ</option>
                            <option value="completed" <?= ($payment['status'] === 'completed') ? 'selected' : '' ?>>สำเร็จ</option>
                            <option value="pending" <?= ($payment['status'] === 'pending') ? 'selected' : '' ?>>รอดำเนินการ</option>
                            <option value="cancelled" <?= ($payment['status'] === 'cancelled') ? 'selected' : '' ?>>ยกเลิก</option>
                        </select>
                        <div class="form-text">หมายเหตุ: การเปลี่ยนสถานะจาก "สำเร็จ" เป็นอื่นๆ อาจส่งผลต่อรายงานทางการเงิน</div>
                    </div>
                </div>
                
                <!-- รายละเอียด -->
                <div class="mb-3">
                    <label for="description" class="form-label required">รายละเอียดการชำระเงิน</label>
                    <input type="text" name="description" id="description" class="form-control" required
                           value="<?= htmlspecialchars($payment['description']) ?>"
                           placeholder="เช่น ค่าเช่าประจำเดือน มกราคม 2567">
                    <div class="form-text">ระบุรายละเอียดการชำระเงิน เช่น ค่าเช่าประจำเดือน, ค่าไฟฟ้า-น้ำประปา</div>
                </div>
                
                <!-- หมายเหตุ -->
                <div class="mb-4">
                    <label for="notes" class="form-label">หมายเหตุ</label>
                    <textarea name="notes" id="notes" class="form-control" rows="3"
                              placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"><?= htmlspecialchars($payment['notes']) ?></textarea>
                </div>
                
                <!-- ปุ่มส่งฟอร์ม -->
                <div class="d-flex justify-content-end gap-2">
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> ยกเลิก
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> บันทึกการแก้ไข
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Status Change Warning -->
    <div class="card mt-4" id="statusWarning" style="display: none;">
        <div class="card-header bg-warning">
            <h6 class="card-title mb-0 text-dark">⚠️ คำเตือนการเปลี่ยนสถานะ</h6>
        </div>
        <div class="card-body">
            <div class="alert alert-warning mb-0">
                <strong>กรุณาตรวจสอบก่อนเปลี่ยนสถานะ:</strong>
                <ul class="mb-0 mt-2">
                    <li>การเปลี่ยนจาก "สำเร็จ" เป็น "รอดำเนินการ" หรือ "ยกเลิก" อาจส่งผลต่อรายงานรายรับ</li>
                    <li>การเปลี่ยนเป็น "ยกเลิก" จะไม่นับรวมในสถิติรายรับ</li>
                    <li>หากต้องการแก้ไขจำนวนเงิน ควรตรวจสอบความถูกต้องก่อน</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<style>
.edit-payment {
    padding: 20px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    padding-bottom: 20px;
    border-bottom: 1px solid #dee2e6;
}

.header-content h1 {
    margin: 0;
    color: #2c3e50;
    font-size: 2rem;
}

.header-content p {
    margin: 5px 0 0 0;
    color: #6c757d;
}

.card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    margin-bottom: 20px;
}

.card-header {
    background: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
    border-radius: 15px 15px 0 0 !important;
}

.form-label.required::after {
    content: ' *';
    color: #dc3545;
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
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
    }
}
</style>

<script>
// ตรวจสอบการเปลี่ยนสถานะ
const originalStatus = '<?= $payment['status'] ?>';
const statusSelect = document.getElementById('status');
const statusWarning = document.getElementById('statusWarning');

statusSelect.addEventListener('change', function() {
    const newStatus = this.value;
    
    if (originalStatus === 'completed' && newStatus !== 'completed') {
        statusWarning.style.display = 'block';
    } else {
        statusWarning.style.display = 'none';
    }
});

// ตรวจสอบฟอร์มก่อนส่ง
document.getElementById('paymentForm').addEventListener('submit', function(e) {
    const amount = parseFloat(document.getElementById('amount').value);
    const newStatus = document.getElementById('status').value;
    
    if (amount <= 0) {
        e.preventDefault();
        alert('กรุณาระบุจำนวนเงินที่ถูกต้อง');
        document.getElementById('amount').focus();
        return false;
    }
    
    if (amount > 100000) {
        if (!confirm('จำนวนเงินสูงมาก (' + amount.toLocaleString() + ' บาท) คุณต้องการดำเนินการต่อหรือไม่?')) {
            e.preventDefault();
            return false;
        }
    }
    
    // เตือนการเปลี่ยนสถานะ
    if (originalStatus === 'completed' && newStatus !== 'completed') {
        if (!confirm('คุณต้องการเปลี่ยนสถานะจาก "สำเร็จ" เป็น "' + 
                    (newStatus === 'pending' ? 'รอดำเนินการ' : 'ยกเลิก') + 
                    '" หรือไม่? การดำเนินการนี้อาจส่งผลต่อรายงานทางการเงิน')) {
            e.preventDefault();
            return false;
        }
    }
});

// Auto-hide alerts
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        }, 8000);
    });
});
</script>

<?php include '../../includes/footer.php'; ?>