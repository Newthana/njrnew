<?php
/**
 * Admin - ระบบรายงาน
 * Reports Management - Main Dashboard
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

// ดึงข้อมูลสถิติสำหรับรายงาน
$currentMonth = date('Y-m');
$currentYear = date('Y');
$lastMonth = date('Y-m', strtotime('-1 month'));

// สถิติรายรับ
$monthlyIncomeResult = $db->selectOne(
    "SELECT COALESCE(SUM(total_amount), 0) as total 
     FROM bills 
     WHERE status = 'paid' AND DATE_FORMAT(updated_at, '%Y-%m') = ?",
    [$currentMonth]
);
$monthlyIncome = ($monthlyIncomeResult && isset($monthlyIncomeResult['total'])) ? $monthlyIncomeResult['total'] : 0;

$lastMonthIncomeResult = $db->selectOne(
    "SELECT COALESCE(SUM(total_amount), 0) as total 
     FROM bills 
     WHERE status = 'paid' AND DATE_FORMAT(updated_at, '%Y-%m') = ?",
    [$lastMonth]
);
$lastMonthIncome = ($lastMonthIncomeResult && isset($lastMonthIncomeResult['total'])) ? $lastMonthIncomeResult['total'] : 0;

$yearlyIncomeResult = $db->selectOne(
    "SELECT COALESCE(SUM(total_amount), 0) as total 
     FROM bills 
     WHERE status = 'paid' AND YEAR(updated_at) = ?",
    [$currentYear]
);
$yearlyIncome = ($yearlyIncomeResult && isset($yearlyIncomeResult['total'])) ? $yearlyIncomeResult['total'] : 0;

// สถิติค้างชำระ
$overdueStats = $db->selectOne(
    "SELECT 
         COUNT(*) as count,
         COALESCE(SUM(total_amount), 0) as total_amount
      FROM bills 
      WHERE status IN ('pending', 'partial') AND due_date < CURDATE()"
);

$overdueBills = ($overdueStats && isset($overdueStats['count'])) ? $overdueStats['count'] : 0;
$overdueAmount = ($overdueStats && isset($overdueStats['total_amount'])) ? $overdueStats['total_amount'] : 0;

// สถิติการเข้าพัก
$occupancyStats = $db->selectOne(
    "SELECT 
        COUNT(CASE WHEN status = 'occupied' THEN 1 END) as occupied,
        COUNT(CASE WHEN status = 'vacant' THEN 1 END) as available,
        COUNT(*) as total
     FROM rooms"
);

$totalRooms = ($occupancyStats && isset($occupancyStats['total'])) ? $occupancyStats['total'] : 0;
$occupiedRooms = ($occupancyStats && isset($occupancyStats['occupied'])) ? $occupancyStats['occupied'] : 0;
$occupancyRate = $totalRooms > 0 ? round(($occupiedRooms / $totalRooms) * 100, 1) : 0;

// สถิติการแจ้งซ่อม
$maintenanceStats = $db->selectOne(
    "SELECT 
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
        COUNT(CASE WHEN status = 'in_progress' THEN 1 END) as in_progress,
        COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed,
        COUNT(*) as total
     FROM maintenance_requests 
     WHERE DATE_FORMAT(created_at, '%Y-%m') = ?",
    [$currentMonth]
);

$totalRequests = ($maintenanceStats && isset($maintenanceStats['total'])) ? $maintenanceStats['total'] : 0;
$pendingRequests = ($maintenanceStats && isset($maintenanceStats['pending'])) ? $maintenanceStats['pending'] : 0;

// รายรับรายเดือนย้อนหลัง 6 เดือน
$monthlyIncomeChartResult = $db->select(
    "SELECT 
        DATE_FORMAT(updated_at, '%Y-%m') as month,
        COALESCE(SUM(total_amount), 0) as total
     FROM bills 
     WHERE status = 'paid' 
       AND updated_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
     GROUP BY DATE_FORMAT(updated_at, '%Y-%m')
     ORDER BY month"
);

// ตรวจสอบและกำหนดค่าเริ่มต้น
$monthlyIncomeChart = ($monthlyIncomeChartResult && is_array($monthlyIncomeChartResult)) ? $monthlyIncomeChartResult : [];

// ห้องที่มีรายได้สูงสุด
$topRoomsResult = $db->select(
    "SELECT 
        r.room_number,
        r.room_type,
        COALESCE(SUM(b.total_amount), 0) as total_income,
        COUNT(b.id) as bill_count
     FROM rooms r
     LEFT JOIN bills b ON r.id = b.room_id AND b.status = 'paid'
       AND DATE_FORMAT(b.updated_at, '%Y') = ?
     GROUP BY r.id, r.room_number, r.room_type
     ORDER BY total_income DESC
     LIMIT 10",
    [$currentYear]
);

// ตรวจสอบและกำหนดค่าเริ่มต้น
$topRooms = ($topRoomsResult && is_array($topRoomsResult)) ? $topRoomsResult : [];

$pageTitle = 'ระบบรายงาน';
include '../../includes/header.php';
?>

<div class="reports-dashboard">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>📊 ระบบรายงาน</h1>
            <p>รายงานและสถิติการดำเนินงาน</p>
        </div>
        <div class="header-actions">
            <div class="btn-group" role="group">
                <button type="button" class="btn btn-outline-primary" onclick="exportReport('monthly')">
                    <i class="fas fa-download"></i> ส่งออกรายเดือน
                </button>
                <button type="button" class="btn btn-outline-primary" onclick="exportReport('yearly')">
                    <i class="fas fa-download"></i> ส่งออกรายปี
                </button>
            </div>
        </div>
    </div>

    <!-- Quick Stats Cards -->
    <div class="row mb-4">
        <!-- รายรับเดือนนี้ -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card stat-card income-card">
                <div class="card-body">
                    <div class="stat-icon">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-content">
                        <h3>฿<?= number_format($monthlyIncome, 2) ?></h3>
                        <p>รายรับเดือนนี้</p>
                        <?php 
                        $incomeChange = $lastMonthIncome > 0 ? 
                            (($monthlyIncome - $lastMonthIncome) / $lastMonthIncome) * 100 : 0;
                        $changeClass = $incomeChange >= 0 ? 'text-success' : 'text-danger';
                        $changeIcon = $incomeChange >= 0 ? 'fa-arrow-up' : 'fa-arrow-down';
                        ?>
                        <small class="<?= $changeClass ?>">
                            <i class="fas <?= $changeIcon ?>"></i>
                            <?= abs(round($incomeChange, 1)) ?>% จากเดือนที่แล้ว
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <!-- ค้างชำระ -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card stat-card overdue-card">
                <div class="card-body">
                    <div class="stat-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?= $overdueBills ?></h3>
                        <p>บิลค้างชำระ</p>
                        <small class="text-muted">
                            ยอดรวม ฿<?= number_format($overdueAmount, 2) ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <!-- อัตราการเข้าพัก -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card stat-card occupancy-card">
                <div class="card-body">
                    <div class="stat-icon">
                        <i class="fas fa-home"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?= $occupancyRate ?>%</h3>
                        <p>อัตราการเข้าพัก</p>
                        <small class="text-muted">
                            <?= $occupiedRooms ?>/<?= $totalRooms ?> ห้อง
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <!-- การแจ้งซ่อม -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card stat-card maintenance-card">
                <div class="card-body">
                    <div class="stat-icon">
                        <i class="fas fa-tools"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?= $totalRequests ?></h3>
                        <p>แจ้งซ่อมเดือนนี้</p>
                        <small class="text-muted">
                            รอดำเนินการ <?= $pendingRequests ?> รายการ
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Report Menu Cards -->
    <div class="row mb-4">
        <div class="col-12">
            <h4 class="mb-3">📋 รายงานต่างๆ</h4>
        </div>
        
        <!-- รายงานรายรับ -->
        <div class="col-lg-4 col-md-6 mb-4">
            <div class="card report-menu-card">
                <div class="card-body text-center">
                    <div class="report-icon mb-3">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <h5>รายงานรายรับ</h5>
                    <p class="text-muted">รายรับรายเดือน, รายปี และเปรียบเทียบ</p>
                    <a href="income.php" class="btn btn-primary">
                        <i class="fas fa-eye"></i> ดูรายงาน
                    </a>
                </div>
            </div>
        </div>

        <!-- รายงานผู้ค้างชำระ -->
        <div class="col-lg-4 col-md-6 mb-4">
            <div class="card report-menu-card">
                <div class="card-body text-center">
                    <div class="report-icon mb-3">
                        <i class="fas fa-clock"></i>
                    </div>
                    <h5>รายงานผู้ค้างชำระ</h5>
                    <p class="text-muted">รายชื่อและยอดค้างชำระ</p>
                    <a href="overdue.php" class="btn btn-warning">
                        <i class="fas fa-eye"></i> ดูรายงาน
                    </a>
                </div>
            </div>
        </div>

        <!-- รายงานการเข้าพัก -->
        <div class="col-lg-4 col-md-6 mb-4">
            <div class="card report-menu-card">
                <div class="card-body text-center">
                    <div class="report-icon mb-3">
                        <i class="fas fa-users"></i>
                    </div>
                    <h5>รายงานการเข้าพัก</h5>
                    <p class="text-muted">สถิติการเข้า-ออก และอัตราการเข้าพัก</p>
                    <a href="occupancy.php" class="btn btn-info">
                        <i class="fas fa-eye"></i> ดูรายงาน
                    </a>
                </div>
            </div>
        </div>

        <!-- รายงานการแจ้งซ่อม -->
        <div class="col-lg-4 col-md-6 mb-4">
            <div class="card report-menu-card">
                <div class="card-body text-center">
                    <div class="report-icon mb-3">
                        <i class="fas fa-wrench"></i>
                    </div>
                    <h5>รายงานการแจ้งซ่อม</h5>
                    <p class="text-muted">สถิติการซ่อมแซมและบำรุงรักษา</p>
                    <a href="maintenance.php" class="btn btn-secondary">
                        <i class="fas fa-eye"></i> ดูรายงาน
                    </a>
                </div>
            </div>
        </div>

        <!-- รายงานมิเตอร์ -->
        <div class="col-lg-4 col-md-6 mb-4">
            <div class="card report-menu-card">
                <div class="card-body text-center">
                    <div class="report-icon mb-3">
                        <i class="fas fa-tachometer-alt"></i>
                    </div>
                    <h5>รายงานมิเตอร์</h5>
                    <p class="text-muted">การใช้ไฟฟ้า น้ำ และค่าใช้จ่าย</p>
                    <a href="meters.php" class="btn btn-success">
                        <i class="fas fa-eye"></i> ดูรายงาน
                    </a>
                </div>
            </div>
        </div>

        <!-- รายงานสรุปประจำเดือน -->
        <div class="col-lg-4 col-md-6 mb-4">
            <div class="card report-menu-card">
                <div class="card-body text-center">
                    <div class="report-icon mb-3">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <h5>รายงานสรุปประจำเดือน</h5>
                    <p class="text-muted">รายงานสรุปทุกด้านประจำเดือน</p>
                    <a href="monthly_summary.php" class="btn btn-dark">
                        <i class="fas fa-eye"></i> ดูรายงาน
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Section -->
    <div class="row">
        <!-- รายรับรายเดือน -->
        <div class="col-lg-8 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">📈 รายรับรายเดือน (6 เดือนย้อนหลัง)</h5>
                </div>
                <div class="card-body">
                    <canvas id="monthlyIncomeChart" height="100"></canvas>
                </div>
            </div>
        </div>

        <!-- ห้องที่มีรายได้สูงสุด -->
        <div class="col-lg-4 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">🏆 ห้องรายได้สูงสุด (ปีนี้)</h5>
                </div>
                <div class="card-body">
                    <div class="top-rooms-list">
                        <?php if (!empty($topRooms) && is_array($topRooms)): ?>
                            <?php foreach (array_slice($topRooms, 0, 5) as $index => $room): ?>
                                <div class="top-room-item">
                                    <div class="room-rank">
                                        <?php 
                                        $rankIcons = ['🥇', '🥈', '🥉', '4️⃣', '5️⃣'];
                                        echo isset($rankIcons[$index]) ? $rankIcons[$index] : ($index + 1);
                                        ?>
                                    </div>
                                    <div class="room-info">
                                        <strong>ห้อง <?= htmlspecialchars($room['room_number'] ?? '') ?></strong>
                                        <small class="d-block text-muted"><?= htmlspecialchars($room['room_type'] ?? '') ?></small>
                                    </div>
                                    <div class="room-income">
                                        <strong>฿<?= number_format($room['total_income'] ?? 0, 0) ?></strong>
                                        <small class="d-block text-muted"><?= ($room['bill_count'] ?? 0) ?> บิล</small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center text-muted py-3">
                                <i class="fas fa-info-circle"></i> ไม่มีข้อมูลห้องที่มีรายได้
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.reports-dashboard {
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

/* Stat Cards */
.stat-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    transition: transform 0.3s ease;
    overflow: hidden;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-card .card-body {
    display: flex;
    align-items: center;
    padding: 25px;
}

