<?php
/**
 * Admin - จัดการสัญญาเช่า
 * Contracts Management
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
$page_title = 'จัดการสัญญาเช่า';

// จัดการการลบสัญญา
if (isset($_POST['delete_contract'])) {
    $contract_id = $_POST['contract_id'];
    try {
        $db->delete('contracts', 'id = ?', [$contract_id]);
        $_SESSION['success'] = 'ลบสัญญาเช่าเรียบร้อยแล้ว';
    } catch (Exception $e) {
        $_SESSION['error'] = 'เกิดข้อผิดพลาดในการลบสัญญา: ' . $e->getMessage();
    }
    header('Location: index.php');
    exit;
}

// ตัวแปรสำหรับการค้นหาและกรอง
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$room_id = $_GET['room_id'] ?? '';
$page = max(1, $_GET['page'] ?? 1);
$limit = 20;
$offset = ($page - 1) * $limit;

// สร้าง WHERE clause
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(t.full_name LIKE ? OR t.phone LIKE ? OR r.room_number LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if (!empty($status)) {
    $where_conditions[] = "c.status = ?";
    $params[] = $status;
}

if (!empty($room_id)) {
    $where_conditions[] = "c.room_id = ?";
    $params[] = $room_id;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// ดึงข้อมูลสัญญา
$contracts_query = "
    SELECT c.*, 
           t.full_name as tenant_name, 
           t.phone as tenant_phone,
           r.room_number,
           r.monthly_rent
    FROM contracts c
    LEFT JOIN tenants t ON c.tenant_id = t.id
    LEFT JOIN rooms r ON c.room_id = r.id
    $where_clause
    ORDER BY c.created_at DESC
    LIMIT $limit OFFSET $offset
";

$contracts = $db->select($contracts_query, $params);

// นับจำนวนสัญญาทั้งหมด
$total_query = "
    SELECT COUNT(*) as total
    FROM contracts c
    LEFT JOIN tenants t ON c.tenant_id = t.id
    LEFT JOIN rooms r ON c.room_id = r.id
    $where_clause
";
$total_result = $db->selectOne($total_query, $params);
$total_contracts = $total_result['total'];
$total_pages = ceil($total_contracts / $limit);

// ดึงข้อมูลห้องสำหรับ dropdown
$rooms = $db->select("SELECT id, room_number FROM rooms ORDER BY room_number");

// สถิติสัญญา
$stats = [
    'active' => $db->selectOne("SELECT COUNT(*) as count FROM contracts WHERE status = 'active'")['count'],
    'expired' => $db->selectOne("SELECT COUNT(*) as count FROM contracts WHERE status = 'expired'")['count'],
    'terminated' => $db->selectOne("SELECT COUNT(*) as count FROM contracts WHERE status = 'terminated'")['count'],
    'total' => $db->selectOne("SELECT COUNT(*) as count FROM contracts")['count']
];

include '../../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-header">
                <h1><i class="fas fa-file-contract"></i> <?= $page_title ?></h1>
                <div class="page-actions">
                    <a href="add.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> เพิ่มสัญญาใหม่
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- แสดงข้อความแจ้งเตือน -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i> <?= $_SESSION['success'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle"></i> <?= $_SESSION['error'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <!-- สถิติ -->
    <div class="row mb-4">
        <div class="col-lg-3 col-md-6">
            <div class="stats-card stats-primary">
                <div class="stats-icon">
                    <i class="fas fa-file-contract"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-number"><?= number_format($stats['total']) ?></div>
                    <div class="stats-label">สัญญาทั้งหมด</div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stats-card stats-success">
                <div class="stats-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-number"><?= number_format($stats['active']) ?></div>
                    <div class="stats-label">สัญญาที่ใช้งาน</div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stats-card stats-warning">
                <div class="stats-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-number"><?= number_format($stats['expired']) ?></div>
                    <div class="stats-label">สัญญาหมดอายุ</div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stats-card stats-danger">
                <div class="stats-icon">
                    <i class="fas fa-times-circle"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-number"><?= number_format($stats['terminated']) ?></div>
                    <div class="stats-label">สัญญาที่ยกเลิก</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ฟอร์มค้นหาและกรอง -->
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
                           placeholder="ชื่อผู้เช่า, เบอร์โทร, หมายเลขห้อง">
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label">สถานะ</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">ทั้งหมด</option>
                        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>ใช้งาน</option>
                        <option value="expired" <?= $status === 'expired' ? 'selected' : '' ?>>หมดอายุ</option>
                        <option value="terminated" <?= $status === 'terminated' ? 'selected' : '' ?>>ยกเลิก</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="room_id" class="form-label">ห้อง</label>
                    <select class="form-select" id="room_id" name="room_id">
                        <option value="">ทั้งหมด</option>
                        <?php foreach ($rooms as $room): ?>
                            <option value="<?= $room['id'] ?>" <?= $room_id == $room['id'] ? 'selected' : '' ?>>
                                ห้อง <?= htmlspecialchars($room['room_number']) ?>
                            </option>
                        <?php endforeach; ?>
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

    <!-- ตารางสัญญา -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">
                <i class="fas fa-list"></i> รายการสัญญาเช่า
                <span class="badge bg-primary ms-2"><?= number_format($total_contracts) ?> รายการ</span>
            </h5>
        </div>
        <div class="card-body p-0">
            <?php if (empty($contracts)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-file-contract fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">ไม่พบข้อมูลสัญญาเช่า</h5>
                    <p class="text-muted">เริ่มต้นโดยการเพิ่มสัญญาเช่าใหม่</p>
                    <a href="add.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> เพิ่มสัญญาใหม่
                    </a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>หมายเลขสัญญา</th>
                                <th>ผู้เช่า</th>
                                <th>ห้อง</th>
                                <th>ค่าเช่า/เดือน</th>
                                <th>เงินประกัน</th>
                                <th>วันที่เริ่ม</th>
                                <th>วันที่สิ้นสุด</th>
                                <th>สถานะ</th>
                                <th>จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($contracts as $contract): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($contract['contract_number']) ?></strong>
                                    </td>
                                    <td>
                                        <div>
                                            <strong><?= htmlspecialchars($contract['tenant_name']) ?></strong>
                                        </div>
                                        <small class="text-muted"><?= htmlspecialchars($contract['tenant_phone']) ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-info">ห้อง <?= htmlspecialchars($contract['room_number']) ?></span>
                                    </td>
                                    <td>
                                        <strong class="text-success"><?= number_format($contract['monthly_rent']) ?> บาท</strong>
                                    </td>
                                    <td>
                                        <strong class="text-warning"><?= number_format($contract['deposit_amount']) ?> บาท</strong>
                                    </td>
                                    <td><?= date('d/m/Y', strtotime($contract['start_date'])) ?></td>
                                    <td><?= date('d/m/Y', strtotime($contract['end_date'])) ?></td>
                                    <td>
                                        <?php
                                        $status_class = [
                                            'active' => 'success',
                                            'expired' => 'warning',
                                            'terminated' => 'danger'
                                        ];
                                        $status_text = [
                                            'active' => 'ใช้งาน',
                                            'expired' => 'หมดอายุ',
                                            'terminated' => 'ยกเลิก'
                                        ];
                                        ?>
                                        <span class="badge bg-<?= $status_class[$contract['status']] ?? 'secondary' ?>">
                                            <?= $status_text[$contract['status']] ?? $contract['status'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="view.php?id=<?= $contract['id'] ?>" 
                                               class="btn btn-sm btn-outline-info" 
                                               title="ดูรายละเอียด">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="edit.php?id=<?= $contract['id'] ?>" 
                                               class="btn btn-sm btn-outline-primary" 
                                               title="แก้ไข">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <button type="button" 
                                                    class="btn btn-sm btn-outline-danger" 
                                                    title="ลบ"
                                                    onclick="confirmDelete(<?= $contract['id'] ?>, '<?= htmlspecialchars($contract['contract_number']) ?>')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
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
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                                            <i class="fas fa-chevron-left"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>

                                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                    <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>">
                                            <?= $i ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>

                                <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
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

<!-- Modal ยืนยันการลบ -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-exclamation-triangle text-danger"></i> ยืนยันการลบ
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>คุณต้องการลบสัญญาเช่า <strong id="contractNumber"></strong> ใช่หรือไม่?</p>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    <strong>คำเตือน:</strong> การลบสัญญาจะไม่สามารถกู้คืนได้
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times"></i> ยกเลิก
                </button>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="contract_id" id="deleteContractId">
                    <button type="submit" name="delete_contract" class="btn btn-danger">
                        <i class="fas fa-trash"></i> ลบสัญญา
                    </button>
                </form>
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

.stats-card {
    background: white;
    border-radius: 10px;
    padding: 1.5rem;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border: none;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
}

.stats-icon {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-right: 1rem;
}

.stats-primary .stats-icon {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.stats-success .stats-icon {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    color: white;
}

.stats-warning .stats-icon {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    color: white;
}

.stats-danger .stats-icon {
    background: linear-gradient(135deg, #ff9a9e 0%, #fecfef 100%);
    color: white;
}

.stats-number {
    font-size: 2rem;
    font-weight: bold;
    color: #495057;
    line-height: 1;
}

.stats-label {
    color: #6c757d;
    font-size: 0.9rem;
    margin-top: 0.25rem;
}

.card {
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border: none;
    border-radius: 10px;
}

.table th {
    border-top: none;
    font-weight: 600;
    color: #495057;
}

.btn {
    border-radius: 6px;
    font-weight: 500;
}

.badge {
    font-size: 0.75rem;
}

.btn-group .btn {
    border-radius: 4px;
    margin-right: 2px;
}

.btn-group .btn:last-child {
    margin-right: 0;
}
</style>

<script>
function confirmDelete(contractId, contractNumber) {
    document.getElementById('deleteContractId').value = contractId;
    document.getElementById('contractNumber').textContent = contractNumber;
    
    const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
    modal.show();
}

// Auto hide alerts
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        const bsAlert = new bootstrap.Alert(alert);
        bsAlert.close();
    });
}, 5000);
</script>

<?php include '../../includes/footer.php'; ?>