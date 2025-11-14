<?php
/**
 * Admin - แก้ไขข้อมูลมิเตอร์
 * Meter Management - Edit Meter Reading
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

// ดึง ID จาก URL
$reading_id = intval($_GET['id'] ?? 0);

if ($reading_id <= 0) {
    header('Location: index.php');
    exit;
}

// ดึงข้อมูลการอ่านมิเตอร์
$reading = $db->selectOne(
    "SELECT mr.*, r.room_number, r.room_type,
            CONCAT(t.first_name, ' ', t.last_name) as tenant_name
     FROM meter_readings mr
     JOIN rooms r ON mr.room_id = r.id
     LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
     WHERE mr.id = ?",
    [$reading_id]
);
$reading = is_array($reading) ? $reading : [];

if (!$reading) {
    header('Location: index.php');
    exit;
}

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reading_date = $_POST['reading_date'] ?? '';
    $water_current = floatval($_POST['water_current'] ?? 0);
    $electric_current = floatval($_POST['electric_current'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    
    // Validation
    if (empty($reading_date)) {
        $errors[] = 'กรุณาเลือกวันที่บันทึก';
    }
    
    if ($water_current <= 0 && $electric_current <= 0) {
        $errors[] = 'กรุณากรอกเลขมิเตอร์อย่างน้อย 1 ประเภท';
    }
    
    // ตรวจสอบว่าเลขมิเตอร์ปัจจุบันมากกว่าครั้งก่อน (ถ้ามี)
    if (empty($errors)) {
        if ($water_current > 0 && $reading['water_previous'] > 0 && $water_current <= $reading['water_previous']) {
            $errors[] = "เลขมิเตอร์น้ำปัจจุบันต้องมากกว่าครั้งก่อน ({$reading['water_previous']})";
        }
        if ($electric_current > 0 && $reading['electric_previous'] > 0 && $electric_current <= $reading['electric_previous']) {
            $errors[] = "เลขมิเตอร์ไฟฟ้าปัจจุบันต้องมากกว่าครั้งก่อน ({$reading['electric_previous']})";
        }
    }
    
    // ตรวจสอบว่าไม่มีการอ่านครั้งถัดไปที่มีเลขน้อยกว่า
    if (empty($errors)) {
        $next_reading = $db->selectOne(
            "SELECT id, water_current, electric_current FROM meter_readings 
             WHERE room_id = ? 
             AND reading_date > ? AND id != ?
             ORDER BY reading_date ASC LIMIT 1",
            [$reading['room_id'], $reading_date, $reading_id]
        );
        $next_reading = is_array($next_reading) ? $next_reading : [];
        
        if ($next_reading) {
            if ($water_current > 0 && $next_reading['water_current'] > 0 && $water_current >= $next_reading['water_current']) {
                $errors[] = "เลขมิเตอร์น้ำปัจจุบันต้องน้อยกว่าการอ่านครั้งถัดไป ({$next_reading['water_current']})";
            }
            if ($electric_current > 0 && $next_reading['electric_current'] > 0 && $electric_current >= $next_reading['electric_current']) {
                $errors[] = "เลขมิเตอร์ไฟฟ้าปัจจุบันต้องน้อยกว่าการอ่านครั้งถัดไป ({$next_reading['electric_current']})";
            }
        }
    }
    
    // อัพเดทข้อมูล
    if (empty($errors)) {
        try {
            // คำนวณ reading_month
              $reading_month = date('Y-m', strtotime($reading_date));
              
              $result = $db->update(
                  "UPDATE meter_readings 
                   SET reading_date = ?, reading_month = ?, water_current = ?, electric_current = ?, notes = ?, updated_at = NOW()
                   WHERE id = ?",
                  [$reading_date, $reading_month, $water_current, $electric_current, $notes, $reading_id]
              );
            
            if ($result) {
                $success = 'อัพเดทข้อมูลมิเตอร์เรียบร้อยแล้ว';
                
                // Refresh data
                $reading = $db->selectOne(
                    "SELECT mr.*, r.room_number, r.room_type,
                            CONCAT(t.first_name, ' ', t.last_name) as tenant_name
                     FROM meter_readings mr
                     JOIN rooms r ON mr.room_id = r.id
                     LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
                     WHERE mr.id = ?",
                    [$reading_id]
                );
                $reading = is_array($reading) ? $reading : [];
            } else {
                $errors[] = 'เกิดข้อผิดพลาดในการอัพเดทข้อมูล';
            }
            
        } catch (Exception $e) {
            $errors[] = 'เกิดข้อผิดพลาดในการอัพเดทข้อมูล: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'แก้ไขข้อมูลมิเตอร์';
include '../../includes/header.php';
?>

<div class="edit-meter">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>✏️ แก้ไขข้อมูลมิเตอร์</h1>
            <p>แก้ไขข้อมูลการอ่านมิเตอร์ห้อง <?= htmlspecialchars($reading['room_number']) ?></p>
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

    <!-- Reading Info Card -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="card-title mb-0">ข้อมูลการอ่านมิเตอร์</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3">
                    <div class="info-item">
                        <label>ห้อง:</label>
                        <span class="value">ห้อง <?= htmlspecialchars($reading['room_number']) ?></span>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="info-item">
                        <label>ผู้เช่า:</label>
                        <span class="value"><?= htmlspecialchars($reading['tenant_name'] ?: 'ไม่มีผู้เช่า') ?></span>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="info-item">
                        <label>เลขมิเตอร์น้ำก่อนหน้า:</label>
                        <span class="value"><?= number_format($reading['water_previous'], 2) ?></span>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="info-item">
                        <label>เลขมิเตอร์ไฟฟ้าก่อนหน้า:</label>
                        <span class="value"><?= number_format($reading['electric_previous'], 2) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Form -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">แก้ไขข้อมูล</h5>
        </div>
        <div class="card-body">
            <form method="POST" class="needs-validation" novalidate>
                <div class="row">
                    <!-- วันที่บันทึก -->
                    <div class="col-md-6 mb-3">
                        <label for="reading_date" class="form-label">วันที่บันทึก <span class="text-danger">*</span></label>
                        <input type="date" 
                               class="form-control" 
                               id="reading_date" 
                               name="reading_date" 
                               value="<?= htmlspecialchars($_POST['reading_date'] ?? $reading['reading_date']) ?>"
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
                               value="<?= htmlspecialchars($_POST['water_current'] ?? $reading['water_current']) ?>"
                               min="0" 
                               step="0.01"
                               placeholder="เลขที่อ่านได้จากมิเตอร์น้ำ">
                        <div class="form-text">หน่วย: ลูกบาศก์เมตร (m³)</div>
                        <small class="form-text text-muted">
                            ครั้งก่อน: <?= number_format($reading['water_previous'], 2) ?>
                        </small>
                    </div>

                    <!-- เลขมิเตอร์ไฟฟ้า -->
                    <div class="col-md-6 mb-3">
                        <label for="electric_current" class="form-label">⚡ เลขมิเตอร์ไฟฟ้าปัจจุบัน</label>
                        <input type="number" 
                               class="form-control" 
                               id="electric_current" 
                               name="electric_current" 
                               value="<?= htmlspecialchars($_POST['electric_current'] ?? $reading['electric_current']) ?>"
                               min="0" 
                               step="0.01"
                               placeholder="เลขที่อ่านได้จากมิเตอร์ไฟฟ้า">
                        <div class="form-text">หน่วย: กิโลวัตต์ชั่วโมง (kWh)</div>
                        <small class="form-text text-muted">
                            ครั้งก่อน: <?= number_format($reading['electric_previous'], 2) ?>
                        </small>
                    </div>
                </div>

                <!-- หมายเหตุ -->
                <div class="mb-3">
                    <label for="notes" class="form-label">หมายเหตุ</label>
                    <textarea class="form-control" 
                              id="notes" 
                              name="notes" 
                              rows="3" 
                              placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"><?= htmlspecialchars($_POST['notes'] ?? $reading['notes']) ?></textarea>
                </div>

                <!-- ปุ่มบันทึก -->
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
</div>

<style>
.edit-meter {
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

.info-item {
    margin-bottom: 15px;
}

.info-item label {
    display: block;
    font-weight: 600;
    color: #6c757d;
    font-size: 0.9rem;
    margin-bottom: 5px;
}

.info-item .value {
    display: block;
    font-weight: 500;
    color: #2c3e50;
    font-size: 1rem;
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