.stat-icon {
    width: 70px;
    height: 70px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2rem;
    margin-right: 20px;
}

.income-card .stat-icon {
    background: linear-gradient(135deg, #28a745, #20c997);
    color: white;
}

.overdue-card .stat-icon {
    background: linear-gradient(135deg, #dc3545, #fd7e14);
    color: white;
}

.occupancy-card .stat-icon {
    background: linear-gradient(135deg, #007bff, #6610f2);
    color: white;
}

.maintenance-card .stat-icon {
    background: linear-gradient(135deg, #6c757d, #495057);
    color: white;
}

.stat-content h3 {
    margin: 0;
    font-size: 2rem;
    font-weight: 700;
    color: #2c3e50;
}

.stat-content p {
    margin: 5px 0;
    color: #6c757d;
    font-weight: 600;
}

/* Report Menu Cards */
.report-menu-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    height: 100%;
}

.report-menu-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.15);
}

.report-icon {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: linear-gradient(135deg, #f8f9fa, #e9ecef);
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto;
    font-size: 2.5rem;
    color: #495057;
}

.report-menu-card h5 {
    color: #2c3e50;
    font-weight: 600;
}

/* Top Rooms List */
.top-rooms-list {
    max-height: 300px;
    overflow-y: auto;
}

.top-room-item {
    display: flex;
    align-items: center;
    padding: 15px 0;
    border-bottom: 1px solid #f1f3f4;
}

.top-room-item:last-child {
    border-bottom: none;
}

.room-rank {
    font-size: 1.5rem;
    margin-right: 15px;
    width: 40px;
    text-align: center;
}

.room-info {
    flex: 1;
}

.room-income {
    text-align: right;
}

/* Cards */
.card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
}

.card-header {
    background: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
    border-radius: 15px 15px 0 0 !important;
}

/* Buttons */
.btn {
    border-radius: 8px;
    font-weight: 500;
    padding: 8px 20px;
}

.btn-group .btn {
    border-radius: 0;
}

.btn-group .btn:first-child {
    border-radius: 8px 0 0 8px;
}

.btn-group .btn:last-child {
    border-radius: 0 8px 8px 0;
}

/* Responsive */
@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
    }
    
    .stat-card .card-body {
        flex-direction: column;
        text-align: center;
    }
    
    .stat-icon {
        margin-right: 0;
        margin-bottom: 15px;
    }
}
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Monthly Income Chart
const monthlyIncomeData = <?= json_encode(!empty($monthlyIncomeChart) ? $monthlyIncomeChart : []) ?>;

