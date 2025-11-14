<?php
/**
 * Meter Readings Report
 * รายงานการอ่านมิเตอร์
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
$room_id = $_GET['room_id'] ?? '';
$export = $_GET['export'] ?? '';

// สร้าง WHERE clause
$where_conditions = [];
$params = [];

if ($month) {
    $where_conditions[] = "mr.reading_month = ?";
    $params[] = $month;
}

if ($room_id) {
    $where_conditions[] = "mr.room_id = ?";
    $params[] = $room_id;
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
}

// ดึงข้อมูลมิเตอร์
$meter_readings = $db->select(
    "SELECT mr.*, r.room_number, r.room_type, r.monthly_rent,
            t.first_name, t.last_name,
            CONCAT(t.first_name, ' ', t.last_name) as tenant_name
     FROM meter_readings mr
     JOIN rooms r ON mr.room_id = r.id
     LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
     {$where_clause}
     ORDER BY r.room_number ASC, mr.reading_date DESC",
    $params
);

// ดึงรายการห้อง
$rooms = $db->select("SELECT id, room_number FROM rooms ORDER BY room_number ASC");

// คำนวณสถิติ
$total_electric = array_sum(array_column($meter_readings, 'electric_usage'));
$total_water = array_sum(array_column($meter_readings, 'water_usage'));
$total_readings = count($meter_readings);

// ถ้าเป็นการ export
if ($export === 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="meter_report_' . $month . '.xls"');
    
    echo "<table border='1'>";
    echo "<tr>";
    echo "<th>วันที่บันทึก</th>";
    echo "<th>ห้อง</th>";
    echo "<th>ผู้เช่า</th>";
    echo "<th>ไฟฟ้าก่อนหน้า</th>";
    echo "<th>ไฟฟ้าปัจจุบัน</th>";
    echo "<th>การใช้ไฟฟ้า</th>";
    echo "<th>น้ำก่อนหน้า</th>";
    echo "<th>น้ำปัจจุบัน</th>";
    echo "<th>การใช้น้ำ</th>";
    echo "<th>หมายเหตุ</th>";
    echo "</tr>";
    
    foreach ($meter_readings as $reading) {
        echo "<tr>";
        echo "<td>" . date('d/m/Y', strtotime($reading['reading_date'])) . "</td>";
        echo "<td>" . htmlspecialchars($reading['room_number']) . "</td>";
        echo "<td>" . htmlspecialchars($reading['tenant_name'] ?? 'ไม่มีผู้เช่า') . "</td>";
        echo "<td>" . number_format($reading['electric_previous'], 0) . "</td>";
        echo "<td>" . number_format($reading['electric_current'], 0) . "</td>";
        echo "<td>" . number_format($reading['electric_usage'], 0) . "</td>";
        echo "<td>" . number_format($reading['water_previous'], 0) . "</td>";
        echo "<td>" . number_format($reading['water_current'], 0) . "</td>";
        echo "<td>" . number_format($reading['water_usage'], 0) . "</td>";
        echo "<td>" . htmlspecialchars($reading['notes'] ?? '') . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    exit;
}

include '../../includes/header.php';
?>

<div class="container-fluid meter-report">
    <!-- Page Header -->
    <div class="page-header">
        <div class="header-content">
            <h1><i class="fas fa-chart-bar"></i> รายงานมิเตอร์</h1>
            <p>รายงานการอ่านค่ามิเตอร์ไฟฟ้าและน้ำประปา</p>
        </div>
        <div class="header-actions">
            <a href="../meters/index.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="stats-grid">
        <div class="stat-card total">
            <div class="stat-icon text-secondary">
                <i class="fas fa-list"></i>
            </div>
            <div class="stat-content">
                <h3><?= number_format($total_readings) ?></h3>
                <p>รายการทั้งหมด</p>
            </div>
        </div>
        
        <div class="stat-card electric">
            <div class="stat-icon text-warning">
                <i class="fas fa-bolt"></i>
            </div>
            <div class="stat-content">
                <h3><?= number_format($total_electric) ?></h3>
                <p>หน่วยไฟฟ้ารวม (kWh)</p>
            </div>
        </div>
        
        <div class="stat-card water">
            <div class="stat-icon text-info">
                <i class="fas fa-tint"></i>
            </div>
            <div class="stat-content">
                <h3><?= number_format($total_water) ?></h3>
                <p>หน่วยน้ำรวม (m³)</p>
            </div>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="card-title mb-0">ตัวกรองข้อมูล</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label for="month" class="form-label">เดือน/ปี</label>
                    <input type="month" class="form-control" id="month" name="month" value="<?= htmlspecialchars($month) ?>">
                </div>
                
                <div class="col-md-4">
                    <label for="room_id" class="form-label">ห้อง</label>
                    <select class="form-select" id="room_id" name="room_id">
                        <option value="">ทุกห้อง</option>
                        <?php foreach ($rooms as $room): ?>
                            <option value="<?= $room['id'] ?>" <?= $room_id == $room['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($room['room_number']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-4 d-flex align-items-end">
                    <div class="btn-group w-100">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> ค้นหา
                        </button>
                        <a href="?export=excel<?= $month ? '&month=' . urlencode($month) : '' ?><?= $room_id ? '&room_id=' . urlencode($room_id) : '' ?>" 
                           class="btn btn-success">
                            <i class="fas fa-file-excel"></i> Export Excel
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Report Table -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">รายงานมิเตอร์</h5>
        </div>
        <div class="card-body">
            <?php if (empty($meter_readings)): ?>
                <div class="text-center py-4">
                    <p class="text-muted">ไม่พบข้อมูลมิเตอร์ตามเงื่อนไขที่กำหนด</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>วันที่บันทึก</th>
                                <th>ห้อง</th>
                                <th>ผู้เช่า</th>
                                <th>ไฟฟ้า (หน่วย)</th>
                                <th>น้ำ (หน่วย)</th>
                                <th>หมายเหตุ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($meter_readings as $reading): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($reading['reading_date'])) ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($reading['room_number']) ?></strong>
                                        <br><small class="text-muted"><?= ucfirst($reading['room_type']) ?></small>
                                    </td>
                                    <td>
                                        <?php if ($reading['tenant_name']): ?>
                                            <?= htmlspecialchars($reading['tenant_name']) ?>
                                        <?php else: ?>
                                            <span class="text-muted">ไม่มีผู้เช่า</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="usage-info">
                                            <span class="badge bg-warning">⚡ <?= number_format($reading['electric_usage'], 0) ?> kWh</span>
                                            <br><small class="text-muted"><?= number_format($reading['electric_previous'], 0) ?> → <?= number_format($reading['electric_current'], 0) ?></small>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="usage-info">
                                            <span class="badge bg-info">💧 <?= number_format($reading['water_usage'], 0) ?> m³</span>
                                            <br><small class="text-muted"><?= number_format($reading['water_previous'], 0) ?> → <?= number_format($reading['water_current'], 0) ?></small>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($reading['notes']): ?>
                                            <?= htmlspecialchars($reading['notes']) ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.meter-report {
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
    border-left: 4px solid #6c757d;
}

.stat-card.electric {
    border-left: 4px solid #ffc107;
}

.stat-card.water {
    border-left: 4px solid #17a2b8;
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

.usage-info {
    text-align: center;
}

.g-3 > * {
    padding: 0.75rem;
}
</style>

<?php include '../../includes/footer.php'; ?>