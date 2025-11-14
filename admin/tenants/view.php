<?php
/**
 * Admin - ดูรายละเอียดผู้เช่า
 * View Tenant Details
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
$tenant_id = intval($_GET['id'] ?? 0);

if ($tenant_id <= 0) {
    header('Location: index.php');
    exit;
}

// ดึงข้อมูลผู้เช่า
$tenant = $db->selectOne(
    "SELECT t.*, r.room_number, r.room_type, r.monthly_rent, r.deposit,
            DATE_FORMAT(t.move_in_date, '%d/%m/%Y') as formatted_move_in,
            DATE_FORMAT(t.contract_end_date, '%d/%m/%Y') as formatted_contract_end,
            DATE_FORMAT(t.created_at, '%d/%m/%Y %H:%i') as formatted_created_at,
            u.full_name as created_by_name,
            DATEDIFF(t.contract_end_date, CURDATE()) as days_until_contract_end
     FROM tenants t
     LEFT JOIN rooms r ON t.room_id = r.id
     LEFT JOIN users u ON t.created_by = u.id
     WHERE t.id = ?",
    [$tenant_id]
);

if (!$tenant) {
    header('Location: index.php?error=tenant_not_found');
    exit;
}

// ดึงประวัติการชำระเงิน
$payments = $db->select(
    "SELECT p.*, b.bill_number, b.period_month, b.period_year,
            DATE_FORMAT(p.payment_date, '%d/%m/%Y') as formatted_payment_date,
            u.full_name as created_by_name
     FROM payments p
     LEFT JOIN bills b ON p.bill_id = b.id
     LEFT JOIN users u ON p.created_by = u.id
     WHERE p.tenant_id = ?
     ORDER BY p.payment_date DESC
     LIMIT 10",
    [$tenant_id]
);

// ดึงบิลล่าสุด
$recent_bills = $db->select(
    "SELECT b.*, 
            DATE_FORMAT(b.due_date, '%d/%m/%Y') as formatted_due_date,
            DATE_FORMAT(b.created_at, '%d/%m/%Y') as formatted_created_at
     FROM bills b
     WHERE b.tenant_id = ?
     ORDER BY b.created_at DESC
     LIMIT 5",
    [$tenant_id]
);

// ดึงประวัติการย้ายห้อง
$room_history = $db->select(
    "SELECT th.*, r.room_number, r.room_type,
            DATE_FORMAT(th.move_date, '%d/%m/%Y') as formatted_move_date,
            u.full_name as created_by_name
     FROM tenant_history th
     LEFT JOIN rooms r ON th.room_id = r.id
     LEFT JOIN users u ON th.created_by = u.id
     WHERE th.tenant_id = ?
     ORDER BY th.move_date DESC",
    [$tenant_id]
);

// สถานะและสี
$status_colors = [
    'active' => 'success',
    'inactive' => 'secondary',
    'pending' => 'warning'
];

$status_texts = [
    'active' => 'อยู่อาศัย',
    'inactive' => 'ย้ายออก',
    'pending' => 'รอเข้าพัก'
];

$bill_status_colors = [
    'pending' => 'warning',
    'paid' => 'success',
    'overdue' => 'danger',
    'cancelled' => 'secondary'
];

$bill_status_texts = [
    'pending' => 'รอชำระ',
    'paid' => 'ชำระแล้ว',
    'overdue' => 'เกินกำหนด',
    'cancelled' => 'ยกเลิก'
];

include '../../includes/header.php';
?>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">👤 ข้อมูลผู้เช่า</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="../index.php">หน้าหลัก</a></li>
                    <li class="breadcrumb-item"><a href="index.php">จัดการผู้เช่า</a></li>
                    <li class="breadcrumb-item active"><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></li>
                </ol>
            </nav>
        </div>
        <div>
            <a href="index.php" class="btn btn-secondary me-2">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
            <a href="edit.php?id=<?= $tenant['id'] ?>" class="btn btn-primary">
                <i class="fas fa-edit"></i> แก้ไข
            </a>
        </div>
    </div>

    <div class="row">
        <!-- ข้อมูลส่วนตัว -->
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">📋 ข้อมูลส่วนตัว</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <td class="fw-bold">ชื่อ-นามสกุล:</td>
                                    <td><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">เลขบัตรประชาชน:</td>
                                    <td><?= htmlspecialchars($tenant['id_card']) ?></td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">เบอร์โทรศัพท์:</td>
                                    <td>
                                        <?php if ($tenant['phone']): ?>
                                            <a href="tel:<?= htmlspecialchars($tenant['phone']) ?>">
                                                <?= htmlspecialchars($tenant['phone']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">อีเมล:</td>
                                    <td>
                                        <?php if ($tenant['email']): ?>
                                            <a href="mailto:<?= htmlspecialchars($tenant['email']) ?>">
                                                <?= htmlspecialchars($tenant['email']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">ที่อยู่:</td>
                                    <td>
                                        <?php if ($tenant['address']): ?>
                                            <?= nl2br(htmlspecialchars($tenant['address'])) ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <td class="fw-bold">สถานะ:</td>
                                    <td>
                                        <span class="badge bg-<?= $status_colors[$tenant['status']] ?>">
                                            <?= $status_texts[$tenant['status']] ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">วันที่เข้าพัก:</td>
                                    <td><?= $tenant['formatted_move_in'] ?></td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">วันสิ้นสุดสัญญา:</td>
                                    <td>
                                        <?= $tenant['formatted_contract_end'] ?>
                                        <?php if ($tenant['status'] === 'active' && $tenant['days_until_contract_end'] !== null): ?>
                                            <?php if ($tenant['days_until_contract_end'] < 0): ?>
                                                <br><small class="text-danger">หมดอายุแล้ว <?= abs($tenant['days_until_contract_end']) ?> วัน</small>
                                            <?php elseif ($tenant['days_until_contract_end'] <= 30): ?>
                                                <br><small class="text-warning">เหลือ <?= $tenant['days_until_contract_end'] ?> วัน</small>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">ระยะเวลาสัญญา:</td>
                                    <td><?= $tenant['contract_duration'] ?> เดือน</td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">วันที่สร้างข้อมูล:</td>
                                    <td>
                                        <?= $tenant['formatted_created_at'] ?>
                                        <?php if ($tenant['created_by_name']): ?>
                                            <br><small class="text-muted">โดย <?= htmlspecialchars($tenant['created_by_name']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ข้อมูลผู้ติดต่อฉุกเฉิน -->
            <?php if ($tenant['emergency_contact_name'] || $tenant['emergency_contact_phone']): ?>
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">🚨 ข้อมูลผู้ติดต่อฉุกเฉิน</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="fw-bold">ชื่อ-นามสกุล:</label>
                                    <div><?= htmlspecialchars($tenant['emergency_contact_name'] ?? '-') ?></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="fw-bold">เบอร์โทรศัพท์:</label>
                                    <div>
                                        <?php if ($tenant['emergency_contact_phone']): ?>
                                            <a href="tel:<?= htmlspecialchars($tenant['emergency_contact_phone']) ?>">
                                                <?= htmlspecialchars($tenant['emergency_contact_phone']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php if ($tenant['emergency_contact_relationship']): ?>
                            <div class="row">
                                <div class="col-12">
                                    <div class="mb-3">
                                        <label class="fw-bold">ความสัมพันธ์:</label>
                                        <div><?= htmlspecialchars($tenant['emergency_contact_relationship']) ?></div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- หมายเหตุ -->
            <?php if ($tenant['notes']): ?>
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">📝 หมายเหตุ</h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info mb-0">
                            <?= nl2br(htmlspecialchars($tenant['notes'])) ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- ข้อมูลห้องพักและการจัดการ -->
        <div class="col-lg-4">
            <!-- ข้อมูลห้องพัก -->
            <?php if ($tenant['room_number']): ?>
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">🏠 ข้อมูลห้องพัก</h5>
                    </div>
                    <div class="card-body">
                        <div class="text-center mb-3">
                            <h3 class="text-primary">ห้อง <?= htmlspecialchars($tenant['room_number']) ?></h3>
                            <p class="text-muted mb-0"><?= htmlspecialchars($tenant['room_type']) ?></p>
                        </div>
                        <table class="table table-borderless table-sm">
                            <tr>
                                <td class="fw-bold">ค่าเช่า:</td>
                                <td class="text-end">฿<?= number_format($tenant['monthly_rent']) ?>/เดือน</td>
                            </tr>
                            <tr>
                                <td class="fw-bold">เงินมัดจำ:</td>
                                <td class="text-end">฿<?= number_format($tenant['deposit']) ?></td>
                            </tr>
                        </table>
                        <div class="d-grid">
                            <a href="../rooms/view.php?id=<?= $tenant['room_id'] ?>" class="btn btn-outline-primary btn-sm">
                                <i class="fas fa-home"></i> ดูข้อมูลห้อง
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- การจัดการ -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">⚡ การจัดการ</h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="edit.php?id=<?= $tenant['id'] ?>" class="btn btn-primary">
                            <i class="fas fa-edit"></i> แก้ไขข้อมูล
                        </a>
                        
                        <a href="../bills/index.php?tenant=<?= $tenant['id'] ?>" class="btn btn-info">
                            <i class="fas fa-file-invoice"></i> ดูบิลทั้งหมด
                        </a>
                        
                        <a href="../payments/index.php?tenant=<?= $tenant['id'] ?>" class="btn btn-success">
                            <i class="fas fa-money-bill-wave"></i> ประวัติการชำระ
                        </a>
                        
                        <?php if ($tenant['status'] === 'active'): ?>
                            <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#moveOutModal">
                                <i class="fas fa-sign-out-alt"></i> ย้ายออก
                            </button>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-danger" onclick="confirmDelete(<?= $tenant['id'] ?>)">
                            <i class="fas fa-trash"></i> ลบข้อมูล
                        </button>
                    </div>
                </div>
            </div>

            <!-- สถิติ -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">📊 สถิติ</h5>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-6">
                            <h4 class="text-primary"><?= count($payments) ?></h4>
                            <small class="text-muted">ครั้งที่ชำระ</small>
                        </div>
                        <div class="col-6">
                            <h4 class="text-info"><?= count($recent_bills) ?></h4>
                            <small class="text-muted">บิลล่าสุด</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ประวัติการชำระเงิน -->
    <?php if (!empty($payments)): ?>
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">💰 ประวัติการชำระเงิน (10 ครั้งล่าสุด)</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>วันที่ชำระ</th>
                                <th>บิล</th>
                                <th>จำนวนเงิน</th>
                                <th>วิธีชำระ</th>
                                <th>สถานะ</th>
                                <th>ผู้บันทึก</th>
                                <th>การดำเนินการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td><?= $payment['formatted_payment_date'] ?></td>
                                    <td>
                                        <?php if ($payment['bill_number']): ?>
                                            <a href="../bills/view.php?id=<?= $payment['bill_id'] ?>">
                                                <?= htmlspecialchars($payment['bill_number']) ?>
                                            </a>
                                            <br><small class="text-muted"><?= $payment['period_month'] ?>/<?= $payment['period_year'] ?></small>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fw-bold">฿<?= number_format($payment['amount']) ?></td>
                                    <td><?= htmlspecialchars($payment['payment_method']) ?></td>
                                    <td>
                                        <span class="badge bg-<?= $payment['status'] === 'completed' ? 'success' : 'warning' ?>">
                                            <?= $payment['status'] === 'completed' ? 'สำเร็จ' : 'รอดำเนินการ' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small><?= htmlspecialchars($payment['created_by_name'] ?? '-') ?></small>
                                    </td>
                                    <td>
                                        <a href="../payments/view.php?id=<?= $payment['id'] ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="text-center">
                    <a href="../payments/index.php?tenant=<?= $tenant['id'] ?>" class="btn btn-outline-primary">
                        ดูประวัติทั้งหมด
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- บิลล่าสุด -->
    <?php if (!empty($recent_bills)): ?>
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">📄 บิลล่าสุด</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>เลขที่บิล</th>
                                <th>งวด</th>
                                <th>จำนวนเงิน</th>
                                <th>กำหนดชำระ</th>
                                <th>สถานะ</th>
                                <th>การดำเนินการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_bills as $bill): ?>
                                <tr>
                                    <td>
                                        <a href="../bills/view.php?id=<?= $bill['id'] ?>">
                                            <?= htmlspecialchars($bill['bill_number']) ?>
                                        </a>
                                    </td>
                                    <td><?= $bill['period_month'] ?>/<?= $bill['period_year'] ?></td>
                                    <td class="fw-bold">฿<?= number_format($bill['total_amount']) ?></td>
                                    <td><?= $bill['formatted_due_date'] ?></td>
                                    <td>
                                        <span class="badge bg-<?= $bill_status_colors[$bill['status']] ?>">
                                            <?= $bill_status_texts[$bill['status']] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="../bills/view.php?id=<?= $bill['id'] ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <?php if ($bill['status'] === 'pending'): ?>
                                            <a href="../bills/edit.php?id=<?= $bill['id'] ?>" class="btn btn-sm btn-outline-warning">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="text-center">
                    <a href="../bills/index.php?tenant=<?= $tenant['id'] ?>" class="btn btn-outline-primary">
                        ดูบิลทั้งหมด
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- ประวัติการย้ายห้อง -->
    <?php if (!empty($room_history)): ?>
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">🏠 ประวัติการย้ายห้อง</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>วันที่</th>
                                <th>ห้อง</th>
                                <th>ประเภท</th>
                                <th>การดำเนินการ</th>
                                <th>ผู้บันทึก</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($room_history as $history): ?>
                                <tr>
                                    <td><?= $history['formatted_move_date'] ?></td>
                                    <td>ห้อง <?= htmlspecialchars($history['room_number']) ?></td>
                                    <td><?= htmlspecialchars($history['room_type']) ?></td>
                                    <td>
                                        <span class="badge bg-<?= $history['action'] === 'move_in' ? 'success' : 'warning' ?>">
                                            <?= $history['action'] === 'move_in' ? 'เข้าพัก' : 'ย้ายออก' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small><?= htmlspecialchars($history['created_by_name'] ?? '-') ?></small>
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

<!-- Modal ย้ายออก -->
<?php if ($tenant['status'] === 'active'): ?>
    <div class="modal fade" id="moveOutModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">ย้ายออก - <?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="move_out.php" method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="tenant_id" value="<?= $tenant['id'] ?>">
                        
                        <div class="mb-3">
                            <label for="move_out_date" class="form-label">วันที่ย้ายออก <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="move_out_date" name="move_out_date" 
                                   value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="move_out_reason" class="form-label">เหตุผลในการย้ายออก</label>
                            <textarea class="form-control" id="move_out_reason" name="move_out_reason" rows="3" 
                                      placeholder="ระบุเหตุผล (ถ้ามี)"></textarea>
                        </div>
                        
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>คำเตือน:</strong> การย้ายออกจะทำให้:
                            <ul class="mb-0 mt-2">
                                <li>สถานะผู้เช่าเปลี่ยนเป็น "ย้ายออก"</li>
                                <li>ห้องพักจะว่างและพร้อมให้เช่าใหม่</li>
                                <li>ไม่สามารถยกเลิกการดำเนินการนี้ได้</li>
                            </ul>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" class="btn btn-warning">
                            <i class="fas fa-sign-out-alt"></i> ยืนยันย้ายออก
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
function confirmDelete(tenantId) {
    if (confirm('คุณแน่ใจหรือไม่ที่จะลบข้อมูลผู้เช่านี้?\n\nการลบจะไม่สามารถกู้คืนได้')) {
        window.location.href = 'delete.php?id=' + tenantId;
    }
}
</script>

<style>
.card {
    border: none;
    box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
    margin-bottom: 1.5rem;
}

.card-header {
    background-color: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
    padding: 1rem 1.25rem;
}

.table-borderless td {
    border: none;
    padding: 0.5rem 0;
}

.table-borderless td:first-child {
    width: 40%;
    color: #6c757d;
}

.badge {
    font-size: 0.875em;
}

.btn-sm {
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
}

.alert {
    border: none;
    border-radius: 0.5rem;
}

.text-primary {
    color: #0d6efd !important;
}

.text-muted {
    color: #6c757d !important;
}

.fw-bold {
    font-weight: 600 !important;
}

.d-grid {
    display: grid;
}

.gap-2 {
    gap: 0.5rem;
}

@media (max-width: 768px) {
    .col-lg-4 {
        margin-top: 1rem;
    }
    
    .table-responsive {
        font-size: 0.875rem;
    }
}
</style>

<?php include '../../includes/footer.php'; ?>