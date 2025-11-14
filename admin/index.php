<?php
/**
 * Admin Panel - หน้าหลักสำหรับจัดการระบบหอพัก
 * Main Admin Dashboard for Dormitory Management System
 */

// เริ่มต้น session และโหลดไฟล์ที่จำเป็น
define('SYSTEM_ACCESS', true);
require_once '../includes/init.php';
require_once '../includes/auth.php';

// ตรวจสอบการเข้าสู่ระบบและสิทธิ์แอดมิน
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../login.php');
    exit;
}

$db = Database::getInstance();
$user = [
    'id' => $_SESSION['user_id'],
    'username' => $_SESSION['username'],
    'full_name' => $_SESSION['full_name'],
    'email' => $_SESSION['email'],
    'role' => $_SESSION['user_role']
];

// ดึงข้อมูลสถิติสำหรับ Dashboard
$stats = [];

// จำนวนห้องทั้งหมด
$stats['total_rooms'] = $db->selectOne("SELECT COUNT(*) as count FROM rooms")['count'] ?? 0;

// จำนวนห้องที่ว่าง
$stats['vacant_rooms'] = $db->selectOne(
    "SELECT COUNT(*) as count FROM rooms WHERE status = 'vacant'"
)['count'] ?? 0;

// จำนวนผู้เช่าทั้งหมด
$stats['total_tenants'] = $db->selectOne(
    "SELECT COUNT(*) as count FROM tenants WHERE status = 'active'"
)['count'] ?? 0;

// จำนวนบิลที่ค้างชำระ
$stats['overdue_bills'] = $db->selectOne(
    "SELECT COUNT(*) as count FROM bills 
     WHERE status = 'pending' AND due_date < CURDATE()"
)['count'] ?? 0;

// จำนวนคำขอซ่อมแซมที่รอดำเนินการ
$stats['pending_maintenance'] = $db->selectOne(
    "SELECT COUNT(*) as count FROM maintenance_requests 
     WHERE status IN ('pending', 'in_progress')"
)['count'] ?? 0;

// รายได้ในเดือนนี้
$stats['monthly_income'] = $db->selectOne(
    "SELECT COALESCE(SUM(total_amount), 0) as income FROM bills 
     WHERE status = 'paid' AND MONTH(paid_date) = MONTH(CURDATE()) 
     AND YEAR(paid_date) = YEAR(CURDATE())"
)['income'] ?? 0;

// ดึงข้อมูลกิจกรรมล่าสุด
$recent_activities = $db->select(
    "SELECT 
        'payment' as type, 
        CONCAT(t.first_name, ' ', t.last_name) as description,
        r.room_number,
        b.total_amount as amount,
        b.paid_date as created_at
     FROM bills b
     JOIN tenants t ON b.tenant_id = t.id
     JOIN rooms r ON t.room_id = r.id
     WHERE b.status = 'paid' AND b.paid_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
     
     UNION ALL
     
     SELECT 
        'maintenance' as type,
        CONCAT(t.first_name, ' ', t.last_name, ': ', LEFT(mr.description, 50)) as description,
        r.room_number,
        NULL as amount,
        mr.created_at
     FROM maintenance_requests mr
     JOIN tenants t ON mr.tenant_id = t.id
     JOIN rooms r ON t.room_id = r.id
     WHERE mr.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
     
     ORDER BY created_at DESC
     LIMIT 10"
);

// ดึงข้อมูลบิลที่ครบกำหนดในสัปดาห์นี้
$upcoming_bills = $db->select(
    "SELECT b.*, t.first_name, t.last_name, r.room_number,
            DATEDIFF(b.due_date, CURDATE()) as days_until_due
     FROM bills b
     JOIN tenants t ON b.tenant_id = t.id
     JOIN rooms r ON t.room_id = r.id
     WHERE b.status = 'pending' 
     AND b.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     ORDER BY b.due_date ASC
     LIMIT 10"
);

$pageTitle = 'Admin Dashboard';
include '../includes/header.php';
?>

