<?php
/**
 * Monthly Summary Report
 * รายงานสรุปรายเดือน
 */

// กำหนดค่าคงที่สำหรับระบบ
define('SYSTEM_ACCESS', true);

require_once '../../config/database.php';
require_once '../../includes/auth.php';

// ตรวจสอบสิทธิ์การเข้าถึง
if (!isLoggedIn()) {
    header('Location: ../../login.php');
    exit;
}

if (!isStaff()) {
    header('Location: ../../index.php');
    exit;
}

$db = new Database();

// รับค่าจากฟอร์ม
$month = $_GET['month'] ?? date('Y-m');
$export = $_GET['export'] ?? '';

// ดึงข้อมูลสรุปรายเดือน
$monthly_data = $db->select(
    "SELECT 
        r.room_number,
        r.room_type,
        r.monthly_rent,
        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
        mr.electric_usage,
        mr.water_usage,
        mr.reading_date,
        p.amount as payment_amount,
        p.payment_date,
        p.status as payment_status
     FROM rooms r
     LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
     LEFT JOIN meter_readings mr ON r.id = mr.room_id AND mr.reading_month = ?
     LEFT JOIN payments p ON r.id = p.room_id AND DATE_FORMAT(p.payment_date, '%Y-%m') = ?
     ORDER BY r.room_number ASC",
    [$month, $month]
);

// คำนวณสถิติ
$total_rooms = count($monthly_data);
$occupied_rooms = count(array_filter($monthly_data, function($room) {
    return !empty($room['tenant_name']);
}));
$total_rent = array_sum(array_column($monthly_data, 'monthly_rent'));
$total_payments = array_sum(array_filter(array_column($monthly_data, 'payment_amount')));
$total_electric = array_sum(array_filter(array_column($monthly_data, 'electric_usage')));
$total_water = array_sum(array_filter(array_column($monthly_data, 'water_usage')));

// ถ้าเป็นการ export
if ($export === 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="monthly_summary_' . $month . '.xls"');
    
    echo "<table border='1'>";
    echo "<tr>";
    echo "<th>ห้อง</th>";
    echo "<th>ประเภท</th>";
    echo "<th>ผู้เช่า</th>";
    echo "<th>ค่าเช่า</th>";
    echo "<th>ไฟฟ้า (หน่วย)</th>";
    echo "<th>น้ำ (หน่วย)</th>";
    echo "<th>ยอดชำระ</th>";
    echo "<th>วันที่ชำระ</th>";
    echo "<th>สถานะ</th>";
    echo "</tr>";
    
    foreach ($monthly_data as $room) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($room['room_number']) . "</td>";
        echo "<td>" . htmlspecialchars($room['room_type']) . "</td>";
        echo "<td>" . htmlspecialchars($room['tenant_name'] ?? 'ว่าง') . "</td>";
        echo "<td>" . number_format($room['monthly_rent'], 2) . "</td>";
        echo "<td>" . number_format($room['electric_usage'] ?? 0, 0) . "</td>";
        echo "<td>" . number_format($room['water_usage'] ?? 0, 0) . "</td>";
        echo "<td>" . number_format($room['payment_amount'] ?? 0, 2) . "</td>";
        echo "<td>" . ($room['payment_date'] ? date('d/m/Y', strtotime($room['payment_date'])) : '-') . "</td>";
        echo "<td>" . ($room['payment_status'] ?? 'ยังไม่ชำระ') . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    exit;
}

include '../../includes/header.php';
?>

