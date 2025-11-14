<?php
/**
 * Admin - แก้ไขข้อมูลห้องพัก
 * Room Management - Edit Room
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

// ตรวจสอบ ID ห้อง
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$room_id = intval($_GET['id']);

// ดึงข้อมูลห้อง
$room = $db->selectOne(
    "SELECT * FROM rooms WHERE id = ?",
    [$room_id]
);

if (!$room) {
    header('Location: index.php?error=room_not_found');
    exit;
}

// ตรวจสอบว่าห้องมีผู้เช่าอยู่หรือไม่
$tenant = $db->selectOne(
    "SELECT id, first_name, last_name FROM tenants WHERE room_id = ? AND status = 'active'",
    [$room_id]
);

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
    $room_image = $room['room_image']; // เก็บรูปเดิมไว้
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
            $new_filename = 'room_' . $room_id . '_' . time() . '.' . $file_extension;
            $upload_path = '../../uploads/rooms/' . $new_filename;
            
            if (move_uploaded_file($file_tmp, $upload_path)) {
                // ลบรูปเดิมถ้ามี
                if (!empty($room['room_image']) && file_exists('../../uploads/rooms/' . $room['room_image'])) {
                    unlink('../../uploads/rooms/' . $room['room_image']);
                }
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
    
    // ตรวจสอบหมายเลขห้องซ้ำ (ยกเว้นห้องปัจจุบัน)
    if (empty($errors)) {
        $existing_room = $db->selectOne(
            "SELECT id FROM rooms WHERE room_number = ? AND id != ?",
            [$room_number, $room_id]
        );
        
        if ($existing_room) {
            $errors[] = 'หมายเลขห้องนี้มีอยู่แล้ว';
        }
    }
    
    // ตรวจสอบการเปลี่ยนสถานะ
    if ($tenant && $status !== 'occupied') {
        $errors[] = 'ไม่สามารถเปลี่ยนสถานะห้องที่มีผู้เช่าอยู่ได้';
    }
    
    // บันทึกข้อมูล
    if (empty($errors)) {
        try {
            $db->update(
                "UPDATE rooms SET 
                    room_number = ?, 
                    room_type = ?, 
                    floor_number = ?, 
                    monthly_rent = ?, 
                    deposit = ?, 
                    description = ?, 
                    status = ?, 
                    room_image = ?, 
                    updated_at = NOW() 
                 WHERE id = ?",
                [$room_number, $room_type, $floor_number, $monthly_rent, $deposit, $description, $status, $room_image, $room_id]
            );
            
            $success = 'อัพเดทข้อมูลห้องพักเรียบร้อยแล้ว';
            
            // อัพเดทข้อมูลห้องในตัแปร
            $room = array_merge($room, [
                'room_number' => $room_number,
                'room_type' => $room_type,
                'floor_number' => $floor_number,
                'monthly_rent' => $monthly_rent,
                'deposit' => $deposit,
                'description' => $description,
                'status' => $status,
                'room_image' => $room_image
            ]);
            
        } catch (Exception $e) {
            $errors[] = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'แก้ไขห้องพัก #' . $room['room_number'];
include '../../includes/header.php';
?>

<div class="edit-room">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>🏠 แก้ไขห้องพัก #<?= htmlspecialchars($room['room_number']) ?></h1>
            <p>อัพเดทข้อมูลห้องพัก</p>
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

    <!-- Current Tenant Info -->
    <?php if ($tenant): ?>
        <div class="alert alert-info">
            <h6 class="alert-heading">📋 ข้อมูลผู้เช่าปัจจุบัน</h6>
            <p class="mb-0">
                <strong><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></strong>
                <br><small>หมายเหตุ: ห้องที่มีผู้เช่าอยู่จะไม่สามารถเปลี่ยนสถานะได้</small>
            </p>
        </div>
    <?php endif; ?>

    <!-- Edit Room Form -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">แก้ไขข้อมูลห้องพัก</h5>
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
                               value="<?= htmlspecialchars($_POST['room_number'] ?? $room['room_number']) ?>"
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
                            <?php
                            $current_type = $_POST['room_type'] ?? $room['room_type'];
                            $room_types = [
                                'single' => 'ห้องเดี่ยว',
                                'double' => 'ห้องคู่',
                                'vip' => 'ห้อง VIP'
                            ];
                            foreach ($room_types as $value => $label):
                            ?>
                                <option value="<?= $value ?>" <?= $current_type === $value ? 'selected' : '' ?>>
                                    <?= $label ?>
                                </option>
                            <?php endforeach; ?>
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
                               value="<?= htmlspecialchars($_POST['floor_number'] ?? $room['floor_number']) ?>"
                               min="1" 
                               max="50"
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
                               value="<?= htmlspecialchars($_POST['monthly_rent'] ?? $room['monthly_rent']) ?>"
                               min="0" 
                               step="0.01"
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
                               value="<?= htmlspecialchars($_POST['deposit'] ?? $room['deposit']) ?>"
                               min="0" 
                               step="0.01">
                        <div class="form-text">ปกติจะเป็น 2 เท่าของค่าเช่า</div>
                    </div>
                </div>

                <!-- สถานะห้อง -->
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="status" class="form-label">สถานะห้อง</label>
                        <select class="form-select" id="status" name="status" <?= $tenant ? 'disabled' : '' ?>>
                            <?php
                            $current_status = $_POST['status'] ?? $room['status'];
                            $status_options = [
                                'available' => 'ว่าง',
                                'occupied' => 'มีผู้เช่า',
                                'maintenance' => 'ซ่อมแซม'
                            ];
                            foreach ($status_options as $value => $label):
                                // ถ้ามีผู้เช่าอยู่ ให้แสดงเฉพาะ occupied
                                if ($tenant && $value !== 'occupied') continue;
                            ?>
                                <option value="<?= $value ?>" <?= $current_status === $value ? 'selected' : '' ?>>
                                    <?= $label ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($tenant): ?>
                            <input type="hidden" name="status" value="occupied">
                            <div class="form-text text-warning">
                                ไม่สามารถเปลี่ยนสถานะได้เนื่องจากมีผู้เช่าอยู่
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- รายละเอียดเพิ่มเติม -->
                <div class="mb-3">
                    <label for="description" class="form-label">รายละเอียดเพิ่มเติม</label>
                    <textarea class="form-control" 
                              id="description" 
                              name="description" 
                              rows="3" 
                              placeholder="เช่น มีแอร์, ตู้เย็น, เตียง, โต๊ะ, ตู้เสื้อผ้า"><?= htmlspecialchars($_POST['description'] ?? $room['description']) ?></textarea>
                </div>

                <!-- รูปภาพห้อง -->
                <div class="mb-3">
                    <label for="room_image" class="form-label">รูปภาพห้อง</label>
                    <?php if (!empty($room['room_image'])): ?>
                        <div class="current-image mb-2">
                            <img src="../../uploads/rooms/<?= htmlspecialchars($room['room_image']) ?>" 
                                 alt="รูปห้อง" 
                                 class="img-thumbnail" 
                                 style="max-width: 200px; max-height: 150px;">
                            <p class="text-muted small mt-1">รูปภาพปัจจุบัน</p>
                        </div>
                    <?php endif; ?>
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
                        <i class="fas fa-save"></i> บันทึกการเปลี่ยนแปลง
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Room History -->
    <div class="card mt-4">
        <div class="card-header">
            <h5 class="card-title mb-0">ประวัติห้องพัก</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <p><strong>สร้างเมื่อ:</strong> <?= date('d/m/Y H:i', strtotime($room['created_at'])) ?></p>
                </div>
                <div class="col-md-6">
                    <p><strong>อัพเดทล่าสุด:</strong> 
                        <?= $room['updated_at'] ? date('d/m/Y H:i', strtotime($room['updated_at'])) : 'ยังไม่มีการอัพเดท' ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.edit-room {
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

.alert-info {
    border-left: 4px solid #17a2b8;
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