<?php
/**
 * Admin - จัดการการย้ายออกของผู้เช่า
 * Tenant Move Out Handler
 */

define('SYSTEM_ACCESS', true);
require_once '../../includes/init.php';
require_once '../../includes/auth.php';

// ตรวจสอบสิทธิ์
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../../login.php');
    exit;
}

// ตรวจสอบ method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$db = Database::getInstance();
$errors = [];

// รับข้อมูลจากฟอร์ม
$tenant_id = intval($_POST['tenant_id'] ?? 0);
$move_out_date = $_POST['move_out_date'] ?? '';
$reason = trim($_POST['reason'] ?? '');

// ตรวจสอบข้อมูล
if ($tenant_id <= 0) {
    $errors[] = 'ไม่พบข้อมูลผู้เช่า';
}

if (empty($move_out_date)) {
    $errors[] = 'กรุณาระบุวันที่ย้ายออก';
}

// ตรวจสอบว่าผู้เช่ามีอยู่จริงและสถานะเป็น active
if (empty($errors)) {
    $tenant = $db->selectOne(
        "SELECT t.*, r.room_number, r.id as room_id 
         FROM tenants t 
         LEFT JOIN rooms r ON t.room_id = r.id 
         WHERE t.id = ? AND t.status = 'active'",
        [$tenant_id]
    );
    
    if (!$tenant) {
        $errors[] = 'ไม่พบผู้เช่าที่ระบุ หรือผู้เช่าไม่ได้อยู่อาศัยอยู่';
    }
}

// ตรวจสอบวันที่
if (empty($errors)) {
    $move_out_timestamp = strtotime($move_out_date);
    $move_in_timestamp = strtotime($tenant['move_in_date']);
    
    if ($move_out_timestamp < $move_in_timestamp) {
        $errors[] = 'วันที่ย้ายออกต้องไม่เก่ากว่าวันที่เข้าพัก';
    }
    
    if ($move_out_timestamp > time() + (30 * 24 * 60 * 60)) { // ไม่เกิน 30 วันข้างหน้า
        $errors[] = 'วันที่ย้ายออกต้องไม่เกิน 30 วันข้างหน้า';
    }
}

// ดำเนินการย้ายออก
if (empty($errors)) {
    try {
        $db->getConnection()->beginTransaction();
        
        // อัพเดทสถานะผู้เช่า
        $db->update(
            "UPDATE tenants SET 
                status = 'inactive', 
                move_out_date = ?, 
                move_out_reason = ?,
                updated_at = NOW()
             WHERE id = ?",
            [$move_out_date, $reason, $tenant_id]
        );
        
        // อัพเดทสถานะห้อง
        if ($tenant['room_id']) {
            $db->update(
                "UPDATE rooms SET 
                    status = 'available', 
                    tenant_id = NULL,
                    updated_at = NOW()
                 WHERE id = ?",
                [$tenant['room_id']]
            );
        }
        
        // บันทึกประวัติการย้ายออก
        $history_details = "ย้ายออกวันที่ " . date('d/m/Y', strtotime($move_out_date));
        if (!empty($reason)) {
            $history_details .= " เหตุผล: " . $reason;
        }
        
        $db->insert(
            "INSERT INTO tenant_history (tenant_id, action, details, created_at) 
             VALUES (?, 'move_out', ?, NOW())",
            [$tenant_id, $history_details]
        );
        
        // ตรวจสอบบิลที่ค้างชำระ
        $pending_bills = $db->select(
            "SELECT id, total_amount, due_date 
             FROM bills 
             WHERE tenant_id = ? AND status = 'pending'
             ORDER BY due_date",
            [$tenant_id]
        );
        
        // สร้างบิลสุดท้าย (ถ้ามีค่าใช้จ่ายค้างชำระ)
        if (!empty($pending_bills)) {
            $total_pending = array_sum(array_column($pending_bills, 'total_amount'));
            
            // อัพเดทบิลที่ค้างให้เป็น overdue
            foreach ($pending_bills as $bill) {
                $db->update(
                    "UPDATE bills SET status = 'overdue', updated_at = NOW() WHERE id = ?",
                    [$bill['id']]
                );
            }
            
            // บันทึกหมายเหตุเกี่ยวกับบิลค้างชำระ
            $db->insert(
                "INSERT INTO tenant_history (tenant_id, action, details, created_at) 
                 VALUES (?, 'billing_note', ?, NOW())",
                [
                    $tenant_id, 
                    "มีบิลค้างชำระจำนวน " . count($pending_bills) . " บิล รวม ฿" . number_format($total_pending)
                ]
            );
        }
        
        // คำนวณเงินมัดจำคืน (ถ้ามี)
        $deposit_info = $db->selectOne(
            "SELECT deposit_paid FROM tenants WHERE id = ?",
            [$tenant_id]
        );
        
        if ($deposit_info && $deposit_info['deposit_paid'] > 0) {
            $deposit_return = $deposit_info['deposit_paid'];
            
            // หักค่าเสียหายหรือค่าใช้จ่ายอื่นๆ (ถ้ามี)
            // ในอนาคตสามารถเพิ่มระบบคำนวณค่าเสียหายได้
            
            $db->insert(
                "INSERT INTO tenant_history (tenant_id, action, details, created_at) 
                 VALUES (?, 'deposit_return', ?, NOW())",
                [
                    $tenant_id, 
                    "เงินมัดจำที่ต้องคืน: ฿" . number_format($deposit_return)
                ]
            );
        }
        
        $db->getConnection()->commit();
        
        // Redirect พร้อมข้อความสำเร็จ
        $_SESSION['success_message'] = "ดำเนินการย้ายออกสำเร็จ ผู้เช่า: {$tenant['first_name']} {$tenant['last_name']} (ห้อง {$tenant['room_number']})";
        header('Location: index.php');
        exit;
        
    } catch (Exception $e) {
        $db->getConnection()->rollBack();
        $errors[] = 'เกิดข้อผิดพลาดในการดำเนินการ: ' . $e->getMessage();
    }
}

// ถ้ามีข้อผิดพลาด ส่งกลับไปหน้าเดิม
if (!empty($errors)) {
    $_SESSION['error_messages'] = $errors;
    header('Location: index.php');
    exit;
}
?>