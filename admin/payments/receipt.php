<?php
/**
 * Admin - ใบเสร็จการชำระเงิน
 * Payment Receipt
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

// ตรวจสอบสถานะการชำระเงิน
if ($payment['status'] !== 'completed') {
    $_SESSION['error'] = 'ไม่สามารถพิมพ์ใบเสร็จได้ เนื่องจากการชำระเงินยังไม่เสร็จสิ้น';
    header('Location: view.php?id=' . $payment_id);
    exit;
}

// ดึงข้อมูลการตั้งค่าระบบ
$settings = $db->selectOne("SELECT * FROM settings WHERE id = 1") ?? [];

// ฟังก์ชันแปลงตัวเลขเป็นตัวหนังสือ (บาท)
function numberToThaiText($number) {
    $txtnum = array(
        '0' => 'ศูนย์', '1' => 'หนึ่ง', '2' => 'สอง', '3' => 'สาม', '4' => 'สี่',
        '5' => 'ห้า', '6' => 'หก', '7' => 'เจ็ด', '8' => 'แปด', '9' => 'เก้า'
    );
    
    $txtdigit = array(
        '', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน', 'ล้าน'
    );
    
    $number = number_format($number, 2, '.', '');
    list($integer, $fraction) = explode('.', $number);
    
    $output = '';
    $len = strlen($integer);
    
    for ($i = 0; $i < $len; $i++) {
        $digit = $integer[$i];
        $pos = $len - $i - 1;
        
        if ($digit != '0') {
            if ($pos == 1 && $digit == '1' && $len > 1) {
                $output .= 'สิบ';
            } elseif ($pos == 1 && $digit == '2' && $len > 1) {
                $output .= 'ยี่สิบ';
            } elseif ($pos == 0 && $digit == '1' && $len > 1 && $integer[$i-1] != '0') {
                $output .= 'เอ็ด';
            } else {
                $output .= $txtnum[$digit];
            }
            
            if ($pos > 0) {
                $output .= $txtdigit[$pos];
            }
        }
    }
    
    if ($output == '') {
        $output = 'ศูนย์';
    }
    
    $output .= 'บาท';
    
    if ($fraction != '00') {
        $output .= $txtnum[$fraction[0]];
        if ($fraction[1] != '0') {
            $output .= $txtnum[$fraction[1]];
        }
        $output .= 'สตางค์';
    } else {
        $output .= 'ถ้วน';
    }
    
    return $output;
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ใบเสร็จรับเงิน - <?= htmlspecialchars($payment['receipt_number']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @media print {
            .no-print {
                display: none !important;
            }
            
            body {
                margin: 0;
                padding: 0;
            }
            
            .receipt {
                box-shadow: none !important;
                border: none !important;
                margin: 0 !important;
            }
        }
        
        body {
            font-family: 'Sarabun', sans-serif;
            background-color: #f8f9fa;
            padding: 20px;
        }
        
        .receipt {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .receipt-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .receipt-header h1 {
            margin: 0;
            font-size: 2.5rem;
            font-weight: 700;
        }
        
        .receipt-header p {
            margin: 10px 0 0 0;
            font-size: 1.1rem;
            opacity: 0.9;
        }
        
        .receipt-body {
            padding: 40px;
        }
        
        .company-info {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #dee2e6;
        }
        
        .company-info h2 {
            color: #2c3e50;
            margin-bottom: 10px;
            font-weight: 600;
        }
        
        .receipt-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }
        
        .detail-section h5 {
            color: #495057;
            border-bottom: 2px solid #e9ecef;
            padding-bottom: 10px;
            margin-bottom: 15px;
            font-weight: 600;
        }
        
        .detail-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            padding: 5px 0;
        }
        
        .detail-label {
            font-weight: 500;
            color: #6c757d;
        }
        
        .detail-value {
            font-weight: 600;
            color: #2c3e50;
        }
        
        .payment-summary {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 25px;
            margin: 30px 0;
            border-left: 5px solid #28a745;
        }
        
        .amount-section {
            text-align: center;
            margin: 20px 0;
        }
        
        .amount-number {
            font-size: 3rem;
            font-weight: 700;
            color: #28a745;
            margin: 10px 0;
        }
        
        .amount-text {
            font-size: 1.2rem;
            color: #6c757d;
            font-style: italic;
            border: 2px dashed #dee2e6;
            padding: 15px;
            border-radius: 10px;
            background: white;
        }
        
        .receipt-footer {
            margin-top: 40px;
            padding-top: 30px;
            border-top: 2px solid #dee2e6;
            text-align: center;
        }
        
        .signature-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 50px;
            margin: 40px 0;
        }
        
        .signature-box {
            text-align: center;
        }
        
        .signature-line {
            border-bottom: 2px solid #2c3e50;
            height: 60px;
            margin-bottom: 10px;
        }
        
        .print-actions {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
        }
        
        .status-badge {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .status-completed {
            background: #d4edda;
            color: #155724;
            border: 2px solid #c3e6cb;
        }
        
        @media (max-width: 768px) {
            .receipt-details {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .signature-section {
                grid-template-columns: 1fr;
                gap: 30px;
            }
            
            .amount-number {
                font-size: 2rem;
            }
            
            .receipt-body {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <!-- Print Actions -->
    <div class="print-actions no-print">
        <button onclick="window.print()" class="btn btn-success btn-lg me-2">
            <i class="fas fa-print"></i> พิมพ์
        </button>
        <a href="view.php?id=<?= $payment['id'] ?>" class="btn btn-secondary btn-lg">
            <i class="fas fa-arrow-left"></i> กลับ
        </a>
    </div>

    <div class="receipt">
        <!-- Receipt Header -->
        <div class="receipt-header">
            <h1><i class="fas fa-receipt"></i> ใบเสร็จรับเงิน</h1>
            <p>RECEIPT</p>
        </div>

        <div class="receipt-body">
            <!-- Company Information -->
            <div class="company-info">
                <h2><?= htmlspecialchars($settings['dormitory_name'] ?? 'หอพักไลน์บุ๊ค') ?></h2>
                <?php if (!empty($settings['address'])): ?>
                    <p><?= htmlspecialchars($settings['address']) ?></p>
                <?php endif; ?>
                <?php if (!empty($settings['phone'])): ?>
                    <p>โทร: <?= htmlspecialchars($settings['phone']) ?></p>
                <?php endif; ?>
                <?php if (!empty($settings['tax_id'])): ?>
                    <p>เลขประจำตัวผู้เสียภาษี: <?= htmlspecialchars($settings['tax_id']) ?></p>
                <?php endif; ?>
            </div>

            <!-- Receipt Details -->
            <div class="receipt-details">
                <!-- Left Column -->
                <div class="detail-section">
                    <h5><i class="fas fa-info-circle"></i> ข้อมูลใบเสร็จ</h5>
                    
                    <div class="detail-item">
                        <span class="detail-label">เลขที่ใบเสร็จ:</span>
                        <span class="detail-value"><?= htmlspecialchars($payment['receipt_number']) ?></span>
                    </div>
                    
                    <div class="detail-item">
                        <span class="detail-label">วันที่ออกใบเสร็จ:</span>
                        <span class="detail-value"><?= date('d/m/Y', strtotime($payment['payment_date'])) ?></span>
                    </div>
                    
                    <div class="detail-item">
                        <span class="detail-label">เวลา:</span>
                        <span class="detail-value"><?= date('H:i น.', strtotime($payment['created_at'])) ?></span>
                    </div>
                    
                    <div class="detail-item">
                        <span class="detail-label">สถานะ:</span>
                        <span class="detail-value">
                            <span class="status-badge status-completed">
                                <i class="fas fa-check-circle"></i> ชำระเงินแล้ว
                            </span>
                        </span>
                    </div>
                </div>

                <!-- Right Column -->
                <div class="detail-section">
                    <h5><i class="fas fa-user"></i> ข้อมูลผู้ชำระเงิน</h5>
                    
                    <?php if ($payment['tenant_name']): ?>
                        <div class="detail-item">
                            <span class="detail-label">ชื่อ-นามสกุล:</span>
                            <span class="detail-value"><?= htmlspecialchars($payment['tenant_name']) ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($payment['room_number']): ?>
                        <div class="detail-item">
                            <span class="detail-label">ห้องพัก:</span>
                            <span class="detail-value">ห้อง <?= htmlspecialchars($payment['room_number']) ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($payment['tenant_phone']): ?>
                        <div class="detail-item">
                            <span class="detail-label">เบอร์โทรศัพท์:</span>
                            <span class="detail-value"><?= htmlspecialchars($payment['tenant_phone']) ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($payment['tenant_id_card']): ?>
                        <div class="detail-item">
                            <span class="detail-label">เลขบัตรประชาชน:</span>
                            <span class="detail-value"><?= htmlspecialchars($payment['tenant_id_card']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Payment Summary -->
            <div class="payment-summary">
                <h5 class="text-center mb-3"><i class="fas fa-money-bill-wave"></i> รายละเอียดการชำระเงิน</h5>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="detail-item">
                            <span class="detail-label">ประเภทการชำระเงิน:</span>
                            <span class="detail-value">
                                <?php
                                $typeLabels = [
                                    'rent' => 'ค่าเช่า',
                                    'utilities' => 'ค่าสาธารณูปโภค',
                                    'deposit' => 'เงินมัดจำ',
                                    'other' => 'อื่นๆ'
                                ];
                                echo htmlspecialchars($typeLabels[$payment['payment_type']] ?? $payment['payment_type']);
                                ?>
                            </span>
                        </div>
                        
                        <div class="detail-item">
                            <span class="detail-label">วิธีการชำระเงิน:</span>
                            <span class="detail-value">
                                <?php
                                $methodLabels = [
                                    'cash' => 'เงินสด',
                                    'bank_transfer' => 'โอนเงิน',
                                    'mobile_banking' => 'Mobile Banking',
                                    'promptpay' => 'PromptPay',
                                    'credit_card' => 'บัตรเครดิต',
                                    'other' => 'อื่นๆ'
                                ];
                                echo htmlspecialchars($methodLabels[$payment['payment_method']] ?? $payment['payment_method']);
                                ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="detail-item">
                            <span class="detail-label">รายละเอียด:</span>
                            <span class="detail-value"><?= htmlspecialchars($payment['description']) ?></span>
                        </div>
                        
                        <?php if (!empty($payment['notes'])): ?>
                            <div class="detail-item">
                                <span class="detail-label">หมายเหตุ:</span>
                                <span class="detail-value"><?= htmlspecialchars($payment['notes']) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Amount Section -->
                <div class="amount-section">
                    <div class="amount-number">
                        ฿<?= number_format($payment['amount'], 2) ?>
                    </div>
                    <div class="amount-text">
                        (<?= numberToThaiText($payment['amount']) ?>)
                    </div>
                </div>
            </div>

            <!-- Signature Section -->
            <div class="signature-section">
                <div class="signature-box">
                    <div class="signature-line"></div>
                    <p><strong>ลายเซ็นผู้รับเงิน</strong></p>
                    <p>(.....................................)</p>
                    <p>วันที่ ......./......./......</p>
                </div>
                
                <div class="signature-box">
                    <div class="signature-line"></div>
                    <p><strong>ลายเซ็นผู้ชำระเงิน</strong></p>
                    <p>(.....................................)</p>
                    <p>วันที่ ......./......./......</p>
                </div>
            </div>

            <!-- Footer -->
            <div class="receipt-footer">
                <p class="text-muted">
                    <i class="fas fa-info-circle"></i> 
                    ใบเสร็จนี้ออกโดยระบบหอพักไลน์บุ๊ค วันที่ <?= date('d/m/Y H:i:s') ?>
                </p>
                <p class="text-muted small">
                    หากมีข้อสงสัยกรุณาติดต่อเจ้าหน้าที่
                </p>
            </div>
        </div>
    </div>

    <script>
        // Auto print when page loads (optional)
        // window.onload = function() {
        //     window.print();
        // }
        
        // Print function
        function printReceipt() {
            window.print();
        }
        
        // Keyboard shortcut for printing (Ctrl+P)
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey && e.key === 'p') {
                e.preventDefault();
                printReceipt();
            }
        });
    </script>
</body>
</html>