<div class="admin-dashboard">
    <!-- Header Section -->
    <div class="dashboard-header">
        <div class="header-content">
            <h1>🏢 Admin Dashboard</h1>
            <p>ยินดีต้อนรับ, <?= htmlspecialchars($user['full_name'] ?? $user['username']) ?></p>
        </div>
        <div class="header-actions">
            <span class="current-time"><?= formatThaiDate(date('Y-m-d H:i:s')) ?></span>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="stats-grid">
        <div class="stat-card rooms">
            <div class="stat-icon">🏠</div>
            <div class="stat-content">
                <h3><?= number_format($stats['total_rooms']) ?></h3>
                <p>ห้องทั้งหมด</p>
                <small><?= $stats['vacant_rooms'] ?> ห้องว่าง</small>
            </div>
        </div>

        <div class="stat-card tenants">
            <div class="stat-icon">👥</div>
            <div class="stat-content">
                <h3><?= number_format($stats['total_tenants']) ?></h3>
                <p>ผู้เช่าทั้งหมด</p>
                <small>ที่อยู่อาศัยอยู่</small>
            </div>
        </div>

        <div class="stat-card bills <?= $stats['overdue_bills'] > 0 ? 'warning' : '' ?>">
            <div class="stat-icon">💰</div>
            <div class="stat-content">
                <h3><?= number_format($stats['overdue_bills']) ?></h3>
                <p>บิลค้างชำระ</p>
                <small>ที่เกินกำหนด</small>
            </div>
        </div>

        <div class="stat-card maintenance <?= $stats['pending_maintenance'] > 0 ? 'warning' : '' ?>">
            <div class="stat-icon">🔧</div>
            <div class="stat-content">
                <h3><?= number_format($stats['pending_maintenance']) ?></h3>
                <p>คำขอซ่อมแซม</p>
                <small>รอดำเนินการ</small>
            </div>
        </div>

        <div class="stat-card income">
            <div class="stat-icon">📈</div>
            <div class="stat-content">
                <h3>฿<?= number_format($stats['monthly_income'], 2) ?></h3>
                <p>รายได้เดือนนี้</p>
                <small>จากการชำระบิล</small>
            </div>
        </div>
    </div>

    <!-- Quick Actions 
    <div class="quick-actions">
        <h2>การดำเนินการด่วน</h2>
        <div class="action-grid">
            <a href="rooms/" class="action-card">
                <div class="action-icon">🏠</div>
                <h3>จัดการห้องพัก</h3>
                <p>เพิ่ม แก้ไข ห้องพัก</p>
            </a>

            <a href="tenants/" class="action-card">
                <div class="action-icon">👥</div>
                <h3>จัดการผู้เช่า</h3>
                <p>ข้อมูลผู้เช่าและสัญญา</p>
            </a>

            <a href="bills/" class="action-card">
                <div class="action-icon">💰</div>
                <h3>จัดการบิล</h3>
                <p>สร้างและติดตามบิล</p>
            </a>

            <a href="maintenance/" class="action-card">
                <div class="action-icon">🔧</div>
                <h3>คำขอซ่อมแซม</h3>
                <p>จัดการคำขอซ่อมแซม</p>
            </a>

            <a href="reports/" class="action-card">
                <div class="action-icon">📊</div>
                <h3>รายงาน</h3>
                <p>รายงานและสstatistics</p>
            </a>

            <a href="settings/" class="action-card">
                <div class="action-icon">⚙️</div>
                <h3>ตั้งค่าระบบ</h3>
                <p>การตั้งค่าทั่วไป</p>
            </a>
        </div>
    </div>
    -->

    <!-- Main Content Grid -->
    <div class="content-grid">
        <!-- Recent Activities -->
        <div class="content-card">
            <div class="card-header">
                <h2>📋 กิจกรรมล่าสุด</h2>
                <a href="activities/" class="view-all">ดูทั้งหมด</a>
            </div>
            <div class="card-content">
                <?php if (empty($recent_activities)): ?>
                    <div class="empty-state">
                        <p>ไม่มีกิจกรรมในช่วง 7 วันที่ผ่านมา</p>
                    </div>
                <?php else: ?>
                    <div class="activity-list">
                        <?php foreach ($recent_activities as $activity): ?>
                            <div class="activity-item <?= $activity['type'] ?>">
                                <div class="activity-icon">
                                    <?= $activity['type'] === 'payment' ? '💰' : '🔧' ?>
                                </div>
                                <div class="activity-content">
                                    <p class="activity-description"><?= htmlspecialchars($activity['description']) ?></p>
                                    <div class="activity-meta">
                                        <span class="room">ห้อง <?= htmlspecialchars($activity['room_number']) ?></span>
                                        <?php if ($activity['amount']): ?>
                                            <span class="amount">฿<?= number_format($activity['amount'], 2) ?></span>
                                        <?php endif; ?>
                                        <span class="time"><?= formatThaiDate($activity['created_at']) ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Upcoming Bills -->
        <div class="content-card">
            <div class="card-header">
                <h2>⏰ บิลที่ครบกำหนดในสัปดาห์นี้</h2>
                <a href="bills/?filter=upcoming" class="view-all">ดูทั้งหมด</a>
            </div>
            <div class="card-content">
                <?php if (empty($upcoming_bills)): ?>
                    <div class="empty-state">
                        <p>ไม่มีบิลที่ครบกำหนดในสัปดาห์นี้</p>
                    </div>
                <?php else: ?>
                    <div class="bill-list">
                        <?php foreach ($upcoming_bills as $bill): ?>
                            <div class="bill-item <?= $bill['days_until_due'] <= 0 ? 'overdue' : ($bill['days_until_due'] <= 3 ? 'warning' : '') ?>">
                                <div class="bill-info">
                                    <h4><?= htmlspecialchars($bill['first_name'] . ' ' . $bill['last_name']) ?></h4>
                                    <p>ห้อง <?= htmlspecialchars($bill['room_number']) ?></p>
                                    <p class="amount">฿<?= number_format($bill['total_amount'], 2) ?></p>
                                </div>
                                <div class="bill-status">
                                    <?php if ($bill['days_until_due'] <= 0): ?>
                                        <span class="status overdue">เกินกำหนด <?= abs($bill['days_until_due']) ?> วัน</span>
                                    <?php else: ?>
                                        <span class="status due">อีก <?= $bill['days_until_due'] ?> วัน</span>
                                    <?php endif; ?>
                                    <small><?= formatThaiDate($bill['due_date']) ?></small>
                                </div>
                                <div class="bill-actions">
                                    <a href="bills/view.php?id=<?= $bill['id'] ?>" class="btn btn-sm">ดู</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
