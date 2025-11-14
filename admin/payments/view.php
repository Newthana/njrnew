<?php
/**
 * Admin - ดูรายละเอียดการชำระเงิน
 * View Payment Details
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

// รับ ID การชำระเงิน
$payment_id = intval($_GET['id'] ?? 0);
if (!$payment_id) {
    $_SESSION['error'] = 'ไม่พบข้อมูลการชำระเงิน';
    header('Location: index.php');
    exit;
}

// ดึงข้อมูลการชำระเงิน
$payment = $db->selectOne(
    "SELECT 
        p.*,
        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
        t.phone as tenant_phone,
        t.email as tenant_email,
        t.id_card as tenant_id_card,
        r.room_number,
        r.room_type,
        r.monthly_rent,
        r.deposit
     FROM payments p
     LEFT JOIN tenants t ON p.tenant_id = t.id
     LEFT JOIN rooms r ON t.room_id = r.id
     WHERE p.id = ?",
    [$payment_id]
);

if (!$payment) {
    $_SESSION['error'] = 'ไม่พบข้อมูลการชำระเงิน';
    header('Location: index.php');
    exit;
}

// ดึงประวัติการชำระเงินของผู้เช่าคนนี้
$paymentHistory = [];
if ($payment['tenant_id']) {
    $paymentHistory = $db->select(
        "SELECT 
            p.*,
            r.room_number
         FROM payments p
         LEFT JOIN tenants t ON p.tenant_id = t.id
         LEFT JOIN rooms r ON t.room_id = r.id
         WHERE p.tenant_id = ? AND p.id != ?
         ORDER BY p.payment_date DESC, p.created_at DESC
         LIMIT 10",
        [$payment['tenant_id'], $payment_id]
    );
}

$pageTitle = 'รายละเอียดการชำระเงิน';
include '../../includes/header.php';
?>

<div class="view-payment">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>👁️ รายละเอียดการชำระเงิน</h1>
            <p>เลขที่ใบเสร็จ: <strong><?= htmlspecialchars($payment['receipt_number']) ?></strong></p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> กลับ
            </a>
            <a href="edit.php?id=<?= $payment['id'] ?>" class="btn btn-primary">
                <i class="fas fa-edit"></i> แก้ไข
            </a>
            <?php if ($payment['status'] === 'completed'): ?>
                <a href="receipt.php?id=<?= $payment['id'] ?>" class="btn btn-success" target="_blank">
                    <i class="fas fa-print"></i> พิมพ์ใบเสร็จ
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="row">
        <!-- Payment Details -->
        <div class="col-lg-8">
            <!-- Payment Information -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">💳 ข้อมูลการชำระเงิน</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="info-group">
                                <label>เลขที่ใบเสร็จ:</label>
                                <div class="info-value">
                                    <strong class="text-primary"><?= htmlspecialchars($payment['receipt_number']) ?></strong>
                                </div>
                            </div>
                            
                            <div class="info-group">
                                <label>ประเภทการชำระเงิน:</label>
                                <div class="info-value">
                                    <?php
                                    $typeLabels = [
                                        'rent' => 'ค่าเช่า',
                                        'utilities' => 'ค่าสาธารณูปโภค',
                                        'deposit' => 'เงินมัดจำ',
                                        'other' => 'อื่นๆ'
                                    ];
                                    $typeColors = [
                                        'rent' => 'primary',
                                        'utilities' => 'warning',
                                        'deposit' => 'success',
                                        'other' => 'secondary'
                                    ];
                                    $typeLabel = $typeLabels[$payment['payment_type']] ?? $payment['payment_type'];
                                    $typeColor = $typeColors[$payment['payment_type']] ?? 'secondary';
                                    ?>
                                    <span class="badge bg-<?= $typeColor ?> fs-6"><?= $typeLabel ?></span>
                                </div>
                            </div>
                            
                            <div class="info-group">
                                <label>จำนวนเงิน:</label>
                                <div class="info-value">
                                    <strong class="text-success fs-4">฿<?= number_format($payment['amount'], 2) ?></strong>
                                </div>
                            </div>
                            
                            <div class="info-group">
                                <label>วันที่ชำระเงิน:</label>
                                <div class="info-value">
                                    <?= date('d/m/Y', strtotime($payment['payment_date'])) ?>
                                    <small class="text-muted">(<?= date('l', strtotime($payment['payment_date'])) ?>)</small>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="info-group">
                                <label>วิธีการชำระเงิน:</label>
                                <div class="info-value">
                                    <?php
                                    $methodLabels = [
                                        'cash' => 'เงินสด',
                                        'bank_transfer' => 'โอนเงิน',
                                        'mobile_banking' => 'Mobile Banking',
                                        'promptpay' => 'PromptPay',
                                        'credit_card' => 'บัตรเครดิต',
                                        'other' => 'อื่นๆ'
                                    ];
                                    $methodLabel = $methodLabels[$payment['payment_method']] ?? $payment['payment_method'];
                                    ?>
                                    <?= htmlspecialchars($methodLabel) ?>
                                </div>
                            </div>
                            
                            <div class="info-group">
                                <label>สถานะ:</label>
                                <div class="info-value">
                                    <?php
                                    $statusLabels = [
                                        'completed' => 'สำเร็จ',
                                        'pending' => 'รอดำเนินการ',
                                        'cancelled' => 'ยกเลิก'
                                    ];
                                    $statusColors = [
                                        'completed' => 'success',
                                        'pending' => 'warning',
                                        'cancelled' => 'danger'
                                    ];
                                    $statusLabel = $statusLabels[$payment['status']] ?? $payment['status'];
                                    $statusColor = $statusColors[$payment['status']] ?? 'secondary';
                                    ?>
                                    <span class="badge bg-<?= $statusColor ?> fs-6"><?= $statusLabel ?></span>
                                </div>
                            </div>
                            
                            <div class="info-group">
                                <label>วันที่บันทึก:</label>
                                <div class="info-value">
                                    <?= date('d/m/Y H:i', strtotime($payment['created_at'])) ?>
                                </div>
                            </div>
                            
                            <div class="info-group">
                                <label>อัพเดทล่าสุด:</label>
                                <div class="info-value">
                                    <?= date('d/m/Y H:i', strtotime($payment['updated_at'])) ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Description -->
                    <div class="row mt-3">
                        <div class="col-12">
                            <div class="info-group">
                                <label>รายละเอียดการชำระเงิน:</label>
                                <div class="info-value">
                                    <?= htmlspecialchars($payment['description']) ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Notes -->
                    <?php if (!empty($payment['notes'])): ?>
                        <div class="row mt-3">
                            <div class="col-12">
                                <div class="info-group">
                                    <label>หมายเหตุ:</label>
                                    <div class="info-value">
                                        <div class="alert alert-info mb-0">
                                            <?= nl2br(htmlspecialchars($payment['notes'])) ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Tenant Information -->
            <?php if ($payment['tenant_name']): ?>
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">👤 ข้อมูลผู้เช่า</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="info-group">
                                    <label>ชื่อ-นามสกุล:</label>
                                    <div class="info-value">
                                        <strong><?= htmlspecialchars($payment['tenant_name']) ?></strong>
                                    </div>
                                </div>
                                
                                <?php if ($payment['tenant_phone']): ?>
                                    <div class="info-group">
                                        <label>เบอร์โทรศัพท์:</label>
                                        <div class="info-value">
                                            <a href="tel:<?= htmlspecialchars($payment['tenant_phone']) ?>">
                                                <?= htmlspecialchars($payment['tenant_phone']) ?>
                                            </a>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if ($payment['tenant_email']): ?>
                                    <div class="info-group">
                                        <label>อีเมล:</label>
                                        <div class="info-value">
                                            <a href="mailto:<?= htmlspecialchars($payment['tenant_email']) ?>">
                                                <?= htmlspecialchars($payment['tenant_email']) ?>
                                            </a>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="col-md-6">
                                <?php if ($payment['room_number']): ?>
                                    <div class="info-group">
                                        <label>ห้องพัก:</label>
                                        <div class="info-value">
                                            <span class="badge bg-info fs-6">ห้อง <?= htmlspecialchars($payment['room_number']) ?></span>
                                            <br><small class="text-muted"><?= htmlspecialchars($payment['room_type'] ?? '') ?></small>
                                        </div>
                                    </div>
                                    
                                    <?php if ($payment['monthly_rent']): ?>
                                        <div class="info-group">
                                            <label>ค่าเช่ารายเดือน:</label>
                                            <div class="info-value">
                                                ฿<?= number_format($payment['monthly_rent'], 0) ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($payment['deposit']): ?>
                                        <div class="info-group">
                                            <label>เงินมัดจำ:</label>
                                            <div class="info-value">
                                                ฿<?= number_format($payment['deposit'], 0) ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php if ($payment['tenant_id_card']): ?>
                                    <div class="info-group">
                                        <label>เลขบัตรประชาชน:</label>
                                        <div class="info-value">
                                            <?= htmlspecialchars($payment['tenant_id_card']) ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Sidebar -->
        <div class="col-lg-4">
            <!-- Quick Actions -->
            <div class="card mb-4">
                <div class="card-header">
                    <h6 class="card-title mb-0">⚡ การจัดการ</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="edit.php?id=<?= $payment['id'] ?>" class="btn btn-primary">
                            <i class="fas fa-edit"></i> แก้ไขข้อมูล
                        </a>
                        
                        <?php if ($payment['status'] === 'completed'): ?>
                            <a href="receipt.php?id=<?= $payment['id'] ?>" class="btn btn-success" target="_blank">
                                <i class="fas fa-print"></i> พิมพ์ใบเสร็จ
                            </a>
                        <?php endif; ?>
                        
                        <?php if ($payment['tenant_id']): ?>
                            <a href="../tenants/view.php?id=<?= $payment['tenant_id'] ?>" class="btn btn-info">
                                <i class="fas fa-user"></i> ดูข้อมูลผู้เช่า
                            </a>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-danger" 
                                onclick="confirmDelete(<?= $payment['id'] ?>, '<?= htmlspecialchars($payment['receipt_number']) ?>')">
                            <i class="fas fa-trash"></i> ลบข้อมูล
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Payment History -->
            <?php if (!empty($paymentHistory)): ?>
                <div class="card">
                    <div class="card-header">
                        <h6 class="card-title mb-0">📋 ประวัติการชำระเงิน</h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="list-group list-group-flush">
                            <?php foreach ($paymentHistory as $history): ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1">
                                            <h6 class="mb-1">
                                                <a href="view.php?id=<?= $history['id'] ?>" class="text-decoration-none">
                                                    <?= htmlspecialchars($history['receipt_number']) ?>
                                                </a>
                                            </h6>
                                            <p class="mb-1 small text-muted">
                                                <?= htmlspecialchars($history['description']) ?>
                                            </p>
                                            <small class="text-muted">
                                                <?= date('d/m/Y', strtotime($history['payment_date'])) ?>
                                            </small>
                                        </div>
                                        <div class="text-end">
                                            <div class="fw-bold text-success">
                                                ฿<?= number_format($history['amount'], 0) ?>
                                            </div>
                                            <?php
                                            $statusColors = [
                                                'completed' => 'success',
                                                'pending' => 'warning',
                                                'cancelled' => 'danger'
                                            ];
                                            $statusColor = $statusColors[$history['status']] ?? 'secondary';
                                            ?>
                                            <span class="badge bg-<?= $statusColor ?> small">
                                                <?= $statusLabels[$history['status']] ?? $history['status'] ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <?php if (count($paymentHistory) >= 10): ?>
                            <div class="card-footer text-center">
                                <a href="index.php?search=<?= urlencode($payment['tenant_name']) ?>" class="btn btn-sm btn-outline-primary">
                                    ดูประวัติทั้งหมด
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">ยืนยันการลบ</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>คุณต้องการลบการชำระเงิน <strong id="deletePaymentInfo"></strong> หรือไม่?</p>
                <p class="text-danger"><i class="fas fa-exclamation-triangle"></i> การดำเนินการนี้ไม่สามารถยกเลิกได้</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <form method="POST" action="index.php" style="display: inline;">
                    <input type="hidden" name="payment_id" id="deletePaymentId">
                    <button type="submit" name="delete_payment" class="btn btn-danger">
                        <i class="fas fa-trash"></i> ลบ
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
.view-payment {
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

.info-group {
    margin-bottom: 1rem;
}

.info-group label {
    font-weight: 600;
    color: #495057;
    margin-bottom: 0.25rem;
    display: block;
}

.info-value {
    color: #2c3e50;
}

.btn {
    border-radius: 8px;
    font-weight: 500;
}

.list-group-item {
    border-left: none;
    border-right: none;
}

.list-group-item:first-child {
    border-top: none;
}

.list-group-item:last-child {
    border-bottom: none;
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

<script>
function confirmDelete(paymentId, receiptNumber) {
    document.getElementById('deletePaymentId').value = paymentId;
    document.getElementById('deletePaymentInfo').textContent = receiptNumber;
    
    const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
    modal.show();
}
</script>

<?php include '../../includes/footer.php'; ?>