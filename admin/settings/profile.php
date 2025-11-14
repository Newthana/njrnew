<?php
/**
 * Admin - จัดการโปรไฟล์
 * Admin Profile Management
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
$user_id = $_SESSION['user_id'];

// จัดการการอัพเดทโปรไฟล์
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        // อัพเดทข้อมูลส่วนตัว
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        
        // ตรวจสอบข้อมูล
        $errors = [];
        
        if (empty($first_name)) {
            $errors[] = 'กรุณากรอกชื่อ';
        }
        
        if (empty($last_name)) {
            $errors[] = 'กรุณากรอกนามสกุล';
        }
        
        if (empty($email)) {
            $errors[] = 'กรุณากรอกอีเมล';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
        } else {
            // ตรวจสอบอีเมลซ้ำ
            $existing_email = $db->selectOne("SELECT id FROM users WHERE email = ? AND id != ?", [$email, $user_id]);
            if ($existing_email) {
                $errors[] = 'อีเมลนี้ถูกใช้งานแล้ว';
            }
        }
        
        if (empty($errors)) {
            try {
                $db->update('users', [
                    'first_name' => $first_name,
                    'last_name' => $last_name,
                    'email' => $email,
                    'phone' => $phone,
                    'updated_at' => date('Y-m-d H:i:s')
                ], 'id = ?', [$user_id]);
                
                $_SESSION['success'] = 'อัพเดทข้อมูลส่วนตัวเรียบร้อยแล้ว';
            } catch (Exception $e) {
                $_SESSION['error'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
            }
        } else {
            $_SESSION['error'] = implode('<br>', $errors);
        }
        
        header('Location: profile.php');
        exit;
    }
    
    if (isset($_POST['change_password'])) {
        // เปลี่ยนรหัสผ่าน
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        // ตรวจสอบข้อมูล
        $errors = [];
        
        if (empty($current_password)) {
            $errors[] = 'กรุณากรอกรหัสผ่านปัจจุบัน';
        }
        
        if (empty($new_password)) {
            $errors[] = 'กรุณากรอกรหัสผ่านใหม่';
        } elseif (strlen($new_password) < 6) {
            $errors[] = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร';
        }
        
        if ($new_password !== $confirm_password) {
            $errors[] = 'รหัสผ่านใหม่ไม่ตรงกัน';
        }
        
        if (empty($errors)) {
            // ตรวจสอบรหัสผ่านปัจจุบัน
            $user = $db->selectOne("SELECT password FROM users WHERE id = ?", [$user_id]);
            
            if (!$user || !password_verify($current_password, $user['password'])) {
                $errors[] = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
            }
        }
        
        if (empty($errors)) {
            try {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                $db->update('users', [
                    'password' => $hashed_password,
                    'updated_at' => date('Y-m-d H:i:s')
                ], 'id = ?', [$user_id]);
                
                $_SESSION['success'] = 'เปลี่ยนรหัสผ่านเรียบร้อยแล้ว';
            } catch (Exception $e) {
                $_SESSION['error'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
            }
        } else {
            $_SESSION['error'] = implode('<br>', $errors);
        }
        
        header('Location: profile.php');
        exit;
    }
    
    if (isset($_POST['upload_avatar'])) {
        // อัพโหลดรูปโปรไฟล์
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = '../../uploads/avatars';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $file_info = pathinfo($_FILES['avatar']['name']);
            $extension = strtolower($file_info['extension']);
            
            // ตรวจสอบประเภทไฟล์
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
            if (!in_array($extension, $allowed_extensions)) {
                $_SESSION['error'] = 'รองรับเฉพาะไฟล์รูปภาพ (JPG, PNG, GIF)';
            } else {
                // ตรวจสอบขนาดไฟล์ (2MB)
                if ($_FILES['avatar']['size'] > 2 * 1024 * 1024) {
                    $_SESSION['error'] = 'ขนาดไฟล์ต้องไม่เกิน 2MB';
                } else {
                    try {
                        $filename = 'avatar_' . $user_id . '_' . time() . '.' . $extension;
                        $filepath = $upload_dir . '/' . $filename;
                        
                        if (move_uploaded_file($_FILES['avatar']['tmp_name'], $filepath)) {
                            // ลบรูปเก่า
                            $old_avatar = $db->selectOne("SELECT avatar FROM users WHERE id = ?", [$user_id]);
                            if ($old_avatar && $old_avatar['avatar'] && file_exists('../../' . $old_avatar['avatar'])) {
                                unlink('../../' . $old_avatar['avatar']);
                            }
                            
                            // อัพเดทฐานข้อมูล
                            $db->update('users', [
                                'avatar' => 'uploads/avatars/' . $filename,
                                'updated_at' => date('Y-m-d H:i:s')
                            ], 'id = ?', [$user_id]);
                            
                            $_SESSION['success'] = 'อัพโหลดรูปโปรไฟล์เรียบร้อยแล้ว';
                        } else {
                            $_SESSION['error'] = 'ไม่สามารถอัพโหลดไฟล์ได้';
                        }
                    } catch (Exception $e) {
                        $_SESSION['error'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
                    }
                }
            }
        } else {
            $_SESSION['error'] = 'กรุณาเลือกไฟล์รูปภาพ';
        }
        
        header('Location: profile.php');
        exit;
    }
}

// ดึงข้อมูลผู้ใช้
$user = $db->selectOne("SELECT * FROM users WHERE id = ?", [$user_id]);

if (!$user) {
    $_SESSION['error'] = 'ไม่พบข้อมูลผู้ใช้';
    header('Location: ../dashboard.php');
    exit;
}

// สถิติการใช้งาน
$stats = [
    'login_count' => $db->selectOne("SELECT COUNT(*) as count FROM user_logs WHERE user_id = ? AND action = 'login'", [$user_id])['count'] ?? 0,
    'last_login' => $db->selectOne("SELECT created_at FROM user_logs WHERE user_id = ? AND action = 'login' ORDER BY created_at DESC LIMIT 1", [$user_id])['created_at'] ?? null,
    'total_actions' => $db->selectOne("SELECT COUNT(*) as count FROM user_logs WHERE user_id = ?", [$user_id])['count'] ?? 0
];

$pageTitle = 'จัดการโปรไฟล์';
include '../../includes/header.php';
?>

<div class="profile-page">
    <!-- Header -->
    <div class="page-header">
        <div class="header-content">
            <h1>👤 จัดการโปรไฟล์</h1>
            <p>จัดการข้อมูลส่วนตัวและการตั้งค่าบัญชี</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left"></i> กลับไปตั้งค่า
            </a>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i> <?= $_SESSION['success'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle"></i> <?= $_SESSION['error'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="row">
        <!-- Profile Info -->
        <div class="col-md-4">
            <div class="card profile-card">
                <div class="card-body text-center">
                    <div class="avatar-container">
                        <?php if (!empty($user['avatar']) && file_exists('../../' . $user['avatar'])): ?>
                            <img src="../../<?= htmlspecialchars($user['avatar']) ?>" alt="Avatar" class="avatar">
                        <?php else: ?>
                            <div class="avatar-placeholder">
                                <i class="fas fa-user"></i>
                            </div>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-sm btn-primary avatar-upload-btn" data-bs-toggle="modal" data-bs-target="#avatarModal">
                            <i class="fas fa-camera"></i>
                        </button>
                    </div>
                    
                    <h4 class="mt-3"><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></h4>
                    <p class="text-muted"><?= htmlspecialchars($user['email']) ?></p>
                    
                    <div class="profile-stats">
                        <div class="stat-item">
                            <strong><?= number_format($stats['login_count']) ?></strong>
                            <small>ครั้งที่เข้าสู่ระบบ</small>
                        </div>
                        <div class="stat-item">
                            <strong><?= number_format($stats['total_actions']) ?></strong>
                            <small>การดำเนินการทั้งหมด</small>
                        </div>
                    </div>
                    
                    <?php if ($stats['last_login']): ?>
                        <p class="text-muted mt-2">
                            <small>เข้าสู่ระบบล่าสุด: <?= date('d/m/Y H:i', strtotime($stats['last_login'])) ?></small>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="card mt-3">
                <div class="card-header">
                    <h6 class="mb-0">📊 ข้อมูลบัญชี</h6>
                </div>
                <div class="card-body">
                    <div class="info-item">
                        <strong>สถานะ:</strong>
                        <span class="badge bg-success">ผู้ดูแลระบบ</span>
                    </div>
                    <div class="info-item">
                        <strong>สร้างเมื่อ:</strong>
                        <?= date('d/m/Y', strtotime($user['created_at'])) ?>
                    </div>
                    <div class="info-item">
                        <strong>อัพเดทล่าสุด:</strong>
                        <?= date('d/m/Y H:i', strtotime($user['updated_at'])) ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Profile Forms -->
        <div class="col-md-8">
            <!-- Personal Information -->
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">📝 ข้อมูลส่วนตัว</h5>
                </div>
                <div class="card-body">
                    <form method="POST" class="needs-validation" novalidate>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="first_name" class="form-label">ชื่อ <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="first_name" name="first_name" 
                                           value="<?= htmlspecialchars($user['first_name']) ?>" required>
                                    <div class="invalid-feedback">กรุณากรอกชื่อ</div>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="last_name" class="form-label">นามสกุล <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="last_name" name="last_name" 
                                           value="<?= htmlspecialchars($user['last_name']) ?>" required>
                                    <div class="invalid-feedback">กรุณากรอกนามสกุล</div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="email" class="form-label">อีเมล <span class="text-danger">*</span></label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           value="<?= htmlspecialchars($user['email']) ?>" required>
                                    <div class="invalid-feedback">กรุณากรอกอีเมลที่ถูกต้อง</div>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="phone" class="form-label">เบอร์โทรศัพท์</label>
                                    <input type="tel" class="form-control" id="phone" name="phone" 
                                           value="<?= htmlspecialchars($user['phone'] ?? '') ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div class="text-end">
                            <button type="submit" name="update_profile" class="btn btn-primary">
                                <i class="fas fa-save"></i> บันทึกข้อมูล
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Change Password -->
            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="card-title mb-0">🔒 เปลี่ยนรหัสผ่าน</h5>
                </div>
                <div class="card-body">
                    <form method="POST" class="needs-validation" novalidate>
                        <div class="row">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label for="current_password" class="form-label">รหัสผ่านปัจจุบัน <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                                    <div class="invalid-feedback">กรุณากรอกรหัสผ่านปัจจุบัน</div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="new_password" class="form-label">รหัสผ่านใหม่ <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" id="new_password" name="new_password" 
                                           minlength="6" required>
                                    <div class="invalid-feedback">รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร</div>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">ยืนยันรหัสผ่านใหม่ <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                                           minlength="6" required>
                                    <div class="invalid-feedback">กรุณายืนยันรหัสผ่าน</div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="text-end">
                            <button type="submit" name="change_password" class="btn btn-warning">
                                <i class="fas fa-key"></i> เปลี่ยนรหัสผ่าน
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Avatar Upload Modal -->
<div class="modal fade" id="avatarModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">📷 อัพโหลดรูปโปรไฟล์</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="avatar" class="form-label">เลือกรูปภาพ</label>
                        <input type="file" class="form-control" id="avatar" name="avatar" 
                               accept="image/jpeg,image/jpg,image/png,image/gif" required>
                        <div class="form-text">รองรับไฟล์ JPG, PNG, GIF ขนาดไม่เกิน 2MB</div>
                    </div>
                    
                    <div id="imagePreview" class="text-center" style="display: none;">
                        <img id="previewImg" src="" alt="Preview" style="max-width: 200px; max-height: 200px; border-radius: 10px;">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" name="upload_avatar" class="btn btn-primary">
                        <i class="fas fa-upload"></i> อัพโหลด
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.profile-page {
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

.page-header h1 {
    margin: 0;
    color: #2c3e50;
    font-size: 2rem;
}

.page-header p {
    margin: 5px 0 0 0;
    color: #6c757d;
}

.profile-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
}

.avatar-container {
    position: relative;
    display: inline-block;
}

.avatar {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid #fff;
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
}

.avatar-placeholder {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    background: #f8f9fa;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 3rem;
    color: #6c757d;
    border: 4px solid #fff;
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
}

.avatar-upload-btn {
    position: absolute;
    bottom: 0;
    right: 0;
    border-radius: 50%;
    width: 35px;
    height: 35px;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}

.profile-stats {
    display: flex;
    justify-content: space-around;
    margin: 20px 0;
    padding: 15px 0;
    border-top: 1px solid #dee2e6;
    border-bottom: 1px solid #dee2e6;
}

.stat-item {
    text-align: center;
}

.stat-item strong {
    display: block;
    font-size: 1.2rem;
    color: #2c3e50;
}

.stat-item small {
    color: #6c757d;
}

.info-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    border-bottom: 1px solid #f8f9fa;
}

.info-item:last-child {
    border-bottom: none;
}

.card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
}

.card-header {
    background: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
    border-radius: 15px 15px 0 0 !important;
}

.form-control, .form-select {
    border-radius: 8px;
    border: 1px solid #dee2e6;
}

.form-control:focus, .form-select:focus {
    border-color: #80bdff;
    box-shadow: 0 0 0 0.2rem rgba(0,123,255,.25);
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
    }
    
    .header-actions {
        margin-top: 15px;
    }
}
</style>

<script>
// Form validation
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

// Password confirmation validation
document.getElementById('confirm_password').addEventListener('input', function() {
    const newPassword = document.getElementById('new_password').value;
    const confirmPassword = this.value;
    
    if (newPassword !== confirmPassword) {
        this.setCustomValidity('รหัสผ่านไม่ตรงกัน');
    } else {
        this.setCustomValidity('');
    }
});

// Image preview
document.getElementById('avatar').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('previewImg').src = e.target.result;
            document.getElementById('imagePreview').style.display = 'block';
        };
        reader.readAsDataURL(file);
    }
});

// Auto hide alerts
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        if (alert.classList.contains('alert-success')) {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        }
    });
}, 5000);
</script>

<?php include '../../includes/footer.php'; ?>