<div class="container-fluid monthly-summary">
    <!-- Page Header -->
    <div class="page-header">
        <div class="header-content">
            <h1><i class="fas fa-calendar-alt"></i> รายงานสรุปรายเดือน</h1>
            <p>รายงานสรุปข้อมูลห้องเช่า การชำระเงิน และการใช้สาธารณูปโภค</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="stats-grid">
        <div class="stat-card total">
            <div class="stat-icon text-primary">
                <i class="fas fa-home"></i>
            </div>
            <div class="stat-content">
                <h3><?= $occupied_rooms ?>/<?= $total_rooms ?></h3>
                <p>ห้องที่มีผู้เช่า</p>
            </div>
        </div>
        
        <div class="stat-card rent">
            <div class="stat-icon text-success">
                <i class="fas fa-money-bill-wave"></i>
            </div>
            <div class="stat-content">
                <h3>฿<?= number_format($total_rent, 0) ?></h3>
                <p>ค่าเช่ารวม</p>
            </div>
        </div>
        
        <div class="stat-card payment">
            <div class="stat-icon text-info">
                <i class="fas fa-credit-card"></i>
            </div>
            <div class="stat-content">
                <h3>฿<?= number_format($total_payments, 0) ?></h3>
                <p>ยอดชำระแล้ว</p>
            </div>
        </div>
        
        <div class="stat-card electric">
            <div class="stat-icon text-warning">
                <i class="fas fa-bolt"></i>
            </div>
            <div class="stat-content">
                <h3><?= number_format($total_electric) ?></h3>
                <p>หน่วยไฟฟ้ารวม</p>
            </div>
        </div>
        
        <div class="stat-card water">
            <div class="stat-icon text-cyan">
                <i class="fas fa-tint"></i>
            </div>
            <div class="stat-content">
                <h3><?= number_format($total_water) ?></h3>
                <p>หน่วยน้ำรวม</p>
            </div>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="card-title mb-0">เลือกเดือน</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-6">
                    <label for="month" class="form-label">เดือน/ปี</label>
                    <input type="month" class="form-control" id="month" name="month" value="<?= htmlspecialchars($month) ?>">
                </div>
                
                <div class="col-md-6 d-flex align-items-end">
                    <div class="btn-group w-100">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> ดูรายงาน
                        </button>
                        <a href="?export=excel&month=<?= urlencode($month) ?>" class="btn btn-success">
                            <i class="fas fa-file-excel"></i> Export Excel
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Summary Table -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">สรุปรายเดือน <?= date('F Y', strtotime($month . '-01')) ?></h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>ห้อง</th>
                            <th>ผู้เช่า</th>
                            <th>ค่าเช่า</th>
                            <th>ไฟฟ้า</th>
                            <th>น้ำ</th>
                            <th>ยอดชำระ</th>
                            <th>วันที่ชำระ</th>
                            <th>สถานะ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($monthly_data as $room): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($room['room_number']) ?></strong>
                                    <br><small class="text-muted"><?= ucfirst($room['room_type']) ?></small>
                                </td>
                                <td>
                                    <?php if ($room['tenant_name']): ?>
                                        <?= htmlspecialchars($room['tenant_name']) ?>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">ว่าง</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong>฿<?= number_format($room['monthly_rent'], 0) ?></strong>
                                </td>
                                <td>
                                    <?php if ($room['electric_usage']): ?>
                                        <span class="badge bg-warning">⚡ <?= number_format($room['electric_usage'], 0) ?> kWh</span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($room['water_usage']): ?>
                                        <span class="badge bg-info">💧 <?= number_format($room['water_usage'], 0) ?> m³</span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($room['payment_amount']): ?>
                                        <strong class="text-success">฿<?= number_format($room['payment_amount'], 0) ?></strong>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($room['payment_date']): ?>
                                        <?= date('d/m/Y', strtotime($room['payment_date'])) ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php 
                                    $status = $room['payment_status'] ?? 'pending';
                                    $statusClass = [
                                        'paid' => 'bg-success',
                                        'pending' => 'bg-warning',
                                        'overdue' => 'bg-danger'
                                    ][$status] ?? 'bg-secondary';
                                    
                                    $statusText = [
                                        'paid' => 'ชำระแล้ว',
                                        'pending' => 'รอชำระ',
                                        'overdue' => 'เกินกำหนด'
                                    ][$status] ?? 'ยังไม่ชำระ';
                                    ?>
                                    <span class="badge <?= $statusClass ?>"><?= $statusText ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-info">
                            <th colspan="2">รวม</th>
                            <th>฿<?= number_format($total_rent, 0) ?></th>
                            <th><?= number_format($total_electric) ?> kWh</th>
                            <th><?= number_format($total_water) ?> m³</th>
                            <th>฿<?= number_format($total_payments, 0) ?></th>
                            <th colspan="2">-</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
.monthly-summary {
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

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    gap: 15px;
    transition: transform 0.2s;
}

.stat-card:hover {
    transform: translateY(-2px);
}

.stat-card.total {
    border-left: 4px solid #007bff;
}

.stat-card.rent {
    border-left: 4px solid #28a745;
}

.stat-card.payment {
    border-left: 4px solid #17a2b8;
}

.stat-card.electric {
    border-left: 4px solid #ffc107;
}

.stat-card.water {
    border-left: 4px solid #20c997;
}

.stat-icon {
    font-size: 2rem;
}

.stat-content h3 {
    margin: 0;
    font-size: 1.8rem;
    font-weight: bold;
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
    background: #f8f9fa;
    border-top: none;
    font-weight: 600;
    color: #495057;
    font-size: 0.9rem;
}

.table td {
    font-size: 0.9rem;
    vertical-align: middle;
}

.table tfoot th {
    background: #e3f2fd;
    font-weight: bold;
    border-top: 2px solid #dee2e6;
}

.text-cyan {
    color: #20c997 !important;
}

.g-3 > * {
    padding: 0.75rem;
}
</style>

<?php include '../../includes/footer.php'; ?>