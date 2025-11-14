<?php
/**
 * Admin - จัดการการชำระเงิน
 * Payment Management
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

// จัดการการลบการชำระเงิน
if (isset($_POST['delete_payment'])) {
    $payment_id = intval($_POST['payment_id']);
    
    try {
        $db->beginTransaction();
        
        // ลบการชำระเงิน
        $db->delete('payments', ['id' => $payment_id]);
        
        $db->commit();
        $_SESSION['success'] = 'ลบข้อมูลการชำระเงินเรียบร้อยแล้ว';
    } catch (Exception $e) {
        $db->rollback();
        $_SESSION['error'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
    }
    
    header('Location: index.php');
    exit;
}

// รับพารามิเตอร์การกรอง
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? 'all';
$payment_type_filter = $_GET['payment_type'] ?? 'all';
$month_filter = $_GET['month'] ?? date('Y-m');
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// สร้าง WHERE clause
$whereConditions = [];
$params = [];

if (!empty($search)) {
    $whereConditions[] = "(CONCAT(t.first_name, ' ', t.last_name) LIKE ? OR r.room_number LIKE ? OR p.receipt_number LIKE ?)";
    $searchTerm = "%{$search}%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

if ($status_filter !== 'all') {
    $whereConditions[] = "p.status = ?";
    $params[] = $status_filter;
}

if ($payment_type_filter !== 'all') {
    $whereConditions[] = "p.payment_type = ?";
    $params[] = $payment_type_filter;
}

if (!empty($month_filter)) {
    $whereConditions[] = "DATE_FORMAT(p.payment_date, '%Y-%m') = ?";
    $params[] = $month_filter;
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// ดึงข้อมูลการชำระเงิน
$payments = $db->select(
    "SELECT 
        p.*,
        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
        r.room_number,
        r.room_type,
        t.phone as tenant_phone,
        b.bill_number,
        b.total_amount as bill_amount
     FROM payments p
     LEFT JOIN bills b ON p.bill_id = b.id
     LEFT JOIN tenants t ON b.tenant_id = t.id
     LEFT JOIN rooms r ON t.room_id = r.id
     {$whereClause}
     ORDER BY p.payment_date DESC, p.created_at DESC
     LIMIT {$limit} OFFSET {$offset}",
    $params
);

// นับจำนวนทั้งหมด
$totalCountResult = $db->selectOne(
    "SELECT COUNT(*) as count
     FROM payments p
     LEFT JOIN bills b ON p.bill_id = b.id
     LEFT JOIN tenants t ON b.tenant_id = t.id
     LEFT JOIN rooms r ON t.room_id = r.id
     {$whereClause}",
    $params
);
$totalCount = $totalCountResult ? $totalCountResult['count'] : 0;

$totalPages = ceil($totalCount / $limit);

// สถิติการชำระเงิน
$statsResult = $db->selectOne(
    "SELECT 
        COUNT(*) as total_payments,
        COALESCE(SUM(CASE WHEN p.status = 'completed' THEN p.amount ELSE 0 END), 0) as total_completed,
        COALESCE(SUM(CASE WHEN p.status = 'pending' THEN p.amount ELSE 0 END), 0) as total_pending,
        COALESCE(SUM(CASE WHEN p.status = 'cancelled' THEN p.amount ELSE 0 END), 0) as total_cancelled,
        COUNT(CASE WHEN p.status = 'completed' THEN 1 END) as completed_count,
        COUNT(CASE WHEN p.status = 'pending' THEN 1 END) as pending_count,
        COUNT(CASE WHEN p.status = 'cancelled' THEN 1 END) as cancelled_count
     FROM payments p
     WHERE DATE_FORMAT(p.payment_date, '%Y-%m') = ?",
    [$month_filter]
);

// ตั้งค่าเริ่มต้นสำหรับ stats
$stats = [
    'total_payments' => 0,
    'total_completed' => 0,
    'total_pending' => 0,
    'total_cancelled' => 0,
    'completed_count' => 0,
    'pending_count' => 0,
    'cancelled_count' => 0
];

if ($statsResult) {
    $stats = array_merge($stats, $statsResult);
}

// สถิติตามประเภทการชำระ
$paymentTypeStats = $db->select(
    "SELECT 
        p.payment_type,
        COUNT(*) as count,
        COALESCE(SUM(CASE WHEN p.status = 'completed' THEN p.amount ELSE 0 END), 0) as total_amount
     FROM payments p
     WHERE DATE_FORMAT(p.payment_date, '%Y-%m') = ?
     GROUP BY p.payment_type
     ORDER BY total_amount DESC",
    [$month_filter]
);

// รายการการชำระล่าสุด
$recentPayments = $db->select(
    "SELECT 
        p.*,
        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
        r.room_number
     FROM payments p
     LEFT JOIN tenants t ON p.tenant_id = t.id
     LEFT JOIN rooms r ON t.room_id = r.id
     WHERE p.status = 'completed'
     ORDER BY p.payment_date DESC, p.created_at DESC
     LIMIT 5"
);

$pageTitle = 'จัดการการชำระเงิน';
include '../../includes/header.php';
?>

<div class="payments-management">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>💳 จัดการการชำระเงิน</h1>
            <p>รายการการชำระเงินและใบเสร็จ</p>
        </div>
        <div class="header-actions">
            <a href="add.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> บันทึกการชำระเงิน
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

    <!-- สถิติการชำระเงิน -->
    <div class="row mb-4">
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card completed">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number">฿<?= number_format($stats['total_completed'], 0) ?></div>
                    <div class="stat-label">ชำระเงินสำเร็จ</div>
                    <div class="stat-detail"><?= $stats['completed_count'] ?> รายการ</div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card pending">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number">฿<?= number_format($stats['total_pending'], 0) ?></div>
                    <div class="stat-label">รอดำเนินการ</div>
                    <div class="stat-detail"><?= $stats['pending_count'] ?> รายการ</div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card cancelled">
                <div class="stat-icon">
                    <i class="fas fa-times-circle"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number">฿<?= number_format($stats['total_cancelled'], 0) ?></div>
                    <div class="stat-label">ยกเลิก</div>
                    <div class="stat-detail"><?= $stats['cancelled_count'] ?> รายการ</div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card total">
                <div class="stat-icon">
                    <i class="fas fa-calculator"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number"><?= $stats['total_payments'] ?></div>
                    <div class="stat-label">รายการทั้งหมด</div>
                    <div class="stat-detail">เดือนนี้</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">ค้นหา</label>
                    <input type="text" name="search" class="form-control" 
                           placeholder="ชื่อผู้เช่า, ห้อง, เลขที่ใบเสร็จ" 
                           value="<?= htmlspecialchars($search) ?>">
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">สถานะ</label>
                    <select name="status" class="form-select">
                        <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>ทั้งหมด</option>
                        <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?>>สำเร็จ</option>
                        <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>รอดำเนินการ</option>
                        <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>ยกเลิก</option>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">ประเภท</label>
                    <select name="payment_type" class="form-select">
                        <option value="all" <?= $payment_type_filter === 'all' ? 'selected' : '' ?>>ทั้งหมด</option>
                        <option value="rent" <?= $payment_type_filter === 'rent' ? 'selected' : '' ?>>ค่าเช่า</option>
                        <option value="utilities" <?= $payment_type_filter === 'utilities' ? 'selected' : '' ?>>ค่าสาธารณูปโภค</option>
                        <option value="deposit" <?= $payment_type_filter === 'deposit' ? 'selected' : '' ?>>เงินมัดจำ</option>
                        <option value="other" <?= $payment_type_filter === 'other' ? 'selected' : '' ?>>อื่นๆ</option>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">เดือน</label>
                    <input type="month" name="month" class="form-control" 
                           value="<?= htmlspecialchars($month_filter) ?>">
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">&nbsp;</label>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> ค้นหา
                        </button>
                        <a href="index.php" class="btn btn-secondary">
                            <i class="fas fa-undo"></i> รีเซ็ต
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- รายการการชำระเงิน -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">📋 รายการการชำระเงิน</h5>
            <span class="badge bg-info">ทั้งหมด <?= number_format($totalCount) ?> รายการ</span>
        </div>
        <div class="card-body p-0">
            <?php if (empty($payments)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-credit-card fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">ไม่พบข้อมูลการชำระเงิน</h5>
                    <p class="text-muted">ลองเปลี่ยนเงื่อนไขการค้นหาหรือ <a href="add.php">เพิ่มการชำระเงินใหม่</a></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>เลขที่ใบเสร็จ</th>
                                <th>ผู้เช่า</th>
                                <th>ห้อง</th>
                                <th>ประเภท</th>
                                <th class="text-end">จำนวนเงิน</th>
                                <th>วันที่ชำระ</th>
                                <th class="text-center">สถานะ</th>
                                <th class="text-center">การจัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($payment['receipt_number']) ?></strong>
                                        <?php if ($payment['payment_method']): ?>
                                            <br><small class="text-muted"><?= htmlspecialchars($payment['payment_method']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($payment['tenant_name'] ?? 'ไม่ระบุ') ?></strong>
                                        <?php if ($payment['tenant_phone']): ?>
                                            <br><small class="text-muted"><?= htmlspecialchars($payment['tenant_phone']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($payment['room_number']): ?>
                                            <span class="badge bg-info">ห้อง <?= htmlspecialchars($payment['room_number']) ?></span>
                                            <br><small class="text-muted"><?= htmlspecialchars($payment['room_type'] ?? '') ?></small>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $typeLabels = [
                                            'rent' => 'ค่าเช่า',
                                            'utilities' => 'ค่าสาธารณูปโภค',
                                            'deposit' => 'เงินมัดจำ',
                                            'other' => 'อื่นๆ'
                                        ];
                                        $typeColors = [
                                            'rent' => 'primary',
                                            'utilities' => 'warning',
                                            'deposit' => 'success',
                                            'other' => 'secondary'
                                        ];
                                        $typeLabel = $typeLabels[$payment['payment_type']] ?? $payment['payment_type'];
                                        $typeColor = $typeColors[$payment['payment_type']] ?? 'secondary';
                                        ?>
                                        <span class="badge bg-<?= $typeColor ?>"><?= $typeLabel ?></span>
                                    </td>
                                    <td class="text-end">
                                        <strong class="text-success">฿<?= number_format($payment['amount'], 2) ?></strong>
                                    </td>
                                    <td>
                                        <?= date('d/m/Y', strtotime($payment['payment_date'])) ?>
                                        <br><small class="text-muted"><?= date('H:i', strtotime($payment['created_at'])) ?></small>
                                    </td>
                                    <td class="text-center">
                                        <?php
                                        $statusLabels = [
                                            'completed' => 'สำเร็จ',
                                            'pending' => 'รอดำเนินการ',
                                            'cancelled' => 'ยกเลิก'
                                        ];
                                        $statusColors = [
                                            'completed' => 'success',
                                            'pending' => 'warning',
                                            'cancelled' => 'danger'
                                        ];
                                        $statusLabel = $statusLabels[$payment['status']] ?? $payment['status'];
                                        $statusColor = $statusColors[$payment['status']] ?? 'secondary';
                                        ?>
                                        <span class="badge bg-<?= $statusColor ?>"><?= $statusLabel ?></span>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group" role="group">
                                            <a href="view.php?id=<?= $payment['id'] ?>" 
                                               class="btn btn-sm btn-outline-info" title="ดูรายละเอียด">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="edit.php?id=<?= $payment['id'] ?>" 
                                               class="btn btn-sm btn-outline-primary" title="แก้ไข">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <?php if ($payment['status'] === 'completed'): ?>
                                                <a href="receipt.php?id=<?= $payment['id'] ?>" 
                                                   class="btn btn-sm btn-outline-success" title="พิมพ์ใบเสร็จ" target="_blank">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-sm btn-outline-danger" 
                                                    onclick="confirmDelete(<?= $payment['id'] ?>, '<?= htmlspecialchars($payment['receipt_number']) ?>')" 
                                                    title="ลบ">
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
                <?php if ($totalPages > 1): ?>
                    <div class="card-footer">
                        <nav aria-label="Payment pagination">
                            <ul class="pagination justify-content-center mb-0">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                                            <i class="fas fa-chevron-left"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>">
                                            <?= $i ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($page < $totalPages): ?>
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

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">ยืนยันการลบ</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>คุณต้องการลบการชำระเงิน <strong id="deletePaymentInfo"></strong> หรือไม่?</p>
                <p class="text-danger"><i class="fas fa-exclamation-triangle"></i> การดำเนินการนี้ไม่สามารถยกเลิกได้</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="payment_id" id="deletePaymentId">
                    <button type="submit" name="delete_payment" class="btn btn-danger">
                        <i class="fas fa-trash"></i> ลบ
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
.payments-management {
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
    border-radius: 15px;
    padding: 20px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    gap: 15px;
    border-left: 4px solid;
    height: 100%;
}

.stat-card.completed {
    border-left-color: #28a745;
}

.stat-card.pending {
    border-left-color: #ffc107;
}

.stat-card.cancelled {
    border-left-color: #dc3545;
}

.stat-card.total {
    border-left-color: #007bff;
}

.stat-icon {
    font-size: 2rem;
    opacity: 0.8;
}

.stat-card.completed .stat-icon {
    color: #28a745;
}

.stat-card.pending .stat-icon {
    color: #ffc107;
}

.stat-card.cancelled .stat-icon {
    color: #dc3545;
}

.stat-card.total .stat-icon {
    color: #007bff;
}

.stat-number {
    font-size: 1.5rem;
    font-weight: 700;
    color: #2c3e50;
}

.stat-label {
    color: #6c757d;
    font-weight: 500;
    margin-bottom: 2px;
}

.stat-detail {
    font-size: 0.85rem;
    color: #6c757d;
}

.card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    margin-bottom: 20px;
}

.card-header {
    background: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
    border-radius: 15px 15px 0 0 !important;
}

.table th {
    border-top: none;
    font-weight: 600;
    color: #495057;
    white-space: nowrap;
}

.btn {
    border-radius: 8px;
    font-weight: 500;
}

.btn-group .btn {
    border-radius: 6px;
}

.alert {
    border-radius: 10px;
    border: none;
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
    }
    
    .stat-card {
        margin-bottom: 15px;
    }
    
    .table-responsive {
        font-size: 0.9rem;
    }
}
</style>

<script>
function confirmDelete(paymentId, receiptNumber) {
    document.getElementById('deletePaymentId').value = paymentId;
    document.getElementById('deletePaymentInfo').textContent = receiptNumber;
    
    const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
    modal.show();
}

// Auto-hide alerts
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        }, 5000);
    });
});
</script>

<?php include '../../includes/footer.php'; ?>