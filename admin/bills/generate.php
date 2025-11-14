<?php
/**
 * Admin - สร้างบิลใหม่
 * Generate New Bill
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

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tenant_id = intval($_POST['tenant_id'] ?? 0);
    $bill_month = intval($_POST['bill_month'] ?? 0);
    $bill_year = intval($_POST['bill_year'] ?? 0);
    $due_date = $_POST['due_date'] ?? '';
    
    // ค่าใช้จ่าย
    $rent_amount = floatval($_POST['rent_amount'] ?? 0);
    $water_unit = intval($_POST['water_unit'] ?? 0);
    $electric_unit = intval($_POST['electric_unit'] ?? 0);
    $water_rate = floatval($_POST['water_rate'] ?? 25);
    $electric_rate = floatval($_POST['electric_rate'] ?? 8);
    // ไม่ใช้ internet และ parking amount แล้ว
    $other_amount = floatval($_POST['other_amount'] ?? 0);
    $other_description = trim($_POST['other_description'] ?? '');
    $discount_amount = floatval($_POST['discount_amount'] ?? 0);
    $discount_description = trim($_POST['discount_description'] ?? '');
    
    // Validation
    if ($tenant_id <= 0) {
        $errors[] = 'กรุณาเลือกผู้เช่า';
    }
    
    if ($bill_month < 1 || $bill_month > 12) {
        $errors[] = 'กรุณาเลือกเดือน';
    }
    
    if ($bill_year < 2020 || $bill_year > 2030) {
        $errors[] = 'กรุณาระบุปีที่ถูกต้อง';
    }
    
    if (empty($due_date)) {
        $errors[] = 'กรุณาระบุวันครบกำหนดชำระ';
    }
    
    // ตรวจสอบว่ามีบิลในเดือนนี้แล้วหรือไม่
    if (empty($errors)) {
        $existing_bill = $db->selectOne(
            "SELECT id FROM bills WHERE tenant_id = ? AND bill_month = ? AND bill_year = ? AND status != 'cancelled'",
            [$tenant_id, $bill_month, $bill_year]
        );
        
        if ($existing_bill) {
            $errors[] = 'มีบิลสำหรับผู้เช่าและเดือนนี้อยู่แล้ว';
        }
    }
    
    // ดึงข้อมูลผู้เช่า
    if (empty($errors)) {
        $tenant = $db->selectOne(
            "SELECT t.*, r.room_number, r.monthly_rent as room_rent 
             FROM tenants t 
             LEFT JOIN rooms r ON t.room_id = r.id 
             WHERE t.id = ? AND t.status = 'active'",
            [$tenant_id]
        );
        
        if (!$tenant) {
            $errors[] = 'ไม่พบข้อมูลผู้เช่า';
        }
    }
    
    // คำนวณค่าใช้จ่าย
    if (empty($errors)) {
        $water_amount = $water_unit * $water_rate;
        $electric_amount = $electric_unit * $electric_rate;
        $total_before_discount = $rent_amount + $water_amount + $electric_amount + $other_amount;
        $total_amount = $total_before_discount - $discount_amount;
        
        // สร้างบิล
        try {
            $db->getConnection()->beginTransaction();
            
            // สร้าง bill number
            $bill_number = sprintf('BILL%04d%02d%03d', $bill_year, $bill_month, $tenant_id);
            
            $bill_id = $db->insert(
                "INSERT INTO bills (tenant_id, room_id, bill_number, bill_month, bill_year, due_date, rent_amount, 
                 water_amount, electric_amount, other_charges, discount, status, created_by) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)",
                [$tenant_id, $tenant['room_id'], $bill_number, $bill_month, $bill_year, $due_date, $rent_amount,
                 $water_amount, $electric_amount, $other_amount, $discount_amount, $_SESSION['user_id']]
            );
            
            // บันทึกประวัติ - ข้ามไปก่อนเนื่องจากตาราง bill_history ยังไม่มี
            // TODO: สร้างตาราง bill_history และเพิ่มการบันทึกประวัติ
            
            $db->getConnection()->commit();
            $success = true;
            
            // Redirect to bill view
            header("Location: view.php?id={$bill_id}&created=1");
            exit;
            
        } catch (Exception $e) {
            $db->getConnection()->rollBack();
            $errors[] = 'เกิดข้อผิดพลาดในการสร้างบิล: ' . $e->getMessage();
        }
    }
}

// ดึงรายการผู้เช่าที่ยังอยู่
$tenants = $db->select(
    "SELECT t.id, t.first_name, t.last_name, t.phone, 
            r.room_number, r.monthly_rent as rent_amount, r.room_type
     FROM tenants t 
     LEFT JOIN rooms r ON t.room_id = r.id 
     WHERE t.status = 'active' 
     ORDER BY r.room_number"
);

// ค่าเริ่มต้น
$current_month = date('n');
$current_year = date('Y');
$default_due_date = date('Y-m-d', strtotime('last day of this month'));

$pageTitle = 'สร้างบิลใหม่';
include '../../includes/header.php';
?>

<div class="bill-generate">
    <!-- Header -->
    <div class="page-header">
        <div class="header-content">
            <h1>📄 สร้างบิลใหม่</h1>
            <p>สร้างใบแจ้งหนี้สำหรับผู้เช่า</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="icon">←</i> กลับ
            </a>
        </div>
    </div>

    <!-- Error Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <h4>เกิดข้อผิดพลาด:</h4>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Success Message -->
    <?php if ($success): ?>
        <div class="alert alert-success">
            <h4>สำเร็จ!</h4>
            <p>สร้างบิลเรียบร้อยแล้ว</p>
        </div>
    <?php endif; ?>

    <!-- Form -->
    <div class="form-container">
        <form method="POST" class="bill-form">
            <!-- ข้อมูลพื้นฐาน -->
            <div class="form-section">
                <h3>📋 ข้อมูลพื้นฐาน</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="tenant_id">ผู้เช่า: <span class="required">*</span></label>
                        <select id="tenant_id" name="tenant_id" class="form-control" required onchange="loadTenantInfo()">
                            <option value="">-- เลือกผู้เช่า --</option>
                            <?php foreach ($tenants as $tenant): ?>
                                <option value="<?= $tenant['id'] ?>" 
                                        data-rent="<?= $tenant['rent_amount'] ?>"
                                        data-room="<?= htmlspecialchars($tenant['room_number']) ?>"
                                        data-type="<?= htmlspecialchars($tenant['room_type']) ?>"
                                        <?= (isset($_POST['tenant_id']) && $_POST['tenant_id'] == $tenant['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?>
                                    - ห้อง <?= htmlspecialchars($tenant['room_number']) ?>
                                    (<?= htmlspecialchars($tenant['room_type']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="bill_month">เดือน: <span class="required">*</span></label>
                        <select id="bill_month" name="bill_month" class="form-control" required>
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?= $m ?>" <?= (isset($_POST['bill_month']) ? $_POST['bill_month'] : $current_month) == $m ? 'selected' : '' ?>>
                                    <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="bill_year">ปี: <span class="required">*</span></label>
                        <select id="bill_year" name="bill_year" class="form-control" required>
                            <?php for ($y = $current_year; $y <= $current_year + 1; $y++): ?>
                                <option value="<?= $y ?>" <?= (isset($_POST['bill_year']) ? $_POST['bill_year'] : $current_year) == $y ? 'selected' : '' ?>>
                                    <?= $y + 543 ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="due_date">วันครบกำหนดชำระ: <span class="required">*</span></label>
                        <input type="date" id="due_date" name="due_date" class="form-control" 
                               value="<?= $_POST['due_date'] ?? $default_due_date ?>" required>
                    </div>
                </div>
            </div>

            <!-- ค่าเช่า -->
            <div class="form-section">
                <h3>🏠 ค่าเช่า</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="rent_amount">ค่าเช่าห้อง (บาท): <span class="required">*</span></label>
                        <input type="number" id="rent_amount" name="rent_amount" class="form-control" 
                               value="<?= $_POST['rent_amount'] ?? '' ?>" 
                               step="0.01" min="0" required onchange="calculateTotal()">
                        <small class="form-text">ค่าเช่าตามสัญญา</small>
                    </div>
                </div>
            </div>

            <!-- ค่าสาธารณูปโภค -->
            <div class="form-section">
                <h3>⚡ ค่าสาธารณูปโภค</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="water_unit">หน่วยน้ำ:</label>
                        <input type="number" id="water_unit" name="water_unit" class="form-control" 
                               value="<?= $_POST['water_unit'] ?? 0 ?>" 
                               min="0" onchange="calculateTotal()">
                    </div>
                    
                    <div class="form-group">
                        <label for="water_rate">อัตราค่าน้ำ (บาท/หน่วย):</label>
                        <input type="number" id="water_rate" name="water_rate" class="form-control" 
                               value="<?= $_POST['water_rate'] ?? 25 ?>" 
                               step="0.01" min="0" onchange="calculateTotal()">
                    </div>
                    
                    <div class="form-group">
                        <label>ค่าน้ำรวม:</label>
                        <div class="calculated-amount" id="water_amount_display">0 บาท</div>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="electric_unit">หน่วยไฟ:</label>
                        <input type="number" id="electric_unit" name="electric_unit" class="form-control" 
                               value="<?= $_POST['electric_unit'] ?? 0 ?>" 
                               min="0" onchange="calculateTotal()">
                    </div>
                    
                    <div class="form-group">
                        <label for="electric_rate">อัตราค่าไฟ (บาท/หน่วย):</label>
                        <input type="number" id="electric_rate" name="electric_rate" class="form-control" 
                               value="<?= $_POST['electric_rate'] ?? 8 ?>" 
                               step="0.01" min="0" onchange="calculateTotal()">
                    </div>
                    
                    <div class="form-group">
                        <label>ค่าไฟรวม:</label>
                        <div class="calculated-amount" id="electric_amount_display">0 บาท</div>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="internet_amount">ค่าอินเทอร์เน็ต (บาท):</label>
                        <input type="number" id="internet_amount" name="internet_amount" class="form-control" 
                               value="<?= $_POST['internet_amount'] ?? 0 ?>" 
                               step="0.01" min="0" onchange="calculateTotal()">
                    </div>
                    
                    <div class="form-group">
                        <label for="parking_amount">ค่าจอดรถ (บาท):</label>
                        <input type="number" id="parking_amount" name="parking_amount" class="form-control" 
                               value="<?= $_POST['parking_amount'] ?? 0 ?>" 
                               step="0.01" min="0" onchange="calculateTotal()">
                    </div>
                </div>
            </div>

            <!-- ค่าใช้จ่ายอื่นๆ -->
            <div class="form-section">
                <h3>💰 ค่าใช้จ่ายอื่นๆ</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="other_amount">จำนวนเงิน (บาท):</label>
                        <input type="number" id="other_amount" name="other_amount" class="form-control" 
                               value="<?= $_POST['other_amount'] ?? 0 ?>" 
                               step="0.01" min="0" onchange="calculateTotal()">
                    </div>
                    
                    <div class="form-group">
                        <label for="other_description">รายละเอียด:</label>
                        <input type="text" id="other_description" name="other_description" class="form-control" 
                               value="<?= htmlspecialchars($_POST['other_description'] ?? '') ?>" 
                               placeholder="ระบุรายละเอียดค่าใช้จ่ายอื่นๆ">
                    </div>
                </div>
            </div>

            <!-- ส่วนลด -->
            <div class="form-section">
                <h3>🎁 ส่วนลด</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="discount_amount">จำนวนส่วนลด (บาท):</label>
                        <input type="number" id="discount_amount" name="discount_amount" class="form-control" 
                               value="<?= $_POST['discount_amount'] ?? 0 ?>" 
                               step="0.01" min="0" onchange="calculateTotal()">
                    </div>
                    
                    <div class="form-group">
                        <label for="discount_description">เหตุผลการให้ส่วนลด:</label>
                        <input type="text" id="discount_description" name="discount_description" class="form-control" 
                               value="<?= htmlspecialchars($_POST['discount_description'] ?? '') ?>" 
                               placeholder="ระบุเหตุผลการให้ส่วนลด">
                    </div>
                </div>
            </div>

            <!-- สรุปยอดเงิน -->
            <div class="form-section summary-section">
                <h3>📊 สรุปยอดเงิน</h3>
                
                <div class="summary-table">
                    <div class="summary-row">
                        <span>ค่าเช่า:</span>
                        <span id="summary_rent">0 บาท</span>
                    </div>
                    <div class="summary-row">
                        <span>ค่าสาธารณูปโภค:</span>
                        <span id="summary_utility">0 บาท</span>
                    </div>
                    <div class="summary-row">
                        <span>ค่าใช้จ่ายอื่นๆ:</span>
                        <span id="summary_other">0 บาท</span>
                    </div>
                    <div class="summary-row subtotal">
                        <span>รวมก่อนหักส่วนลด:</span>
                        <span id="summary_subtotal">0 บาท</span>
                    </div>
                    <div class="summary-row discount">
                        <span>ส่วนลด:</span>
                        <span id="summary_discount">0 บาท</span>
                    </div>
                    <div class="summary-row total">
                        <span>ยอดรวมสุทธิ:</span>
                        <span id="summary_total">0 บาท</span>
                    </div>
                </div>
            </div>

            <!-- Submit Buttons -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="icon">💾</i> สร้างบิล
                </button>
                <a href="index.php" class="btn btn-secondary">
                    <i class="icon">❌</i> ยกเลิก
                </a>
            </div>
        </form>
    </div>
</div>

<style>
.bill-generate {
    padding: 20px;
    max-width: 1000px;
    margin: 0 auto;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    padding: 20px;
    background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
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

.alert {
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.alert-danger {
    background-color: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}

.alert-success {
    background-color: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.alert h4 {
    margin: 0 0 10px 0;
}

.alert ul {
    margin: 0;
    padding-left: 20px;
}

.form-container {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    overflow: hidden;
}

.bill-form {
    padding: 30px;
}

.form-section {
    margin-bottom: 30px;
    padding-bottom: 20px;
    border-bottom: 1px solid #e9ecef;
}

.form-section:last-child {
    border-bottom: none;
    margin-bottom: 0;
}

.form-section h3 {
    margin: 0 0 20px 0;
    color: #2c3e50;
    font-size: 1.2rem;
    padding-bottom: 10px;
    border-bottom: 2px solid #e9ecef;
}

.form-row {
    display: flex;
    gap: 20px;
    margin-bottom: 15px;
    flex-wrap: wrap;
}

.form-group {
    flex: 1;
    min-width: 200px;
}

.form-group label {
    display: block;
    margin-bottom: 5px;
    font-weight: 500;
    color: #2c3e50;
}

.required {
    color: #dc3545;
}

.form-control {
    width: 100%;
    padding: 10px;
    border: 1px solid #ced4da;
    border-radius: 6px;
    font-size: 0.9rem;
    transition: border-color 0.2s;
}

.form-control:focus {
    outline: none;
    border-color: #007bff;
    box-shadow: 0 0 0 2px rgba(0,123,255,0.25);
}

.form-text {
    color: #6c757d;
    font-size: 0.8rem;
    margin-top: 3px;
}

.calculated-amount {
    padding: 10px;
    background-color: #f8f9fa;
    border: 1px solid #e9ecef;
    border-radius: 6px;
    font-weight: 500;
    color: #495057;
}

.summary-section {
    background-color: #f8f9fa;
    padding: 20px;
    border-radius: 8px;
    margin-top: 20px;
}

.summary-table {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
}

.summary-row.subtotal {
    border-top: 1px solid #dee2e6;
    padding-top: 15px;
    font-weight: 600;
}

.summary-row.discount {
    color: #28a745;
    font-weight: 500;
}

.summary-row.total {
    border-top: 2px solid #007bff;
    padding-top: 15px;
    font-size: 1.2rem;
    font-weight: bold;
    color: #007bff;
}

.form-actions {
    display: flex;
    gap: 15px;
    justify-content: center;
    margin-top: 30px;
    padding-top: 20px;
    border-top: 1px solid #e9ecef;
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 6px;
    text-decoration: none;
    font-size: 1rem;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-weight: 500;
}

.btn-primary {
    background-color: #007bff;
    color: white;
}

.btn-secondary {
    background-color: #6c757d;
    color: white;
}

.btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    text-decoration: none;
    color: inherit;
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        text-align: center;
        gap: 15px;
    }
    
    .form-row {
        flex-direction: column;
    }
    
    .form-group {
        min-width: auto;
    }
    
    .form-actions {
        flex-direction: column;
    }
}
</style>

<script>
function loadTenantInfo() {
    const select = document.getElementById('tenant_id');
    const selectedOption = select.options[select.selectedIndex];
    
    if (selectedOption.value) {
        const rentAmount = selectedOption.getAttribute('data-rent');
        if (rentAmount) {
            document.getElementById('rent_amount').value = rentAmount;
            calculateTotal();
        }
    } else {
        document.getElementById('rent_amount').value = '';
        calculateTotal();
    }
}

function calculateTotal() {
    // ค่าเช่า
    const rentAmount = parseFloat(document.getElementById('rent_amount').value) || 0;
    
    // ค่าน้ำ
    const waterUnit = parseFloat(document.getElementById('water_unit').value) || 0;
    const waterRate = parseFloat(document.getElementById('water_rate').value) || 0;
    const waterAmount = waterUnit * waterRate;
    
    // ค่าไฟ
    const electricUnit = parseFloat(document.getElementById('electric_unit').value) || 0;
    const electricRate = parseFloat(document.getElementById('electric_rate').value) || 0;
    const electricAmount = electricUnit * electricRate;
    
    // ค่าอื่นๆ
    const internetAmount = parseFloat(document.getElementById('internet_amount').value) || 0;
    const parkingAmount = parseFloat(document.getElementById('parking_amount').value) || 0;
    const otherAmount = parseFloat(document.getElementById('other_amount').value) || 0;
    
    // ส่วนลด
    const discountAmount = parseFloat(document.getElementById('discount_amount').value) || 0;
    
    // คำนวณ
    const utilityAmount = waterAmount + electricAmount + internetAmount + parkingAmount;
    const subtotal = rentAmount + utilityAmount + otherAmount;
    const total = subtotal - discountAmount;
    
    // แสดงผล
    document.getElementById('water_amount_display').textContent = formatNumber(waterAmount) + ' บาท';
    document.getElementById('electric_amount_display').textContent = formatNumber(electricAmount) + ' บาท';
    
    document.getElementById('summary_rent').textContent = formatNumber(rentAmount) + ' บาท';
    document.getElementById('summary_utility').textContent = formatNumber(utilityAmount) + ' บาท';
    document.getElementById('summary_other').textContent = formatNumber(otherAmount) + ' บาท';
    document.getElementById('summary_subtotal').textContent = formatNumber(subtotal) + ' บาท';
    document.getElementById('summary_discount').textContent = formatNumber(discountAmount) + ' บาท';
    document.getElementById('summary_total').textContent = formatNumber(total) + ' บาท';
}

function formatNumber(num) {
    return new Intl.NumberFormat('th-TH', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2
    }).format(num);
}

// คำนวณเมื่อโหลดหน้า
document.addEventListener('DOMContentLoaded', function() {
    calculateTotal();
    
    // Auto-load tenant info if already selected
    const tenantSelect = document.getElementById('tenant_id');
    if (tenantSelect.value) {
        loadTenantInfo();
    }
});
</script>

<?php include '../../includes/footer.php'; ?>