<?php
/**
 * Admin - เพิ่มห้องพักใหม่
 * Room Management - Add New Room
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

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $room_number = trim($_POST['room_number'] ?? '');
    $room_type = $_POST['room_type'] ?? '';
    $floor_number = intval($_POST['floor_number'] ?? 0);
    $monthly_rent = floatval($_POST['monthly_rent'] ?? 0);
    $deposit = floatval($_POST['deposit'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'available';
    
    // จัดการอัพโหลดรูปภาพ
    $room_image = null;
    $upload_error = '';
    
    if (isset($_FILES['room_image']) && $_FILES['room_image']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $max_size = 5 * 1024 * 1024; // 5MB
        
        $file_type = $_FILES['room_image']['type'];
        $file_size = $_FILES['room_image']['size'];
        $file_tmp = $_FILES['room_image']['tmp_name'];
        
        if (!in_array($file_type, $allowed_types)) {
            $upload_error = 'รองรับเฉพาะไฟล์รูปภาพ (JPEG, PNG, GIF, WebP)';
        } elseif ($file_size > $max_size) {
            $upload_error = 'ขนาดไฟล์ต้องไม่เกิน 5MB';
        } else {
            $file_extension = pathinfo($_FILES['room_image']['name'], PATHINFO_EXTENSION);
            $new_filename = 'room_' . time() . '_' . rand(1000, 9999) . '.' . $file_extension;
            $upload_path = '../../uploads/rooms/' . $new_filename;
            
            if (move_uploaded_file($file_tmp, $upload_path)) {
                $room_image = $new_filename;
            } else {
                $upload_error = 'เกิดข้อผิดพลาดในการอัพโหลดไฟล์';
            }
        }
    }
    
    // Validation
    if (!empty($upload_error)) {
        $errors[] = $upload_error;
    }
    if (empty($room_number)) {
        $errors[] = 'กรุณากรอกหมายเลขห้อง';
    }
    
    if (empty($room_type)) {
        $errors[] = 'กรุณาเลือกประเภทห้อง';
    }
    
    if ($floor_number <= 0) {
        $errors[] = 'กรุณากรอกชั้นที่ถูกต้อง';
    }
    
    if ($monthly_rent <= 0) {
        $errors[] = 'กรุณากรอกค่าเช่ารายเดือนที่ถูกต้อง';
    }
    
    if ($deposit < 0) {
        $errors[] = 'กรุณากรอกเงินมัดจำที่ถูกต้อง';
    }
    
    // ตรวจสอบหมายเลขห้องซ้ำ
    if (empty($errors)) {
        $existing_room = $db->selectOne(
            "SELECT id FROM rooms WHERE room_number = ?",
            [$room_number]
        );
        
        if ($existing_room) {
            $errors[] = 'หมายเลขห้องนี้มีอยู่แล้ว';
        }
    }
    
    // บันทึกข้อมูล
    if (empty($errors)) {
        try {
            $room_id = $db->insert(
                "INSERT INTO rooms (room_number, room_type, floor_number, monthly_rent, deposit, description, status, room_image, created_at) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [$room_number, $room_type, $floor_number, $monthly_rent, $deposit, $description, $status, $room_image]
            );
            
            $success = 'เพิ่มห้องพักเรียบร้อยแล้ว';
            
            // Redirect after success
            header('Location: index.php?success=1');
            exit;
            
        } catch (Exception $e) {
            $errors[] = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'เพิ่มห้องพักใหม่';
include '../../includes/header.php';
?>

<div class="add-room">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>🏠 เพิ่มห้องพักใหม่</h1>
            <p>กรอกข้อมูลห้องพักที่ต้องการเพิ่ม</p>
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

    <!-- Add Room Form -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">ข้อมูลห้องพัก</h5>
        </div>
        <div class="card-body">
            <form method="POST" class="needs-validation" enctype="multipart/form-data" novalidate>
                <div class="row">
                    <!-- หมายเลขห้อง -->
                    <div class="col-md-6 mb-3">
                        <label for="room_number" class="form-label">หมายเลขห้อง <span class="text-danger">*</span></label>
                        <input type="text" 
                               class="form-control" 
                               id="room_number" 
                               name="room_number" 
                               value="<?= htmlspecialchars($_POST['room_number'] ?? '') ?>"
                               placeholder="เช่น 101, A01" 
                               required>
                        <div class="invalid-feedback">
                            กรุณากรอกหมายเลขห้อง
                        </div>
                    </div>

                    <!-- ประเภทห้อง -->
                    <div class="col-md-6 mb-3">
                        <label for="room_type" class="form-label">ประเภทห้อง <span class="text-danger">*</span></label>
                        <select class="form-select" id="room_type" name="room_type" required>
                            <option value="">เลือกประเภทห้อง</option>
                            <option value="single" <?= ($_POST['room_type'] ?? '') === 'single' ? 'selected' : '' ?>>ห้องเดี่ยว</option>
                            <option value="double" <?= ($_POST['room_type'] ?? '') === 'double' ? 'selected' : '' ?>>ห้องคู่</option>
                            <option value="vip" <?= ($_POST['room_type'] ?? '') === 'vip' ? 'selected' : '' ?>>ห้อง VIP</option>
                        </select>
                        <div class="invalid-feedback">
                            กรุณาเลือกประเภทห้อง
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- ชั้น -->
                    <div class="col-md-4 mb-3">
                        <label for="floor_number" class="form-label">ชั้น <span class="text-danger">*</span></label>
                        <input type="number" 
                               class="form-control" 
                               id="floor_number" 
                               name="floor_number" 
                               value="<?= htmlspecialchars($_POST['floor_number'] ?? '') ?>"
                               min="1" 
                               max="50"
                               placeholder="1" 
                               required>
                        <div class="invalid-feedback">
                            กรุณากรอกชั้นที่ถูกต้อง (1-50)
                        </div>
                    </div>

                    <!-- ค่าเช่ารายเดือน -->
                    <div class="col-md-4 mb-3">
                        <label for="monthly_rent" class="form-label">ค่าเช่า/เดือน (บาท) <span class="text-danger">*</span></label>
                        <input type="number" 
                               class="form-control" 
                               id="monthly_rent" 
                               name="monthly_rent" 
                               value="<?= htmlspecialchars($_POST['monthly_rent'] ?? '') ?>"
                               min="0" 
                               step="0.01"
                               placeholder="3000.00" 
                               required>
                        <div class="invalid-feedback">
                            กรุณากรอกค่าเช่ารายเดือนที่ถูกต้อง
                        </div>
                    </div>

                    <!-- เงินมัดจำ -->
                    <div class="col-md-4 mb-3">
                        <label for="deposit" class="form-label">เงินมัดจำ (บาท)</label>
                        <input type="number" 
                               class="form-control" 
                               id="deposit" 
                               name="deposit" 
                               value="<?= htmlspecialchars($_POST['deposit'] ?? '') ?>"
                               min="0" 
                               step="0.01"
                               placeholder="6000.00">
                        <div class="form-text">ปกติจะเป็น 2 เท่าของค่าเช่า</div>
                    </div>
                </div>

                <!-- สถานะห้อง -->
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="status" class="form-label">สถานะห้อง</label>
                        <select class="form-select" id="status" name="status">
                            <option value="available" <?= ($_POST['status'] ?? 'available') === 'available' ? 'selected' : '' ?>>ว่าง</option>
                            <option value="maintenance" <?= ($_POST['status'] ?? '') === 'maintenance' ? 'selected' : '' ?>>ซ่อมแซม</option>
                        </select>
                    </div>
                </div>

                <!-- รายละเอียดเพิ่มเติม -->
                <div class="mb-3">
                    <label for="description" class="form-label">รายละเอียดเพิ่มเติม</label>
                    <textarea class="form-control" 
                              id="description" 
                              name="description" 
                              rows="3" 
                              placeholder="เช่น มีแอร์, ตู้เย็น, เตียง, โต๊ะ, ตู้เสื้อผ้า"><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                </div>

                <!-- รูปภาพห้อง -->
                <div class="mb-3">
                    <label for="room_image" class="form-label">รูปภาพห้อง</label>
                    <input type="file" 
                           class="form-control" 
                           id="room_image" 
                           name="room_image" 
                           accept="image/*">
                    <div class="form-text">
                        รองรับไฟล์: JPEG, PNG, GIF, WebP (ขนาดไม่เกิน 5MB)
                    </div>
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
</div>

<style>
.add-room {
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

// Auto calculate deposit (2x monthly rent)
document.getElementById('monthly_rent').addEventListener('input', function() {
    const monthlyRent = parseFloat(this.value) || 0;
    const depositField = document.getElementById('deposit');
    
    if (monthlyRent > 0 && !depositField.value) {
        depositField.value = (monthlyRent * 2).toFixed(2);
    }
});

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