.admin-dashboard {
    padding: 20px;
    max-width: 1400px;
    margin: 0 auto;
}

.dashboard-header {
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

.current-time {
    font-size: 0.9rem;
    opacity: 0.9;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    gap: 20px;
    transition: transform 0.2s;
}

.stat-card:hover {
    transform: translateY(-2px);
}

.stat-card.warning {
    border-left: 4px solid #f39c12;
}

.stat-icon {
    font-size: 2.5rem;
    opacity: 0.8;
}

.stat-content h3 {
    margin: 0 0 5px 0;
    font-size: 2rem;
    color: #2c3e50;
}

.stat-content p {
    margin: 0 0 5px 0;
    color: #7f8c8d;
    font-weight: 500;
}

.stat-content small {
    color: #95a5a6;
    font-size: 0.85rem;
}

.quick-actions {
    margin-bottom: 30px;
}

.quick-actions h2 {
    margin-bottom: 20px;
    color: #2c3e50;
}

.action-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
}

.action-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    text-decoration: none;
    color: inherit;
    text-align: center;
    transition: all 0.2s;
}

.action-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    text-decoration: none;
    color: inherit;
}

.action-icon {
    font-size: 2.5rem;
    margin-bottom: 15px;
}

.action-card h3 {
    margin: 0 0 10px 0;
    color: #2c3e50;
    font-size: 1.1rem;
}

.action-card p {
    margin: 0;
    color: #7f8c8d;
    font-size: 0.9rem;
}

.content-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 30px;
}

.content-card {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    overflow: hidden;
}

.card-header {
    padding: 20px;
    border-bottom: 1px solid #ecf0f1;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.card-header h2 {
    margin: 0;
    color: #2c3e50;
    font-size: 1.3rem;
}

.view-all {
    color: #3498db;
    text-decoration: none;
    font-size: 0.9rem;
}

.view-all:hover {
    text-decoration: underline;
}

.card-content {
    padding: 20px;
}

.empty-state {
    text-align: center;
    color: #95a5a6;
    padding: 40px 20px;
}

.activity-list, .bill-list {
    max-height: 400px;
    overflow-y: auto;
}

.activity-item {
    display: flex;
    align-items: flex-start;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid #ecf0f1;
}

.activity-item:last-child {
    border-bottom: none;
}

.activity-icon {
    font-size: 1.5rem;
    margin-top: 2px;
}

.activity-content {
    flex: 1;
}

.activity-description {
    margin: 0 0 8px 0;
    color: #2c3e50;
    font-weight: 500;
}

.activity-meta {
    display: flex;
    gap: 15px;
    font-size: 0.85rem;
    color: #7f8c8d;
}

.bill-item {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid #ecf0f1;
}

.bill-item:last-child {
    border-bottom: none;
}

.bill-item.overdue {
    background-color: #fdf2f2;
    margin: 0 -20px;
    padding: 15px 20px;
}

.bill-item.warning {
    background-color: #fef9e7;
    margin: 0 -20px;
    padding: 15px 20px;
}

.bill-info {
    flex: 1;
}

.bill-info h4 {
    margin: 0 0 5px 0;
    color: #2c3e50;
}

.bill-info p {
    margin: 0 0 3px 0;
    color: #7f8c8d;
    font-size: 0.9rem;
}

.bill-info .amount {
    color: #27ae60;
    font-weight: 600;
}

.bill-status {
    text-align: center;
    margin-right: 15px;
}

.status {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.8rem;
    font-weight: 500;
}

.status.overdue {
    background-color: #e74c3c;
    color: white;
}

.status.due {
    background-color: #f39c12;
    color: white;
}

.bill-actions .btn {
    padding: 6px 12px;
    background-color: #3498db;
    color: white;
    text-decoration: none;
    border-radius: 4px;
    font-size: 0.85rem;
}

.bill-actions .btn:hover {
    background-color: #2980b9;
    text-decoration: none;
    color: white;
}

@media (max-width: 768px) {
    .dashboard-header {
        flex-direction: column;
        text-align: center;
        gap: 10px;
    }
    
    .stats-grid {
        grid-template-columns: 1fr;
    }
    
    .action-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .content-grid {
        grid-template-columns: 1fr;
    }
    
    .activity-meta {
        flex-direction: column;
        gap: 5px;
    }
}
</style>

<?php include '../includes/footer.php'; ?>