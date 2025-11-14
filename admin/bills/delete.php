<?php
/**
 * Admin - ลบบิล
 * Delete Bill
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
$errors = [];
$success = false;

if ($bill_id <= 0) {
    header('Location: index.php?error=invalid_bill_id');
    exit;
}

// ดึงข้อมูลบิล
$bill = $db->selectOne(
    "SELECT b.*, 
            t.first_name, t.last_name, t.phone,
            r.room_number, r.room_type
     FROM bills b
     LEFT JOIN tenants t ON b.tenant_id = t.id
     LEFT JOIN rooms r ON b.room_id = r.id
     WHERE b.id = ?",
    [$bill_id]
);

if (!$bill) {
    header('Location: index.php?error=bill_not_found');
    exit;
}

// ตรวจสอบว่าบิลมีการชำระเงินแล้วหรือไม่
$payments = $db->select(
    "SELECT COUNT(*) as payment_count FROM payments WHERE bill_id = ?",
    [$bill_id]
);

$has_payments = $payments[0]['payment_count'] > 0;

// จัดการการลบ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    $force_delete = isset($_POST['force_delete']) && $_POST['force_delete'] === '1';
    
    // ตรวจสอบว่าสามารถลบได้หรือไม่
    if ($has_payments && !$force_delete) {
        $errors[] = 'ไม่สามารถลบบิลที่มีการชำระเงินแล้วได้ กรุณาเลือก "บังคับลบ" หากต้องการลบ';
    } else {
        try {
            $db->getConnection()->beginTransaction();
            
            // ลบข้อมูลการชำระเงิน (ถ้ามี)
            if ($has_payments) {
                $deleted_payments = $db->delete(
                    "DELETE FROM payments WHERE bill_id = ?",
                    [$bill_id]
                );
            }
            
            // ลบประวัติบิล
            $db->delete(
                "DELETE FROM bill_history WHERE bill_id = ?",
                [$bill_id]
            );
            
            // ลบบิล
            $deleted = $db->delete(
                "DELETE FROM bills WHERE id = ?",
                [$bill_id]
            );
            
            if (!$deleted) {
                throw new Exception('ไม่สามารถลบบิลได้');
            }
            
            // บันทึกประวัติการลบ
            $db->insert(
                "INSERT INTO system_logs (action, description, user_id, created_at) 
                 VALUES ('delete_bill', ?, ?, NOW())",
                [
                    "ลบบิล #{$bill['bill_number']} ของ {$bill['first_name']} {$bill['last_name']}",
                    $_SESSION['user_id']
                ]
            );
            
            $db->getConnection()->commit();
            $success = true;
            
            // Redirect หลังจากลบสำเร็จ
            header('Location: index.php?success=bill_deleted');
            exit;
            
        } catch (Exception $e) {
            $db->getConnection()->rollBack();
            $errors[] = 'เกิดข้อผิดพลาดในการลบบิล: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'ลบบิล';
include '../../includes/header.php';
?>

<div class="container-fluid">
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h1 class="h3 mb-0">ลบบิล #<?= htmlspecialchars($bill['bill_number']) ?></h1>
                <p class="text-muted">ยืนยันการลบบิลและข้อมูลที่เกี่ยวข้อง</p>
            </div>
            <div>
                <a href="view.php?id=<?= $bill['id'] ?>" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> กลับ
                </a>
            </div>
        </div>
    </div>

    <!-- Error Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <h5>เกิดข้อผิดพลาด:</h5>
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <!-- คำเตือน -->
            <div class="alert alert-warning">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-triangle fa-2x me-3"></i>
                    <div>
                        <h5 class="alert-heading mb-1">คำเตือน!</h5>
                        <p class="mb-0">การลบบิลจะไม่สามารถกู้คืนได้ กรุณาตรวจสอบข้อมูลให้แน่ใจก่อนดำเนินการ</p>
                    </div>
                </div>
            </div>

            <!-- ข้อมูลบิลที่จะลบ -->
            <div class="card">
                <div class="card-header bg-danger text-white">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-trash"></i> ข้อมูลบิลที่จะลบ
                    </h5>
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
                                    <td class="fw-bold">ผู้เช่า:</td>
                                    <td><?= htmlspecialchars(($bill['first_name'] ?? '') . ' ' . ($bill['last_name'] ?? '')) ?></td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">ห้อง:</td>
                                    <td><?= htmlspecialchars($bill['room_number'] ?? '-') ?> (<?= htmlspecialchars($bill['room_type'] ?? '-') ?>)</td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">เดือน/ปี:</td>
                                    <td><?= $bill['bill_month'] ?>/<?= $bill['bill_year'] ?></td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <td class="fw-bold">ยอดรวม:</td>
                                    <td class="text-end"><?= number_format($bill['total_amount'], 2) ?> บาท</td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">สถานะ:</td>
                                    <td>
                                        <?php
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
                                        $color = $status_colors[$bill['status']] ?? 'secondary';
                                        $text = $status_texts[$bill['status']] ?? $bill['status'];
                                        ?>
                                        <span class="badge bg-<?= $color ?>"><?= $text ?></span>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">วันครบกำหนด:</td>
                                    <td><?= date('d/m/Y', strtotime($bill['due_date'])) ?></td>
                                </tr>
                                <tr>
                                    <td class="fw-bold">สร้างเมื่อ:</td>
                                    <td><?= date('d/m/Y H:i', strtotime($bill['created_at'])) ?></td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <?php if (!empty($bill['notes'])): ?>
                        <div class="mt-3">
                            <strong>หมายเหตุ:</strong>
                            <p class="text-muted"><?= nl2br(htmlspecialchars($bill['notes'] ?? '')) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ข้อมูลการชำระเงิน (ถ้ามี) -->
            <?php if ($has_payments): ?>
                <div class="card mt-3">
                    <div class="card-header bg-warning">
                        <h6 class="card-title mb-0">
                            <i class="fas fa-exclamation-circle"></i> บิลนี้มีประวัติการชำระเงิน
                        </h6>
                    </div>
                    <div class="card-body">
                        <?php
                        $payment_details = $db->select(
                            "SELECT p.*, pm.method_name 
                             FROM payments p
                             LEFT JOIN payment_methods pm ON p.payment_method_id = pm.id
                             WHERE p.bill_id = ?
                             ORDER BY p.payment_date DESC",
                            [$bill_id]
                        );
                        ?>
                        
                        <p class="text-warning mb-3">
                            <i class="fas fa-info-circle"></i> 
                            การลบบิลนี้จะลบประวัติการชำระเงินทั้งหมด (<?= count($payment_details) ?> รายการ)
                        </p>
                        
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>วันที่ชำระ</th>
                                        <th>จำนวนเงิน</th>
                                        <th>วิธีชำระ</th>
                                        <th>หมายเหตุ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($payment_details as $payment): ?>
                                        <tr>
                                            <td><?= date('d/m/Y', strtotime($payment['payment_date'])) ?></td>
                                            <td class="text-end"><?= number_format($payment['amount'], 2) ?></td>
                                            <td><?= htmlspecialchars($payment['method_name'] ?? 'ไม่ระบุ') ?></td>
                                            <td><?= htmlspecialchars($payment['notes']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- ฟอร์มยืนยันการลบ -->
            <div class="card mt-3">
                <div class="card-body">
                    <form method="POST" onsubmit="return confirmDelete()">
                        <?php if ($has_payments): ?>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" id="force_delete" name="force_delete" value="1">
                                <label class="form-check-label text-danger" for="force_delete">
                                    <strong>บังคับลบ</strong> - ฉันเข้าใจว่าการลบจะส่งผลต่อประวัติการชำระเงิน
                                </label>
                            </div>
                        <?php endif; ?>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="confirm_delete" name="confirm_delete" value="1" required>
                            <label class="form-check-label" for="confirm_delete">
                                ฉันยืนยันที่จะลบบิลนี้และเข้าใจว่าข้อมูลจะไม่สามารถกู้คืนได้
                            </label>
                        </div>

                        <div class="d-flex justify-content-between">
                            <a href="view.php?id=<?= $bill['id'] ?>" class="btn btn-secondary">
                                <i class="fas fa-times"></i> ยกเลิก
                            </a>
                            <button type="submit" class="btn btn-danger">
                                <i class="fas fa-trash"></i> ลบบิล
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function confirmDelete() {
    const hasPayments = <?= $has_payments ? 'true' : 'false' ?>;
    const forceDelete = document.getElementById('force_delete');
    
    if (hasPayments && (!forceDelete || !forceDelete.checked)) {
        alert('กรุณาเลือก "บังคับลบ" เพื่อยืนยันการลบบิลที่มีประวัติการชำระเงิน');
        return false;
    }
    
    return confirm('คุณแน่ใจหรือไม่ที่จะลบบิลนี้? การดำเนินการนี้ไม่สามารถยกเลิกได้');
}
</script>

<?php include '../../includes/footer.php'; ?>