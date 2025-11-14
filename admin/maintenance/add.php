<?php
/**
 * Admin - เพิ่มคำขอซ่อมใหม่
 * Maintenance Management - Add New Request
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

// ดึงรายการห้อง
$rooms = $db->select(
    "SELECT r.id, r.room_number, r.room_type, r.status,
            CONCAT(t.first_name, ' ', t.last_name) as tenant_name
     FROM rooms r
     LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
     ORDER BY CAST(r.room_number AS UNSIGNED)"
);

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $room_id = intval($_POST['room_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $priority = $_POST['priority'] ?? '';
    $status = $_POST['status'] ?? 'pending';
    $admin_notes = trim($_POST['notes'] ?? '');
    
    // Validation
    if (empty($title)) {
        $errors[] = 'กรุณากรอกหัวข้อคำขอซ่อม';
    }
    
    if (empty($description)) {
        $errors[] = 'กรุณากรอกรายละเอียดคำขอซ่อม';
    }
    
    if (!in_array($priority, ['low', 'medium', 'high'])) {
        $errors[] = 'กรุณาเลือกระดับความสำคัญ';
    }
    
    if (!in_array($status, ['pending', 'in_progress', 'completed', 'cancelled'])) {
        $errors[] = 'สถานะไม่ถูกต้อง';
    }
    
    // ตรวจสอบห้อง (ถ้าระบุ)
    if ($room_id > 0) {
        $room_exists = $db->selectOne("SELECT id FROM rooms WHERE id = ?", [$room_id]);
        if (!$room_exists) {
            $errors[] = 'ไม่พบห้องที่เลือก';
        }
    } else {
        $room_id = null; // Set to null for database
    }
    
    // บันทึกข้อมูล
    if (empty($errors)) {
        try {
            $request_id = $db->insert(
                "INSERT INTO maintenance_requests 
                 (tenant_id, title, description, priority, status, notes, created_at, updated_at) 
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())",
                [$room_id, $title, $description, $priority, $status, $admin_notes]
            );
            
            $success = 'เพิ่มคำขอซ่อมเรียบร้อยแล้ว';
            
            // Redirect after success
            header('Location: index.php?success=1');
            exit;
            
        } catch (Exception $e) {
            $errors[] = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'เพิ่มคำขอซ่อมใหม่';
include '../../includes/header.php';
?>

<div class="add-maintenance">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>🔧 เพิ่มคำขอซ่อมใหม่</h1>
            <p>สร้างคำขอซ่อมแซมและบำรุงรักษา</p>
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

    <!-- Add Maintenance Request Form -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">ข้อมูลคำขอซ่อม</h5>
        </div>
        <div class="card-body">
            <form method="POST" class="needs-validation" novalidate>
                <div class="row">
                    <!-- เลือกห้อง -->
                    <div class="col-md-6 mb-3">
                        <label for="room_id" class="form-label">ห้อง</label>
                        <select class="form-select" id="room_id" name="room_id">
                            <option value="">ไม่ระบุห้อง (ซ่อมส่วนกลาง)</option>
                            <?php foreach ($rooms as $room): ?>
                                <option value="<?= $room['id'] ?>" 
                                        <?= ($_POST['room_id'] ?? '') == $room['id'] ? 'selected' : '' ?>>
                                    ห้อง <?= htmlspecialchars($room['room_number']) ?> 
                                    (<?= htmlspecialchars($room['room_type']) ?>)
                                    <?php if ($room['tenant_name']): ?>
                                        - <?= htmlspecialchars($room['tenant_name']) ?>
                                    <?php else: ?>
                                        - ว่าง
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">
                            เลือกห้องที่ต้องการซ่อม หรือเว้นว่างสำหรับการซ่อมส่วนกลาง
                        </div>
                    </div>

                    <!-- ระดับความสำคัญ -->
                    <div class="col-md-6 mb-3">
                        <label for="priority" class="form-label">ระดับความสำคัญ <span class="text-danger">*</span></label>
                        <select class="form-select" id="priority" name="priority" required>
                            <option value="">เลือกระดับความสำคัญ</option>
                            <option value="low" <?= ($_POST['priority'] ?? '') === 'low' ? 'selected' : '' ?>>
                                🟢 ต่ำ - ไม่เร่งด่วน
                            </option>
                            <option value="medium" <?= ($_POST['priority'] ?? '') === 'medium' ? 'selected' : '' ?>>
                                🟡 ปานกลาง - ควรดำเนินการ
                            </option>
                            <option value="high" <?= ($_POST['priority'] ?? '') === 'high' ? 'selected' : '' ?>>
                                🔴 สูง - เร่งด่วน
                            </option>
                        </select>
                        <div class="invalid-feedback">
                            กรุณาเลือกระดับความสำคัญ
                        </div>
                    </div>
                </div>

                <!-- หัวข้อคำขอซ่อม -->
                <div class="mb-3">
                    <label for="title" class="form-label">หัวข้อคำขอซ่อม <span class="text-danger">*</span></label>
                    <input type="text" 
                           class="form-control" 
                           id="title" 
                           name="title" 
                           value="<?= htmlspecialchars($_POST['title'] ?? '') ?>"
                           placeholder="เช่น ก๊อกน้ำรั่ว, ไฟฟ้าดับ, แอร์เสีย"
                           maxlength="200"
                           required>
                    <div class="invalid-feedback">
                        กรุณากรอกหัวข้อคำขอซ่อม
                    </div>
                </div>

                <!-- รายละเอียด -->
                <div class="mb-3">
                    <label for="description" class="form-label">รายละเอียดปัญหา <span class="text-danger">*</span></label>
                    <textarea class="form-control" 
                              id="description" 
                              name="description" 
                              rows="4" 
                              placeholder="อธิบายปัญหาและอาการที่พบ รวมถึงตำแหน่งที่เกิดปัญหา"
                              required><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                    <div class="invalid-feedback">
                        กรุณากรอกรายละเอียดปัญหา
                    </div>
                    <div class="form-text">
                        อธิบายปัญหาให้ละเอียดเพื่อให้ช่างเข้าใจและเตรียมอุปกรณ์ได้ถูกต้อง
                    </div>
                </div>

                <div class="row">
                    <!-- สถานะ -->
                    <div class="col-md-6 mb-3">
                        <label for="status" class="form-label">สถานะเริ่มต้น</label>
                        <select class="form-select" id="status" name="status">
                            <option value="pending" <?= ($_POST['status'] ?? 'pending') === 'pending' ? 'selected' : '' ?>>
                                ⏳ รอดำเนินการ
                            </option>
                            <option value="in_progress" <?= ($_POST['status'] ?? '') === 'in_progress' ? 'selected' : '' ?>>
                                🔄 กำลังดำเนินการ
                            </option>
                            <option value="completed" <?= ($_POST['status'] ?? '') === 'completed' ? 'selected' : '' ?>>
                                ✅ เสร็จสิ้น
                            </option>
                            <option value="cancelled" <?= ($_POST['status'] ?? '') === 'cancelled' ? 'selected' : '' ?>>
                                ❌ ยกเลิก
                            </option>
                        </select>
                        <div class="form-text">
                            สถานะเริ่มต้นของคำขอซ่อม
                        </div>
                    </div>

                    <!-- ช่วงเวลาที่เหมาะสม -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">ช่วงเวลาที่เหมาะสมในการซ่อม</label>
                        <div class="time-suggestions">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="morning" value="morning">
                                <label class="form-check-label" for="morning">
                                    🌅 เช้า (08:00-12:00)
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="afternoon" value="afternoon">
                                <label class="form-check-label" for="afternoon">
                                    ☀️ บ่าย (13:00-17:00)
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="evening" value="evening">
                                <label class="form-check-label" for="evening">
                                    🌆 เย็น (18:00-20:00)
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- หมายเหตุจากแอดมิน -->
                <div class="mb-3">
                    <label for="notes" class="form-label">หมายเหตุจากแอดมิน</label>
                    <textarea class="form-control" 
                              id="notes" 
                              name="notes" 
                              rows="3" 
                              placeholder="หมายเหตุเพิ่มเติมจากแอดมิน เช่น การมอบหมายช่าง, ข้อมูลติดต่อ, ข้อควรระวัง"><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                    <div class="form-text">
                        หมายเหตุสำหรับการติดตามและประสานงาน
                    </div>
                </div>

                <!-- ตัวอย่างปัญหาที่พบบ่อย -->
                <div class="card bg-light mb-3">
                    <div class="card-header">
                        <h6 class="card-title mb-0">💡 ตัวอย่างปัญหาที่พบบ่อย</h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4">
                                <h6>🚿 ระบบน้ำ</h6>
                                <ul class="small">
                                    <li>ก๊อกน้ำรั่ว</li>
                                    <li>น้ำไม่ไหล</li>
                                    <li>ท่อตัน</li>
                                    <li>เครื่องทำน้ำอุ่นเสีย</li>
                                </ul>
                            </div>
                            <div class="col-md-4">
                                <h6>⚡ ระบบไฟฟ้า</h6>
                                <ul class="small">
                                    <li>ไฟดับ</li>
                                    <li>เต้าเสียบไม่ทำงาน</li>
                                    <li>สวิตช์เสีย</li>
                                    <li>หลอดไฟขาด</li>
                                </ul>
                            </div>
                            <div class="col-md-4">
                                <h6>🏠 อื่นๆ</h6>
                                <ul class="small">
                                    <li>แอร์เสีย</li>
                                    <li>ประตูหน้าต่างเสีย</li>
                                    <li>กุญแจหัก</li>
                                    <li>ผนังรั่ว</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ปุ่มบันทึก -->
                <div class="d-flex justify-content-end gap-2">
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> ยกเลิก
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> บันทึกคำขอซ่อม
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.add-maintenance {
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

.time-suggestions {
    background: #f8f9fa;
    border: 1px solid #dee2e6;
    border-radius: 6px;
    padding: 15px;
}

.form-check {
    margin-bottom: 8px;
}

.form-check:last-child {
    margin-bottom: 0;
}

.form-check-label {
    font-weight: 500;
}

.btn {
    border-radius: 6px;
    font-weight: 500;
}

.gap-2 {
    gap: 0.5rem !important;
}

.bg-light {
    background-color: #f8f9fa !important;
}

.small {
    font-size: 0.875rem;
}

.small ul {
    margin-bottom: 0;
    padding-left: 1.2rem;
}

.small li {
    margin-bottom: 2px;
}
</style>

<script>
// Update admin notes based on selected time preferences
function updateTimePreferences() {
    const checkboxes = document.querySelectorAll('.time-suggestions input[type="checkbox"]');
    const adminNotes = document.getElementById('notes');
    
    const selectedTimes = [];
    checkboxes.forEach(checkbox => {
        if (checkbox.checked) {
            const label = document.querySelector(`label[for="${checkbox.id}"]`).textContent.trim();
            selectedTimes.push(label);
        }
    });
    
    if (selectedTimes.length > 0) {
        const timeNote = `ช่วงเวลาที่เหมาะสม: ${selectedTimes.join(', ')}`;
        
        // Add to existing notes if any
        let currentNotes = adminNotes.value.trim();
        if (currentNotes && !currentNotes.includes('ช่วงเวลาที่เหมาะสม:')) {
            adminNotes.value = currentNotes + '\n\n' + timeNote;
        } else if (!currentNotes) {
            adminNotes.value = timeNote;
        }
    }
}

// Add event listeners to checkboxes
document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.time-suggestions input[type="checkbox"]');
    checkboxes.forEach(checkbox => {
        checkbox.addEventListener('change', updateTimePreferences);
    });
});

// Quick fill examples
function fillExample(type) {
    const titleField = document.getElementById('title');
    const descriptionField = document.getElementById('description');
    const priorityField = document.getElementById('priority');
    
    const examples = {
        water: {
            title: 'ก๊อกน้ำรั่ว',
            description: 'ก๊อกน้ำในห้องน้ำรั่วตลอดเวลา น้ำหยดไม่หยุด ทำให้เสียค่าน้ำและเสียงรบกวน',
            priority: 'medium'
        },
        electric: {
            title: 'ไฟฟ้าดับ',
            description: 'ไฟฟ้าในห้องดับทั้งห้อง ตรวจสอบเบรกเกอร์แล้วไม่มีปัญหา อาจเป็นปัญหาที่สายไฟ',
            priority: 'high'
        },
        aircon: {
            title: 'แอร์ไม่เย็น',
            description: 'เครื่องปรับอากาศเปิดแล้วไม่เย็น พัดลมหมุนปกติ แต่ไม่มีลมเย็นออกมา',
            priority: 'medium'
        }
    };
    
    if (examples[type]) {
        titleField.value = examples[type].title;
        descriptionField.value = examples[type].description;
        priorityField.value = examples[type].priority;
    }
}

// Add example buttons (you can add these to the UI if needed)
// This is just the JavaScript function ready to use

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