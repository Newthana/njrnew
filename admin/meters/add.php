<?php
/**
 * Admin - บันทึกมิเตอร์ใหม่
 * Meter Management - Add New Meter Reading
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

// ดึงรายการห้องที่มีผู้เช่า
$rooms = $db->select(
    "SELECT r.id, r.room_number, r.room_type,
            CONCAT(t.first_name, ' ', t.last_name) as tenant_name
     FROM rooms r
     LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
     WHERE r.status = 'occupied'
     ORDER BY CAST(r.room_number AS UNSIGNED)"
);
$rooms = is_array($rooms) ? $rooms : [];

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $room_id = intval($_POST['room_id'] ?? 0);
    $reading_date = $_POST['reading_date'] ?? '';
    $water_current = floatval($_POST['water_current'] ?? 0);
    $electric_current = floatval($_POST['electric_current'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    
    // Validation
    if ($room_id <= 0) {
        $errors[] = 'กรุณาเลือกห้อง';
    }
    
    if (empty($reading_date)) {
        $errors[] = 'กรุณาเลือกวันที่บันทึก';
    }
    
    if ($water_current <= 0 && $electric_current <= 0) {
        $errors[] = 'กรุณากรอกเลขมิเตอร์อย่างน้อย 1 ประเภท';
    }
    
    // ตรวจสอบว่ามีการบันทึกมิเตอร์ในเดือนเดียวกันหรือไม่
    if (empty($errors)) {
        $existing_reading = $db->selectOne(
            "SELECT id FROM meter_readings 
             WHERE room_id = ? 
             AND DATE_FORMAT(reading_date, '%Y-%m') = DATE_FORMAT(?, '%Y-%m')",
            [$room_id, $reading_date]
        );
        $existing_reading = is_array($existing_reading) ? $existing_reading : null;
        
        if ($existing_reading) {
            $errors[] = 'มีการบันทึกมิเตอร์ในเดือนนี้แล้ว';
        }
    }
    
    // หาเลขมิเตอร์ครั้งก่อน
    $previous_water = 0;
    $previous_electric = 0;
    if (empty($errors)) {
        $last_reading = $db->selectOne(
            "SELECT water_current, electric_current FROM meter_readings 
             WHERE room_id = ? 
             ORDER BY reading_date DESC LIMIT 1",
            [$room_id]
        );
        $last_reading = is_array($last_reading) ? $last_reading : null;
        
        if ($last_reading) {
            $previous_water = $last_reading['water_current'];
            $previous_electric = $last_reading['electric_current'];
            
            // ตรวจสอบว่าเลขมิเตอร์ปัจจุบันต้องมากกว่าครั้งก่อน
            if ($water_current > 0 && $water_current <= $previous_water) {
                $errors[] = "เลขมิเตอร์น้ำปัจจุบันต้องมากกว่าครั้งก่อน ({$previous_water})";
            }
            if ($electric_current > 0 && $electric_current <= $previous_electric) {
                $errors[] = "เลขมิเตอร์ไฟฟ้าปัจจุบันต้องมากกว่าครั้งก่อน ({$previous_electric})";
            }
        }
    }
    
    // บันทึกข้อมูล
    if (empty($errors)) {
        try {
            // คำนวณ reading_month
              $reading_month = date('Y-m', strtotime($reading_date));
              
              $reading_id = $db->insert(
                  "INSERT INTO meter_readings 
                   (room_id, reading_date, reading_month, water_previous, water_current, electric_previous, electric_current, notes, created_by) 
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                  [$room_id, $reading_date, $reading_month, $previous_water, $water_current, $previous_electric, $electric_current, $notes, $_SESSION['user_id']]
              );
            
            if ($reading_id) {
                $success = 'บันทึกข้อมูลมิเตอร์เรียบร้อยแล้ว';
                
                // Redirect after success
                header('Location: index.php?success=1');
                exit;
            } else {
                $errors[] = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล';
            }
            
        } catch (Exception $e) {
            $errors[] = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'บันทึกมิเตอร์ใหม่';
include '../../includes/header.php';
?>

<div class="add-meter">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>⚡ บันทึกมิเตอร์ใหม่</h1>
            <p>บันทึกข้อมูลการอ่านมิเตอร์ไฟฟ้าและน้ำ</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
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
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($rooms)): ?>
        <div class="alert alert-warning">
            <h6 class="alert-heading">⚠️ ไม่มีห้องที่มีผู้เช่า</h6>
            <p class="mb-0">ต้องมีผู้เช่าในห้องก่อนจึงจะสามารถบันทึกมิเตอร์ได้</p>
            <hr>
            <a href="../tenants/add.php" class="btn btn-sm btn-warning">เพิ่มผู้เช่า</a>
        </div>
    <?php else: ?>

    <!-- Add Meter Reading Form -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">บันทึกข้อมูลมิเตอร์</h5>
        </div>
        <div class="card-body">
            <form method="POST" class="needs-validation" novalidate>
                <div class="row">
                    <!-- เลือกห้อง -->
                    <div class="col-md-6 mb-3">
                        <label for="room_id" class="form-label">ห้อง <span class="text-danger">*</span></label>
                        <select class="form-select" id="room_id" name="room_id" required onchange="loadPreviousReading()">
                            <option value="">เลือกห้อง</option>
                            <?php foreach ($rooms as $room): ?>
                                <option value="<?= $room['id'] ?>" 
                                        data-room-number="<?= htmlspecialchars($room['room_number']) ?>"
                                        <?= ($_POST['room_id'] ?? '') == $room['id'] ? 'selected' : '' ?>>
                                    ห้อง <?= htmlspecialchars($room['room_number']) ?> 
                                    <?php if ($room['tenant_name']): ?>
                                        - <?= htmlspecialchars($room['tenant_name']) ?>
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">
                            กรุณาเลือกห้อง
                        </div>
                    </div>

                    <!-- วันที่บันทึก -->
                    <div class="col-md-6 mb-3">
                        <label for="reading_date" class="form-label">วันที่บันทึก <span class="text-danger">*</span></label>
                        <input type="date" 
                               class="form-control" 
                               id="reading_date" 
                               name="reading_date" 
                               value="<?= htmlspecialchars($_POST['reading_date'] ?? date('Y-m-d')) ?>"
                               max="<?= date('Y-m-d') ?>"
                               required>
                        <div class="invalid-feedback">
                            กรุณาเลือกวันที่บันทึก
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- เลขมิเตอร์น้ำ -->
                    <div class="col-md-6 mb-3">
                        <label for="water_current" class="form-label">💧 เลขมิเตอร์น้ำปัจจุบัน</label>
                        <input type="number" 
                               class="form-control" 
                               id="water_current" 
                               name="water_current" 
                               value="<?= htmlspecialchars($_POST['water_current'] ?? '') ?>"
                               min="0" 
                               step="0.01"
                               placeholder="เลขที่อ่านได้จากมิเตอร์น้ำ">
                        <div class="form-text">หน่วย: ลูกบาศก์เมตร (m³)</div>
                    </div>

                    <!-- เลขมิเตอร์ไฟฟ้า -->
                    <div class="col-md-6 mb-3">
                        <label for="electric_current" class="form-label">⚡ เลขมิเตอร์ไฟฟ้าปัจจุบัน</label>
                        <input type="number" 
                               class="form-control" 
                               id="electric_current" 
                               name="electric_current" 
                               value="<?= htmlspecialchars($_POST['electric_current'] ?? '') ?>"
                               min="0" 
                               step="0.01"
                               placeholder="เลขที่อ่านได้จากมิเตอร์ไฟฟ้า">
                        <div class="form-text">หน่วย: กิโลวัตต์ชั่วโมง (kWh)</div>
                    </div>
                </div>

                <!-- Previous Reading Info -->
                <div id="previous-reading-info" class="alert alert-info" style="display: none;">
                    <h6 class="alert-heading">📊 ข้อมูลการอ่านครั้งก่อน</h6>
                    <p class="mb-0" id="previous-reading-text"></p>
                </div>



                <!-- หมายเหตุ -->
                <div class="mb-3">
                    <label for="notes" class="form-label">หมายเหตุ</label>
                    <textarea class="form-control" 
                              id="notes" 
                              name="notes" 
                              rows="3" 
                              placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                </div>

                <!-- ปุ่มบันทึก -->
                <div class="d-flex justify-content-end gap-2">
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> ยกเลิก
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> บันทึกข้อมูล
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php endif; ?>
</div>

<style>
.add-meter {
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
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border-radius: 10px;
}

.card-header {
    background: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
    border-radius: 10px 10px 0 0 !important;
}

.form-label {
    font-weight: 600;
    color: #495057;
}

.text-danger {
    color: #dc3545 !important;
}

.form-control:focus,
.form-select:focus {
    border-color: #007bff;
    box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
}

.calculation-display {
    background: #f8f9fa;
    border: 1px solid #dee2e6;
    border-radius: 6px;
    padding: 15px;
    height: 100%;
}

.calculation-item {
    display: flex;
    justify-content: space-between;
    margin-bottom: 8px;
}

.calculation-item:last-child {
    margin-bottom: 0;
    padding-top: 8px;
    border-top: 1px solid #dee2e6;
}

.calculation-item .label {
    font-weight: 500;
    color: #6c757d;
}

.calculation-item .value {
    font-weight: bold;
}

.btn {
    border-radius: 6px;
    font-weight: 500;
}

.gap-2 {
    gap: 0.5rem !important;
}
</style>

<script>
let previousReadings = {};

// Load previous reading data
function loadPreviousReading() {
    const roomId = document.getElementById('room_id').value;
    const meterType = document.getElementById('meter_type').value;
    
    if (!roomId || !meterType) {
        document.getElementById('previous-reading-info').style.display = 'none';
        return;
    }
    
    // AJAX call to get previous reading
    fetch('get_previous_reading.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `room_id=${roomId}&meter_type=${meterType}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.reading) {
            previousReadings[`${roomId}_${meterType}`] = data.reading;
            document.getElementById('previous-reading-text').innerHTML = 
                `เลขมิเตอร์ครั้งก่อน: <strong>${data.reading.current_reading}</strong> 
                 (วันที่ ${data.reading.reading_date})`;
            document.getElementById('previous-reading-info').style.display = 'block';
        } else {
            previousReadings[`${roomId}_${meterType}`] = null;
            document.getElementById('previous-reading-text').innerHTML = 
                'ไม่มีข้อมูลการอ่านครั้งก่อน (การบันทึกครั้งแรก)';
            document.getElementById('previous-reading-info').style.display = 'block';
        }
        calculateUsage();
    })
    .catch(error => {
        console.error('Error:', error);
        document.getElementById('previous-reading-info').style.display = 'none';
    });
}

// Set default rate based on meter type
function setDefaultRate() {
    const meterType = document.getElementById('meter_type').value;
    const rateField = document.getElementById('rate_per_unit');
    
    if (!rateField.value) {
        if (meterType === 'electric') {
            rateField.value = '4.50'; // Default electric rate
        } else if (meterType === 'water') {
            rateField.value = '15.00'; // Default water rate
        }
    }
    calculateUsage();
}

// Calculate usage and amount
function calculateUsage() {
    const roomId = document.getElementById('room_id').value;
    const meterType = document.getElementById('meter_type').value;
    const currentReading = parseFloat(document.getElementById('current_reading').value) || 0;
    const ratePerUnit = parseFloat(document.getElementById('rate_per_unit').value) || 0;
    
    const key = `${roomId}_${meterType}`;
    const previousReading = previousReadings[key] ? parseFloat(previousReadings[key].current_reading) : 0;
    
    const unitsUsed = currentReading - previousReading;
    const totalAmount = unitsUsed * ratePerUnit;
    
    const unitLabel = meterType === 'electric' ? 'kWh' : 'm³';
    
    if (unitsUsed >= 0) {
        document.getElementById('units-used').textContent = `${unitsUsed.toFixed(2)} ${unitLabel}`;
        document.getElementById('total-amount').textContent = `฿${totalAmount.toFixed(2)}`;
    } else {
        document.getElementById('units-used').textContent = '-';
        document.getElementById('total-amount').textContent = '-';
    }
}

// Bootstrap form validation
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
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.opacity = '0';
            setTimeout(() => {
                alert.remove();
            }, 300);
        }, 5000);
    });
});
</script>

<?php include '../../includes/footer.php'; ?>