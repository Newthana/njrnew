<?php
/**
 * Admin - แก้ไขคำขอซ่อม
 * Maintenance Management - Edit Request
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

// รับ ID คำขอซ่อม
$request_id = intval($_GET['id'] ?? 0);
if (!$request_id) {
    header('Location: index.php');
    exit;
}

// ดึงข้อมูลคำขอซ่อม
$request = $db->selectOne(
    "SELECT mr.*, r.room_number, r.room_type,
            CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
            t.phone as tenant_phone
     FROM maintenance_requests mr
     LEFT JOIN tenants t ON mr.tenant_id = t.id
     LEFT JOIN rooms r ON t.room_id = r.id
     WHERE mr.id = ?",
    [$request_id]
);

if (!$request) {
    header('Location: index.php?error=not_found');
    exit;
}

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
    // Debug: Log POST data
    error_log('POST data received: ' . print_r($_POST, true));
    
    $room_id = intval($_POST['room_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $priority = $_POST['priority'] ?? '';
    $status = $_POST['status'] ?? '';
    $admin_notes = trim($_POST['notes'] ?? '');
    $completion_notes = trim($_POST['completion_notes'] ?? '');
    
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
    
    // ตรวจสอบหมายเหตุการเสร็จสิ้น
    if ($status === 'completed' && empty($completion_notes)) {
        $errors[] = 'กรุณากรอกหมายเหตุการเสร็จสิ้นงาน';
    }
    
    // อัพเดทข้อมูล
    if (empty($errors)) {
        try {
            // Debug: Log update attempt
            error_log('Attempting to update maintenance request ID: ' . $request_id);
            error_log('Update data: status=' . $status . ', admin_notes=' . $admin_notes . ', completion_notes=' . $completion_notes);
            
            // Set completion date if status changed to completed
            $completed_at = null;
            if ($status === 'completed' && $request['status'] !== 'completed') {
                $completed_at = date('Y-m-d H:i:s');
            } elseif ($status === 'completed' && $request['status'] === 'completed') {
                $completed_at = $request['completed_at']; // Keep existing date
            }
            
            // Combine admin notes and completion notes into the notes field
            $combined_notes = '';
            if (!empty($admin_notes)) {
                $combined_notes .= 'Admin Notes: ' . $admin_notes;
            }
            if (!empty($completion_notes)) {
                if (!empty($combined_notes)) $combined_notes .= "\n\n";
                $combined_notes .= 'Completion Notes: ' . $completion_notes;
            }
            
            $db->update(
                "UPDATE maintenance_requests 
                 SET title = ?, description = ?, priority = ?, status = ?, 
                     notes = ?, completed_date = ?, updated_at = NOW()
                 WHERE id = ?",
                [$title, $description, $priority, $status, $combined_notes, $completed_at, $request_id]
            );
            
            $success = 'อัพเดทคำขอซ่อมเรียบร้อยแล้ว';
            
            // Debug: Log successful update
            error_log('Maintenance request updated successfully');
            
            // Refresh request data
            $request = $db->selectOne(
                "SELECT mr.*, r.room_number, r.room_type,
                        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
                        t.phone as tenant_phone
                 FROM maintenance_requests mr
                 LEFT JOIN tenants t ON mr.tenant_id = t.id
                 LEFT JOIN rooms r ON t.room_id = r.id
                 WHERE mr.id = ?",
                [$request_id]
            );
            
        } catch (Exception $e) {
            $errors[] = 'เกิดข้อผิดพลาดในการอัพเดทข้อมูล: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'แก้ไขคำขอซ่อม #' . $request_id;
include '../../includes/header.php';
?>

<div class="edit-maintenance">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>🔧 แก้ไขคำขอซ่อม #<?= $request_id ?></h1>
            <p>อัพเดทข้อมูลและสถานะคำขอซ่อม</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
        </div>
    </div>

    <!-- Request Info Card -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="card-title mb-0">ข้อมูลคำขอซ่อม</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3">
                    <strong>รหัสคำขอ:</strong><br>
                    <span class="badge bg-primary">#<?= $request_id ?></span>
                </div>
                <div class="col-md-3">
                    <strong>วันที่สร้าง:</strong><br>
                    <?= date('d/m/Y H:i', strtotime($request['created_at'])) ?>
                </div>
                <div class="col-md-3">
                    <strong>อัพเดทล่าสุด:</strong><br>
                    <?= date('d/m/Y H:i', strtotime($request['updated_at'])) ?>
                </div>
                <div class="col-md-3">
                    <strong>สถานะปัจจุบัน:</strong><br>
                    <?php
                    $statusColors = [
                        'pending' => 'warning',
                        'in_progress' => 'info', 
                        'completed' => 'success',
                        'cancelled' => 'danger'
                    ];
                    $statusTexts = [
                        'pending' => '⏳ รอดำเนินการ',
                        'in_progress' => '🔄 กำลังดำเนินการ',
                        'completed' => '✅ เสร็จสิ้น',
                        'cancelled' => '❌ ยกเลิก'
                    ];
                    ?>
                    <span class="badge bg-<?= $statusColors[$request['status']] ?>">
                        <?= $statusTexts[$request['status']] ?>
                    </span>
                </div>
            </div>
            
            <?php if ($request['room_number']): ?>
                <div class="row mt-3">
                    <div class="col-md-6">
                        <strong>ห้อง:</strong><br>
                        ห้อง <?= htmlspecialchars($request['room_number'] ?? '') ?> (<?= htmlspecialchars($request['room_type'] ?? '') ?>)
                    </div>
                    <?php if ($request['tenant_name']): ?>
                        <div class="col-md-6">
                            <strong>ผู้เช่า:</strong><br>
                            <?= htmlspecialchars($request['tenant_name'] ?? '') ?>
                            <?php if ($request['tenant_phone']): ?>
                                <br><small class="text-muted">📞 <?= htmlspecialchars($request['tenant_phone'] ?? '') ?></small>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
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



    <!-- Edit Form -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">แก้ไขข้อมูลคำขอซ่อม</h5>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="row">
                    <!-- เลือกห้อง -->
                    <div class="col-md-6 mb-3">
                        <label for="room_id" class="form-label">ห้อง</label>
                        <select class="form-select" id="room_id" name="room_id">
                            <option value="">ไม่ระบุห้อง (ซ่อมส่วนกลาง)</option>
                            <?php foreach ($rooms as $room): ?>
                                <option value="<?= $room['id'] ?>" 
                                        <?= (isset($request['room_id']) && $request['room_id'] == $room['id']) ? 'selected' : '' ?>>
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
                    </div>

                    <!-- ระดับความสำคัญ -->
                    <div class="col-md-6 mb-3">
                        <label for="priority" class="form-label">ระดับความสำคัญ <span class="text-danger">*</span></label>
                        <select class="form-select" id="priority" name="priority" required>
                            <option value="">เลือกระดับความสำคัญ</option>
                            <option value="low" <?= $request['priority'] === 'low' ? 'selected' : '' ?>>
                                🟢 ต่ำ - ไม่เร่งด่วน
                            </option>
                            <option value="medium" <?= $request['priority'] === 'medium' ? 'selected' : '' ?>>
                                🟡 ปานกลาง - ควรดำเนินการ
                            </option>
                            <option value="high" <?= $request['priority'] === 'high' ? 'selected' : '' ?>>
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
                           value="<?= htmlspecialchars($request['title'] ?? '') ?>"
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
                              required><?= htmlspecialchars($request['description'] ?? '') ?></textarea>
                    <div class="invalid-feedback">
                        กรุณากรอกรายละเอียดปัญหา
                    </div>
                </div>

                <!-- สถานะ -->
                <div class="mb-3">
                    <label for="status" class="form-label">สถานะ <span class="text-danger">*</span></label>
                    <select class="form-select" id="status" name="status" required>
                        <option value="pending" <?= $request['status'] === 'pending' ? 'selected' : '' ?>>
                            ⏳ รอดำเนินการ
                        </option>
                        <option value="in_progress" <?= $request['status'] === 'in_progress' ? 'selected' : '' ?>>
                            🔄 กำลังดำเนินการ
                        </option>
                        <option value="completed" <?= $request['status'] === 'completed' ? 'selected' : '' ?>>
                            ✅ เสร็จสิ้น
                        </option>
                        <option value="cancelled" <?= $request['status'] === 'cancelled' ? 'selected' : '' ?>>
                            ❌ ยกเลิก
                        </option>
                    </select>
                    <div class="invalid-feedback">
                        กรุณาเลือกสถานะ
                    </div>
                </div>

                <!-- หมายเหตุจากแอดมิน -->
                <div class="mb-3">
                    <label for="notes" class="form-label">หมายเหตุจากแอดมิน</label>
                    <textarea class="form-control" 
                              id="notes" 
                              name="notes" 
                              rows="3" 
                              placeholder="หมายเหตุเพิ่มเติมจากแอดมิน เช่น การมอบหมายช่าง, ข้อมูลติดต่อ, ข้อควรระวัง"><?php
                                  // Extract admin notes from combined notes
                                  $notes = $request['notes'] ?? '';
                                  $admin_notes = '';
                                  if (strpos($notes, 'Admin Notes: ') === 0) {
                                      $parts = explode("\n\nCompletion Notes: ", $notes, 2);
                                      $admin_notes = substr($parts[0], 13); // Remove 'Admin Notes: ' prefix
                                  }
                                  echo htmlspecialchars($admin_notes);
                              ?></textarea>
                </div>

                <!-- หมายเหตุการเสร็จสิ้น -->
                <div class="mb-3" id="completion-notes-section" style="<?= $request['status'] === 'completed' ? '' : 'display: none;' ?>">
                    <label for="completion_notes" class="form-label">หมายเหตุการเสร็จสิ้นงาน <span class="text-danger completion-required">*</span></label>
                    <textarea class="form-control" 
                              id="completion_notes" 
                              name="completion_notes" 
                              rows="3" 
                              placeholder="รายละเอียดการซ่อม, อะไหล่ที่ใช้, ข้อแนะนำการดูแล"><?php
                                  // Extract completion notes from combined notes
                                  $completion_notes = '';
                                  if (strpos($notes, 'Completion Notes: ') !== false) {
                                      $parts = explode("\n\nCompletion Notes: ", $notes, 2);
                                      if (count($parts) > 1) {
                                          $completion_notes = $parts[1];
                                      }
                                  }
                                  echo htmlspecialchars($completion_notes);
                              ?></textarea>
                    <div class="form-text">
                        กรอกรายละเอียดการซ่อมแซม อะไหล่ที่ใช้ และข้อแนะนำการดูแลรักษา
                    </div>
                    <div class="invalid-feedback">
                        กรุณากรอกหมายเหตุการเสร็จสิ้นงาน
                    </div>
                </div>

                <?php if ($request['completed_at'] ?? null): ?>
                    <div class="alert alert-success">
                        <strong>✅ งานเสร็จสิ้นเมื่อ:</strong> <?= date('d/m/Y H:i', strtotime($request['completed_at'])) ?>
                    </div>
                <?php endif; ?>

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
.edit-maintenance {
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
    margin-bottom: 20px;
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

.badge {
    font-size: 0.875rem;
}

.alert {
    border-radius: 8px;
}

.completion-required {
    display: none;
}

#completion-notes-section.show .completion-required {
    display: inline;
}
</style>

<script>
// Show/hide completion notes based on status
function toggleCompletionNotes() {
    const statusSelect = document.getElementById('status');
    const completionSection = document.getElementById('completion-notes-section');
    const completionTextarea = document.getElementById('completion_notes');
    
    if (statusSelect.value === 'completed') {
        completionSection.style.display = 'block';
        completionSection.classList.add('show');
        completionTextarea.required = true;
    } else {
        completionSection.style.display = 'none';
        completionSection.classList.remove('show');
        completionTextarea.required = false;
    }
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    const statusSelect = document.getElementById('status');
    statusSelect.addEventListener('change', toggleCompletionNotes);
    
    // Initial check
    toggleCompletionNotes();
});

// Simple form validation
document.addEventListener('DOMContentLoaded', function() {
    const form = document.querySelector('form[method="POST"]');
    if (form) {
        form.addEventListener('submit', function(event) {
            console.log('Form submitted');
            // Let the form submit normally
        });
    }
});

// Auto hide alerts
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert:not(.alert-success)');
    alerts.forEach(alert => {
        if (!alert.classList.contains('alert-success')) {
            setTimeout(() => {
                alert.style.opacity = '0';
                setTimeout(() => {
                    alert.remove();
                }, 300);
            }, 5000);
        }
    });
});



// Quick status update buttons (optional enhancement)
function quickStatusUpdate(newStatus) {
    const statusSelect = document.getElementById('status');
    statusSelect.value = newStatus;
    toggleCompletionNotes();
    
    // Auto-fill some admin notes based on status
    const adminNotes = document.getElementById('notes');
    const currentNotes = adminNotes.value;
    
    const statusMessages = {
        'in_progress': 'เริ่มดำเนินการซ่อมแซม',
        'completed': 'ซ่อมแซมเสร็จสิ้น',
        'cancelled': 'ยกเลิกคำขอซ่อม'
    };
    
    if (statusMessages[newStatus] && !currentNotes.includes(statusMessages[newStatus])) {
        const timestamp = new Date().toLocaleString('th-TH');
        const newNote = `[${timestamp}] ${statusMessages[newStatus]}`;
        
        if (currentNotes.trim()) {
            adminNotes.value = currentNotes + '\n\n' + newNote;
        } else {
            adminNotes.value = newNote;
        }
    }
}
</script>

<?php include '../../includes/footer.php'; ?>