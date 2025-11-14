<?php
/**
 * Admin - จัดการมิเตอร์
 * Meter Management - List All Meter Readings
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

// จัดการการลบข้อมูลมิเตอร์
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $reading_id = intval($_GET['delete']);
    
    try {
        $db->delete("DELETE FROM meter_readings WHERE id = ?", [$reading_id]);
        $success = 'ลบข้อมูลมิเตอร์เรียบร้อยแล้ว';
    } catch (Exception $e) {
        $errors[] = 'เกิดข้อผิดพลาดในการลบข้อมูล: ' . $e->getMessage();
    }
}

// ตัวกรองข้อมูล
$filter_room = $_GET['room'] ?? '';
$filter_month = $_GET['month'] ?? date('Y-m');
$filter_type = $_GET['type'] ?? '';

// สร้าง WHERE clause สำหรับการกรอง
$where_conditions = [];
$params = [];

if (!empty($filter_room)) {
    $where_conditions[] = "r.room_number LIKE ?";
    $params[] = "%{$filter_room}%";
}

if (!empty($filter_month)) {
    $where_conditions[] = "DATE_FORMAT(mr.reading_date, '%Y-%m') = ?";
    $params[] = $filter_month;
}

if (!empty($filter_type)) {
    if ($filter_type === 'electric') {
        $where_conditions[] = "mr.electric_usage > 0";
    } elseif ($filter_type === 'water') {
        $where_conditions[] = "mr.water_usage > 0";
    }
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// ดึงข้อมูลมิเตอร์
$meter_readings = $db->select(
    "SELECT mr.*, r.room_number, r.room_type,
            t.first_name, t.last_name,
            CONCAT(t.first_name, ' ', t.last_name) as tenant_name
     FROM meter_readings mr
     JOIN rooms r ON mr.room_id = r.id
     LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
     {$where_clause}
     ORDER BY mr.reading_date DESC, r.room_number ASC",
    $params
);

// ดึงรายการห้องสำหรับ dropdown
$rooms = $db->select(
    "SELECT id, room_number FROM rooms ORDER BY CAST(room_number AS UNSIGNED)"
);
$rooms = is_array($rooms) ? $rooms : [];

// สถิติมิเตอร์
$current_month = date('Y-m');
$meter_readings = is_array($meter_readings) ? $meter_readings : [];
$stats = [
    'total_readings' => count($meter_readings),
    'this_month' => count(array_filter($meter_readings, fn($r) => date('Y-m', strtotime($r['reading_date'])) === $current_month)),
    'electric_readings' => count(array_filter($meter_readings, fn($r) => $r['electric_usage'] > 0)),
    'water_readings' => count(array_filter($meter_readings, fn($r) => $r['water_usage'] > 0))
];

$pageTitle = 'จัดการมิเตอร์';
include '../../includes/header.php';
?>

<div class="meter-management">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>⚡ จัดการมิเตอร์</h1>
            <p>บันทึกและจัดการข้อมูลมิเตอร์ไฟฟ้าและน้ำ</p>
        </div>
        <div class="header-actions">
            <a href="add.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> บันทึกมิเตอร์
            </a>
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

    <!-- Statistics Cards -->
    <div class="stats-grid mb-4">
        <div class="stat-card total">
            <div class="stat-icon">📊</div>
            <div class="stat-content">
                <h3><?= $stats['total_readings'] ?></h3>
                <p>บันทึกทั้งหมด</p>
            </div>
        </div>
        
        <div class="stat-card month">
            <div class="stat-icon">📅</div>
            <div class="stat-content">
                <h3><?= $stats['this_month'] ?></h3>
                <p>เดือนนี้</p>
            </div>
        </div>
        
        <div class="stat-card electric">
            <div class="stat-icon">⚡</div>
            <div class="stat-content">
                <h3><?= $stats['electric_readings'] ?></h3>
                <p>มิเตอร์ไฟฟ้า</p>
            </div>
        </div>
        
        <div class="stat-card water">
            <div class="stat-icon">💧</div>
            <div class="stat-content">
                <h3><?= $stats['water_readings'] ?></h3>
                <p>มิเตอร์น้ำ</p>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="card-title mb-0">🔍 กรองข้อมูล</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label for="room" class="form-label">หมายเลขห้อง</label>
                    <input type="text" 
                           class="form-control" 
                           id="room" 
                           name="room" 
                           value="<?= htmlspecialchars($filter_room) ?>"
                           placeholder="ค้นหาห้อง...">
                </div>
                
                <div class="col-md-3">
                    <label for="month" class="form-label">เดือน/ปี</label>
                    <input type="month" 
                           class="form-control" 
                           id="month" 
                           name="month" 
                           value="<?= htmlspecialchars($filter_month) ?>">
                </div>
                
                <div class="col-md-3">
                    <label for="type" class="form-label">ประเภทมิเตอร์</label>
                    <select class="form-select" id="type" name="type">
                        <option value="">ทั้งหมด</option>
                        <option value="electric" <?= $filter_type === 'electric' ? 'selected' : '' ?>>ไฟฟ้า</option>
                        <option value="water" <?= $filter_type === 'water' ? 'selected' : '' ?>>น้ำ</option>
                    </select>
                </div>
                
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary me-2">
                        <i class="fas fa-search"></i> ค้นหา
                    </button>
                    <a href="index.php" class="btn btn-outline-secondary">
                        <i class="fas fa-times"></i> ล้าง
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Meter Readings Table -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">รายการบันทึกมิเตอร์</h5>
        </div>
        <div class="card-body">
            <?php if (empty($meter_readings)): ?>
                <div class="text-center py-4">
                    <p class="text-muted">ไม่พบข้อมูลมิเตอร์</p>
                    <a href="add.php" class="btn btn-primary">บันทึกมิเตอร์แรก</a>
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
                                <th>การจัดการ</th>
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
                                        <?php if ($reading['electric_usage'] > 0): ?>
                                            <span class="badge bg-warning">⚡ <?= number_format($reading['electric_usage'], 0) ?> kWh</span>
                                            <br><small class="text-muted"><?= number_format($reading['electric_previous'], 0) ?> → <?= number_format($reading['electric_current'], 0) ?></small>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($reading['water_usage'] > 0): ?>
                                            <span class="badge bg-info">💧 <?= number_format($reading['water_usage'], 0) ?> m³</span>
                                            <br><small class="text-muted"><?= number_format($reading['water_previous'], 0) ?> → <?= number_format($reading['water_current'], 0) ?></small>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($reading['notes']): ?>
                                            <?= htmlspecialchars($reading['notes']) ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="edit.php?id=<?= $reading['id'] ?>" 
                                               class="btn btn-sm btn-outline-primary" 
                                               title="แก้ไข">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            
                                            <button type="button" 
                                                    class="btn btn-sm btn-outline-danger" 
                                                    onclick="confirmDelete(<?= $reading['id'] ?>, '<?= htmlspecialchars($reading['room_number']) ?>')" 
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
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.meter-management {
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

.stat-card.month {
    border-left: 4px solid #17a2b8;
}

.stat-card.electric {
    border-left: 4px solid #ffc107;
}

.stat-card.water {
    border-left: 4px solid #007bff;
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

.btn-group .btn {
    margin-right: 5px;
}

.btn-group .btn:last-child {
    margin-right: 0;
}

.g-3 > * {
    padding: 0.75rem;
}
</style>

<script>
function confirmDelete(readingId, roomNumber) {
    if (confirm(`คุณแน่ใจหรือไม่ที่จะลบข้อมูลมิเตอร์ ห้อง ${roomNumber}?\n\nการดำเนินการนี้ไม่สามารถยกเลิกได้`)) {
        window.location.href = `?delete=${readingId}`;
    }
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