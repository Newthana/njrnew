<?php
/**
 * Admin - จัดการผู้เช่า
 * Tenant Management System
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

// จัดการการค้นหาและกรอง
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$room_filter = $_GET['room'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// สร้าง WHERE clause
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(t.first_name LIKE ? OR t.last_name LIKE ? OR t.phone LIKE ? OR t.email LIKE ?)";
    $search_param = "%{$search}%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

if (!empty($status_filter)) {
    $where_conditions[] = "t.status = ?";
    $params[] = $status_filter;
}

if (!empty($room_filter)) {
    $where_conditions[] = "r.room_number = ?";
    $params[] = $room_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// ดึงข้อมูลผู้เช่า
$tenants_query = "
    SELECT t.*, r.room_number, r.room_type, r.monthly_rent,
           DATE_FORMAT(t.move_in_date, '%d/%m/%Y') as formatted_move_in,
           DATE_FORMAT(t.contract_end_date, '%d/%m/%Y') as formatted_contract_end,
           DATEDIFF(t.contract_end_date, CURDATE()) as days_until_contract_end
    FROM tenants t
    LEFT JOIN rooms r ON t.room_id = r.id
    {$where_clause}
    ORDER BY t.created_at DESC
    LIMIT {$limit} OFFSET {$offset}
";

$tenants = $db->select($tenants_query, $params);

// นับจำนวนทั้งหมดสำหรับ pagination
$count_query = "
    SELECT COUNT(*) as total
    FROM tenants t
    LEFT JOIN rooms r ON t.room_id = r.id
    {$where_clause}
";
$total_count = $db->selectOne($count_query, $params)['total'] ?? 0;
$total_pages = ceil($total_count / $limit);

// ดึงรายการห้องสำหรับ dropdown
$available_rooms = $db->select(
    "SELECT room_number FROM rooms ORDER BY CAST(room_number AS UNSIGNED)"
);

$pageTitle = 'จัดการผู้เช่า';
include '../../includes/header.php';
?>

<div class="tenant-management">
    <!-- Header -->
    <div class="page-header">
        <div class="header-content">
            <h1>👥 จัดการผู้เช่า</h1>
            <p>จัดการข้อมูลผู้เช่าและสัญญาเช่า</p>
        </div>
        <div class="header-actions">
            <a href="add.php" class="btn btn-primary">
                <i class="icon">➕</i> เพิ่มผู้เช่าใหม่
            </a>
        </div>
    </div>

    <!-- Filters -->
    <div class="filters-section">
        <form method="GET" class="filters-form">
            <div class="filter-group">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                       placeholder="ค้นหาชื่อ, เบอร์โทร, อีเมล..." class="form-control">
            </div>
            
            <div class="filter-group">
                <select name="status" class="form-control">
                    <option value="">สถานะทั้งหมด</option>
                    <option value="active" <?= $status_filter === 'active' ? 'selected' : '' ?>>อยู่อาศัย</option>
                    <option value="inactive" <?= $status_filter === 'inactive' ? 'selected' : '' ?>>ย้ายออก</option>
                    <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>รอเข้าพัก</option>
                </select>
            </div>
            
            <div class="filter-group">
                <select name="room" class="form-control">
                    <option value="">ห้องทั้งหมด</option>
                    <?php foreach ($available_rooms as $room): ?>
                        <option value="<?= htmlspecialchars($room['room_number']) ?>" 
                                <?= $room_filter === $room['room_number'] ? 'selected' : '' ?>>
                            ห้อง <?= htmlspecialchars($room['room_number']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary">🔍 ค้นหา</button>
                <a href="?" class="btn btn-outline">🔄 รีเซ็ต</a>
            </div>
        </form>
    </div>

    <!-- Statistics -->
    <div class="stats-summary">
        <div class="stat-item">
            <span class="stat-number"><?= number_format($total_count) ?></span>
            <span class="stat-label">ผู้เช่าทั้งหมด</span>
        </div>
    </div>

    <!-- Tenants Table -->
    <div class="table-container">
        <?php if (empty($tenants)): ?>
            <div class="empty-state">
                <div class="empty-icon">👥</div>
                <h3>ไม่พบข้อมูลผู้เช่า</h3>
                <p>ยังไม่มีผู้เช่าในระบบ หรือไม่พบผลลัพธ์ที่ตรงกับการค้นหา</p>
                <a href="add.php" class="btn btn-primary">เพิ่มผู้เช่าใหม่</a>
            </div>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ผู้เช่า</th>
                        <th>ห้อง</th>
                        <th>ติดต่อ</th>
                        <th>สัญญา</th>
                        <th>สถานะ</th>
                        <th>การดำเนินการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tenants as $tenant): ?>
                        <tr>
                            <td>
                                <div class="tenant-info">
                                    <h4><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></h4>
                                    <small>ID: <?= htmlspecialchars($tenant['id_card']) ?></small>
                                </div>
                            </td>
                            <td>
                                <?php if ($tenant['room_number']): ?>
                                    <div class="room-info">
                                        <strong>ห้อง <?= htmlspecialchars($tenant['room_number']) ?></strong>
                                        <small><?= htmlspecialchars($tenant['room_type']) ?></small>
                                        <small>฿<?= number_format($tenant['monthly_rent']) ?>/เดือน</small>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">ไม่ได้กำหนดห้อง</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="contact-info">
                                    <div>📞 <?= htmlspecialchars($tenant['phone']) ?></div>
                                    <?php if ($tenant['email']): ?>
                                        <div>📧 <?= htmlspecialchars($tenant['email']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="contract-info">
                                    <div>เข้าพัก: <?= $tenant['formatted_move_in'] ?></div>
                                    <div>สิ้นสุด: <?= $tenant['formatted_contract_end'] ?></div>
                                    <?php if ($tenant['days_until_contract_end'] !== null): ?>
                                        <?php if ($tenant['days_until_contract_end'] < 0): ?>
                                            <small class="text-danger">หมดอายุแล้ว <?= abs($tenant['days_until_contract_end']) ?> วัน</small>
                                        <?php elseif ($tenant['days_until_contract_end'] <= 30): ?>
                                            <small class="text-warning">เหลือ <?= $tenant['days_until_contract_end'] ?> วัน</small>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge status-<?= $tenant['status'] ?>">
                                    <?php
                                    $status_text = [
                                        'active' => 'อยู่อาศัย',
                                        'inactive' => 'ย้ายออก',
                                        'pending' => 'รอเข้าพัก'
                                    ];
                                    echo $status_text[$tenant['status']] ?? $tenant['status'];
                                    ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="view.php?id=<?= $tenant['id'] ?>" class="btn btn-sm btn-info" title="ดูรายละเอียด">
                                        👁️
                                    </a>
                                    <a href="edit.php?id=<?= $tenant['id'] ?>" class="btn btn-sm btn-warning" title="แก้ไข">
                                        ✏️
                                    </a>
                                    <a href="../bills/?tenant_id=<?= $tenant['id'] ?>" class="btn btn-sm btn-success" title="ดูบิล">
                                        💰
                                    </a>
                                    <?php if ($tenant['status'] === 'active'): ?>
                                        <button onclick="moveOutTenant(<?= $tenant['id'] ?>)" class="btn btn-sm btn-danger" title="ย้ายออก">
                                            🚪
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
        <div class="pagination-container">
            <?= createPagination($page, $total_pages, $_GET) ?>
        </div>
    <?php endif; ?>
</div>

<!-- Move Out Modal -->
<div id="moveOutModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>ยืนยันการย้ายออก</h3>
            <span class="close">&times;</span>
        </div>
        <div class="modal-body">
            <p>คุณต้องการให้ผู้เช่ารายนี้ย้ายออกหรือไม่?</p>
            <p><strong>หมายเหตุ:</strong> การดำเนินการนี้จะเปลี่ยนสถานะเป็น "ย้ายออก" และปล่อยห้องให้ว่าง</p>
            
            <form id="moveOutForm" method="POST" action="move_out.php">
                <input type="hidden" id="moveOutTenantId" name="tenant_id">
                
                <div class="form-group">
                    <label for="moveOutDate">วันที่ย้ายออก:</label>
                    <input type="date" id="moveOutDate" name="move_out_date" class="form-control" 
                           value="<?= date('Y-m-d') ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="moveOutReason">เหตุผล (ไม่บังคับ):</label>
                    <textarea id="moveOutReason" name="reason" class="form-control" rows="3" 
                              placeholder="ระบุเหตุผลการย้ายออก..."></textarea>
                </div>
            </form>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal()">ยกเลิก</button>
            <button type="submit" form="moveOutForm" class="btn btn-danger">ยืนยันย้ายออก</button>
        </div>
    </div>
</div>

<style>
.tenant-management {
    padding: 20px;
    max-width: 1400px;
    margin: 0 auto;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    padding: 20px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 12px;
    color: white;
}

.header-content h1 {
    margin: 0 0 5px 0;
    font-size: 2rem;
}

.header-content p {
    margin: 0;
    opacity: 0.9;
}

.filters-section {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    margin-bottom: 20px;
}

.filters-form {
    display: flex;
    gap: 15px;
    align-items: end;
    flex-wrap: wrap;
}

.filter-group {
    flex: 1;
    min-width: 200px;
}

.filter-actions {
    display: flex;
    gap: 10px;
}

.stats-summary {
    display: flex;
    gap: 20px;
    margin-bottom: 20px;
}

.stat-item {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    text-align: center;
}

.stat-number {
    display: block;
    font-size: 2rem;
    font-weight: bold;
    color: #2c3e50;
}

.stat-label {
    color: #7f8c8d;
    font-size: 0.9rem;
}

.table-container {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    overflow: hidden;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
}

.data-table th {
    background-color: #f8f9fa;
    padding: 15px;
    text-align: left;
    font-weight: 600;
    color: #2c3e50;
    border-bottom: 2px solid #dee2e6;
}

.data-table td {
    padding: 15px;
    border-bottom: 1px solid #dee2e6;
    vertical-align: top;
}

.data-table tr:hover {
    background-color: #f8f9fa;
}

.tenant-info h4 {
    margin: 0 0 5px 0;
    color: #2c3e50;
}

.tenant-info small {
    color: #6c757d;
    font-size: 0.85rem;
}

.room-info {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.room-info strong {
    color: #2c3e50;
}

.room-info small {
    color: #6c757d;
    font-size: 0.85rem;
}

.contact-info {
    display: flex;
    flex-direction: column;
    gap: 5px;
    font-size: 0.9rem;
}

.contract-info {
    display: flex;
    flex-direction: column;
    gap: 3px;
    font-size: 0.9rem;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 500;
    text-transform: uppercase;
}

.status-active {
    background-color: #d4edda;
    color: #155724;
}

.status-inactive {
    background-color: #f8d7da;
    color: #721c24;
}

.status-pending {
    background-color: #fff3cd;
    color: #856404;
}

.action-buttons {
    display: flex;
    gap: 5px;
}

.btn {
    padding: 8px 16px;
    border: none;
    border-radius: 6px;
    text-decoration: none;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.btn-primary {
    background-color: #007bff;
    color: white;
}

.btn-secondary {
    background-color: #6c757d;
    color: white;
}

.btn-outline {
    background-color: transparent;
    color: #6c757d;
    border: 1px solid #6c757d;
}

.btn-sm {
    padding: 6px 10px;
    font-size: 0.8rem;
}

.btn-info {
    background-color: #17a2b8;
    color: white;
}

.btn-warning {
    background-color: #ffc107;
    color: #212529;
}

.btn-success {
    background-color: #28a745;
    color: white;
}

.btn-danger {
    background-color: #dc3545;
    color: white;
}

.btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    text-decoration: none;
    color: inherit;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.empty-icon {
    font-size: 4rem;
    margin-bottom: 20px;
}

.empty-state h3 {
    margin-bottom: 10px;
    color: #495057;
}

.text-muted {
    color: #6c757d;
}

.text-danger {
    color: #dc3545;
}

.text-warning {
    color: #ffc107;
}

/* Modal Styles */
.modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.5);
}

