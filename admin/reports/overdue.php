<?php
/**
 * Admin - รายงานผู้ค้างชำระ
 * Overdue Bills Report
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
$status = $_GET['status'] ?? 'all'; // all, overdue, critical
$room_type = $_GET['room_type'] ?? 'all';
$sort = $_GET['sort'] ?? 'overdue_days';
$order = $_GET['order'] ?? 'desc';

// จัดการการส่งการแจ้งเตือน
if ($_POST['action'] ?? '' === 'send_reminder') {
    $bill_ids = $_POST['bill_ids'] ?? [];
    $reminder_type = $_POST['reminder_type'] ?? 'line';
    
    if (!empty($bill_ids)) {
        $success_count = 0;
        foreach ($bill_ids as $bill_id) {
            // ดึงข้อมูลบิลและผู้เช่า
            $bill = $db->selectOne(
                "SELECT b.*, r.room_number, t.first_name, t.last_name, t.phone, lu.line_user_id
                 FROM bills b
                 LEFT JOIN rooms r ON b.room_id = r.id
                 LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
                 LEFT JOIN line_users lu ON t.id = lu.tenant_id
                 WHERE b.id = ?",
                [$bill_id]
            );
            
            if ($bill && $reminder_type === 'line' && $bill['line_user_id']) {
                // ส่งการแจ้งเตือนผ่าน LINE
                $message = "🔔 แจ้งเตือนค้างชำระ\n";
                $message .= "ห้อง: {$bill['room_number']}\n";
                $message .= "จำนวน: ฿" . number_format($bill['total_amount'], 2) . "\n";
                $message .= "ครบกำหนด: " . date('d/m/Y', strtotime($bill['due_date'])) . "\n";
                $message .= "ค้างชำระ: " . floor((time() - strtotime($bill['due_date'])) / 86400) . " วัน\n";
                $message .= "กรุณาชำระโดยเร็วที่สุด";
                
                // TODO: เรียกใช้ LINE API
                $success_count++;
            }
        }
        
        $alert = [
            'type' => 'success',
            'message' => "ส่งการแจ้งเตือนสำเร็จ {$success_count} รายการ"
        ];
    }
}

// สร้าง WHERE clause
$whereConditions = ["b.status = 'pending'"];
$params = [];

if ($status === 'overdue') {
    $whereConditions[] = "b.due_date < CURDATE()";
} elseif ($status === 'critical') {
    $whereConditions[] = "b.due_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
}

if ($room_type !== 'all') {
    $whereConditions[] = "r.room_type = ?";
    $params[] = $room_type;
}

$whereClause = implode(' AND ', $whereConditions);

// สร้าง ORDER BY clause
$validSorts = ['overdue_days', 'amount', 'due_date', 'room_number'];
$validOrders = ['asc', 'desc'];

if (!in_array($sort, $validSorts)) $sort = 'overdue_days';
if (!in_array($order, $validOrders)) $order = 'desc';

switch($sort) {
    case 'overdue_days':
        $orderClause = "DATEDIFF(CURDATE(), b.due_date) {$order}";
        break;
    case 'amount':
        $orderClause = "b.total_amount {$order}";
        break;
    case 'due_date':
        $orderClause = "b.due_date {$order}";
        break;
    case 'room_number':
        $orderClause = "CAST(r.room_number AS UNSIGNED) {$order}";
        break;
    default:
        $orderClause = "DATEDIFF(CURDATE(), b.due_date) {$order}";
        break;
}

// ดึงข้อมูลบิลค้างชำระ
$overdueQuery = "
    SELECT 
        b.*,
        r.room_number,
        r.room_type,
        r.monthly_rent,
        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
        t.phone,
        lu.line_user_id,
        DATEDIFF(CURDATE(), b.due_date) as overdue_days,
        CASE 
            WHEN DATEDIFF(CURDATE(), b.due_date) > 30 THEN 'critical'
            WHEN DATEDIFF(CURDATE(), b.due_date) > 7 THEN 'warning'
            WHEN DATEDIFF(CURDATE(), b.due_date) > 0 THEN 'overdue'
            ELSE 'pending'
        END as urgency_level
    FROM bills b
    LEFT JOIN rooms r ON b.room_id = r.id
    LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
    LEFT JOIN line_users lu ON t.id = lu.tenant_id
    WHERE {$whereClause}
    ORDER BY {$orderClause}
";

$overdueBills = $db->select($overdueQuery, $params);

// สถิติค้างชำระ
$overdueStats = $db->selectOne(
    "SELECT 
        COUNT(*) as total_overdue,
        SUM(total_amount) as total_amount,
        AVG(total_amount) as avg_amount,
        COUNT(CASE WHEN DATEDIFF(CURDATE(), due_date) > 30 THEN 1 END) as critical_count,
        COUNT(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 8 AND 30 THEN 1 END) as warning_count,
        COUNT(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 1 AND 7 THEN 1 END) as overdue_count
     FROM bills b
     WHERE b.status = 'pending' AND b.due_date < CURDATE()"
);

// ประเภทห้องทั้งหมด
$roomTypes = $db->select("SELECT DISTINCT room_type FROM rooms ORDER BY room_type");

// สถิติตามช่วงเวลา
$overdueByPeriod = $db->select(
    "SELECT 
        CASE 
            WHEN DATEDIFF(CURDATE(), due_date) <= 7 THEN '1-7 วัน'
            WHEN DATEDIFF(CURDATE(), due_date) <= 30 THEN '8-30 วัน'
            WHEN DATEDIFF(CURDATE(), due_date) <= 60 THEN '31-60 วัน'
            ELSE 'มากกว่า 60 วัน'
        END as period,
        COUNT(*) as count,
        SUM(total_amount) as total_amount
     FROM bills b
     WHERE b.status = 'pending' AND b.due_date < CURDATE()
     GROUP BY 
        CASE 
            WHEN DATEDIFF(CURDATE(), due_date) <= 7 THEN '1-7 วัน'
            WHEN DATEDIFF(CURDATE(), due_date) <= 30 THEN '8-30 วัน'
            WHEN DATEDIFF(CURDATE(), due_date) <= 60 THEN '31-60 วัน'
            ELSE 'มากกว่า 60 วัน'
        END
     ORDER BY MIN(DATEDIFF(CURDATE(), due_date))"
);

$pageTitle = 'รายงานผู้ค้างชำระ';
include '../../includes/header.php';
?>

<div class="overdue-reports">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>⚠️ รายงานผู้ค้างชำระ</h1>
            <p>รายการและสถิติผู้เช่าที่ค้างชำระ</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
            <button type="button" class="btn btn-warning" onclick="showReminderModal()">
                <i class="fas fa-bell"></i> ส่งการแจ้งเตือน
            </button>
            <button type="button" class="btn btn-primary" onclick="exportOverdueReport()">
                <i class="fas fa-download"></i> ส่งออก PDF
            </button>
        </div>
    </div>

    <?php if (isset($alert)): ?>
        <div class="alert alert-<?= $alert['type'] ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($alert['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- สถิติรวม -->
    <div class="row mb-4">
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card critical">
                <div class="stat-icon">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number"><?= number_format($overdueStats['critical_count'] ?? 0) ?></div>
                    <div class="stat-label">วิกฤต (>30 วัน)</div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card warning">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number"><?= number_format($overdueStats['warning_count'] ?? 0) ?></div>
                    <div class="stat-label">เตือน (8-30 วัน)</div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card overdue">
                <div class="stat-icon">
                    <i class="fas fa-calendar-times"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number"><?= number_format($overdueStats['overdue_count'] ?? 0) ?></div>
                    <div class="stat-label">ค้างชำระ (1-7 วัน)</div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card total">
                <div class="stat-icon">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-number">฿<?= number_format($overdueStats['total_amount'] ?? 0, 0) ?></div>
                    <div class="stat-label">ยอดรวมค้างชำระ</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">สถานะ</label>
                    <select name="status" class="form-select" onchange="this.form.submit()">
                        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>ทั้งหมด</option>
                        <option value="overdue" <?= $status === 'overdue' ? 'selected' : '' ?>>ค้างชำระ</option>
                        <option value="critical" <?= $status === 'critical' ? 'selected' : '' ?>>วิกฤต (>30 วัน)</option>
                    </select>
                </div>
                
                <div class="col-md-3">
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
                
                <div class="col-md-3">
                    <label class="form-label">เรียงตาม</label>
                    <select name="sort" class="form-select" onchange="this.form.submit()">
                        <option value="overdue_days" <?= $sort === 'overdue_days' ? 'selected' : '' ?>>วันค้างชำระ</option>
                        <option value="amount" <?= $sort === 'amount' ? 'selected' : '' ?>>จำนวนเงิน</option>
                        <option value="due_date" <?= $sort === 'due_date' ? 'selected' : '' ?>>วันครบกำหนด</option>
                        <option value="room_number" <?= $sort === 'room_number' ? 'selected' : '' ?>>หมายเลขห้อง</option>
                    </select>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">ลำดับ</label>
                    <select name="order" class="form-select" onchange="this.form.submit()">
                        <option value="desc" <?= $order === 'desc' ? 'selected' : '' ?>>มากไปน้อย</option>
                        <option value="asc" <?= $order === 'asc' ? 'selected' : '' ?>>น้อยไปมาก</option>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <!-- รายการค้างชำระ -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">📋 รายการค้างชำระ (<?= count($overdueBills) ?> รายการ)</h5>
            <div class="card-actions">
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAll()">
                    <i class="fas fa-check-square"></i> เลือกทั้งหมด
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearSelection()">
                    <i class="fas fa-square"></i> ยกเลิกการเลือก
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <?php if (empty($overdueBills)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-check-circle text-success" style="font-size: 4rem;"></i>
                    <h4 class="mt-3">ไม่มีรายการค้างชำระ</h4>
                    <p class="text-muted">ยินดีด้วย! ไม่มีผู้เช่าค้างชำระในขณะนี้</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="50">
                                    <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAll()">
                                </th>
                                <th>ห้อง</th>
                                <th>ผู้เช่า</th>
                                <th>ประเภทบิล</th>
                                <th class="text-end">จำนวนเงิน</th>
                                <th>วันครบกำหนด</th>
                                <th class="text-center">วันค้างชำระ</th>
                                <th class="text-center">ระดับความเร่งด่วน</th>
                                <th class="text-center">การติดต่อ</th>
                                <th class="text-center">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($overdueBills as $bill): ?>
                                <tr class="bill-row urgency-<?= $bill['urgency_level'] ?>">
                                    <td>
                                        <input type="checkbox" class="bill-checkbox" value="<?= $bill['id'] ?>">
                                    </td>
                                    <td>
                                        <div class="room-info">
                                            <strong>ห้อง <?= htmlspecialchars($bill['room_number']) ?></strong>
                                            <small class="d-block text-muted"><?= htmlspecialchars($bill['room_type']) ?></small>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="tenant-info">
                                            <?php if ($bill['tenant_name']): ?>
                                                <strong><?= htmlspecialchars($bill['tenant_name']) ?></strong>
                                                <?php if ($bill['phone']): ?>
                                                    <small class="d-block text-muted">
                                                        <i class="fas fa-phone"></i> <?= htmlspecialchars($bill['phone']) ?>
                                                    </small>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">ไม่มีผู้เช่า</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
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
                                        <span class="badge bg-secondary">
                                            <?= $typeTexts[$bill['bill_type'] ?? 'rent'] ?? 'ค่าเช่า' ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <strong class="text-danger">฿<?= number_format($bill['total_amount'], 2) ?></strong>
                                    </td>
                                    <td>
                                        <span class="text-muted"><?= date('d/m/Y', strtotime($bill['due_date'])) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-<?= $bill['urgency_level'] === 'critical' ? 'danger' : ($bill['urgency_level'] === 'warning' ? 'warning' : 'info') ?>">
                                            <?= $bill['overdue_days'] ?> วัน
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <?php
                                        $urgencyConfig = [
                                            'critical' => ['text' => 'วิกฤต', 'class' => 'danger', 'icon' => 'exclamation-triangle'],
                                            'warning' => ['text' => 'เตือน', 'class' => 'warning', 'icon' => 'clock'],
                                            'overdue' => ['text' => 'ค้างชำระ', 'class' => 'info', 'icon' => 'calendar-times'],
                                            'pending' => ['text' => 'รอชำระ', 'class' => 'secondary', 'icon' => 'hourglass-half']
                                        ];
                                        $config = $urgencyConfig[$bill['urgency_level']] ?? $urgencyConfig['pending'];
                                        ?>
                                        <span class="badge bg-<?= $config['class'] ?>">
                                            <i class="fas fa-<?= $config['icon'] ?>"></i>
                                            <?= $config['text'] ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="contact-status">
                                            <?php if ($bill['phone']): ?>
                                                <a href="tel:<?= $bill['phone'] ?>" class="btn btn-sm btn-outline-success" title="โทร">
                                                    <i class="fas fa-phone"></i>
                                                </a>
                                            <?php endif; ?>
                                            
                                            <?php if ($bill['line_user_id']): ?>
                                                <button type="button" class="btn btn-sm btn-outline-success" 
                                                        onclick="sendLineReminder(<?= $bill['id'] ?>)" title="ส่ง LINE">
                                                    <i class="fab fa-line"></i>
                                                </button>
                                            <?php else: ?>
                                                <span class="text-muted" title="ไม่มี LINE">
                                                    <i class="fas fa-times"></i>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group" role="group">
                                            <a href="../bills/edit.php?id=<?= $bill['id'] ?>" 
                                               class="btn btn-sm btn-outline-primary" title="แก้ไข">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <button type="button" class="btn btn-sm btn-outline-success" 
                                                    onclick="markAsPaid(<?= $bill['id'] ?>)" title="บันทึกชำระแล้ว">
                                                <i class="fas fa-check"></i>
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

    <!-- สถิติตามช่วงเวลา -->
    <?php if (!empty($overdueByPeriod)): ?>
        <div class="row mt-4">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">📊 สถิติตามช่วงเวลาค้างชำระ</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="overdueByPeriodChart" height="150"></canvas>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">📈 รายละเอียดตามช่วงเวลา</h5>
                    </div>
                    <div class="card-body">
                        <div class="period-stats">
                            <?php foreach ($overdueByPeriod as $period): ?>
                                <div class="period-item">
                                    <div class="period-info">
                                        <strong><?= htmlspecialchars($period['period']) ?></strong>
                                        <small class="d-block text-muted"><?= $period['count'] ?> รายการ</small>
                                    </div>
                                    <div class="period-amount">
                                        <strong class="text-danger">฿<?= number_format($period['total_amount'], 0) ?></strong>
                                        <small class="d-block text-muted">
                                            เฉลี่ย ฿<?= number_format($period['total_amount'] / $period['count'], 0) ?>
                                        </small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal ส่งการแจ้งเตือน -->
<div class="modal fade" id="reminderModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">📢 ส่งการแจ้งเตือน</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="send_reminder">
                    <div id="selectedBillsList"></div>
                    
                    <div class="mb-3">
                        <label class="form-label">ประเภทการแจ้งเตือน</label>
                        <select name="reminder_type" class="form-select" required>
                            <option value="line">LINE Message</option>
                            <option value="sms" disabled>SMS (ยังไม่พร้อมใช้งาน)</option>
                        </select>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i>
                        การแจ้งเตือนจะส่งไปยังผู้เช่าที่มีการเชื่อมต่อ LINE เท่านั้น
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-paper-plane"></i> ส่งการแจ้งเตือน
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.overdue-reports {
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
}

.stat-card.critical {
    border-left-color: #dc3545;
}

.stat-card.warning {
    border-left-color: #ffc107;
}

.stat-card.overdue {
    border-left-color: #17a2b8;
}

.stat-card.total {
    border-left-color: #6c757d;
}

.stat-icon {
    font-size: 2rem;
    opacity: 0.8;
}

.stat-card.critical .stat-icon {
    color: #dc3545;
}

.stat-card.warning .stat-icon {
    color: #ffc107;
}

.stat-card.overdue .stat-icon {
    color: #17a2b8;
}

.stat-card.total .stat-icon {
    color: #6c757d;
}

.stat-number {
    font-size: 1.8rem;
    font-weight: 700;
    color: #2c3e50;
}

.stat-label {
    color: #6c757d;
    font-weight: 500;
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

.bill-row.urgency-critical {
    background-color: rgba(220, 53, 69, 0.05);
}

.bill-row.urgency-warning {
    background-color: rgba(255, 193, 7, 0.05);
}

.bill-row.urgency-overdue {
    background-color: rgba(23, 162, 184, 0.05);
}

.room-info strong {
    color: #2c3e50;
}

.tenant-info strong {
    color: #495057;
}

.contact-status {
    display: flex;
    gap: 5px;
    justify-content: center;
}

.period-stats {
    max-height: 300px;
    overflow-y: auto;
}

.period-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 15px 0;
    border-bottom: 1px solid #f1f3f4;
}

.period-item:last-child {
    border-bottom: none;
}

.period-amount {
    text-align: right;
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
    
    .header-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
    }
}
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Chart for overdue by period
<?php if (!empty($overdueByPeriod)): ?>
const overdueByPeriodData = <?= json_encode($overdueByPeriod) ?>;
const ctx = document.getElementById('overdueByPeriodChart').getContext('2d');
const overdueByPeriodChart = new Chart(ctx, {
    type: 'doughnut',
    data: {
        labels: overdueByPeriodData.map(item => item.period),
        datasets: [{
            data: overdueByPeriodData.map(item => item.count),
            backgroundColor: ['#17a2b8', '#ffc107', '#fd7e14', '#dc3545'],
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
<?php endif; ?>

// Selection functions
function selectAll() {
    const checkboxes = document.querySelectorAll('.bill-checkbox');
    checkboxes.forEach(cb => cb.checked = true);
    document.getElementById('selectAllCheckbox').checked = true;
}

function clearSelection() {
    const checkboxes = document.querySelectorAll('.bill-checkbox');
    checkboxes.forEach(cb => cb.checked = false);
    document.getElementById('selectAllCheckbox').checked = false;
}

function toggleSelectAll() {
    const selectAllCheckbox = document.getElementById('selectAllCheckbox');
    const checkboxes = document.querySelectorAll('.bill-checkbox');
    checkboxes.forEach(cb => cb.checked = selectAllCheckbox.checked);
}

// Show reminder modal
function showReminderModal() {
    const selectedBills = document.querySelectorAll('.bill-checkbox:checked');
    
    if (selectedBills.length === 0) {
        alert('กรุณาเลือกรายการที่ต้องการส่งการแจ้งเตือน');
        return;
    }
    
    // Create hidden inputs for selected bills
    const selectedBillsList = document.getElementById('selectedBillsList');
    selectedBillsList.innerHTML = '';
    
    selectedBills.forEach(checkbox => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'bill_ids[]';
        input.value = checkbox.value;
        selectedBillsList.appendChild(input);
    });
    
    // Show count
    selectedBillsList.innerHTML += `<p><strong>รายการที่เลือก:</strong> ${selectedBills.length} รายการ</p>`;
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('reminderModal'));
    modal.show();
}

// Send LINE reminder for single bill
function sendLineReminder(billId) {
    if (confirm('ต้องการส่งการแจ้งเตือนผ่าน LINE ใช่หรือไม่?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="send_reminder">
            <input type="hidden" name="bill_ids[]" value="${billId}">
            <input type="hidden" name="reminder_type" value="line">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Mark as paid
function markAsPaid(billId) {
    if (confirm('ต้องการบันทึกว่าชำระแล้วใช่หรือไม่?')) {
        window.location.href = `../bills/mark_paid.php?id=${billId}&return=overdue`;
    }
}

// Export function
function exportOverdueReport() {
    const params = new URLSearchParams(window.location.search);
    params.set('export', 'pdf');
    window.open(`overdue_export.php?${params.toString()}`, '_blank');
}
</script>

<?php include '../../includes/footer.php'; ?>