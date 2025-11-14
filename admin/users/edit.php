<?php
/**
 * Admin - แก้ไขผู้ใช้
 * Edit User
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

// รับ ID ผู้ใช้
$user_id = $_GET['id'] ?? 0;
if (!$user_id || !is_numeric($user_id)) {
    $_SESSION['error'] = 'ไม่พบข้อมูลผู้ใช้';
    header('Location: index.php');
    exit;
}

// ดึงข้อมูลผู้ใช้
$user = $db->selectOne("SELECT * FROM users WHERE id = ?", [$user_id]);
if (!$user) {
    $_SESSION['error'] = 'ไม่พบข้อมูลผู้ใช้';
    header('Location: index.php');
    exit;
}

// ป้องกันการแก้ไขตัวเอง
if ($user['id'] == $_SESSION['user_id']) {
    $_SESSION['error'] = 'ไม่สามารถแก้ไขข้อมูลตัวเองได้';
    header('Location: index.php');
    exit;
}

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $role = $_POST['role'] ?? 'staff';
    $status = $_POST['status'] ?? 'active';
    
    // Validation
    if (empty($username)) {
        $errors[] = 'กรุณากรอกชื่อผู้ใช้';
    } elseif (strlen($username) < 3) {
        $errors[] = 'ชื่อผู้ใช้ต้องมีอย่างน้อย 3 ตัวอักษร';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $errors[] = 'ชื่อผู้ใช้ใช้ได้เฉพาะตัวอักษร ตัวเลข และ _';
    }
    
    if (empty($full_name)) {
        $errors[] = 'กรุณากรอกชื่อเต็ม';
    }
    
    if (empty($email)) {
        $errors[] = 'กรุณากรอกอีเมล';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
    }
    
    // ตรวจสอบรหัสผ่าน (ถ้ามีการกรอก)
    if (!empty($password)) {
        if (strlen($password) < 6) {
            $errors[] = 'รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร';
        }
        
        if ($password !== $confirm_password) {
            $errors[] = 'รหัสผ่านไม่ตรงกัน';
        }
    }
    
    if (!in_array($role, ['admin', 'staff'])) {
        $errors[] = 'บทบาทไม่ถูกต้อง';
    }
    
    if (!in_array($status, ['active', 'inactive'])) {
        $errors[] = 'สถานะไม่ถูกต้อง';
    }
    
    // ตรวจสอบชื่อผู้ใช้ซ้ำ (ยกเว้นตัวเอง)
    if (empty($errors)) {
        $existing_user = $db->selectOne("SELECT id FROM users WHERE username = ? AND id != ?", [$username, $user_id]);
        if ($existing_user) {
            $errors[] = 'ชื่อผู้ใช้นี้มีอยู่แล้ว';
        }
    }
    
    // ตรวจสอบอีเมลซ้ำ (ยกเว้นตัวเอง)
    if (empty($errors)) {
        $existing_email = $db->selectOne("SELECT id FROM users WHERE email = ? AND id != ?", [$email, $user_id]);
        if ($existing_email) {
            $errors[] = 'อีเมลนี้มีอยู่แล้ว';
        }
    }
    
    // บันทึกข้อมูล
    if (empty($errors)) {
        try {
            $user_data = [
                'username' => $username,
                'full_name' => $full_name,
                'email' => $email,
                'role' => $role,
                'status' => $status,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            // เพิ่มรหัสผ่านใหม่ถ้ามีการกรอก
            if (!empty($password)) {
                $user_data['password'] = password_hash($password, PASSWORD_DEFAULT);
            }
            
            $db->update('users', $user_data, 'id = ?', [$user_id]);
            
            $_SESSION['success'] = 'แก้ไขข้อมูลผู้ใช้เรียบร้อยแล้ว';
            header('Location: index.php');
            exit;
            
        } catch (Exception $e) {
            $errors[] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }
}

include '../../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-header">
                <h1><i class="fas fa-user-edit"></i> แก้ไขผู้ใช้</h1>
                <div class="page-actions">
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> กลับ
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- แสดงข้อผิดพลาด -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <h6><i class="fas fa-exclamation-triangle"></i> พบข้อผิดพลาด:</h6>
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-user-edit"></i> แก้ไขข้อมูลผู้ใช้: <?= htmlspecialchars($user['full_name']) ?>
                    </h5>
                </div>
                <div class="card-body">
                    <form method="POST" novalidate>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="username" class="form-label">
                                        ชื่อผู้ใช้ <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" 
                                           class="form-control" 
                                           id="username" 
                                           name="username" 
                                           value="<?= htmlspecialchars($_POST['username'] ?? $user['username']) ?>"
                                           placeholder="ตัวอย่าง: admin01"
                                           required>
                                    <div class="form-text">
                                        ใช้ได้เฉพาะตัวอักษร ตัวเลข และ _ (อย่างน้อย 3 ตัวอักษร)
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="full_name" class="form-label">
                                        ชื่อเต็ม <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" 
                                           class="form-control" 
                                           id="full_name" 
                                           name="full_name" 
                                           value="<?= htmlspecialchars($_POST['full_name'] ?? $user['full_name']) ?>"
                                           placeholder="ตัวอย่าง: นายสมชาย ใจดี"
                                           required>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">
                                อีเมล <span class="text-danger">*</span>
                            </label>
                            <input type="email" 
                                   class="form-control" 
                                   id="email" 
                                   name="email" 
                                   value="<?= htmlspecialchars($_POST['email'] ?? $user['email']) ?>"
                                   placeholder="ตัวอย่าง: admin@example.com"
                                   required>
                        </div>

                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i>
                            <strong>หมายเหตุ:</strong> หากต้องการเปลี่ยนรหัสผ่าน กรุณากรอกรหัสผ่านใหม่ หากไม่ต้องการเปลี่ยน ให้เว้นว่างไว้
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="password" class="form-label">
                                        รหัสผ่านใหม่
                                    </label>
                                    <div class="input-group">
                                        <input type="password" 
                                               class="form-control" 
                                               id="password" 
                                               name="password" 
                                               placeholder="เว้นว่างหากไม่ต้องการเปลี่ยน">
                                        <button class="btn btn-outline-secondary" 
                                                type="button" 
                                                onclick="togglePassword('password')">
                                            <i class="fas fa-eye" id="password-icon"></i>
                                        </button>
                                    </div>
                                    <div class="form-text">
                                        อย่างน้อย 6 ตัวอักษร (เว้นว่างหากไม่ต้องการเปลี่ยน)
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">
                                        ยืนยันรหัสผ่านใหม่
                                    </label>
                                    <div class="input-group">
                                        <input type="password" 
                                               class="form-control" 
                                               id="confirm_password" 
                                               name="confirm_password" 
                                               placeholder="กรอกรหัสผ่านใหม่อีกครั้ง">
                                        <button class="btn btn-outline-secondary" 
                                                type="button" 
                                                onclick="togglePassword('confirm_password')">
                                            <i class="fas fa-eye" id="confirm_password-icon"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="role" class="form-label">
                                        บทบาท <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="role" name="role" required>
                                        <option value="staff" <?= ($_POST['role'] ?? $user['role']) === 'staff' ? 'selected' : '' ?>>
                                            เจ้าหน้าที่
                                        </option>
                                        <option value="admin" <?= ($_POST['role'] ?? $user['role']) === 'admin' ? 'selected' : '' ?>>
                                            ผู้ดูแลระบบ
                                        </option>
                                    </select>
                                    <div class="form-text">
                                        ผู้ดูแลระบบมีสิทธิ์เต็ม เจ้าหน้าที่มีสิทธิ์จำกัด
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="status" class="form-label">
                                        สถานะ <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="status" name="status" required>
                                        <option value="active" <?= ($_POST['status'] ?? $user['status']) === 'active' ? 'selected' : '' ?>>
                                            ใช้งานได้
                                        </option>
                                        <option value="inactive" <?= ($_POST['status'] ?? $user['status']) === 'inactive' ? 'selected' : '' ?>>
                                            ปิดใช้งาน
                                        </option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- ข้อมูลเพิ่มเติม -->
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">วันที่สร้าง</label>
                                    <input type="text" 
                                           class="form-control" 
                                           value="<?= date('d/m/Y H:i', strtotime($user['created_at'])) ?>"
                                           readonly>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">แก้ไขล่าสุด</label>
                                    <input type="text" 
                                           class="form-control" 
                                           value="<?= $user['updated_at'] ? date('d/m/Y H:i', strtotime($user['updated_at'])) : '-' ?>"
                                           readonly>
                                </div>
                            </div>
                        </div>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <a href="index.php" class="btn btn-secondary me-md-2">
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
    </div>
</div>

<style>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid #dee2e6;
}

.page-header h1 {
    margin: 0;
    color: #495057;
}

.card {
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border: none;
    border-radius: 10px;
}

.card-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 10px 10px 0 0 !important;
}

.form-label {
    font-weight: 600;
    color: #495057;
}

.text-danger {
    color: #dc3545 !important;
}

.form-text {
    font-size: 0.875rem;
    color: #6c757d;
}

.btn {
    border-radius: 6px;
    font-weight: 500;
}

.input-group .btn {
    border-radius: 0 6px 6px 0;
}

.form-control:focus,
.form-select:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
}

.alert-info {
    background-color: #e3f2fd;
    border-color: #bbdefb;
    color: #0d47a1;
}
</style>

<script>
function togglePassword(fieldId) {
    const field = document.getElementById(fieldId);
    const icon = document.getElementById(fieldId + '-icon');
    
    if (field.type === 'password') {
        field.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        field.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}

// Auto hide alerts
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert:not(.alert-info)');
    alerts.forEach(function(alert) {
        const bsAlert = new bootstrap.Alert(alert);
        bsAlert.close();
    });
}, 5000);

// Form validation
document.addEventListener('DOMContentLoaded', function() {
    const form = document.querySelector('form');
    const password = document.getElementById('password');
    const confirmPassword = document.getElementById('confirm_password');
    
    function validatePasswords() {
        if (password.value && confirmPassword.value && password.value !== confirmPassword.value) {
            confirmPassword.setCustomValidity('รหัสผ่านไม่ตรงกัน');
        } else {
            confirmPassword.setCustomValidity('');
        }
    }
    
    password.addEventListener('input', validatePasswords);
    confirmPassword.addEventListener('input', validatePasswords);
});
</script>

<?php include '../../includes/footer.php'; ?>