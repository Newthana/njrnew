<?php
/**
 * Admin - รายงานการเข้าพัก
 * Occupancy Reports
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

// รับพารามิเตอร์
$view = $_GET['view'] ?? 'current'; // current, history, forecast
$room_type = $_GET['room_type'] ?? 'all';
$period = $_GET['period'] ?? '12'; // months

// สถิติการเข้าพักปัจจุบัน
$currentStats = $db->selectOne(
    "SELECT 
        COUNT(r.id) as total_rooms,
        COUNT(CASE WHEN r.status = 'occupied' THEN 1 END) as occupied_rooms,
        COUNT(CASE WHEN r.status = 'available' THEN 1 END) as available_rooms,
        COUNT(CASE WHEN r.status = 'maintenance' THEN 1 END) as maintenance_rooms,
        ROUND((COUNT(CASE WHEN r.status = 'occupied' THEN 1 END) / COUNT(r.id)) * 100, 2) as occupancy_rate
     FROM rooms r"
);

// สถิติตามประเภทห้อง
$occupancyByType = $db->select(
    "SELECT 
        r.room_type,
        COUNT(r.id) as total_rooms,
        COUNT(CASE WHEN r.status = 'occupied' THEN 1 END) as occupied_rooms,
        COUNT(CASE WHEN r.status = 'available' THEN 1 END) as available_rooms,
        COUNT(CASE WHEN r.status = 'maintenance' THEN 1 END) as maintenance_rooms,
        ROUND((COUNT(CASE WHEN r.status = 'occupied' THEN 1 END) / COUNT(r.id)) * 100, 2) as occupancy_rate,
        AVG(r.monthly_rent) as avg_rent
     FROM rooms r
     GROUP BY r.room_type
     ORDER BY occupancy_rate DESC"
);

// ประวัติการเข้าพัก 12 เดือนย้อนหลัง
$occupancyHistory = $db->select(
    "SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as period,
        YEAR(created_at) as year,
        MONTH(created_at) as month,
        COUNT(*) as move_ins,
        (SELECT COUNT(*) FROM tenants t2 
         WHERE DATE_FORMAT(t2.move_out_date, '%Y-%m') = DATE_FORMAT(t.created_at, '%Y-%m')
         AND t2.move_out_date IS NOT NULL) as move_outs
     FROM tenants t
     WHERE t.created_at >= DATE_SUB(CURDATE(), INTERVAL ? MONTH)
     GROUP BY DATE_FORMAT(created_at, '%Y-%m')
     ORDER BY period",
    [intval($period)]
);

// คำนวณอัตราการเข้าพักรายเดือน
$monthlyOccupancy = [];
foreach ($occupancyHistory as $history) {
    $monthStart = $history['year'] . '-' . str_pad($history['month'], 2, '0', STR_PAD_LEFT) . '-01';
    $occupiedCount = $db->selectOne(
        "SELECT COUNT(*) as count
         FROM rooms r
         WHERE r.status = 'occupied'
           AND EXISTS (
               SELECT 1 FROM tenants t 
               WHERE t.room_id = r.id 
                 AND t.status = 'active'
                 AND t.created_at <= LAST_DAY(?)
                 AND (t.move_out_date IS NULL OR t.move_out_date > ?)
           )",
        [$monthStart, $monthStart]
    );
    
    $totalRooms = $currentStats['total_rooms'];
    $occupancyRate = $totalRooms > 0 ? round(($occupiedCount['count'] / $totalRooms) * 100, 2) : 0;
    
    $monthlyOccupancy[] = [
        'period' => $history['period'],
        'year' => $history['year'],
        'month' => $history['month'],
        'move_ins' => $history['move_ins'],
        'move_outs' => $history['move_outs'],
        'occupancy_rate' => $occupancyRate
    ];
}

// รายการห้องที่ว่างนานที่สุด
$longestVacant = $db->select(
    "SELECT 
        r.room_number,
        r.room_type,
        r.monthly_rent,
        r.status,
        COALESCE(
            DATEDIFF(CURDATE(), 
                (SELECT MAX(t.move_out_date) 
                 FROM tenants t 
                 WHERE t.room_id = r.id AND t.move_out_date IS NOT NULL)
            ), 
            DATEDIFF(CURDATE(), r.created_at)
        ) as vacant_days
     FROM rooms r
     WHERE r.status = 'available'
     ORDER BY vacant_days DESC
     LIMIT 10"
);

// รายการผู้เช่าที่อยู่นานที่สุด
$longestTenants = $db->select(
    "SELECT 
        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
        r.room_number,
        r.room_type,
        t.created_at as move_in_date,
        DATEDIFF(CURDATE(), t.created_at) as stay_days,
        t.phone
     FROM tenants t
     INNER JOIN rooms r ON t.room_id = r.id
     WHERE t.status = 'active'
     ORDER BY stay_days DESC
     LIMIT 10"
);

// ผู้เช่าใหม่ล่าสุด
$recentTenants = $db->select(
    "SELECT 
        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
        r.room_number,
        r.room_type,
        t.created_at as move_in_date,
        DATEDIFF(CURDATE(), t.created_at) as days_since_move_in,
        t.phone
     FROM tenants t
     INNER JOIN rooms r ON t.room_id = r.id
     WHERE t.status = 'active'
     ORDER BY t.created_at DESC
     LIMIT 10"
);

// ประเภทห้องทั้งหมด
$roomTypes = $db->select("SELECT DISTINCT room_type FROM rooms ORDER BY room_type");

// สถิติรายได้จากการเข้าพัก
$revenueStats = $db->selectOne(
    "SELECT 
        SUM(CASE WHEN r.status = 'occupied' THEN r.monthly_rent ELSE 0 END) as current_monthly_revenue,
        SUM(r.monthly_rent) as potential_monthly_revenue,
        AVG(CASE WHEN r.status = 'occupied' THEN r.monthly_rent END) as avg_occupied_rent,
        AVG(r.monthly_rent) as avg_total_rent
     FROM rooms r"
);

$pageTitle = 'รายงานการเข้าพัก';
include '../../includes/header.php';
?>

<div class="occupancy-reports">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>🏠 รายงานการเข้าพัก</h1>
            <p>สถิติและรายงานการเข้าพักของหอพัก</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
            <button type="button" class="btn btn-primary" onclick="exportOccupancyReport()">
                <i class="fas fa-download"></i> ส่งออก PDF
            </button>
        </div>
    </div>

    <!-- สถิติรวม -->
    <div class="row mb-4">
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card occupied">
                <div class="stat-icon">
                    <i class="fas fa-home"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number"><?= $currentStats['occupied_rooms'] ?></div>
                    <div class="stat-label">ห้องที่มีผู้เช่า</div>
                    <div class="stat-detail"><?= $currentStats['occupancy_rate'] ?>% ของทั้งหมด</div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card available">
                <div class="stat-icon">
                    <i class="fas fa-door-open"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number"><?= $currentStats['available_rooms'] ?></div>
                    <div class="stat-label">ห้องว่าง</div>
                    <div class="stat-detail"><?= round(($currentStats['available_rooms'] / $currentStats['total_rooms']) * 100, 1) ?>% ของทั้งหมด</div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card maintenance">
                <div class="stat-icon">
                    <i class="fas fa-tools"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number"><?= $currentStats['maintenance_rooms'] ?></div>
                    <div class="stat-label">ห้องซ่อมแซม</div>
                    <div class="stat-detail"><?= round(($currentStats['maintenance_rooms'] / $currentStats['total_rooms']) * 100, 1) ?>% ของทั้งหมด</div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card revenue">
                <div class="stat-icon">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number">฿<?= number_format($revenueStats['current_monthly_revenue'], 0) ?></div>
                    <div class="stat-label">รายได้ต่อเดือน</div>
                    <div class="stat-detail">จาก <?= number_format($revenueStats['potential_monthly_revenue'], 0) ?> บาท</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">มุมมอง</label>
                    <select name="view" class="form-select" onchange="this.form.submit()">
                        <option value="current" <?= $view === 'current' ? 'selected' : '' ?>>สถานะปัจจุบัน</option>
                        <option value="history" <?= $view === 'history' ? 'selected' : '' ?>>ประวัติการเข้าพัก</option>
                        <option value="analysis" <?= $view === 'analysis' ? 'selected' : '' ?>>การวิเคราะห์</option>
                    </select>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">ประเภทห้อง</label>
                    <select name="room_type" class="form-select" onchange="this.form.submit()">
                        <option value="all" <?= $room_type === 'all' ? 'selected' : '' ?>>ทั้งหมด</option>
                        <?php foreach ($roomTypes as $type): ?>
                            <option value="<?= htmlspecialchars($type['room_type']) ?>" 
                                    <?= $room_type === $type['room_type'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($type['room_type']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <?php if ($view === 'history'): ?>
                <div class="col-md-4">
                    <label class="form-label">ช่วงเวลา</label>
                    <select name="period" class="form-select" onchange="this.form.submit()">
                        <option value="6" <?= $period === '6' ? 'selected' : '' ?>>6 เดือนย้อนหลัง</option>
                        <option value="12" <?= $period === '12' ? 'selected' : '' ?>>12 เดือนย้อนหลัง</option>
                        <option value="24" <?= $period === '24' ? 'selected' : '' ?>>24 เดือนย้อนหลัง</option>
                    </select>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <?php if ($view === 'current'): ?>
        <!-- Current Occupancy View -->
        <div class="row">
            <!-- อัตราการเข้าพักตามประเภทห้อง -->
            <div class="col-lg-8 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">📊 อัตราการเข้าพักตามประเภทห้อง</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="occupancyByTypeChart" height="100"></canvas>
                    </div>
                </div>
            </div>
            
            <!-- สถิติรายได้ -->
            <div class="col-lg-4 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">💰 สถิติรายได้</h5>
                    </div>
                    <div class="card-body">
                        <div class="revenue-stats">
                            <div class="revenue-item">
                                <div class="revenue-label">รายได้ปัจจุบัน/เดือน</div>
                                <div class="revenue-value text-success">
                                    ฿<?= number_format($revenueStats['current_monthly_revenue'], 0) ?>
                                </div>
                            </div>
                            <div class="revenue-item">
                                <div class="revenue-label">รายได้สูงสุดที่เป็นไปได้</div>
                                <div class="revenue-value text-primary">
                                    ฿<?= number_format($revenueStats['potential_monthly_revenue'], 0) ?>
                                </div>
                            </div>
                            <div class="revenue-item">
                                <div class="revenue-label">รายได้ที่สูญเสีย</div>
                                <div class="revenue-value text-danger">
                                    ฿<?= number_format($revenueStats['potential_monthly_revenue'] - $revenueStats['current_monthly_revenue'], 0) ?>
                                </div>
                            </div>
                            <div class="revenue-item">
                                <div class="revenue-label">ค่าเช่าเฉลี่ย (ห้องที่มีผู้เช่า)</div>
                                <div class="revenue-value">
                                    ฿<?= number_format($revenueStats['avg_occupied_rent'] ?? 0, 0) ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- รายละเอียดตามประเภทห้อง -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">🏷️ รายละเอียดตามประเภทห้อง</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>ประเภทห้อง</th>
                                <th class="text-center">ห้องทั้งหมด</th>
                                <th class="text-center">มีผู้เช่า</th>
                                <th class="text-center">ห้องว่าง</th>
                                <th class="text-center">ซ่อมแซม</th>
                                <th class="text-center">อัตราการเข้าพัก</th>
                                <th class="text-end">ค่าเช่าเฉลี่ย</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($occupancyByType as $type): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($type['room_type']) ?></strong>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-secondary"><?= $type['total_rooms'] ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-success"><?= $type['occupied_rooms'] ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-warning"><?= $type['available_rooms'] ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-danger"><?= $type['maintenance_rooms'] ?></span>
                                    </td>
                                    <td class="text-center">
                                        <div class="progress" style="height: 20px; min-width: 80px;">
                                            <div class="progress-bar bg-success" 
                                                 style="width: <?= $type['occupancy_rate'] ?>%"
                                                 title="<?= $type['occupancy_rate'] ?>%">
                                                <?= $type['occupancy_rate'] ?>%
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <strong>฿<?= number_format($type['avg_rent'], 0) ?></strong>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
    <?php elseif ($view === 'history'): ?>
        <!-- History View -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">📈 ประวัติการเข้าพัก <?= $period ?> เดือนย้อนหลัง</h5>
            </div>
            <div class="card-body">
                <canvas id="occupancyHistoryChart" height="100"></canvas>
            </div>
        </div>
        
        <!-- Move-ins and Move-outs -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">🔄 การเข้า-ออกรายเดือน</h5>
            </div>
            <div class="card-body">
                <canvas id="moveInOutChart" height="100"></canvas>
            </div>
        </div>
        
    <?php elseif ($view === 'analysis'): ?>
        <!-- Analysis View -->
        <div class="row">
            <!-- ห้องที่ว่างนานที่สุด -->
            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">⏰ ห้องที่ว่างนานที่สุด</h5>
                    </div>
                    <div class="card-body">
                        <div class="vacant-rooms-list">
                            <?php foreach ($longestVacant as $room): ?>
                                <div class="vacant-room-item">
                                    <div class="room-info">
                                        <strong>ห้อง <?= htmlspecialchars($room['room_number']) ?></strong>
                                        <small class="d-block text-muted">
                                            <?= htmlspecialchars($room['room_type']) ?> • ฿<?= number_format($room['monthly_rent'], 0) ?>/เดือน
                                        </small>
                                    </div>
                                    <div class="vacant-duration">
                                        <span class="badge bg-warning"><?= $room['vacant_days'] ?> วัน</span>
                                        <small class="d-block text-muted">
                                            สูญเสีย ฿<?= number_format(($room['monthly_rent'] / 30) * $room['vacant_days'], 0) ?>
                                        </small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- ผู้เช่าที่อยู่นานที่สุด -->
            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">🏆 ผู้เช่าที่อยู่นานที่สุด</h5>
                    </div>
                    <div class="card-body">
                        <div class="longest-tenants-list">
                            <?php foreach ($longestTenants as $tenant): ?>
                                <div class="tenant-item">
                                    <div class="tenant-info">
                                        <strong><?= htmlspecialchars($tenant['tenant_name']) ?></strong>
                                        <small class="d-block text-muted">
                                            ห้อง <?= htmlspecialchars($tenant['room_number']) ?> • <?= htmlspecialchars($tenant['room_type']) ?>
                                        </small>
                                        <small class="d-block text-muted">
                                            เข้าพัก: <?= date('d/m/Y', strtotime($tenant['move_in_date'])) ?>
                                        </small>
                                    </div>
                                    <div class="stay-duration">
                                        <span class="badge bg-success"><?= $tenant['stay_days'] ?> วัน</span>
                                        <small class="d-block text-muted">
                                            <?= round($tenant['stay_days'] / 30, 1) ?> เดือน
                                        </small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- ผู้เช่าใหม่ล่าสุด -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">🆕 ผู้เช่าใหม่ล่าสุด</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>ชื่อผู้เช่า</th>
                                <th>ห้อง</th>
                                <th>ประเภทห้อง</th>
                                <th>วันที่เข้าพัก</th>
                                <th class="text-center">จำนวนวันที่อยู่</th>
                                <th>เบอร์โทร</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentTenants as $tenant): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($tenant['tenant_name']) ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge bg-info">ห้อง <?= htmlspecialchars($tenant['room_number']) ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($tenant['room_type']) ?></td>
                                    <td><?= date('d/m/Y', strtotime($tenant['move_in_date'])) ?></td>
                                    <td class="text-center">
                                        <span class="badge bg-<?= $tenant['days_since_move_in'] <= 7 ? 'success' : ($tenant['days_since_move_in'] <= 30 ? 'warning' : 'secondary') ?>">
                                            <?= $tenant['days_since_move_in'] ?> วัน
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($tenant['phone']): ?>
                                            <a href="tel:<?= $tenant['phone'] ?>" class="text-decoration-none">
                                                <?= htmlspecialchars($tenant['phone']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
.occupancy-reports {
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

.stat-card.occupied {
    border-left-color: #28a745;
}

.stat-card.available {
    border-left-color: #ffc107;
}

.stat-card.maintenance {
    border-left-color: #dc3545;
}

.stat-card.revenue {
    border-left-color: #007bff;
}

.stat-icon {
    font-size: 2rem;
    opacity: 0.8;
}

.stat-card.occupied .stat-icon {
    color: #28a745;
}

.stat-card.available .stat-icon {
    color: #ffc107;
}

.stat-card.maintenance .stat-icon {
    color: #dc3545;
}

.stat-card.revenue .stat-icon {
    color: #007bff;
}

.stat-number {
    font-size: 1.8rem;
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

.revenue-stats {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.revenue-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 0;
    border-bottom: 1px solid #f1f3f4;
}

.revenue-item:last-child {
    border-bottom: none;
}

.revenue-label {
    color: #6c757d;
    font-weight: 500;
    font-size: 0.9rem;
}

.revenue-value {
    font-weight: 600;
    font-size: 1.1rem;
}

.vacant-rooms-list,
.longest-tenants-list {
    max-height: 400px;
    overflow-y: auto;
}

.vacant-room-item,
.tenant-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 15px 0;
    border-bottom: 1px solid #f1f3f4;
}

.vacant-room-item:last-child,
.tenant-item:last-child {
    border-bottom: none;
}

.vacant-duration,
.stay-duration {
    text-align: right;
}

.table th {
    border-top: none;
    font-weight: 600;
    color: #495057;
}

.progress {
    background-color: #e9ecef;
}

.btn {
    border-radius: 8px;
    font-weight: 500;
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
}
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Chart colors
const chartColors = {
    primary: '#007bff',
    success: '#28a745',
    warning: '#ffc107',
    danger: '#dc3545',
    info: '#17a2b8',
    secondary: '#6c757d'
};

<?php if ($view === 'current'): ?>
// Occupancy by Type Chart
const occupancyByTypeData = <?= json_encode($occupancyByType) ?>;
const ctx1 = document.getElementById('occupancyByTypeChart').getContext('2d');
const occupancyByTypeChart = new Chart(ctx1, {
    type: 'bar',
    data: {
        labels: occupancyByTypeData.map(item => item.room_type),
        datasets: [
            {
                label: 'มีผู้เช่า',
                data: occupancyByTypeData.map(item => item.occupied_rooms),
                backgroundColor: chartColors.success + '80',
                borderColor: chartColors.success,
                borderWidth: 2
            },
            {
                label: 'ห้องว่าง',
                data: occupancyByTypeData.map(item => item.available_rooms),
                backgroundColor: chartColors.warning + '80',
                borderColor: chartColors.warning,
                borderWidth: 2
            },
            {
                label: 'ซ่อมแซม',
                data: occupancyByTypeData.map(item => item.maintenance_rooms),
                backgroundColor: chartColors.danger + '80',
                borderColor: chartColors.danger,
                borderWidth: 2
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'top'
            }
        },
        scales: {
            x: {
                stacked: true
            },
            y: {
                stacked: true,
                beginAtZero: true
            }
        }
    }
});
<?php endif; ?>

<?php if ($view === 'history'): ?>
// Occupancy History Chart
const monthlyOccupancyData = <?= json_encode($monthlyOccupancy) ?>;
const monthNames = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

const ctx2 = document.getElementById('occupancyHistoryChart').getContext('2d');
const occupancyHistoryChart = new Chart(ctx2, {
    type: 'line',
    data: {
        labels: monthlyOccupancyData.map(item => {
            const [year, month] = item.period.split('-');
            return `${monthNames[parseInt(month) - 1]} ${year.slice(-2)}`;
        }),
        datasets: [{
            label: 'อัตราการเข้าพัก (%)',
            data: monthlyOccupancyData.map(item => item.occupancy_rate),
            borderColor: chartColors.primary,
            backgroundColor: chartColors.primary + '20',
            borderWidth: 3,
            fill: true,
            tension: 0.4,
            pointBackgroundColor: chartColors.primary,
            pointBorderColor: '#fff',
            pointBorderWidth: 2,
            pointRadius: 6
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                max: 100,
                ticks: {
                    callback: function(value) {
                        return value + '%';
                    }
                }
            }
        }
    }
});

// Move In/Out Chart
const ctx3 = document.getElementById('moveInOutChart').getContext('2d');
const moveInOutChart = new Chart(ctx3, {
    type: 'bar',
    data: {
        labels: monthlyOccupancyData.map(item => {
            const [year, month] = item.period.split('-');
            return `${monthNames[parseInt(month) - 1]} ${year.slice(-2)}`;
        }),
        datasets: [
            {
                label: 'เข้าพัก',
                data: monthlyOccupancyData.map(item => item.move_ins),
                backgroundColor: chartColors.success + '80',
                borderColor: chartColors.success,
                borderWidth: 2
            },
            {
                label: 'ออกจากที่พัก',
                data: monthlyOccupancyData.map(item => item.move_outs),
                backgroundColor: chartColors.danger + '80',
                borderColor: chartColors.danger,
                borderWidth: 2
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'top'
            }
        },
        scales: {
            y: {
                beginAtZero: true
            }
        }
    }
});
<?php endif; ?>

// Export function
function exportOccupancyReport() {
    const params = new URLSearchParams(window.location.search);
    params.set('export', 'pdf');
    window.open(`occupancy_export.php?${params.toString()}`, '_blank');
}
</script>

<?php include '../../includes/footer.php'; ?>