const ctx = document.getElementById('monthlyIncomeChart').getContext('2d');
const monthlyIncomeChart = new Chart(ctx, {
    type: 'line',
    data: {
        labels: monthlyIncomeData.length > 0 ? monthlyIncomeData.map(item => {
            const [year, month] = item.month.split('-');
            return `${month}/${year.slice(-2)}`;
        }) : [],
        datasets: [{
            label: 'รายรับ (บาท)',
            data: monthlyIncomeData.length > 0 ? monthlyIncomeData.map(item => parseFloat(item.total || 0)) : [],
            borderColor: '#28a745',
            backgroundColor: 'rgba(40, 167, 69, 0.1)',
            borderWidth: 3,
            fill: true,
            tension: 0.4,
            pointBackgroundColor: '#28a745',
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
                ticks: {
                    callback: function(value) {
                        return '฿' + value.toLocaleString();
                    }
                },
                grid: {
                    color: 'rgba(0,0,0,0.1)'
                }
            },
            x: {
                grid: {
                    display: false
                }
            }
        },
        elements: {
            point: {
                hoverRadius: 8
            }
        }
    }
});

// Export functions
function exportReport(type) {
    const currentDate = new Date();
    let filename, url;
    
    if (type === 'monthly') {
        const month = currentDate.getMonth() + 1;
        const year = currentDate.getFullYear();
        filename = `รายงานประจำเดือน_${month}_${year}.pdf`;
        url = `export.php?type=monthly&month=${month}&year=${year}`;
    } else if (type === 'yearly') {
        const year = currentDate.getFullYear();
        filename = `รายงานประจำปี_${year}.pdf`;
        url = `export.php?type=yearly&year=${year}`;
    }
    
    // Create download link
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
}

// Auto refresh stats every 5 minutes
setInterval(function() {
    location.reload();
}, 300000);

// Animate numbers on page load
document.addEventListener('DOMContentLoaded', function() {
    const statNumbers = document.querySelectorAll('.stat-content h3');
    
    statNumbers.forEach(element => {
        const finalValue = element.textContent;
        const numericValue = parseFloat(finalValue.replace(/[^0-9.-]+/g, ''));
        
        if (!isNaN(numericValue)) {
            let currentValue = 0;
            const increment = numericValue / 50;
            const timer = setInterval(() => {
                currentValue += increment;
                if (currentValue >= numericValue) {
                    element.textContent = finalValue;
                    clearInterval(timer);
                } else {
                    if (finalValue.includes('฿')) {
                        element.textContent = '฿' + Math.floor(currentValue).toLocaleString();
                    } else if (finalValue.includes('%')) {
                        element.textContent = Math.floor(currentValue) + '%';
                    } else {
                        element.textContent = Math.floor(currentValue);
                    }
                }
            }, 20);
        }
    });
});
</script>

<?php include '../../includes/footer.php'; ?>