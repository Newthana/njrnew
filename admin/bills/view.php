<?php
/**
 * Admin - ดูรายละเอียดบิล
 * View Bill Details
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
$bill_id = intval($_GET['id'] ?? 0);

if ($bill_id <= 0) {
    header('Location: index.php');
    exit;
}

// ดึงข้อมูลบิล
$bill = $db->selectOne(
    "SELECT b.*, 
            t.first_name, t.last_name, t.phone, t.email, t.id_card,
            r.room_number, r.room_type, r.monthly_rent,
            DATE_FORMAT(b.due_date, '%d/%m/%Y') as formatted_due_date,
            DATE_FORMAT(b.created_at, '%d/%m/%Y %H:%i') as formatted_created_at,
            u.full_name as created_by_name
     FROM bills b
     LEFT JOIN tenants t ON b.tenant_id = t.id
     LEFT JOIN rooms r ON b.room_id = r.id
     LEFT JOIN users u ON b.created_by = u.id
     WHERE b.id = ?",
    [$bill_id]
);

if (!$bill) {
    header('Location: index.php?error=bill_not_found');
    exit;
}

// ดึงประวัติการชำระเงิน
$payments = $db->select(
    "SELECT p.*, 
            DATE_FORMAT(p.payment_date, '%d/%m/%Y') as formatted_payment_date,
            u.full_name as created_by_name
     FROM payments p
     LEFT JOIN users u ON p.created_by = u.id
     WHERE p.bill_id = ?
     ORDER BY p.created_at DESC",
    [$bill_id]
);

// คำนวณยอดที่ชำระแล้ว
$total_paid = 0;
foreach ($payments as $payment) {
    if ($payment['status'] === 'confirmed') {
        $total_paid += $payment['amount'];
    }
}

$remaining_amount = $bill['total_amount'] - $total_paid;

// กำหนดสีสถานะ
$status_colors = [
    'pending' => 'warning',
    'paid' => 'success',
    'overdue' => 'danger',
    'cancelled' => 'secondary'
];

$status_texts = [
    'pending' => 'รอชำระ',
    'paid' => 'ชำระแล้ว',
    'overdue' => 'เกินกำหนด',
    'cancelled' => 'ยกเลิก'
];

include '../../includes/header.php';
?>

<div class="container-fluid">
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h1 class="h3 mb-0">รายละเอียดบิล #<?= htmlspecialchars($bill['bill_number']) ?></h1>
                <p class="text-muted">ดูข้อมูลรายละเอียดบิลและประวัติการชำระเงิน</p>
            </div>
            <div>
                <a href="index.php" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> กลับ
                </a>
                <a href="edit.php?id=<?= $bill['id'] ?>" class="btn btn-primary">
                    <i class="fas fa-edit"></i> แก้ไข
                </a>
                <button type="button" class="btn btn-danger" onclick="confirmDelete(<?= $bill['id'] ?>)">
                    <i class="fas fa-trash"></i> ลบ
                </button>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- ข้อมูลบิล -->
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">ข้อมูลบิล</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <td class="fw-bold">เลขที่บิล:</td>
                                    <td><?= htmlspecialchars($bill['bill_number']) ?></td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">เดือน/ปี:</td>
                                    <td><?= $bill['bill_month'] ?>/<?= $bill['bill_year'] ?></td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">กำหนดชำระ:</td>
                                    <td><?= $bill['formatted_due_date'] ?></td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">สถานะ:</td>
                                    <td>
                                        <span class="badge bg-<?= $status_colors[$bill['status']] ?>">
                                            <?= $status_texts[$bill['status']] ?>
                                        </span>
                                    </td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <td class="fw-bold">ผู้เช่า:</td>
                                    <td><?= htmlspecialchars(($bill['first_name'] ?? '') . ' ' . ($bill['last_name'] ?? '')) ?></td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">ห้อง:</td>
                                    <td><?= htmlspecialchars($bill['room_number'] ?? '-') ?> (<?= htmlspecialchars($bill['room_type'] ?? '-') ?>)</td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">เบอร์โทร:</td>
                                    <td><?= htmlspecialchars($bill['phone'] ?? '-') ?></td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">สร้างโดย:</td>
                                    <td><?= htmlspecialchars($bill['created_by_name'] ?? '-') ?></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- รายละเอียดค่าใช้จ่าย -->
            <div class="card mt-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">รายละเอียดค่าใช้จ่าย</h5>
                </div>
                <div class="card-body">
                    <table class="table">
                        <tbody>
                            <tr>
                                <td>ค่าเช่าห้อง</td>
                                <td class="text-end"><?= number_format($bill['rent_amount'], 2) ?> บาท</td>
                            </tr>
                            <?php if ($bill['deposit_amount'] > 0): ?>
                            <tr>
                                <td>เงินมัดจำ</td>
                                <td class="text-end"><?= number_format($bill['deposit_amount'], 2) ?> บาท</td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($bill['water_amount'] > 0): ?>
                            <tr>
                                <td>ค่าน้ำ</td>
                                <td class="text-end"><?= number_format($bill['water_amount'], 2) ?> บาท</td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($bill['electric_amount'] > 0): ?>
                            <tr>
                                <td>ค่าไฟ</td>
                                <td class="text-end"><?= number_format($bill['electric_amount'], 2) ?> บาท</td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($bill['other_charges'] > 0): ?>
                            <tr>
                                <td>ค่าใช้จ่ายอื่นๆ</td>
                                <td class="text-end"><?= number_format($bill['other_charges'], 2) ?> บาท</td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($bill['discount'] > 0): ?>
                            <tr class="text-success">
                                <td>ส่วนลด</td>
                                <td class="text-end">-<?= number_format($bill['discount'], 2) ?> บาท</td>
                            </tr>
                            <?php endif; ?>
                            <tr class="table-active fw-bold">
                                <td>รวมทั้งสิ้น</td>
                                <td class="text-end"><?= number_format($bill['total_amount'], 2) ?> บาท</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- สรุปการชำระเงิน -->
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">สรุปการชำระเงิน</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between">
                            <span>ยอดรวม:</span>
                            <span class="fw-bold"><?= number_format($bill['total_amount'], 2) ?> บาท</span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span>ชำระแล้ว:</span>
                            <span class="text-success"><?= number_format($total_paid, 2) ?> บาท</span>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between">
                            <span class="fw-bold">คงเหลือ:</span>
                            <span class="fw-bold <?= $remaining_amount > 0 ? 'text-danger' : 'text-success' ?>">
                                <?= number_format($remaining_amount, 2) ?> บาท
                            </span>
                        </div>
                    </div>
                    
                    <?php if ($remaining_amount > 0): ?>
                    <a href="payment.php?id=<?= $bill['id'] ?>" class="btn btn-success w-100">
                        <i class="fas fa-money-bill"></i> บันทึกการชำระเงิน
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ประวัติการชำระเงิน -->
            <?php if (!empty($payments)): ?>
            <div class="card mt-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">ประวัติการชำระเงิน</h5>
                </div>
                <div class="card-body">
                    <?php foreach ($payments as $payment): ?>
                    <div class="payment-item mb-3 pb-3 border-bottom">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="fw-bold"><?= number_format($payment['amount'], 2) ?> บาท</div>
                                <small class="text-muted"><?= $payment['formatted_payment_date'] ?></small>
                                <br>
                                <small class="text-muted">โดย: <?= htmlspecialchars($payment['created_by_name']) ?></small>
                            </div>
                            <span class="badge bg-<?= $payment['status'] === 'confirmed' ? 'success' : 'warning' ?>">
                                <?= $payment['status'] === 'confirmed' ? 'ยืนยัน' : 'รอยืนยัน' ?>
                            </span>
                        </div>
                        <?php if ($payment['note']): ?>
                        <div class="mt-2">
                            <small class="text-muted">หมายเหตุ: <?= htmlspecialchars($payment['note']) ?></small>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal ยืนยันการลบ -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">ยืนยันการลบ</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>คุณแน่ใจหรือไม่ที่จะลบบิลนี้? การดำเนินการนี้ไม่สามารถยกเลิกได้</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">ลบ</button>
            </div>
        </div>
    </div>
</div>

<script>
function confirmDelete(billId) {
    const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
    modal.show();
    
    document.getElementById('confirmDeleteBtn').onclick = function() {
        window.location.href = 'delete.php?id=' + billId;
    };
}
</script>

<?php include '../../includes/footer.php'; ?>