.modal-content {
    background-color: white;
    margin: 5% auto;
    border-radius: 12px;
    width: 90%;
    max-width: 500px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.3);
}

.modal-header {
    padding: 20px;
    border-bottom: 1px solid #dee2e6;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.modal-header h3 {
    margin: 0;
    color: #2c3e50;
}

.close {
    font-size: 1.5rem;
    cursor: pointer;
    color: #adb5bd;
}

.close:hover {
    color: #495057;
}

.modal-body {
    padding: 20px;
}

.modal-footer {
    padding: 20px;
    border-top: 1px solid #dee2e6;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    display: block;
    margin-bottom: 5px;
    font-weight: 500;
    color: #2c3e50;
}

.form-control {
    width: 100%;
    padding: 10px;
    border: 1px solid #ced4da;
    border-radius: 6px;
    font-size: 0.9rem;
}

.form-control:focus {
    outline: none;
    border-color: #007bff;
    box-shadow: 0 0 0 2px rgba(0,123,255,0.25);
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        text-align: center;
        gap: 15px;
    }
    
    .filters-form {
        flex-direction: column;
    }
    
    .filter-group {
        min-width: auto;
    }
    
    .data-table {
        font-size: 0.85rem;
    }
    
    .data-table th,
    .data-table td {
        padding: 10px 8px;
    }
    
    .action-buttons {
        flex-direction: column;
    }
}
</style>

<script>
function moveOutTenant(tenantId) {
    document.getElementById('moveOutTenantId').value = tenantId;
    document.getElementById('moveOutModal').style.display = 'block';
}

function closeModal() {
    document.getElementById('moveOutModal').style.display = 'none';
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('moveOutModal');
    if (event.target === modal) {
        modal.style.display = 'none';
    }
}

// Close modal with ESC key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeModal();
    }
});
</script>

<?php include '../../includes/footer.php'; ?>