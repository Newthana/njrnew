<?php
/**
 * Admin - ระบบแจ้งซ่อม
 * Maintenance Management - Main Page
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
$success = '';
$error = '';

// จัดการการลบคำขอซ่อม
if (isset($_POST['delete_request'])) {
    $request_id = intval($_POST['request_id']);
    
    try {
        $db->delete("DELETE FROM maintenance_requests WHERE id = ?", [$request_id]);
        $success = 'ลบคำขอซ่อมเรียบร้อยแล้ว';
    } catch (Exception $e) {
        $error = 'เกิดข้อผิดพลาดในการลบข้อมูล';
    }
}

// จัดการการอัพเดทสถานะ
if (isset($_POST['update_status'])) {
    $request_id = intval($_POST['request_id']);
    $status = $_POST['status'] ?? '';
    $admin_notes = trim($_POST['notes'] ?? '');
    
    if (in_array($status, ['pending', 'in_progress', 'completed', 'cancelled'])) {
        try {
            $db->update(
                "UPDATE maintenance_requests 
                 SET status = ?, notes = ?, updated_at = NOW() 
                 WHERE id = ?",
                [$status, $admin_notes, $request_id]
            );
            $success = 'อัพเดทสถานะเรียบร้อยแล้ว';
        } catch (Exception $e) {
            $error = 'เกิดข้อผิดพลาดในการอัพเดทสถานะ';
        }
    }
}

// ดึงสถิติ
$total_result = $db->selectOne("SELECT COUNT(*) as count FROM maintenance_requests");
$pending_result = $db->selectOne("SELECT COUNT(*) as count FROM maintenance_requests WHERE status = 'pending'");
$in_progress_result = $db->selectOne("SELECT COUNT(*) as count FROM maintenance_requests WHERE status = 'in_progress'");
$completed_result = $db->selectOne("SELECT COUNT(*) as count FROM maintenance_requests WHERE status = 'completed'");

$stats = [
    'total' => $total_result ? $total_result['count'] : 0,
    'pending' => $pending_result ? $pending_result['count'] : 0,
    'in_progress' => $in_progress_result ? $in_progress_result['count'] : 0,
    'completed' => $completed_result ? $completed_result['count'] : 0
];

// ตัวกรองและการค้นหา
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$priority_filter = $_GET['priority'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 20;
$offset = ($page - 1) * $per_page;

// สร้าง WHERE clause
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(mr.title LIKE ? OR mr.description LIKE ? OR r.room_number LIKE ? OR CONCAT(t.first_name, ' ', t.last_name) LIKE ?)";
    $search_param = "%{$search}%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

if (!empty($status_filter)) {
    $where_conditions[] = "mr.status = ?";
    $params[] = $status_filter;
}

if (!empty($priority_filter)) {
    $where_conditions[] = "mr.priority = ?";
    $params[] = $priority_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// ดึงข้อมูลคำขอซ่อม
$maintenance_requests = $db->select(
    "SELECT mr.*, r.room_number, r.room_type,
            CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
            t.phone as tenant_phone
     FROM maintenance_requests mr
     LEFT JOIN tenants t ON mr.tenant_id = t.id
     LEFT JOIN rooms r ON t.room_id = r.id
     {$where_clause}
     ORDER BY 
        CASE mr.status 
            WHEN 'pending' THEN 1
            WHEN 'in_progress' THEN 2
            WHEN 'completed' THEN 3
            WHEN 'cancelled' THEN 4
        END,
        CASE mr.priority 
            WHEN 'high' THEN 1
            WHEN 'medium' THEN 2
            WHEN 'low' THEN 3
        END,
        mr.created_at DESC
     LIMIT {$per_page} OFFSET {$offset}",
    $params
);

// นับจำนวนทั้งหมดสำหรับ pagination
$total_count_result = $db->selectOne(
    "SELECT COUNT(*) as count 
     FROM maintenance_requests mr
     LEFT JOIN tenants t ON mr.tenant_id = t.id
     LEFT JOIN rooms r ON t.room_id = r.id
     {$where_clause}",
    $params
);
$total_count = $total_count_result ? $total_count_result['count'] : 0;

$total_pages = ceil($total_count / $per_page);

$pageTitle = 'ระบบแจ้งซ่อม';
include '../../includes/header.php';
?>

<div class="maintenance-management">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>ระบบแจ้งซ่อม</h1>
            <p>จัดการคำขอซ่อมแซมและบำรุงรักษา</p>
        </div>
        <div class="header-actions">
            <a href="add.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> เพิ่มคำขอซ่อม
            </a>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?= htmlspecialchars($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card total">
                <div class="stat-icon">
                    <i class="fas fa-tools"></i>
                </div>
                <div class="stat-content">
                    <h3><?= number_format($stats['total']) ?></h3>
                    <p>คำขอทั้งหมด</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card pending">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-content">
                    <h3><?= number_format($stats['pending']) ?></h3>
                    <p>รอดำเนินการ</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card in-progress">
                <div class="stat-icon">
                    <i class="fas fa-cog fa-spin"></i>
                </div>
                <div class="stat-content">
                    <h3><?= number_format($stats['in_progress']) ?></h3>
                    <p>กำลังดำเนินการ</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card completed">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-content">
                    <h3><?= number_format($stats['completed']) ?></h3>
                    <p>เสร็จสิ้น</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label for="search" class="form-label">ค้นหา</label>
                    <input type="text" 
                           class="form-control" 
                           id="search" 
                           name="search" 
                           value="<?= htmlspecialchars($search) ?>"
                           placeholder="ค้นหาหัวข้อ, รายละเอียด, ห้อง, ผู้เช่า...">
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label">สถานะ</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">ทุกสถานะ</option>
                        <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>รอดำเนินการ</option>
                        <option value="in_progress" <?= $status_filter === 'in_progress' ? 'selected' : '' ?>>กำลังดำเนินการ</option>
                        <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?>>เสร็จสิ้น</option>
                        <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>ยกเลิก</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="priority" class="form-label">ความสำคัญ</label>
                    <select class="form-select" id="priority" name="priority">
                        <option value="">ทุกระดับ</option>
                        <option value="high" <?= $priority_filter === 'high' ? 'selected' : '' ?>>สูง</option>
                        <option value="medium" <?= $priority_filter === 'medium' ? 'selected' : '' ?>>ปานกลาง</option>
                        <option value="low" <?= $priority_filter === 'low' ? 'selected' : '' ?>>ต่ำ</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> ค้นหา
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Maintenance Requests Table -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">รายการคำขอซ่อม (<?= number_format($total_count) ?> รายการ)</h5>
        </div>
        <div class="card-body p-0">
            <?php if (empty($maintenance_requests)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-tools fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">ไม่มีคำขอซ่อม</h5>
                    <p class="text-muted">ยังไม่มีการแจ้งซ่อมในระบบ</p>
                    <a href="add.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> เพิ่มคำขอซ่อมแรก
                    </a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>หัวข้อ</th>
                                <th>ห้อง</th>
                                <th>ผู้แจ้ง</th>
                                <th>ความสำคัญ</th>
                                <th>สถานะ</th>
                                <th>วันที่แจ้ง</th>
                                <th>จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($maintenance_requests as $request): ?>
                                <tr>
                                    <td>
                                        <div class="request-title">
                                            <strong><?= htmlspecialchars($request['title'] ?? '') ?></strong>
                                            <?php if ($request['description']): ?>
                                                <br><small class="text-muted"><?= htmlspecialchars(mb_substr($request['description'], 0, 50)) ?>...</small>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($request['room_number']): ?>
                                            <span class="badge bg-info">ห้อง <?= htmlspecialchars($request['room_number'] ?? '') ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">ไม่ระบุห้อง</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($request['tenant_name']): ?>
                                            <?= htmlspecialchars($request['tenant_name'] ?? '') ?>
                                            <?php if ($request['tenant_phone']): ?>
                                                <br><small class="text-muted"><?= htmlspecialchars($request['tenant_phone'] ?? '') ?></small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">ไม่ระบุผู้แจ้ง</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $priority_class = [
                                            'high' => 'danger',
                                            'medium' => 'warning',
                                            'low' => 'success'
                                        ];
                                        $priority_text = [
                                            'high' => 'สูง',
                                            'medium' => 'ปานกลาง',
                                            'low' => 'ต่ำ'
                                        ];
                                        ?>
                                        <span class="badge bg-<?= $priority_class[$request['priority']] ?>">
                                            <?= $priority_text[$request['priority']] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php
                                        $status_class = [
                                            'pending' => 'warning',
                                            'in_progress' => 'info',
                                            'completed' => 'success',
                                            'cancelled' => 'secondary'
                                        ];
                                        $status_text = [
                                            'pending' => 'รอดำเนินการ',
                                            'in_progress' => 'กำลังดำเนินการ',
                                            'completed' => 'เสร็จสิ้น',
                                            'cancelled' => 'ยกเลิก'
                                        ];
                                        ?>
                                        <span class="badge bg-<?= $status_class[$request['status']] ?>">
                                            <?= $status_text[$request['status']] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php
                                        $created_date = new DateTime($request['created_at']);
                                        echo $created_date->format('d/m/Y H:i');
                                        ?>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <button type="button" 
                                                    class="btn btn-sm btn-outline-primary" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#viewModal<?= $request['id'] ?>">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <a href="edit.php?id=<?= $request['id'] ?>" 
                                               class="btn btn-sm btn-outline-warning">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <button type="button" 
                                                    class="btn btn-sm btn-outline-danger" 
                                                    onclick="confirmDelete(<?= $request['id'] ?>, '<?= htmlspecialchars($request['title'], ENT_QUOTES) ?>')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <!-- View Modal -->
                                <div class="modal fade" id="viewModal<?= $request['id'] ?>" tabindex="-1">
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">รายละเอียดคำขอซ่อม</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="row">
                                                    <div class="col-md-6">
                                                        <h6>ข้อมูลคำขอ</h6>
                                                        <p><strong>หัวข้อ:</strong> <?= htmlspecialchars($request['title'] ?? '') ?></p>
                                                        <p><strong>รายละเอียด:</strong><br><?= nl2br(htmlspecialchars($request['description'] ?? '')) ?></p>
                                                        <p><strong>ความสำคัญ:</strong> 
                                                            <span class="badge bg-<?= $priority_class[$request['priority']] ?>">
                                                                <?= $priority_text[$request['priority']] ?>
                                                            </span>
                                                        </p>
                                                        <p><strong>สถานะ:</strong> 
                                                            <span class="badge bg-<?= $status_class[$request['status']] ?>">
                                                                <?= $status_text[$request['status']] ?>
                                                            </span>
                                                        </p>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <h6>ข้อมูลห้องและผู้แจ้ง</h6>
                                                        <p><strong>ห้อง:</strong> <?= $request['room_number'] ? 'ห้อง ' . htmlspecialchars($request['room_number'] ?? '') : 'ไม่ระบุ' ?></p>
                                                        <p><strong>ผู้แจ้ง:</strong> <?= htmlspecialchars($request['tenant_name'] ?: 'ไม่ระบุ') ?></p>
                                                        <p><strong>เบอร์โทร:</strong> <?= htmlspecialchars($request['tenant_phone'] ?: 'ไม่ระบุ') ?></p>
                                                        <p><strong>วันที่แจ้ง:</strong> <?= $created_date->format('d/m/Y H:i:s') ?></p>
                                                        <?php if ($request['updated_at'] && $request['updated_at'] !== $request['created_at']): ?>
                                                            <?php $updated_date = new DateTime($request['updated_at']); ?>
                                                            <p><strong>อัพเดทล่าสุด:</strong> <?= $updated_date->format('d/m/Y H:i:s') ?></p>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                <?php if ($request['notes']): ?>
                                                    <hr>
                                                    <h6>หมายเหตุจากแอดมิน</h6>
                                                    <p><?= nl2br(htmlspecialchars($request['notes'] ?? '')) ?></p>
                                                <?php endif; ?>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
                                                <a href="edit.php?id=<?= $request['id'] ?>" class="btn btn-primary">แก้ไข</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="card-footer">
                        <nav aria-label="Page navigation">
                            <ul class="pagination justify-content-center mb-0">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&priority=<?= urlencode($priority_filter) ?>">
                                            <i class="fas fa-chevron-left"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>

                                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                        <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&priority=<?= urlencode($priority_filter) ?>">
                                            <?= $i ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>

                                <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&priority=<?= urlencode($priority_filter) ?>">
                                            <i class="fas fa-chevron-right"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">ยืนยันการลบ</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>คุณต้องการลบคำขอซ่อม "<span id="deleteRequestTitle"></span>" หรือไม่?</p>
                <p class="text-danger"><small>การดำเนินการนี้ไม่สามารถย้อนกลับได้</small></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="request_id" id="deleteRequestId">
                    <button type="submit" name="delete_request" class="btn btn-danger">
                        <i class="fas fa-trash"></i> ลบ
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
.maintenance-management {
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

.stat-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    margin-bottom: 20px;
}

.stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-right: 15px;
}

.stat-card.total .stat-icon {
    background: #e3f2fd;
    color: #1976d2;
}

.stat-card.pending .stat-icon {
    background: #fff3e0;
    color: #f57c00;
}

.stat-card.in-progress .stat-icon {
    background: #e8f5e8;
    color: #388e3c;
}

.stat-card.completed .stat-icon {
    background: #f3e5f5;
    color: #7b1fa2;
}

.stat-content h3 {
    margin: 0;
    font-size: 2rem;
    font-weight: bold;
    color: #2c3e50;
}

.stat-content p {
    margin: 0;
    color: #6c757d;
    font-size: 0.9rem;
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

.table th {
    font-weight: 600;
    color: #495057;
    border-bottom: 2px solid #dee2e6;
}

.request-title strong {
    color: #2c3e50;
}

.btn-group .btn {
    border-radius: 4px;
    margin-right: 2px;
}

.btn-group .btn:last-child {
    margin-right: 0;
}

.modal-header {
    background: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
}

.badge {
    font-size: 0.75rem;
}
</style>

<script>
function confirmDelete(requestId, requestTitle) {
    document.getElementById('deleteRequestId').value = requestId;
    document.getElementById('deleteRequestTitle').textContent = requestTitle;
    
    const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
    modal.show();
}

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