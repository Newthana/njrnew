<?php
/**
 * Admin - จัดการการชำระเงิน
 * Payment Management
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
$success = [];

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bill_id = intval($_POST['bill_id'] ?? 0);
    $payment_amount = floatval($_POST['payment_amount'] ?? 0);
    $payment_method = $_POST['payment_method'] ?? '';
    $payment_date = $_POST['payment_date'] ?? '';
    $payment_note = trim($_POST['payment_note'] ?? '');
    $action = $_POST['action'] ?? '';
    
    // Validation
    if ($bill_id <= 0) {
        $errors[] = 'ไม่พบข้อมูลบิล';
    }
    
    if ($payment_amount <= 0) {
        $errors[] = 'กรุณาระบุจำนวนเงินที่ถูกต้อง';
    }
    
    if (empty($payment_method)) {
        $errors[] = 'กรุณาเลือกวิธีการชำระเงิน';
    }
    
    if (empty($payment_date)) {
        $errors[] = 'กรุณาระบุวันที่ชำระเงิน';
    }
    
    if (empty($errors)) {
        try {
            $db->getConnection()->beginTransaction();
            
            // ดึงข้อมูลบิล
            $bill = $db->selectOne(
                "SELECT b.*, t.first_name, t.last_name, r.room_number 
                 FROM bills b 
                 LEFT JOIN tenants t ON b.tenant_id = t.id 
                 LEFT JOIN rooms r ON b.room_id = r.id 
                 WHERE b.id = ?",
                [$bill_id]
            );
            
            if (!$bill) {
                throw new Exception('ไม่พบข้อมูลบิล');
            }
            
            // คำนวณยอดคงเหลือ
            $paid_amount = floatval($bill['paid_amount']);
            $total_amount = floatval($bill['total_amount']);
            $remaining_amount = $total_amount - $paid_amount;
            
            if ($action === 'full_payment') {
                $payment_amount = $remaining_amount;
            }
            
            if ($payment_amount > $remaining_amount) {
                throw new Exception('จำนวนเงินที่ชำระเกินยอดคงเหลือ');
            }
            
            // อัพเดทยอดชำระในบิล
            $new_paid_amount = $paid_amount + $payment_amount;
            $new_status = ($new_paid_amount >= $total_amount) ? 'paid' : 'partial';
            
            $db->update('bills', [
                'paid_amount' => $new_paid_amount,
                'status' => $new_status,
                'paid_date' => ($new_status === 'paid') ? $payment_date : $bill['paid_date'],
                'updated_at' => date('Y-m-d H:i:s')
            ], 'id = ?', [$bill_id]);
            
            // บันทึกประวัติการชำระเงิน
            $db->insert(
                "INSERT INTO payments (bill_id, tenant_id, amount, payment_method, payment_date, note, created_at, created_by) 
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)",
                [$bill_id, $bill['tenant_id'], $payment_amount, $payment_method, $payment_date, $payment_note, $_SESSION['user_id']]
            );
            
            // บันทึกประวัติบิล
            $status_text = ($new_status === 'paid') ? 'ชำระเงินครบถ้วน' : 'ชำระเงินบางส่วน';
            $description = "{$status_text} จำนวน " . number_format($payment_amount, 2) . " บาท ({$payment_method})";
            $db->insert(
                "INSERT INTO bill_history (bill_id, action, description, created_at, created_by) 
                 VALUES (?, 'payment', ?, NOW(), ?)",
                [$bill_id, $description, $_SESSION['user_id']]
            );
            
            $db->getConnection()->commit();
            
            $tenant_name = $bill['first_name'] . ' ' . $bill['last_name'];
            $success[] = "บันทึกการชำระเงินสำหรับ {$tenant_name} (ห้อง {$bill['room_number']}) จำนวน " . number_format($payment_amount, 2) . " บาท เรียบร้อย";
            
            // Redirect เพื่อป้องกันการ submit ซ้ำ
            header('Location: index.php?success=' . urlencode($success[0]));
            exit;
            
        } catch (Exception $e) {
            $db->getConnection()->rollBack();
            $errors[] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }
}

// ดึงข้อมูลบิลที่ยังไม่ได้ชำระครบ
$bill_id = intval($_GET['bill_id'] ?? 0);
$bill = null;

if ($bill_id > 0) {
    $bill = $db->selectOne(
        "SELECT b.*, t.first_name, t.last_name, t.phone, r.room_number, r.room_type 
         FROM bills b 
         LEFT JOIN tenants t ON b.tenant_id = t.id 
         LEFT JOIN rooms r ON b.room_id = r.id 
         WHERE b.id = ? AND b.status IN ('pending', 'partial')",
        [$bill_id]
    );
    
    if ($bill) {
        // ดึงประวัติการชำระเงิน
        $payments = $db->select(
            "SELECT p.*, u.username as created_by_name 
             FROM payments p 
             LEFT JOIN users u ON p.created_by = u.id 
             WHERE p.bill_id = ? 
             ORDER BY p.payment_date DESC, p.created_at DESC",
            [$bill_id]
        );
    }
}

$pageTitle = 'จัดการการชำระเงิน';
include '../../includes/header.php';
?>

<div class="payment-management">
    <!-- Header -->
    <div class="page-header">
        <div class="header-content">
            <h1>💰 จัดการการชำระเงิน</h1>
            <p>บันทึกการรับชำระเงินค่าเช่าและค่าใช้จ่าย</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="icon">←</i> กลับ
            </a>
        </div>
    </div>

    <!-- Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <h4>เกิดข้อผิดพลาด:</h4>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success">
            <h4>สำเร็จ!</h4>
            <ul>
                <?php foreach ($success as $msg): ?>
                    <li><?= htmlspecialchars($msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!$bill): ?>
        <!-- ไม่พบบิลหรือบิลชำระครบแล้ว -->
        <div class="empty-state">
            <div class="empty-icon">📋</div>
            <h3>ไม่พบข้อมูลบิล</h3>
            <p>ไม่พบบิลที่ระบุ หรือบิลนี้ได้รับการชำระเงินครบถ้วนแล้ว</p>
            <a href="index.php" class="btn btn-primary">กลับไปหน้ารายการบิล</a>
        </div>
    <?php else: ?>
        <!-- ข้อมูลบิล -->
        <div class="bill-info">
            <div class="bill-header">
                <h3>📋 ข้อมูลบิล</h3>
                <div class="bill-status status-<?= $bill['status'] ?>">
                    <?php
                    $status_text = [
                        'pending' => 'รอชำระ',
                        'partial' => 'ชำระบางส่วน',
                        'paid' => 'ชำระครบ',
                        'overdue' => 'เกินกำหนด'
                    ];
                    echo $status_text[$bill['status']] ?? $bill['status'];
                    ?>
                </div>
            </div>
            
            <div class="bill-details">
                <div class="detail-row">
                    <span class="label">ผู้เช่า:</span>
                    <span class="value"><?= htmlspecialchars(($bill['first_name'] ?? '') . ' ' . ($bill['last_name'] ?? '')) ?></span>
                </div>
                <div class="detail-row">
                    <span class="label">ห้อง:</span>
                    <span class="value"><?= htmlspecialchars($bill['room_number'] ?? '-') ?> (<?= htmlspecialchars($bill['room_type'] ?? '-') ?>)</span>
                </div>
                <div class="detail-row">
                    <span class="label">เดือน/ปี:</span>
                    <span class="value"><?= date('F Y', mktime(0, 0, 0, $bill['bill_month'], 1, $bill['bill_year'])) ?></span>
                </div>
                <div class="detail-row">
                    <span class="label">วันครบกำหนด:</span>
                    <span class="value"><?= date('d/m/Y', strtotime($bill['due_date'])) ?></span>
                </div>
                <div class="detail-row">
                    <span class="label">ยอดรวม:</span>
                    <span class="value amount"><?= number_format($bill['total_amount'], 2) ?> บาท</span>
                </div>
                <div class="detail-row">
                    <span class="label">ชำระแล้ว:</span>
                    <span class="value amount"><?= number_format($bill['paid_amount'], 2) ?> บาท</span>
                </div>
                <div class="detail-row">
                    <span class="label">คงเหลือ:</span>
                    <span class="value amount remaining"><?= number_format($bill['total_amount'] - $bill['paid_amount'], 2) ?> บาท</span>
                </div>
            </div>
        </div>

        <!-- ฟอร์มชำระเงิน -->
        <div class="payment-form">
            <h3>💳 บันทึกการชำระเงิน</h3>
            
            <form method="POST" id="paymentForm">
                <input type="hidden" name="bill_id" value="<?= $bill['id'] ?>">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="payment_amount">จำนวนเงิน (บาท): <span class="required">*</span></label>
                        <input type="number" id="payment_amount" name="payment_amount" class="form-control" 
                               value="<?= $bill['total_amount'] - $bill['paid_amount'] ?>" 
                               step="0.01" min="0.01" max="<?= $bill['total_amount'] - $bill['paid_amount'] ?>" required>
                        <small class="form-text">สูงสุด <?= number_format($bill['total_amount'] - $bill['paid_amount'], 2) ?> บาท</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="payment_method">วิธีการชำระ: <span class="required">*</span></label>
                        <select id="payment_method" name="payment_method" class="form-control" required>
                            <option value="">-- เลือกวิธีการชำระ --</option>
                            <option value="cash">เงินสด</option>
                            <option value="bank_transfer">โอนเงิน</option>
                            <option value="mobile_banking">Mobile Banking</option>
                            <option value="qr_code">QR Code</option>
                            <option value="check">เช็ค</option>
                            <option value="other">อื่นๆ</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="payment_date">วันที่ชำระ: <span class="required">*</span></label>
                        <input type="date" id="payment_date" name="payment_date" class="form-control" 
                               value="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="payment_note">หมายเหตุ:</label>
                    <textarea id="payment_note" name="payment_note" class="form-control" rows="3" 
                              placeholder="ระบุรายละเอียดเพิ่มเติม (ถ้ามี)"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="action" value="partial_payment" class="btn btn-primary">
                        <i class="icon">💰</i> บันทึกการชำระ
                    </button>
                    <button type="submit" name="action" value="full_payment" class="btn btn-success" 
                            onclick="return confirmFullPayment()">
                        <i class="icon">✅</i> ชำระครบถ้วน
                    </button>
                    <a href="index.php" class="btn btn-secondary">
                        <i class="icon">❌</i> ยกเลิก
                    </a>
                </div>
            </form>
        </div>

        <!-- ประวัติการชำระเงิน -->
        <?php if (!empty($payments)): ?>
            <div class="payment-history">
                <h3>📜 ประวัติการชำระเงิน</h3>
                
                <div class="history-table">
                    <table>
                        <thead>
                            <tr>
                                <th>วันที่ชำระ</th>
                                <th>จำนวนเงิน</th>
                                <th>วิธีการชำระ</th>
                                <th>หมายเหตุ</th>
                                <th>ผู้บันทึก</th>
                                <th>วันที่บันทึก</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($payment['payment_date'])) ?></td>
                                    <td class="amount"><?= number_format($payment['amount'], 2) ?> บาท</td>
                                    <td>
                                        <?php
                                        $methods = [
                                            'cash' => 'เงินสด',
                                            'bank_transfer' => 'โอนเงิน',
                                            'mobile_banking' => 'Mobile Banking',
                                            'qr_code' => 'QR Code',
                                            'check' => 'เช็ค',
                                            'other' => 'อื่นๆ'
                                        ];
                                        echo $methods[$payment['payment_method']] ?? $payment['payment_method'];
                                        ?>
                                    </td>
                                    <td><?= htmlspecialchars($payment['note']) ?: '-' ?></td>
                                    <td><?= htmlspecialchars($payment['created_by_name']) ?></td>
                                    <td><?= date('d/m/Y H:i', strtotime($payment['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<style>
.payment-management {
    padding: 20px;
    max-width: 1000px;
    margin: 0 auto;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    padding: 20px;
    background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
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

.alert {
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.alert-danger {
    background-color: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}

.alert-success {
    background-color: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.alert h4 {
    margin: 0 0 10px 0;
}

.alert ul {
    margin: 0;
    padding-left: 20px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.empty-icon {
    font-size: 4rem;
    margin-bottom: 20px;
}

.empty-state h3 {
    margin: 0 0 10px 0;
    color: #2c3e50;
}

.empty-state p {
    margin: 0 0 30px 0;
    color: #6c757d;
}

.bill-info, .payment-form, .payment-history {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    margin-bottom: 20px;
    overflow: hidden;
}

.bill-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px;
    background-color: #f8f9fa;
    border-bottom: 1px solid #e9ecef;
}

.bill-header h3 {
    margin: 0;
    color: #2c3e50;
}

.bill-status {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 500;
    text-transform: uppercase;
}

.status-pending {
    background-color: #fff3cd;
    color: #856404;
}

.status-partial {
    background-color: #cce5ff;
    color: #004085;
}

.status-paid {
    background-color: #d4edda;
    color: #155724;
}

.status-overdue {
    background-color: #f8d7da;
    color: #721c24;
}

.bill-details {
    padding: 20px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 0;
    border-bottom: 1px solid #f8f9fa;
}

.detail-row:last-child {
    border-bottom: none;
}

.detail-row .label {
    font-weight: 500;
    color: #495057;
    flex: 0 0 150px;
}

.detail-row .value {
    color: #2c3e50;
    text-align: right;
}

.detail-row .amount {
    font-weight: 600;
    font-size: 1.1rem;
}

.detail-row .remaining {
    color: #dc3545;
}

.payment-form {
    padding: 30px;
}

.payment-form h3 {
    margin: 0 0 20px 0;
    color: #2c3e50;
    padding-bottom: 10px;
    border-bottom: 2px solid #e9ecef;
}

.form-row {
    display: flex;
    gap: 20px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}

.form-group {
    flex: 1;
    min-width: 200px;
}

.form-group label {
    display: block;
    margin-bottom: 5px;
    font-weight: 500;
    color: #2c3e50;
}

.required {
    color: #dc3545;
}

.form-control {
    width: 100%;
    padding: 10px;
    border: 1px solid #ced4da;
    border-radius: 6px;
    font-size: 0.9rem;
    transition: border-color 0.2s;
}

.form-control:focus {
    outline: none;
    border-color: #007bff;
    box-shadow: 0 0 0 2px rgba(0,123,255,0.25);
}

.form-text {
    font-size: 0.8rem;
    color: #6c757d;
    margin-top: 5px;
}

.form-actions {
    display: flex;
    gap: 15px;
    justify-content: center;
    margin-top: 30px;
    padding-top: 20px;
    border-top: 1px solid #e9ecef;
}

.payment-history {
    padding: 30px;
}

.payment-history h3 {
    margin: 0 0 20px 0;
    color: #2c3e50;
    padding-bottom: 10px;
    border-bottom: 2px solid #e9ecef;
}

.history-table {
    overflow-x: auto;
}

.history-table table {
    width: 100%;
    border-collapse: collapse;
}

.history-table th,
.history-table td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #e9ecef;
}

.history-table th {
    background-color: #f8f9fa;
    font-weight: 600;
    color: #495057;
    white-space: nowrap;
}

.history-table .amount {
    font-weight: 600;
    color: #28a745;
    text-align: right;
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 6px;
    text-decoration: none;
    font-size: 1rem;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-weight: 500;
}

.btn-primary {
    background-color: #007bff;
    color: white;
}

.btn-success {
    background-color: #28a745;
    color: white;
}

.btn-secondary {
    background-color: #6c757d;
    color: white;
}

.btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    text-decoration: none;
    color: inherit;
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        text-align: center;
        gap: 15px;
    }
    
    .bill-header {
        flex-direction: column;
        gap: 10px;
        text-align: center;
    }
    
    .detail-row {
        flex-direction: column;
        align-items: flex-start;
        gap: 5px;
    }
    
    .detail-row .value {
        text-align: left;
    }
    
    .form-row {
        flex-direction: column;
    }
    
    .form-group {
        min-width: auto;
    }
    
    .form-actions {
        flex-direction: column;
    }
    
    .history-table {
        font-size: 0.85rem;
    }
}
</style>

<script>
function confirmFullPayment() {
    const remainingAmount = <?= $bill['total_amount'] - $bill['paid_amount'] ?>;
    return confirm(`คุณต้องการบันทึกการชำระเงินครบถ้วน จำนวน ${remainingAmount.toLocaleString('th-TH', {minimumFractionDigits: 2})} บาท หรือไม่?`);
}

// อัพเดทจำนวนเงินเมื่อเลือกชำระครบถ้วน
document.addEventListener('DOMContentLoaded', function() {
    const paymentAmountInput = document.getElementById('payment_amount');
    const remainingAmount = <?= $bill['total_amount'] - $bill['paid_amount'] ?>;
    
    // ตรวจสอบการเปลี่ยนแปลงจำนวนเงิน
    paymentAmountInput.addEventListener('input', function() {
        const amount = parseFloat(this.value) || 0;
        if (amount > remainingAmount) {
            this.value = remainingAmount;
        }
    });
});
</script>

<?php include '../../includes/footer.php'; ?>