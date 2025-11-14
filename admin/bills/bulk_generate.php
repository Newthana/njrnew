<?php
/**
 * Admin - สร้างบิลรายเดือนแบบ bulk
 * Bulk Generate Monthly Bills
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
$success = [];
$warnings = [];

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bill_month = intval($_POST['bill_month'] ?? 0);
    $bill_year = intval($_POST['bill_year'] ?? 0);
    $due_date = $_POST['due_date'] ?? '';
    $selected_tenants = $_POST['tenants'] ?? [];
    
    // ค่าเริ่มต้น
    $default_water_rate = floatval($_POST['default_water_rate'] ?? 25);
    $default_electric_rate = floatval($_POST['default_electric_rate'] ?? 8);
    $default_internet = floatval($_POST['default_internet'] ?? 0);
    $default_parking = floatval($_POST['default_parking'] ?? 0);
    
    // Validation
    if ($bill_month < 1 || $bill_month > 12) {
        $errors[] = 'กรุณาเลือกเดือน';
    }
    
    if ($bill_year < 2020 || $bill_year > 2030) {
        $errors[] = 'กรุณาระบุปีที่ถูกต้อง';
    }
    
    if (empty($due_date)) {
        $errors[] = 'กรุณาระบุวันครบกำหนดชำระ';
    }
    
    if (empty($selected_tenants)) {
        $errors[] = 'กรุณาเลือกผู้เช่าอย่างน้อย 1 คน';
    }
    
    if (empty($errors)) {
        try {
            $db->getConnection()->beginTransaction();
            
            $created_count = 0;
            $skipped_count = 0;
            
            foreach ($selected_tenants as $tenant_id) {
                // ตรวจสอบว่ามีบิลในเดือนนี้แล้วหรือไม่
                $existing_bill = $db->selectOne(
                    "SELECT id FROM bills WHERE tenant_id = ? AND bill_month = ? AND bill_year = ? AND status != 'cancelled'",
                    [$tenant_id, $bill_month, $bill_year]
                );
                
                if ($existing_bill) {
                    $tenant_info = $db->selectOne(
                        "SELECT CONCAT(first_name, ' ', last_name) as name FROM tenants WHERE id = ?",
                        [$tenant_id]
                    );
                    $warnings[] = "ข้าม {$tenant_info['name']} - มีบิลในเดือนนี้แล้ว";
                    $skipped_count++;
                    continue;
                }
                
                // ดึงข้อมูลผู้เช่า
                $tenant = $db->selectOne(
                    "SELECT t.*, r.room_number, r.monthly_rent as rent_amount, r.room_type 
                     FROM tenants t 
                     LEFT JOIN rooms r ON t.room_id = r.id 
                     WHERE t.id = ? AND t.status = 'active'",
                    [$tenant_id]
                );
                
                if (!$tenant) {
                    $warnings[] = "ข้าม Tenant ID {$tenant_id} - ไม่พบข้อมูลหรือไม่ได้ใช้งาน";
                    $skipped_count++;
                    continue;
                }
                
                // ดึงค่าที่กำหนดเฉพาะสำหรับผู้เช่านี้
                $rent_amount = floatval($_POST["rent_{$tenant_id}"] ?? $tenant['rent_amount']);
                $water_unit = intval($_POST["water_unit_{$tenant_id}"] ?? 0);
                $electric_unit = intval($_POST["electric_unit_{$tenant_id}"] ?? 0);
                // ไม่ใช้ internet และ parking amount แล้ว
                $other_amount = floatval($_POST["other_{$tenant_id}"] ?? 0);
                $other_description = trim($_POST["other_desc_{$tenant_id}"] ?? '');
                
                // คำนวณค่าใช้จ่าย
                $water_amount = $water_unit * $default_water_rate;
                $electric_amount = $electric_unit * $default_electric_rate;
                $total_amount = $rent_amount + $water_amount + $electric_amount + $other_amount;
                
                // สร้าง bill number
                $bill_number = sprintf('BILL%04d%02d%03d', $bill_year, $bill_month, $tenant_id);
                
                // สร้างบิล
                $bill_id = $db->insert(
                    "INSERT INTO bills (tenant_id, room_id, bill_number, bill_month, bill_year, due_date, rent_amount, 
                     water_amount, electric_amount, other_charges, discount, status, created_by) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'pending', ?)",
                    [$tenant_id, $tenant['room_id'], $bill_number, $bill_month, $bill_year, $due_date, $rent_amount,
                     $water_amount, $electric_amount, $other_amount, $_SESSION['user_id']]
                );
                
                // บันทึกประวัติ - ข้ามไปก่อนเนื่องจากตาราง bill_history ยังไม่มี
                // TODO: สร้างตาราง bill_history และเพิ่มการบันทึกประวัติ
                
                $success[] = "สร้างบิลสำหรับ {$tenant['first_name']} {$tenant['last_name']} (ห้อง {$tenant['room_number']}) เรียบร้อย";
                $created_count++;
            }
            
            $db->getConnection()->commit();
            
            if ($created_count > 0) {
                $success[] = "สร้างบิลสำเร็จ {$created_count} ใบ";
            }
            
            if ($skipped_count > 0) {
                $warnings[] = "ข้ามการสร้าง {$skipped_count} ใบ";
            }
            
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

$pageTitle = 'สร้างบิลรายเดือน';
include '../../includes/header.php';
?>

<div class="bulk-generate">
    <!-- Header -->
    <div class="page-header">
        <div class="header-content">
            <h1>📋 สร้างบิลรายเดือน</h1>
            <p>สร้างใบแจ้งหนี้สำหรับผู้เช่าหลายคนพร้อมกัน</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="icon">←</i> กลับ
            </a>
        </div>
    </div>

    <!-- Messages -->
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

    <?php if (!empty($success)): ?>
        <div class="alert alert-success">
            <h4>สำเร็จ!</h4>
            <ul>
                <?php foreach ($success as $msg): ?>
                    <li><?= htmlspecialchars($msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!empty($warnings)): ?>
        <div class="alert alert-warning">
            <h4>คำเตือน:</h4>
            <ul>
                <?php foreach ($warnings as $warning): ?>
                    <li><?= htmlspecialchars($warning) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Form -->
    <div class="form-container">
        <form method="POST" class="bulk-form" id="bulkForm">
            <!-- ข้อมูลพื้นฐาน -->
            <div class="form-section">
                <h3>📋 ข้อมูลพื้นฐาน</h3>
                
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

            <!-- ค่าเริ่มต้น -->
            <div class="form-section">
                <h3>⚙️ ค่าเริ่มต้น</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="default_water_rate">อัตราค่าน้ำ (บาท/หน่วย):</label>
                        <input type="number" id="default_water_rate" name="default_water_rate" class="form-control" 
                               value="<?= $_POST['default_water_rate'] ?? 25 ?>" 
                               step="0.01" min="0">
                    </div>
                    
                    <div class="form-group">
                        <label for="default_electric_rate">อัตราค่าไฟ (บาท/หน่วย):</label>
                        <input type="number" id="default_electric_rate" name="default_electric_rate" class="form-control" 
                               value="<?= $_POST['default_electric_rate'] ?? 8 ?>" 
                               step="0.01" min="0">
                    </div>
                    
                    <div class="form-group">
                        <label for="default_internet">ค่าอินเทอร์เน็ต (บาท):</label>
                        <input type="number" id="default_internet" name="default_internet" class="form-control" 
                               value="<?= $_POST['default_internet'] ?? 0 ?>" 
                               step="0.01" min="0">
                    </div>
                    
                    <div class="form-group">
                        <label for="default_parking">ค่าจอดรถ (บาท):</label>
                        <input type="number" id="default_parking" name="default_parking" class="form-control" 
                               value="<?= $_POST['default_parking'] ?? 0 ?>" 
                               step="0.01" min="0">
                    </div>
                </div>
            </div>

            <!-- เลือกผู้เช่า -->
            <div class="form-section">
                <h3>👥 เลือกผู้เช่า</h3>
                
                <div class="tenant-controls">
                    <button type="button" onclick="selectAllTenants()" class="btn btn-sm btn-info">เลือกทั้งหมด</button>
                    <button type="button" onclick="deselectAllTenants()" class="btn btn-sm btn-secondary">ยกเลิกทั้งหมด</button>
                    <span class="selected-count">เลือกแล้ว: <span id="selectedCount">0</span> คน</span>
                </div>
                
                <?php if (empty($tenants)): ?>
                    <div class="empty-state">
                        <p>ไม่พบผู้เช่าที่ใช้งานอยู่</p>
                    </div>
                <?php else: ?>
                    <div class="tenants-grid">
                        <?php foreach ($tenants as $tenant): ?>
                            <div class="tenant-card">
                                <div class="tenant-header">
                                    <label class="tenant-checkbox">
                                        <input type="checkbox" name="tenants[]" value="<?= $tenant['id'] ?>" 
                                               onchange="updateSelectedCount(); toggleTenantDetails(this)">
                                        <div class="tenant-info">
                                            <h4><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></h4>
                                            <p>ห้อง <?= htmlspecialchars($tenant['room_number']) ?> (<?= htmlspecialchars($tenant['room_type']) ?>)</p>
                                            <small>📞 <?= htmlspecialchars($tenant['phone']) ?></small>
                                        </div>
                                    </label>
                                </div>
                                
                                <div class="tenant-details" style="display: none;">
                                    <div class="detail-row">
                                        <label>ค่าเช่า (บาท):</label>
                                        <input type="number" name="rent_<?= $tenant['id'] ?>" 
                                               value="<?= $tenant['rent_amount'] ?>" 
                                               step="0.01" min="0" class="form-control form-control-sm">
                                    </div>
                                    
                                    <div class="detail-row">
                                        <label>หน่วยน้ำ:</label>
                                        <input type="number" name="water_unit_<?= $tenant['id'] ?>" 
                                               value="0" min="0" class="form-control form-control-sm">
                                    </div>
                                    
                                    <div class="detail-row">
                                        <label>หน่วยไฟ:</label>
                                        <input type="number" name="electric_unit_<?= $tenant['id'] ?>" 
                                               value="0" min="0" class="form-control form-control-sm">
                                    </div>
                                    
                                    <div class="detail-row">
                                        <label>ค่าอินเทอร์เน็ต (บาท):</label>
                                        <input type="number" name="internet_<?= $tenant['id'] ?>" 
                                               value="<?= $_POST['default_internet'] ?? 0 ?>" 
                                               step="0.01" min="0" class="form-control form-control-sm">
                                    </div>
                                    
                                    <div class="detail-row">
                                        <label>ค่าจอดรถ (บาท):</label>
                                        <input type="number" name="parking_<?= $tenant['id'] ?>" 
                                               value="<?= $_POST['default_parking'] ?? 0 ?>" 
                                               step="0.01" min="0" class="form-control form-control-sm">
                                    </div>
                                    
                                    <div class="detail-row">
                                        <label>ค่าใช้จ่ายอื่นๆ (บาท):</label>
                                        <input type="number" name="other_<?= $tenant['id'] ?>" 
                                               value="0" step="0.01" min="0" class="form-control form-control-sm">
                                    </div>
                                    
                                    <div class="detail-row">
                                        <label>รายละเอียดอื่นๆ:</label>
                                        <input type="text" name="other_desc_<?= $tenant['id'] ?>" 
                                               placeholder="ระบุรายละเอียด..." class="form-control form-control-sm">
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Submit Buttons -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary" onclick="return confirmGenerate()">
                    <i class="icon">📋</i> สร้างบิลรายเดือน
                </button>
                <a href="index.php" class="btn btn-secondary">
                    <i class="icon">❌</i> ยกเลิก
                </a>
            </div>
        </form>
    </div>
</div>

<style>
.bulk-generate {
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
    background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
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

.alert-warning {
    background-color: #fff3cd;
    color: #856404;
    border: 1px solid #ffeaa7;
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

.bulk-form {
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

.form-control-sm {
    padding: 6px 8px;
    font-size: 0.8rem;
}

.form-control:focus {
    outline: none;
    border-color: #007bff;
    box-shadow: 0 0 0 2px rgba(0,123,255,0.25);
}

.tenant-controls {
    display: flex;
    gap: 10px;
    align-items: center;
    margin-bottom: 20px;
    padding: 15px;
    background-color: #f8f9fa;
    border-radius: 8px;
}

.selected-count {
    margin-left: auto;
    font-weight: 500;
    color: #495057;
}

.tenants-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 20px;
}

.tenant-card {
    border: 2px solid #e9ecef;
    border-radius: 8px;
    transition: all 0.2s;
}

.tenant-card:hover {
    border-color: #007bff;
    box-shadow: 0 2px 8px rgba(0,123,255,0.15);
}

.tenant-card.selected {
    border-color: #28a745;
    background-color: #f8fff9;
}

.tenant-header {
    padding: 15px;
}

.tenant-checkbox {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    cursor: pointer;
}

.tenant-checkbox input[type="checkbox"] {
    margin-top: 3px;
    transform: scale(1.2);
}

.tenant-info h4 {
    margin: 0 0 5px 0;
    color: #2c3e50;
    font-size: 1.1rem;
}

.tenant-info p {
    margin: 0 0 3px 0;
    color: #495057;
    font-weight: 500;
}

.tenant-info small {
    color: #6c757d;
    font-size: 0.85rem;
}

.tenant-details {
    padding: 0 15px 15px 15px;
    border-top: 1px solid #e9ecef;
    background-color: #f8f9fa;
}

.detail-row {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
}

.detail-row label {
    flex: 0 0 120px;
    font-size: 0.85rem;
    color: #495057;
    margin-bottom: 0;
}

.detail-row input {
    flex: 1;
}

.empty-state {
    text-align: center;
    padding: 40px;
    color: #6c757d;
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

.btn-info {
    background-color: #17a2b8;
    color: white;
}

.btn-sm {
    padding: 6px 12px;
    font-size: 0.85rem;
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
    
    .tenants-grid {
        grid-template-columns: 1fr;
    }
    
    .tenant-controls {
        flex-direction: column;
        align-items: stretch;
    }
    
    .selected-count {
        margin-left: 0;
        text-align: center;
    }
    
    .form-actions {
        flex-direction: column;
    }
}
</style>

<script>
function selectAllTenants() {
    const checkboxes = document.querySelectorAll('input[name="tenants[]"]');
    checkboxes.forEach(checkbox => {
        checkbox.checked = true;
        toggleTenantDetails(checkbox);
    });
    updateSelectedCount();
}

function deselectAllTenants() {
    const checkboxes = document.querySelectorAll('input[name="tenants[]"]');
    checkboxes.forEach(checkbox => {
        checkbox.checked = false;
        toggleTenantDetails(checkbox);
    });
    updateSelectedCount();
}

function updateSelectedCount() {
    const checkedBoxes = document.querySelectorAll('input[name="tenants[]"]:checked');
    document.getElementById('selectedCount').textContent = checkedBoxes.length;
}

function toggleTenantDetails(checkbox) {
    const card = checkbox.closest('.tenant-card');
    const details = card.querySelector('.tenant-details');
    
    if (checkbox.checked) {
        card.classList.add('selected');
        details.style.display = 'block';
    } else {
        card.classList.remove('selected');
        details.style.display = 'none';
    }
}

function confirmGenerate() {
    const checkedBoxes = document.querySelectorAll('input[name="tenants[]"]:checked');
    
    if (checkedBoxes.length === 0) {
        alert('กรุณาเลือกผู้เช่าอย่างน้อย 1 คน');
        return false;
    }
    
    const month = document.getElementById('bill_month').selectedOptions[0].text;
    const year = document.getElementById('bill_year').selectedOptions[0].text;
    
    return confirm(`คุณต้องการสร้างบิลสำหรับเดือน ${month} ${year} จำนวน ${checkedBoxes.length} ใบหรือไม่?`);
}

// อัพเดทค่าเริ่มต้นเมื่อเปลี่ยน
document.addEventListener('DOMContentLoaded', function() {
    const defaultInternet = document.getElementById('default_internet');
    const defaultParking = document.getElementById('default_parking');
    
    function updateDefaults() {
        const internetValue = defaultInternet.value;
        const parkingValue = defaultParking.value;
        
        document.querySelectorAll('input[name^="internet_"]').forEach(input => {
            if (input.value == '0' || input.value == '') {
                input.value = internetValue;
            }
        });
        
        document.querySelectorAll('input[name^="parking_"]').forEach(input => {
            if (input.value == '0' || input.value == '') {
                input.value = parkingValue;
            }
        });
    }
    
    defaultInternet.addEventListener('change', updateDefaults);
    defaultParking.addEventListener('change', updateDefaults);
    
    updateSelectedCount();
});
</script>

<?php include '../../includes/footer.php'; ?>