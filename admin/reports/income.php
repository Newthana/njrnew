<?php
/**
 * Admin - รายงานรายรับ
 * Income Reports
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
$year = intval($_GET['year'] ?? date('Y'));
$month = intval($_GET['month'] ?? date('n'));
$view = $_GET['view'] ?? 'monthly'; // monthly, yearly, comparison

// ข้อมูลรายรับรายเดือน
if ($view === 'monthly') {
    $monthlyData = $db->select(
        "SELECT 
            DAY(updated_at) as day,
            COUNT(*) as bill_count,
            SUM(total_amount) as total_amount,
            AVG(total_amount) as avg_amount
         FROM bills 
         WHERE status = 'paid' 
           AND YEAR(updated_at) = ? 
           AND MONTH(updated_at) = ?
         GROUP BY DAY(updated_at)
         ORDER BY day",
        [$year, $month]
    );
    
    // รายละเอียดรายรับรายวัน
    $dailyDetails = $db->select(
        "SELECT 
            b.updated_at as paid_date,
            b.total_amount as amount,
            'rent' as bill_type,
            r.room_number,
            CONCAT(t.first_name, ' ', t.last_name) as tenant_name
         FROM bills b
         LEFT JOIN rooms r ON b.room_id = r.id
         LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
         WHERE b.status = 'paid'
           AND YEAR(b.updated_at) = ?
           AND MONTH(b.updated_at) = ?
         ORDER BY b.updated_at DESC, b.total_amount DESC",
        [$year, $month]
    );
    
    // สถิติเดือนนี้
    $monthStats = $db->selectOne(
        "SELECT 
            COUNT(*) as total_bills,
            SUM(total_amount) as total_amount,
            AVG(total_amount) as avg_amount,
            MIN(total_amount) as min_amount,
            MAX(total_amount) as max_amount
         FROM bills 
         WHERE status = 'paid'
           AND YEAR(updated_at) = ?
           AND MONTH(updated_at) = ?",
        [$year, $month]
    );
    
} elseif ($view === 'yearly') {
    // ข้อมูลรายรับรายปี
    $yearlyData = $db->select(
        "SELECT 
            MONTH(updated_at) as month,
            COUNT(*) as bill_count,
            SUM(total_amount) as total_amount,
            AVG(total_amount) as avg_amount
         FROM bills 
         WHERE status = 'paid' AND YEAR(updated_at) = ?
         GROUP BY MONTH(updated_at)
         ORDER BY month",
        [$year]
    );
    
    // สถิติรายปี
    $yearStats = $db->selectOne(
        "SELECT 
            COUNT(*) as total_bills,
            SUM(total_amount) as total_amount,
            AVG(total_amount) as avg_amount,
            MIN(total_amount) as min_amount,
            MAX(total_amount) as max_amount
         FROM bills 
         WHERE status = 'paid' AND YEAR(updated_at) = ?",
        [$year]
    );
    
    // เปรียบเทียบกับปีที่แล้ว
    $lastYearStats = $db->selectOne(
        "SELECT 
            COUNT(*) as total_bills,
            SUM(total_amount) as total_amount
         FROM bills 
         WHERE status = 'paid' AND YEAR(updated_at) = ?",
        [$year - 1]
    );
    
} elseif ($view === 'comparison') {
    // เปรียบเทียบรายรับ 12 เดือนย้อนหลัง
    $comparisonData = $db->select(
        "SELECT 
            DATE_FORMAT(updated_at, '%Y-%m') as period,
            YEAR(updated_at) as year,
            MONTH(updated_at) as month,
            COUNT(*) as bill_count,
            SUM(total_amount) as total_amount
         FROM bills 
         WHERE status = 'paid'
           AND updated_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
         GROUP BY DATE_FORMAT(updated_at, '%Y-%m')
         ORDER BY period"
    );
}

// รายรับตามประเภทบิล
$incomeByType = $db->select(
    "SELECT 
        'rent' as bill_type,
        COUNT(*) as bill_count,
        SUM(total_amount) as total_amount,
        AVG(total_amount) as avg_amount
     FROM bills 
     WHERE status = 'paid'
       AND YEAR(updated_at) = ?
       " . ($view === 'monthly' ? "AND MONTH(updated_at) = ?" : "") . "
     GROUP BY 'rent'
     ORDER BY total_amount DESC",
    $view === 'monthly' ? [$year, $month] : [$year]
);

// ห้องที่มีรายได้สูงสุด
$topRooms = $db->select(
    "SELECT 
        r.room_number,
        r.room_type,
        COUNT(b.id) as bill_count,
        SUM(b.total_amount) as total_amount,
        AVG(b.total_amount) as avg_amount
     FROM rooms r
     INNER JOIN bills b ON r.id = b.room_id
     WHERE b.status = 'paid'
       AND YEAR(b.updated_at) = ?
       " . ($view === 'monthly' ? "AND MONTH(b.updated_at) = ?" : "") . "
     GROUP BY r.id, r.room_number, r.room_type
     ORDER BY total_amount DESC
     LIMIT 10",
    $view === 'monthly' ? [$year, $month] : [$year]
);

$pageTitle = 'รายงานรายรับ';
include '../../includes/header.php';
?>

<div class="income-reports">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>💰 รายงานรายรับ</h1>
            <p>รายงานและสถิติรายรับของหอพัก</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
            <button type="button" class="btn btn-primary" onclick="exportIncomeReport()">
                <i class="fas fa-download"></i> ส่งออก PDF
            </button>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">ประเภทรายงาน</label>
                    <select name="view" class="form-select" onchange="this.form.submit()">
                        <option value="monthly" <?= $view === 'monthly' ? 'selected' : '' ?>>รายเดือน</option>
                        <option value="yearly" <?= $view === 'yearly' ? 'selected' : '' ?>>รายปี</option>
                        <option value="comparison" <?= $view === 'comparison' ? 'selected' : '' ?>>เปรียบเทียบ</option>
                    </select>
                </div>
                
                <?php if ($view === 'monthly'): ?>
                <div class="col-md-3">
                    <label class="form-label">เดือน</label>
                    <select name="month" class="form-select" onchange="this.form.submit()">
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>" <?= $month == $m ? 'selected' : '' ?>>
                                <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>
                <?php endif; ?>
                
                <?php if ($view !== 'comparison'): ?>
                <div class="col-md-3">
                    <label class="form-label">ปี</label>
                    <select name="year" class="form-select" onchange="this.form.submit()">
                        <?php for ($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
                            <option value="<?= $y ?>" <?= $year == $y ? 'selected' : '' ?>><?= $y + 543 ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <?php endif; ?>
                
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-outline-primary">
                        <i class="fas fa-search"></i> ค้นหา
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($view === 'monthly'): ?>
        <!-- Monthly View -->
        <div class="row mb-4">
            <!-- สถิติเดือนนี้ -->
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            📊 รายรับประจำเดือน <?= date('F Y', mktime(0, 0, 0, $month, 1, $year)) ?>
                        </h5>
                    </div>
                    <div class="card-body">
                        <canvas id="dailyIncomeChart" height="100"></canvas>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">📈 สถิติเดือนนี้</h5>
                    </div>
                    <div class="card-body">
                        <div class="stat-item">
                            <div class="stat-label">รายรับรวม</div>
                            <div class="stat-value text-success">
                                ฿<?= number_format($monthStats['total_amount'] ?? 0, 2) ?>
                            </div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-label">จำนวนบิล</div>
                            <div class="stat-value"><?= number_format($monthStats['total_bills'] ?? 0) ?> บิล</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-label">ค่าเฉลี่ยต่อบิล</div>
                            <div class="stat-value">฿<?= number_format($monthStats['avg_amount'] ?? 0, 2) ?></div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-label">บิลสูงสุด</div>
                            <div class="stat-value text-primary">฿<?= number_format($monthStats['max_amount'] ?? 0, 2) ?></div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-label">บิลต่ำสุด</div>
                            <div class="stat-value text-muted">฿<?= number_format($monthStats['min_amount'] ?? 0, 2) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- รายละเอียดรายวัน -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">📅 รายละเอียดรายรับรายวัน</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>วันที่</th>
                                <th>ห้อง</th>
                                <th>ผู้เช่า</th>
                                <th>ประเภท</th>
                                <th class="text-end">จำนวนเงิน</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dailyDetails as $detail): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($detail['paid_date'])) ?></td>
                                    <td>
                                        <?php if ($detail['room_number']): ?>
                                            <span class="badge bg-info">ห้อง <?= htmlspecialchars($detail['room_number']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($detail['tenant_name'] ?? '-') ?></td>
                                    <td>
                                        <?php
                                        $typeColors = [
                                            'rent' => 'primary',
                                            'utilities' => 'success', 
                                            'deposit' => 'warning',
                                            'other' => 'secondary'
                                        ];
                                        $typeTexts = [
                                            'rent' => 'ค่าเช่า',
                                            'utilities' => 'ค่าสาธารณูปโภค',
                                            'deposit' => 'ค่ามัดจำ',
                                            'other' => 'อื่นๆ'
                                        ];
                                        ?>
                                        <span class="badge bg-<?= $typeColors[$detail['bill_type']] ?? 'secondary' ?>">
                                            <?= $typeTexts[$detail['bill_type']] ?? $detail['bill_type'] ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <strong>฿<?= number_format($detail['amount'], 2) ?></strong>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
    <?php elseif ($view === 'yearly'): ?>
        <!-- Yearly View -->
        <div class="row mb-4">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">📊 รายรับประจำปี <?= $year + 543 ?></h5>
                    </div>
                    <div class="card-body">
                        <canvas id="monthlyIncomeChart" height="100"></canvas>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">📈 สถิติปี <?= $year + 543 ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="stat-item">
                            <div class="stat-label">รายรับรวม</div>
                            <div class="stat-value text-success">
                                ฿<?= number_format($yearStats['total_amount'] ?? 0, 2) ?>
                            </div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-label">จำนวนบิล</div>
                            <div class="stat-value"><?= number_format($yearStats['total_bills'] ?? 0) ?> บิล</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-label">เฉลี่ยต่อเดือน</div>
                            <div class="stat-value">฿<?= number_format(($yearStats['total_amount'] ?? 0) / 12, 2) ?></div>
                        </div>
                        
                        <?php if ($lastYearStats['total_amount'] > 0): ?>
                            <?php 
                            $yearChange = (($yearStats['total_amount'] - $lastYearStats['total_amount']) / $lastYearStats['total_amount']) * 100;
                            $changeClass = $yearChange >= 0 ? 'text-success' : 'text-danger';
                            $changeIcon = $yearChange >= 0 ? 'fa-arrow-up' : 'fa-arrow-down';
                            ?>
                            <div class="stat-item">
                                <div class="stat-label">เปรียบเทียบปีที่แล้ว</div>
                                <div class="stat-value <?= $changeClass ?>">
                                    <i class="fas <?= $changeIcon ?>"></i>
                                    <?= abs(round($yearChange, 1)) ?>%
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
    <?php elseif ($view === 'comparison'): ?>
        <!-- Comparison View -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">📊 เปรียบเทียบรายรับ 12 เดือนย้อนหลัง</h5>
            </div>
            <div class="card-body">
                <canvas id="comparisonChart" height="100"></canvas>
            </div>
        </div>
    <?php endif; ?>

    <!-- รายรับตามประเภทและห้องที่มีรายได้สูงสุด -->
    <div class="row">
        <!-- รายรับตามประเภทบิล -->
        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">🏷️ รายรับตามประเภทบิล</h5>
                </div>
                <div class="card-body">
                    <canvas id="incomeByTypeChart" height="150"></canvas>
                </div>
            </div>
        </div>
        
        <!-- ห้องที่มีรายได้สูงสุด -->
        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">🏆 ห้องรายได้สูงสุด</h5>
                </div>
                <div class="card-body">
                    <div class="top-rooms-list">
                        <?php foreach ($topRooms as $index => $room): ?>
                            <div class="top-room-item">
                                <div class="room-rank">
                                    <?php 
                                    if ($index < 3) {
                                        $rankIcons = ['🥇', '🥈', '🥉'];
                                        echo $rankIcons[$index];
                                    } else {
                                        echo $index + 1;
                                    }
                                    ?>
                                </div>
                                <div class="room-info">
                                    <strong>ห้อง <?= htmlspecialchars($room['room_number']) ?></strong>
                                    <small class="d-block text-muted">
                                        <?= htmlspecialchars($room['room_type']) ?> • <?= $room['bill_count'] ?> บิล
                                    </small>
                                </div>
                                <div class="room-income">
                                    <strong class="text-success">฿<?= number_format($room['total_amount'], 0) ?></strong>
                                    <small class="d-block text-muted">
                                        เฉลี่ย ฿<?= number_format($room['avg_amount'], 0) ?>
                                    </small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.income-reports {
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

.stat-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 0;
    border-bottom: 1px solid #f1f3f4;
}

.stat-item:last-child {
    border-bottom: none;
}

.stat-label {
    color: #6c757d;
    font-weight: 500;
}

.stat-value {
    font-weight: 600;
    font-size: 1.1rem;
}

.top-rooms-list {
    max-height: 400px;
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
    font-weight: 600;
}

.room-info {
    flex: 1;
}

.room-income {
    text-align: right;
}

.table th {
    border-top: none;
    font-weight: 600;
    color: #495057;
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

<?php if ($view === 'monthly'): ?>
// Daily Income Chart
const dailyData = <?= json_encode($monthlyData) ?>;
const ctx1 = document.getElementById('dailyIncomeChart').getContext('2d');
const dailyIncomeChart = new Chart(ctx1, {
    type: 'bar',
    data: {
        labels: dailyData.map(item => `${item.day}/${<?= $month ?>}`),
        datasets: [{
            label: 'รายรับ (บาท)',
            data: dailyData.map(item => item.total_amount),
            backgroundColor: chartColors.success + '80',
            borderColor: chartColors.success,
            borderWidth: 2,
            borderRadius: 6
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
                }
            }
        }
    }
});
<?php endif; ?>

<?php if ($view === 'yearly'): ?>
// Monthly Income Chart
const monthlyData = <?= json_encode($yearlyData) ?>;
const monthNames = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

const ctx2 = document.getElementById('monthlyIncomeChart').getContext('2d');
const monthlyIncomeChart = new Chart(ctx2, {
    type: 'line',
    data: {
        labels: monthNames,
        datasets: [{
            label: 'รายรับ (บาท)',
            data: monthNames.map((_, index) => {
                const monthData = monthlyData.find(item => item.month === index + 1);
                return monthData ? monthData.total_amount : 0;
            }),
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
                ticks: {
                    callback: function(value) {
                        return '฿' + value.toLocaleString();
                    }
                }
            }
        }
    }
});
<?php endif; ?>

<?php if ($view === 'comparison'): ?>
// Comparison Chart
const comparisonData = <?= json_encode($comparisonData) ?>;
const ctx3 = document.getElementById('comparisonChart').getContext('2d');
const comparisonChart = new Chart(ctx3, {
    type: 'line',
    data: {
        labels: comparisonData.map(item => {
            const [year, month] = item.period.split('-');
            return `${month}/${year.slice(-2)}`;
        }),
        datasets: [{
            label: 'รายรับ (บาท)',
            data: comparisonData.map(item => item.total_amount),
            borderColor: chartColors.info,
            backgroundColor: chartColors.info + '20',
            borderWidth: 3,
            fill: true,
            tension: 0.4,
            pointBackgroundColor: chartColors.info,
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
                }
            }
        }
    }
});
<?php endif; ?>

// Income by Type Chart
const incomeByTypeData = <?= json_encode($incomeByType) ?>;
const typeColors = ['#007bff', '#28a745', '#ffc107', '#dc3545', '#17a2b8', '#6c757d'];

const ctx4 = document.getElementById('incomeByTypeChart').getContext('2d');
const incomeByTypeChart = new Chart(ctx4, {
    type: 'doughnut',
    data: {
        labels: incomeByTypeData.map(item => {
            const typeTexts = {
                'rent': 'ค่าเช่า',
                'utilities': 'ค่าสาธารณูปโภค',
                'deposit': 'ค่ามัดจำ',
                'other': 'อื่นๆ'
            };
            return typeTexts[item.bill_type] || item.bill_type;
        }),
        datasets: [{
            data: incomeByTypeData.map(item => item.total_amount),
            backgroundColor: typeColors.slice(0, incomeByTypeData.length),
            borderWidth: 2,
            borderColor: '#fff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    padding: 20,
                    usePointStyle: true
                }
            }
        }
    }
});

// Export function
function exportIncomeReport() {
    const params = new URLSearchParams(window.location.search);
    params.set('export', 'pdf');
    window.open(`income_export.php?${params.toString()}`, '_blank');
}
</script>

<?php include '../../includes/footer.php'; ?>