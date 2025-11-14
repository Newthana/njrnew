<?php
/**
 * Admin - จัดการบิลและค่าใช้จ่าย
 * Bills Management System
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
$month_filter = $_GET['month'] ?? '';
$year_filter = $_GET['year'] ?? date('Y');
$tenant_filter = $_GET['tenant_id'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// สร้าง WHERE clause
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(t.first_name LIKE ? OR t.last_name LIKE ? OR r.room_number LIKE ?)";
    $search_param = "%{$search}%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}

if (!empty($status_filter)) {
    $where_conditions[] = "b.status = ?";
    $params[] = $status_filter;
}

if (!empty($month_filter)) {
    $where_conditions[] = "b.bill_month = ?";
    $params[] = $month_filter;
}

if (!empty($year_filter)) {
    $where_conditions[] = "b.bill_year = ?";
    $params[] = $year_filter;
}

if (!empty($tenant_filter)) {
    $where_conditions[] = "b.tenant_id = ?";
    $params[] = $tenant_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// ดึงข้อมูลบิล
$bills_query = "
    SELECT b.*, 
           t.first_name, t.last_name, t.phone,
           r.room_number, r.room_type,
           b.water_amount, b.electric_amount, b.other_charges,
           DATE_FORMAT(b.due_date, '%d/%m/%Y') as formatted_due_date,
           DATEDIFF(CURDATE(), b.due_date) as days_overdue
    FROM bills b
    LEFT JOIN tenants t ON b.tenant_id = t.id
    LEFT JOIN rooms r ON b.room_id = r.id
    {$where_clause}
    ORDER BY b.created_at DESC, b.due_date DESC
    LIMIT {$limit} OFFSET {$offset}
";

$bills = $db->select($bills_query, $params);

// นับจำนวนทั้งหมดสำหรับ pagination
$count_query = "
    SELECT COUNT(*) as total
    FROM bills b
    LEFT JOIN tenants t ON b.tenant_id = t.id
    LEFT JOIN rooms r ON b.room_id = r.id
    {$where_clause}
";
$total_count = $db->selectOne($count_query, $params)['total'] ?? 0;
$total_pages = ceil($total_count / $limit);

// สถิติบิล
$stats = $db->selectOne("
    SELECT 
        COUNT(*) as total_bills,
        SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_bills,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_bills,
        SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) as overdue_bills,
        SUM(CASE WHEN status = 'paid' THEN total_amount ELSE 0 END) as total_paid,
        SUM(CASE WHEN status IN ('pending', 'overdue') THEN total_amount ELSE 0 END) as total_outstanding
    FROM bills
    WHERE bill_year = ?
", [$year_filter]);

// ดึงรายการผู้เช่าสำหรับ dropdown
$tenants = $db->select(
    "SELECT t.id, t.first_name, t.last_name, r.room_number 
     FROM tenants t 
     LEFT JOIN rooms r ON t.room_id = r.id 
     WHERE t.status = 'active' 
     ORDER BY r.room_number"
);

$pageTitle = 'จัดการบิลและค่าใช้จ่าย';
include '../../includes/header.php';
?>

<div class="bills-management">
    <!-- Header -->
    <div class="page-header">
        <div class="header-content">
            <h1>💰 จัดการบิลและค่าใช้จ่าย</h1>
            <p>จัดการใบแจ้งหนี้และการชำระเงิน</p>
        </div>
        <div class="header-actions">
            <a href="generate.php" class="btn btn-primary">
                <i class="icon">📄</i> สร้างบิลใหม่
            </a>
            <a href="bulk_generate.php" class="btn btn-success">
                <i class="icon">📋</i> สร้างบิลรายเดือน
            </a>
        </div>
    </div>

    <!-- Statistics -->
    <div class="stats-section">
        <div class="stats-grid">
            <div class="stat-card total">
                <div class="stat-icon">📊</div>
                <div class="stat-content">
                    <div class="stat-number"><?= number_format($stats['total_bills'] ?? 0) ?></div>
                    <div class="stat-label">บิลทั้งหมด</div>
                </div>
            </div>
            
            <div class="stat-card paid">
                <div class="stat-icon">✅</div>
                <div class="stat-content">
                    <div class="stat-number"><?= number_format($stats['paid_bills'] ?? 0) ?></div>
                    <div class="stat-label">ชำระแล้ว</div>
                    <div class="stat-amount">฿<?= number_format($stats['total_paid'] ?? 0) ?></div>
                </div>
            </div>
            
            <div class="stat-card pending">
                <div class="stat-icon">⏳</div>
                <div class="stat-content">
                    <div class="stat-number"><?= number_format($stats['pending_bills'] ?? 0) ?></div>
                    <div class="stat-label">รอชำระ</div>
                </div>
            </div>
            
            <div class="stat-card overdue">
                <div class="stat-icon">⚠️</div>
                <div class="stat-content">
                    <div class="stat-number"><?= number_format($stats['overdue_bills'] ?? 0) ?></div>
                    <div class="stat-label">เกินกำหนด</div>
                    <div class="stat-amount">฿<?= number_format($stats['total_outstanding'] ?? 0) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="filters-section">
        <form method="GET" class="filters-form">
            <div class="filter-group">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                       placeholder="ค้นหาชื่อผู้เช่า, ห้อง..." class="form-control">
            </div>
            
            <div class="filter-group">
                <select name="status" class="form-control">
                    <option value="">สถานะทั้งหมด</option>
                    <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>รอชำระ</option>
                    <option value="paid" <?= $status_filter === 'paid' ? 'selected' : '' ?>>ชำระแล้ว</option>
                    <option value="overdue" <?= $status_filter === 'overdue' ? 'selected' : '' ?>>เกินกำหนด</option>
                    <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>ยกเลิก</option>
                </select>
            </div>
            
            <div class="filter-group">
                <select name="month" class="form-control">
                    <option value="">เดือนทั้งหมด</option>
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m ?>" <?= $month_filter == $m ? 'selected' : '' ?>>
                            <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            
            <div class="filter-group">
                <select name="year" class="form-control">
                    <?php for ($y = date('Y'); $y >= date('Y') - 3; $y--): ?>
                        <option value="<?= $y ?>" <?= $year_filter == $y ? 'selected' : '' ?>>
                            <?= $y + 543 ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            
            <div class="filter-group">
                <select name="tenant_id" class="form-control">
                    <option value="">ผู้เช่าทั้งหมด</option>
                    <?php foreach ($tenants as $tenant): ?>
                        <option value="<?= $tenant['id'] ?>" 
                                <?= $tenant_filter == $tenant['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?>
                            <?= $tenant['room_number'] ? ' (ห้อง ' . $tenant['room_number'] . ')' : '' ?>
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

    <!-- Bills Table -->
    <div class="table-container">
        <?php if (empty($bills)): ?>
            <div class="empty-state">
                <div class="empty-icon">💰</div>
                <h3>ไม่พบข้อมูลบิล</h3>
                <p>ยังไม่มีบิลในระบบ หรือไม่พบผลลัพธ์ที่ตรงกับการค้นหา</p>
                <a href="generate.php" class="btn btn-primary">สร้างบิลใหม่</a>
            </div>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>บิล</th>
                        <th>ผู้เช่า</th>
                        <th>ห้อง</th>
                        <th>จำนวนเงิน</th>
                        <th>กำหนดชำระ</th>
                        <th>สถานะ</th>
                        <th>การดำเนินการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bills as $bill): ?>
                        <tr class="<?= $bill['status'] === 'overdue' ? 'row-overdue' : '' ?>">
                            <td>
                                <div class="bill-info">
                                    <h4>บิล #<?= str_pad($bill['id'], 6, '0', STR_PAD_LEFT) ?></h4>
                                    <small>
                                        <?= date('F', mktime(0, 0, 0, $bill['bill_month'], 1)) ?> 
                                        <?= $bill['bill_year'] + 543 ?>
                                    </small>
                                </div>
                            </td>
                            <td>
                                <div class="tenant-info">
                                    <strong><?= htmlspecialchars(($bill['first_name'] ?? '') . ' ' . ($bill['last_name'] ?? '')) ?></strong>
                                        <small>📞 <?= htmlspecialchars($bill['phone'] ?? '-') ?></small>
                                </div>
                            </td>
                            <td>
                                <div class="room-info">
                                    <strong>ห้อง <?= htmlspecialchars($bill['room_number'] ?? '-') ?></strong>
                                        <small><?= htmlspecialchars($bill['room_type'] ?? '-') ?></small>
                                </div>
                            </td>
                            <td>
                                <div class="amount-info">
                                    <div class="total-amount">฿<?= number_format($bill['total_amount']) ?></div>
                                    <?php if ($bill['rent_amount'] > 0): ?>
                                        <small>ค่าเช่า: ฿<?= number_format($bill['rent_amount']) ?></small>
                                    <?php endif; ?>
                                    <?php if (($bill['water_amount'] + $bill['electric_amount']) > 0): ?>
                                        <small>ค่าสาธารณูปโภค: ฿<?= number_format($bill['water_amount'] + $bill['electric_amount']) ?></small>
                                    <?php endif; ?>
                                    <?php if ($bill['other_charges'] > 0): ?>
                                        <small>อื่นๆ: ฿<?= number_format($bill['other_charges']) ?></small>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="due-date-info">
                                    <div><?= $bill['formatted_due_date'] ?></div>
                                    <?php if ($bill['status'] === 'overdue' && $bill['days_overdue'] > 0): ?>
                                        <small class="text-danger">เกิน <?= $bill['days_overdue'] ?> วัน</small>
                                    <?php elseif ($bill['status'] === 'pending'): ?>
                                        <?php 
                                        $days_left = -$bill['days_overdue'];
                                        if ($days_left > 0): 
                                        ?>
                                            <small class="text-info">เหลือ <?= $days_left ?> วัน</small>
                                        <?php elseif ($days_left === 0): ?>
                                            <small class="text-warning">ครบกำหนดวันนี้</small>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge status-<?= $bill['status'] ?>">
                                    <?php
                                    $status_text = [
                                        'pending' => 'รอชำระ',
                                        'paid' => 'ชำระแล้ว',
                                        'overdue' => 'เกินกำหนด',
                                        'cancelled' => 'ยกเลิก'
                                    ];
                                    echo $status_text[$bill['status']] ?? $bill['status'];
                                    ?>
                                </span>
                                <?php if ($bill['status'] === 'paid'): ?>
                                    <small class="paid-date">ชำระแล้ว</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="view.php?id=<?= $bill['id'] ?>" class="btn btn-sm btn-info" title="ดูรายละเอียด">
                                        👁️
                                    </a>
                                    
                                    <?php if ($bill['status'] === 'pending' || $bill['status'] === 'overdue'): ?>
                                       
                                        <a href="edit.php?id=<?= $bill['id'] ?>" class="btn btn-sm btn-warning" title="แก้ไข">
                                            ✏️
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($bill['status'] !== 'paid'): ?>
                                        <button onclick="cancelBill(<?= $bill['id'] ?>)" class="btn btn-sm btn-danger" title="ยกเลิก">
                                            ❌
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

<!-- Payment Modal -->
<div id="paymentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>บันทึกการชำระเงิน</h3>
            <span class="close">&times;</span>
        </div>
        <div class="modal-body">
            <form id="paymentForm" method="POST" action="mark_paid.php">
                <input type="hidden" id="paymentBillId" name="bill_id">
                
                <div class="form-group">
                    <label for="paidDate">วันที่ชำระ:</label>
                    <input type="date" id="paidDate" name="paid_date" class="form-control" 
                           value="<?= date('Y-m-d') ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="paidAmount">จำนวนเงินที่รับ:</label>
                    <input type="number" id="paidAmount" name="paid_amount" class="form-control" 
                           step="0.01" min="0" required>
                </div>
                
                <div class="form-group">
                    <label for="paymentMethod">วิธีการชำระ:</label>
                    <select id="paymentMethod" name="payment_method" class="form-control" required>
                        <option value="cash">เงินสด</option>
                        <option value="transfer">โอนเงิน</option>
                        <option value="check">เช็ค</option>
                        <option value="other">อื่นๆ</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="paymentNote">หมายเหตุ:</label>
                    <textarea id="paymentNote" name="note" class="form-control" rows="3" 
                              placeholder="ระบุรายละเอียดเพิ่มเติม..."></textarea>
                </div>
            </form>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closePaymentModal()">ยกเลิก</button>
            <button type="submit" form="paymentForm" class="btn btn-success">บันทึกการชำระ</button>
        </div>
    </div>
</div>

<style>
.bills-management {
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
    background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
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

.header-actions {
    display: flex;
    gap: 10px;
}

.stats-section {
    margin-bottom: 30px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    gap: 15px;
}

.stat-icon {
    font-size: 2.5rem;
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background-color: #f8f9fa;
}

.stat-card.total .stat-icon { background-color: #e3f2fd; }
.stat-card.paid .stat-icon { background-color: #e8f5e8; }
.stat-card.pending .stat-icon { background-color: #fff3e0; }
.stat-card.overdue .stat-icon { background-color: #ffebee; }

.stat-content {
    flex: 1;
}

.stat-number {
    font-size: 1.8rem;
    font-weight: bold;
    color: #2c3e50;
    line-height: 1;
}

.stat-label {
    color: #6c757d;
    font-size: 0.9rem;
    margin-top: 2px;
}

.stat-amount {
    color: #28a745;
    font-weight: 600;
    font-size: 0.9rem;
    margin-top: 2px;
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
    min-width: 150px;
}

.filter-actions {
    display: flex;
    gap: 10px;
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

.row-overdue {
    background-color: #fff5f5 !important;
}

.row-overdue:hover {
    background-color: #ffebee !important;
}

.bill-info h4 {
    margin: 0 0 5px 0;
    color: #2c3e50;
    font-size: 1rem;
}

.bill-info small {
    color: #6c757d;
    font-size: 0.85rem;
}

.tenant-info strong {
    color: #2c3e50;
    display: block;
    margin-bottom: 3px;
}

.tenant-info small {
    color: #6c757d;
    font-size: 0.85rem;
}

.room-info strong {
    color: #2c3e50;
    display: block;
    margin-bottom: 3px;
}

.room-info small {
    color: #6c757d;
    font-size: 0.85rem;
}

.amount-info {
    text-align: right;
}

.total-amount {
    font-size: 1.1rem;
    font-weight: bold;
    color: #2c3e50;
    margin-bottom: 5px;
}

.amount-info small {
    display: block;
    color: #6c757d;
    font-size: 0.8rem;
    margin-bottom: 2px;
}

.due-date-info {
    text-align: center;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 500;
    text-transform: uppercase;
    display: inline-block;
    margin-bottom: 3px;
}

.status-pending {
    background-color: #fff3cd;
    color: #856404;
}

.status-paid {
    background-color: #d4edda;
    color: #155724;
}

.status-overdue {
    background-color: #f8d7da;
    color: #721c24;
}

.status-cancelled {
    background-color: #e2e3e5;
    color: #383d41;
}

.paid-date {
    display: block;
    color: #28a745;
    font-size: 0.8rem;
}

.action-buttons {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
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

.btn-success {
    background-color: #28a745;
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

.text-danger {
    color: #dc3545;
}

.text-warning {
    color: #ffc107;
}

.text-info {
    color: #17a2b8;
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
    
    .header-actions {
        flex-direction: column;
        width: 100%;
    }
    
    .stats-grid {
        grid-template-columns: 1fr;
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
function markAsPaid(billId) {
    // ดึงข้อมูลบิลเพื่อแสดงจำนวนเงิน
    const row = event.target.closest('tr');
    const amountText = row.querySelector('.total-amount').textContent;
    const amount = amountText.replace(/[^0-9.]/g, '');
    
    document.getElementById('paymentBillId').value = billId;
    document.getElementById('paidAmount').value = amount;
    document.getElementById('paymentModal').style.display = 'block';
}

function closePaymentModal() {
    document.getElementById('paymentModal').style.display = 'none';
}

function cancelBill(billId) {
    if (confirm('คุณต้องการยกเลิกบิลนี้หรือไม่?')) {
        window.location.href = `cancel_bill.php?id=${billId}`;
    }
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('paymentModal');
    if (event.target === modal) {
        modal.style.display = 'none';
    }
}

// Close modal with ESC key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closePaymentModal();
    }
});
</script>

<?php include '../../includes/footer.php'; ?>