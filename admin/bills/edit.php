<?php
/**
 * Admin - แก้ไขบิล
 * Edit Bill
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
$bill_id = intval($_GET['id'] ?? 0);
$errors = [];
$success = false;

if ($bill_id <= 0) {
    header('Location: index.php');
    exit;
}

// ดึงข้อมูลบิลเดิม
$bill = $db->selectOne(
    "SELECT b.*, 
            t.first_name, t.last_name, t.phone,
            r.room_number, r.room_type
     FROM bills b
     LEFT JOIN tenants t ON b.tenant_id = t.id
     LEFT JOIN rooms r ON b.room_id = r.id
     WHERE b.id = ?",
    [$bill_id]
);

if (!$bill) {
    header('Location: index.php?error=bill_not_found');
    exit;
}

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bill_number = trim($_POST['bill_number'] ?? '');
    $bill_month = intval($_POST['bill_month'] ?? 0);
    $bill_year = intval($_POST['bill_year'] ?? 0);
    $due_date = $_POST['due_date'] ?? '';
    
    // ค่าใช้จ่าย
    $rent_amount = floatval($_POST['rent_amount'] ?? 0);
    $deposit_amount = floatval($_POST['deposit_amount'] ?? 0);
    $water_amount = floatval($_POST['water_amount'] ?? 0);
    $electric_amount = floatval($_POST['electric_amount'] ?? 0);
    $other_charges = floatval($_POST['other_charges'] ?? 0);
    $discount = floatval($_POST['discount'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    $status = $_POST['status'] ?? 'pending';
    
    // คำนวณยอดรวม
    $total_amount = $rent_amount + $deposit_amount + $water_amount + $electric_amount + $other_charges - $discount;
    
    // Validation
    if (empty($bill_number)) {
        $errors[] = 'กรุณากรอกเลขที่บิล';
    }
    
    if ($bill_month < 1 || $bill_month > 12) {
        $errors[] = 'กรุณาเลือกเดือน';
    }
    
    if ($bill_year < 2020 || $bill_year > 2030) {
        $errors[] = 'กรุณากรอกปีที่ถูกต้อง';
    }
    
    if (empty($due_date)) {
        $errors[] = 'กรุณาเลือกวันครบกำหนดชำระ';
    }
    
    if ($rent_amount <= 0) {
        $errors[] = 'กรุณากรอกค่าเช่าที่ถูกต้อง';
    }
    
    // ตรวจสอบเลขที่บิลซ้ำ (ยกเว้นบิลปัจจุบัน)
    if (empty($errors)) {
        $existing_bill = $db->selectOne(
            "SELECT id FROM bills WHERE bill_number = ? AND id != ?",
            [$bill_number, $bill_id]
        );
        
        if ($existing_bill) {
            $errors[] = 'เลขที่บิลนี้มีอยู่แล้ว';
        }
    }
    
    // อัปเดตข้อมูล
    if (empty($errors)) {
        try {
            $db->getConnection()->beginTransaction();
            
            // Debug: ตรวจสอบข้อมูลก่อนอัปเดต
            error_log("Updating bill ID: $bill_id with data: " . json_encode([
                'bill_number' => $bill_number,
                'bill_month' => $bill_month,
                'bill_year' => $bill_year,
                'due_date' => $due_date,
                'status' => $status
            ]));
            
            $updated = $db->update(
                "UPDATE bills SET 
                    bill_number = ?, bill_month = ?, bill_year = ?, due_date = ?,
                    rent_amount = ?, deposit_amount = ?, water_amount = ?, electric_amount = ?,
                    other_charges = ?, discount = ?, notes = ?, status = ?,
                    updated_at = NOW()
                 WHERE id = ?",
                [
                    $bill_number, $bill_month, $bill_year, $due_date,
                    $rent_amount, $deposit_amount, $water_amount, $electric_amount,
                    $other_charges, $discount, $notes, $status,
                    $bill_id
                ]
            );
            
            // Debug: ตรวจสอบผลลัพธ์
            error_log("Update result: " . var_export($updated, true));
            
            if ($updated === false) {
                throw new Exception('ไม่สามารถอัปเดตข้อมูลบิลได้ - Database error');
            }
            
            // บันทึกประวัติในตาราง tenant_history
            $db->insert(
                "INSERT INTO tenant_history (tenant_id, action, details, created_at) 
                 VALUES (?, 'bill_updated', CONCAT('แก้ไขบิล #', ?), NOW())",
                [$bill['tenant_id'], $bill_number]
            );
            
            $db->getConnection()->commit();
            $success = true;
            
            // อัปเดตข้อมูลบิลสำหรับแสดงผล
            $bill = array_merge($bill, [
                'bill_number' => $bill_number,
                'bill_month' => $bill_month,
                'bill_year' => $bill_year,
                'due_date' => $due_date,
                'rent_amount' => $rent_amount,
                'deposit_amount' => $deposit_amount,
                'water_amount' => $water_amount,
                'electric_amount' => $electric_amount,
                'other_charges' => $other_charges,
                'discount' => $discount,
                'total_amount' => $total_amount,
                'notes' => $notes,
                'status' => $status
            ]);
            
        } catch (Exception $e) {
            $db->getConnection()->rollBack();
            $errors[] = 'เกิดข้อผิดพลาดในการอัปเดตบิล: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'แก้ไขบิล';
include '../../includes/header.php';
?>

<div class="container-fluid">
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h1 class="h3 mb-0">แก้ไขบิล #<?= htmlspecialchars($bill['bill_number']) ?></h1>
                <p class="text-muted">แก้ไขข้อมูลบิลและค่าใช้จ่าย</p>
            </div>
            <div>
                <a href="view.php?id=<?= $bill['id'] ?>" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> กลับ
                </a>
            </div>
        </div>
    </div>

    <!-- Error Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <h5>เกิดข้อผิดพลาด:</h5>
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Success Message -->
    <?php if ($success): ?>
        <div class="alert alert-success">
            <h5>สำเร็จ!</h5>
            <p class="mb-0">อัปเดตข้อมูลบิลเรียบร้อยแล้ว</p>
        </div>
    <?php endif; ?>

    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">ข้อมูลบิล</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <!-- ข้อมูลผู้เช่า (แสดงอย่างเดียว) -->
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">ผู้เช่า:</label>
                                <p class="form-control-plaintext"><?= htmlspecialchars(($bill['first_name'] ?? '') . ' ' . ($bill['last_name'] ?? '')) ?></p>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">ห้อง:</label>
                                <p class="form-control-plaintext"><?= htmlspecialchars($bill['room_number'] ?? '-') ?> (<?= htmlspecialchars($bill['room_type'] ?? '-') ?>)</p>
                            </div>
                        </div>

                        <!-- ข้อมูลบิล -->
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label for="bill_number" class="form-label">เลขที่บิล <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="bill_number" name="bill_number" 
                                       value="<?= htmlspecialchars($bill['bill_number']) ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label for="bill_month" class="form-label">เดือน <span class="text-danger">*</span></label>
                                <select class="form-select" id="bill_month" name="bill_month" required>
                                    <?php for ($i = 1; $i <= 12; $i++): ?>
                                        <option value="<?= $i ?>" <?= $bill['bill_month'] == $i ? 'selected' : '' ?>>
                                            <?= $i ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="bill_year" class="form-label">ปี <span class="text-danger">*</span></label>
                                <select class="form-select" id="bill_year" name="bill_year" required>
                                    <?php for ($year = date('Y') - 1; $year <= date('Y') + 1; $year++): ?>
                                        <option value="<?= $year ?>" <?= $bill['bill_year'] == $year ? 'selected' : '' ?>>
                                            <?= $year ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="due_date" class="form-label">วันครบกำหนดชำระ <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="due_date" name="due_date" 
                                       value="<?= $bill['due_date'] ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="status" class="form-label">สถานะ</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="pending" <?= $bill['status'] === 'pending' ? 'selected' : '' ?>>รอชำระ</option>
                                    <option value="paid" <?= $bill['status'] === 'paid' ? 'selected' : '' ?>>ชำระแล้ว</option>
                                    <option value="overdue" <?= $bill['status'] === 'overdue' ? 'selected' : '' ?>>เกินกำหนด</option>
                                    <option value="cancelled" <?= $bill['status'] === 'cancelled' ? 'selected' : '' ?>>ยกเลิก</option>
                                </select>
                            </div>
                        </div>

                        <!-- ค่าใช้จ่าย -->
                        <h6 class="mb-3">รายละเอียดค่าใช้จ่าย</h6>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="rent_amount" class="form-label">ค่าเช่าห้อง <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="rent_amount" name="rent_amount" 
                                       value="<?= $bill['rent_amount'] ?>" step="0.01" min="0" required 
                                       onchange="calculateTotal()">
                            </div>
                            <div class="col-md-6">
                                <label for="deposit_amount" class="form-label">เงินมัดจำ</label>
                                <input type="number" class="form-control" id="deposit_amount" name="deposit_amount" 
                                       value="<?= $bill['deposit_amount'] ?>" step="0.01" min="0" 
                                       onchange="calculateTotal()">
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="water_amount" class="form-label">ค่าน้ำ</label>
                                <input type="number" class="form-control" id="water_amount" name="water_amount" 
                                       value="<?= $bill['water_amount'] ?>" step="0.01" min="0" 
                                       onchange="calculateTotal()">
                            </div>
                            <div class="col-md-6">
                                <label for="electric_amount" class="form-label">ค่าไฟ</label>
                                <input type="number" class="form-control" id="electric_amount" name="electric_amount" 
                                       value="<?= $bill['electric_amount'] ?>" step="0.01" min="0" 
                                       onchange="calculateTotal()">
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="other_charges" class="form-label">ค่าใช้จ่ายอื่นๆ</label>
                                <input type="number" class="form-control" id="other_charges" name="other_charges" 
                                       value="<?= $bill['other_charges'] ?>" step="0.01" min="0" 
                                       onchange="calculateTotal()">
                            </div>
                            <div class="col-md-6">
                                <label for="discount" class="form-label">ส่วนลด</label>
                                <input type="number" class="form-control" id="discount" name="discount" 
                                       value="<?= $bill['discount'] ?>" step="0.01" min="0" 
                                       onchange="calculateTotal()">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="notes" class="form-label">หมายเหตุ</label>
                            <textarea class="form-control" id="notes" name="notes" rows="3"><?= htmlspecialchars($bill['notes'] ?? '') ?></textarea>
                        </div>

                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <strong>ยอดรวมทั้งสิ้น: <span id="total_display"><?= number_format($bill['total_amount'], 2) ?></span> บาท</strong>
                            </div>
                            <div>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> บันทึกการแก้ไข
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">ข้อมูลเพิ่มเติม</h5>
                </div>
                <div class="card-body">
                    <p><strong>สร้างเมื่อ:</strong><br>
                    <?= date('d/m/Y H:i', strtotime($bill['created_at'])) ?></p>
                    
                    <p><strong>อัปเดตล่าสุด:</strong><br>
                    <?= date('d/m/Y H:i', strtotime($bill['updated_at'])) ?></p>
                    
                    <hr>
                    
                    <div class="d-grid gap-2">
                        <a href="view.php?id=<?= $bill['id'] ?>" class="btn btn-outline-primary">
                            <i class="fas fa-eye"></i> ดูรายละเอียด
                        </a>
                        <a href="payment.php?id=<?= $bill['id'] ?>" class="btn btn-success">
                            <i class="fas fa-money-bill"></i> บันทึกการชำระเงิน
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function calculateTotal() {
    const rent = parseFloat(document.getElementById('rent_amount').value) || 0;
    const deposit = parseFloat(document.getElementById('deposit_amount').value) || 0;
    const water = parseFloat(document.getElementById('water_amount').value) || 0;
    const electric = parseFloat(document.getElementById('electric_amount').value) || 0;
    const other = parseFloat(document.getElementById('other_charges').value) || 0;
    const discount = parseFloat(document.getElementById('discount').value) || 0;
    
    const total = rent + deposit + water + electric + other - discount;
    document.getElementById('total_display').textContent = total.toLocaleString('th-TH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

// คำนวณยอดรวมเมื่อโหลดหน้า
document.addEventListener('DOMContentLoaded', calculateTotal);
</script>

<?php include '../../includes/footer.php'; ?>