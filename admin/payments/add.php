<?php
/**
 * Admin - เพิ่มการชำระเงิน
 * Add Payment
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

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bill_id = intval($_POST['bill_id']);
    $amount = floatval($_POST['amount']);
    $payment_date = $_POST['payment_date'];
    $payment_method = trim($_POST['payment_method']);
    $status = $_POST['status'];
    $description = trim($_POST['description']);
    $notes = trim($_POST['notes']);
    
    $errors = [];
    
    // ตรวจสอบข้อมูล
    if (empty($bill_id)) {
        $errors[] = 'กรุณาเลือกบิล';
    } else {
        // ตรวจสอบว่าบิลมีอยู่จริง
        $bill = $db->selectOne('SELECT id, tenant_id, total_amount FROM bills WHERE id = ?', [$bill_id]);
        if (!$bill) {
            $errors[] = 'ไม่พบข้อมูลบิลที่เลือก';
        }
    }
    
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
    
    // หากไม่มีข้อผิดพลาด ให้บันทึกข้อมูล
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // สร้างเลขที่ใบเสร็จ
            $receiptNumber = 'RCP' . date('Ymd') . sprintf('%04d', rand(1, 9999));
            
            // ตรวจสอบว่าเลขที่ใบเสร็จซ้ำหรือไม่
            while ($db->selectOne('SELECT id FROM payments WHERE receipt_number = ?', [$receiptNumber])) {
                $receiptNumber = 'RCP' . date('Ymd') . sprintf('%04d', rand(1, 9999));
            }
            
            // บันทึกข้อมูลการชำระเงิน
            $paymentId = $db->insert('payments', [
                'bill_id' => $bill_id,
                'payment_date' => $payment_date,
                'amount' => $amount,
                'payment_method' => $payment_method,
                'reference_number' => $receiptNumber,
                'description' => $description,
                'status' => $status,
                'notes' => $notes,
                'created_by' => $_SESSION['user_id'],
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            
            $db->commit();
            $_SESSION['success'] = 'บันทึกการชำระเงินเรียบร้อยแล้ว เลขที่ใบเสร็จ: ' . $receiptNumber;
            header('Location: index.php');
            exit;
            
        } catch (Exception $e) {
            $db->rollback();
            $errors[] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }
}

// ดึงรายการบิลที่ยังไม่ได้ชำระเต็มจำนวน
$bills = $db->select(
    "SELECT 
        b.id,
        b.bill_number,
        b.total_amount,
        b.due_date,
        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
        r.room_number,
        COALESCE(SUM(p.amount), 0) as paid_amount
     FROM bills b
     LEFT JOIN tenants t ON b.tenant_id = t.id
     LEFT JOIN rooms r ON t.room_id = r.id
     LEFT JOIN payments p ON b.id = p.bill_id AND p.status = 'confirmed'
     WHERE b.status IN ('pending', 'partial')
     GROUP BY b.id
     HAVING b.total_amount > COALESCE(SUM(p.amount), 0)
     ORDER BY b.due_date ASC, r.room_number"
);

$pageTitle = 'เพิ่มการชำระเงิน';
include '../../includes/header.php';
?>

<div class="add-payment">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>💳 เพิ่มการชำระเงิน</h1>
            <p>บันทึกการชำระเงินใหม่</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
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

    <!-- Payment Form -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">📝 ข้อมูลการชำระเงิน</h5>
        </div>
        <div class="card-body">
            <form method="POST" id="paymentForm">
                <div class="row">
                    <!-- บิล -->
                    <div class="col-md-12 mb-3">
                        <label for="bill_id" class="form-label required">เลือกบิล</label>
                        <select name="bill_id" id="bill_id" class="form-select" required>
                            <option value="">เลือกบิลที่ต้องการชำระ</option>
                            <?php foreach ($bills as $bill): ?>
                                <?php 
                                    $remaining = $bill['total_amount'] - $bill['paid_amount'];
                                    $dueStatus = (strtotime($bill['due_date']) < time()) ? 'เกินกำหนด' : 'ปกติ';
                                ?>
                                <option value="<?= $bill['id'] ?>" 
                                        data-amount="<?= $remaining ?>"
                                        <?= (isset($_POST['bill_id']) && $_POST['bill_id'] == $bill['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($bill['bill_number']) ?> - 
                                    <?= htmlspecialchars($bill['tenant_name']) ?> 
                                    (ห้อง <?= htmlspecialchars($bill['room_number']) ?>) - 
                                    คงเหลือ: <?= number_format($remaining, 2) ?> บาท
                                    <?php if ($dueStatus === 'เกินกำหนด'): ?>
                                        <span class="text-danger">(เกินกำหนด)</span>
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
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
                                   value="<?= isset($_POST['amount']) ? htmlspecialchars($_POST['amount']) : '' ?>"
                                   placeholder="0.00">
                        </div>
                    </div>
                    
                    <!-- วันที่ชำระเงิน -->
                    <div class="col-md-6 mb-3">
                        <label for="payment_date" class="form-label required">วันที่ชำระเงิน</label>
                        <input type="date" name="payment_date" id="payment_date" class="form-control" required
                               value="<?= isset($_POST['payment_date']) ? htmlspecialchars($_POST['payment_date']) : date('Y-m-d') ?>">
                    </div>
                </div>
                
                <div class="row">
                    <!-- วิธีการชำระเงิน -->
                    <div class="col-md-6 mb-3">
                        <label for="payment_method" class="form-label required">วิธีการชำระเงิน</label>
                        <select name="payment_method" id="payment_method" class="form-select" required>
                            <option value="">เลือกวิธีการชำระ</option>
                            <option value="cash" <?= (isset($_POST['payment_method']) && $_POST['payment_method'] === 'cash') ? 'selected' : '' ?>>เงินสด</option>
                            <option value="bank_transfer" <?= (isset($_POST['payment_method']) && $_POST['payment_method'] === 'bank_transfer') ? 'selected' : '' ?>>โอนเงิน</option>
                            <option value="mobile_banking" <?= (isset($_POST['payment_method']) && $_POST['payment_method'] === 'mobile_banking') ? 'selected' : '' ?>>Mobile Banking</option>

                            <option value="other" <?= (isset($_POST['payment_method']) && $_POST['payment_method'] === 'other') ? 'selected' : '' ?>>อื่นๆ</option>
                        </select>
                    </div>
                    
                    <!-- สถานะ -->
                    <div class="col-md-6 mb-3">
                        <label for="status" class="form-label required">สถานะการชำระเงิน</label>
                        <select name="status" id="status" class="form-select" required>
                            <option value="">เลือกสถานะ</option>
                            <option value="confirmed" <?= (isset($_POST['status']) && $_POST['status'] === 'confirmed') ? 'selected' : '' ?>>สำเร็จ</option>
                            <option value="pending" <?= (isset($_POST['status']) && $_POST['status'] === 'pending') ? 'selected' : '' ?>>รอดำเนินการ</option>
                            <option value="cancelled" <?= (isset($_POST['status']) && $_POST['status'] === 'cancelled') ? 'selected' : '' ?>>ยกเลิก</option>
                        </select>
                    </div>
                </div>
                
                <!-- รายละเอียด -->
                <div class="mb-3">
                    <label for="description" class="form-label required">รายละเอียดการชำระเงิน</label>
                    <input type="text" name="description" id="description" class="form-control" required
                           value="<?= isset($_POST['description']) ? htmlspecialchars($_POST['description']) : '' ?>"
                           placeholder="เช่น ค่าเช่าประจำเดือน มกราคม 2567">
                    <div class="form-text">ระบุรายละเอียดการชำระเงิน เช่น ค่าเช่าประจำเดือน, ค่าไฟฟ้า-น้ำประปา</div>
                </div>
                
                <!-- หมายเหตุ -->
                <div class="mb-4">
                    <label for="notes" class="form-label">หมายเหตุ</label>
                    <textarea name="notes" id="notes" class="form-control" rows="3"
                              placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"><?= isset($_POST['notes']) ? htmlspecialchars($_POST['notes']) : '' ?></textarea>
                </div>
                
                <!-- ปุ่มส่งฟอร์ม -->
                <div class="d-flex justify-content-end gap-2">
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> ยกเลิก
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> บันทึกการชำระเงิน
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Quick Amount Buttons -->
    <div class="card mt-4">
        <div class="card-header">
            <h6 class="card-title mb-0">💡 จำนวนเงินที่ใช้บ่อย</h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-12">
                    <div class="quick-amounts">
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setAmount(3000)">฿3,000</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setAmount(3500)">฿3,500</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setAmount(4000)">฿4,000</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setAmount(4500)">฿4,500</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setAmount(5000)">฿5,000</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setAmount(6000)">฿6,000</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setAmount(8000)">฿8,000</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setAmount(10000)">฿10,000</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Payment Type Examples -->
    <div class="card mt-4">
        <div class="card-header">
            <h6 class="card-title mb-0">📋 ตัวอย่างรายละเอียดการชำระเงิน</h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <h6>ค่าเช่า:</h6>
                    <ul class="list-unstyled text-muted small">
                        <li>• ค่าเช่าประจำเดือน มกราคม 2567</li>
                        <li>• ค่าเช่าล่วงหน้า 3 เดือน</li>
                        <li>• ค่าเช่าห้อง 101 เดือน กุมภาพันธ์</li>
                    </ul>
                </div>
                <div class="col-md-6">
                    <h6>ค่าสาธารณูปโภค:</h6>
                    <ul class="list-unstyled text-muted small">
                        <li>• ค่าไฟฟ้า-น้ำประปา เดือน มกราคม</li>
                        <li>• ค่าอินเทอร์เน็ต เดือน มกราคม</li>
                        <li>• ค่าขยะและทำความสะอาด</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.add-payment {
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

.quick-amounts {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.quick-amounts .btn {
    border-radius: 20px;
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
    }
    
    .quick-amounts {
        justify-content: center;
    }
}
</style>

<script>
// ตั้งค่าจำนวนเงิน
function setAmount(amount) {
    document.getElementById('amount').value = amount;
    document.getElementById('amount').focus();
}

// Auto-fill description based on current month
document.addEventListener('DOMContentLoaded', function() {
    const descriptionField = document.getElementById('description');
    const currentMonth = new Date().toLocaleDateString('th-TH', { month: 'long', year: 'numeric' });
    
    if (!descriptionField.value) {
        descriptionField.placeholder = `เช่น ค่าเช่าประจำเดือน ${currentMonth}`;
    }
});

// ตรวจสอบฟอร์มก่อนส่ง
document.getElementById('paymentForm').addEventListener('submit', function(e) {
    const amount = parseFloat(document.getElementById('amount').value);
    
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