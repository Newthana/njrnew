<?php
/**
 * Admin - เพิ่มผู้เช่าใหม่
 * Add New Tenant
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
$success = false;

// ดึงรายการห้องว่าง
$available_rooms = $db->select(
    "SELECT id, room_number, room_type, monthly_rent, deposit 
     FROM rooms 
     WHERE status = 'available' 
     ORDER BY CAST(room_number AS UNSIGNED)"
);

// จัดการการส่งฟอร์ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Debug: Log form submission
    error_log("[TENANT ADD] Form submitted with data: " . print_r($_POST, true));
    

    
    // เก็บข้อมูลจากฟอร์มไว้สำหรับใช้ในอนาคต
    
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $id_card = trim($_POST['id_card'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $emergency_name = trim($_POST['emergency_name'] ?? '');
    $emergency_phone = trim($_POST['emergency_phone'] ?? '');
    $room_id = intval($_POST['room_id'] ?? 0);
    $move_in_date = $_POST['move_in_date'] ?? '';
    $contract_months = intval($_POST['contract_months'] ?? 12);
    $deposit_paid = floatval($_POST['deposit_amount'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    $line_user_id = trim($_POST['line_user_id'] ?? '');
    
    
  
    if (empty($first_name)) {
        $errors[] = 'กรุณากรอกชื่อ';
    }
    
    error_log("[TENANT ADD] Validation completed. Errors: " . count($errors));
    
    if (empty($last_name)) {
        $errors[] = 'กรุณากรอกนามสกุล';
    }
    
    if (empty($id_card)) {
        $errors[] = 'กรุณากรอกเลขบัตรประชาชน';
    } elseif (strlen($id_card) !== 13 || !ctype_digit($id_card)) {
        $errors[] = 'เลขบัตรประชาชนต้องเป็นตัวเลข 13 หลัก';
    }
    
    if (empty($phone)) {
        $errors[] = 'กรุณากรอกเบอร์โทรศัพท์';
    }
    
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
    }
    
    // ตรวจสอบความยาวของข้อมูล
    if (strlen($first_name) > 100) {
        $errors[] = 'ชื่อยาวเกินไป (สูงสุด 100 ตัวอักษร)';
    }
    
    if (strlen($last_name) > 100) {
        $errors[] = 'นามสกุลยาวเกินไป (สูงสุด 100 ตัวอักษร)';
    }
    
    if (strlen($phone) > 20) {
        $errors[] = 'เบอร์โทรศัพท์ยาวเกินไป (สูงสุด 20 ตัวอักษร)';
    }
    
    if (strlen($email) > 100) {
        $errors[] = 'อีเมลยาวเกินไป (สูงสุด 100 ตัวอักษร)';
    }
    
    if (strlen($emergency_name) > 255) {
        $errors[] = 'ข้อมูลผู้ติดต่อฉุกเฉินยาวเกินไป (สูงสุด 255 ตัวอักษร)';
    }
    
    if (strlen($emergency_phone) > 20) {
        $errors[] = 'เบอร์โทรผู้ติดต่อฉุกเฉินยาวเกินไป (สูงสุด 20 ตัวอักษร)';
    }
    
    if ($room_id <= 0) {
        $errors[] = 'กรุณาเลือกห้อง';
    }
    
    if (empty($move_in_date)) {
        $errors[] = 'กรุณาเลือกวันที่เข้าพัก';
    }
    
    if ($contract_months < 1) {
        $errors[] = 'ระยะเวลาสัญญาต้องมากกว่า 0 เดือน';
    }
    
    // ตรวจสอบว่าเลขบัตรประชาชนซ้ำหรือไม่
    if (empty($errors)) {
        $existing_tenant = $db->selectOne(
            "SELECT id FROM tenants WHERE id_card = ? AND status != 'inactive'",
            [$id_card]
        );
        
        if ($existing_tenant) {
            $errors[] = 'เลขบัตรประชาชนนี้มีอยู่ในระบบแล้ว';
        }
    }
    
    // ตรวจสอบว่าห้องยังว่างอยู่หรือไม่
    if (empty($errors)) {
        $room_check = $db->selectOne(
            "SELECT status FROM rooms WHERE id = ?",
            [$room_id]
        );
        
        if (!$room_check || $room_check['status'] !== 'available') {
            $errors[] = 'ห้องที่เลือกไม่ว่างแล้ว';
        }
    }
    
    // บันทึกข้อมูล
    if (empty($errors)) {
        error_log("[TENANT ADD] Starting database transaction");
        try {
            $db->getConnection()->beginTransaction();
            
            // คำนวณวันสิ้นสุดสัญญา
            $contract_end_date = date('Y-m-d', strtotime($move_in_date . ' + ' . $contract_months . ' months'));
            
            $created_at = date('Y-m-d H:i:s');
          
            // เพิ่มผู้เช่า
            $tenant_id = $db->insert(
                "INSERT INTO tenants (
                    first_name, last_name, id_card, phone, email,
                    emergency_name, emergency_phone, room_id,
                    move_in_date, contract_end_date, deposit_paid,
                    notes, status, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $first_name, $last_name, $id_card, $phone, $email,
                    $emergency_name, $emergency_phone, $room_id,
                    $move_in_date, $contract_end_date, $deposit_paid,
                    $notes, 'active', $created_at, $created_at
                ]
            );

      

            if (!$tenant_id) {
                // ดึง error message จาก database log
                $pdo_error = $db->getConnection()->errorInfo();
                print_r($pdo_error);
                $error_msg = 'ไม่สามารถเพิ่มข้อมูลผู้เช่าได้';
                if (!empty($pdo_error[2])) {
                    $error_msg .= ' - ' . $pdo_error[2];
                }
                throw new Exception($error_msg);
            }
            
            error_log("[TENANT ADD] tenant_id after insert: " . $tenant_id);
            $tenant_id = intval($tenant_id); // แปลงเป็น integer
            error_log("[TENANT ADD] tenant_id after intval: " . $tenant_id);
            
            // อัพเดทสถานะห้อง
            $room_update = $db->update(
                "UPDATE rooms SET status = 'occupied', tenant_id = ? WHERE id = ?",
                [$tenant_id, $room_id]
            );
            if (!$room_update) {
                throw new Exception('ไม่สามารถอัพเดทสถานะห้องได้');
            }
            
            // บันทึกประวัติการเข้าพัก
            $history_id = $db->insert(
                "INSERT INTO tenant_history (tenant_id, action, details, created_at) 
                 VALUES (?, 'move_in', ?, NOW())",
                [$tenant_id, "เข้าพักวันที่ {$move_in_date}"]
            );
            if (!$history_id) {
                throw new Exception('ไม่สามารถบันทึกประวัติการเข้าพักได้');
            }
            
            // สร้างบิลแรก (ค่าเช่าเดือนแรก + เงินมัดจำ)
            $room_info = $db->selectOne(
                "SELECT monthly_rent, deposit FROM rooms WHERE id = ?",
                [$room_id]
            );
            
            $first_bill_amount = $room_info['monthly_rent'] + $deposit_paid;
            $due_date = date('Y-m-d', strtotime($move_in_date . ' + 5 days'));
            
            // สร้าง bill number
            $bill_month = date('n', strtotime($move_in_date));
            $bill_year = date('Y', strtotime($move_in_date));
            $bill_number = sprintf('BILL%04d%02d%03d', $bill_year, $bill_month, $tenant_id);
            
            $bill_id = $db->insert(
                "INSERT INTO bills (
                    tenant_id, room_id, bill_number, bill_month, bill_year,
                    rent_amount, deposit_amount,
                    due_date, status, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())",
                [
                    $tenant_id, $room_id, $bill_number,
                    $bill_month, $bill_year,
                    $room_info['monthly_rent'], $deposit_paid,
                    $due_date
                ]
            );
            if (!$bill_id) {
                throw new Exception('ไม่สามารถสร้างบิลได้');
            }
            
            // บันทึกข้อมูล LINE User หากมี
            if (!empty($line_user_id)) {
                $line_user_insert = $db->insert(
                    "INSERT INTO line_users (tenant_id, line_user_id, status, created_at, updated_at) 
                     VALUES (?, ?, 'active', NOW(), NOW())",
                    [$tenant_id, $line_user_id]
                );
                if (!$line_user_insert) {
                    error_log("[TENANT ADD] Warning: Could not insert LINE user data");
                }
            }
            
            $db->getConnection()->commit();
            $success = true;
            
            error_log("[TENANT ADD] Transaction committed successfully");
            
            // จัดการ Rich Menu สำหรับผู้เช่าที่มี LINE User ID
            if (!empty($line_user_id)) {
                require_once '../../line/rich_menu.php';
                $richMenuManager = new RichMenuManager();
                $richMenuResult = $richMenuManager->autoAssignRichMenu($line_user_id);
                error_log("[TENANT ADD] Rich menu assignment result: " . print_r($richMenuResult, true));
            }
            
            error_log("[TENANT ADD] Redirecting to index...");
            
            // Redirect หลังจากบันทึกสำเร็จ
            header('Location: index.php?success=1');
            exit;
            
        } catch (Exception $e) {
            $db->getConnection()->rollBack();
            error_log("[TENANT ADD] Database error: " . $e->getMessage());
            $errors[] = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'เพิ่มผู้เช่าใหม่';
include '../../includes/header.php';
?>

<div class="add-tenant">
    <!-- Header -->
    <div class="page-header">
        <div class="header-content">
            <h1>➕ เพิ่มผู้เช่าใหม่</h1>
            <p>กรอกข้อมูลผู้เช่าและรายละเอียดสัญญาเช่า</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">
                <i class="icon">⬅️</i> กลับ
            </a>
        </div>
    </div>

    <!-- Error Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <h4>❌ พบข้อผิดพลาด:</h4>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Form -->
    <form method="POST" class="tenant-form">
        <div class="form-sections">
            <!-- ข้อมูลส่วนตัว -->
            <div class="form-section">
                <h3>👤 ข้อมูลส่วนตัว</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name">ชื่อ <span class="required">*</span></label>
                        <input type="text" id="first_name" name="first_name" class="form-control" 
                               value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>" maxlength="100" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="last_name">นามสกุล <span class="required">*</span></label>
                        <input type="text" id="last_name" name="last_name" class="form-control" 
                               value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>" maxlength="100" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="id_card">เลขบัตรประชาชน <span class="required">*</span></label>
                    <input type="text" id="id_card" name="id_card" class="form-control" 
                           value="<?= htmlspecialchars($_POST['id_card'] ?? '') ?>" 
                           pattern="[0-9]{13}" maxlength="13" required>
                    <small class="form-text">กรอกเลขบัตรประชาชน 13 หลัก</small>
                </div>
            </div>

            <!-- ข้อมูลติดต่อ -->
            <div class="form-section">
                <h3>📞 ข้อมูลติดต่อ</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="phone">เบอร์โทรศัพท์ <span class="required">*</span></label>
                        <input type="tel" id="phone" name="phone" class="form-control" 
                               value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" maxlength="20" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">อีเมล</label>
                        <input type="email" id="email" name="email" class="form-control" 
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" maxlength="100">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="emergency_name">ชื่อผู้ติดต่อฉุกเฉิน</label>
                        <input type="text" id="emergency_name" name="emergency_name" class="form-control" 
                               value="<?= htmlspecialchars($_POST['emergency_name'] ?? '') ?>" maxlength="255">
                    </div>
                    
                    <div class="form-group">
                        <label for="emergency_phone">เบอร์ผู้ติดต่อฉุกเฉิน</label>
                        <input type="tel" id="emergency_phone" name="emergency_phone" class="form-control" 
                               value="<?= htmlspecialchars($_POST['emergency_phone'] ?? '') ?>" maxlength="20">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="line_user_id">LINE User ID</label>
                    <input type="text" id="line_user_id" name="line_user_id" class="form-control" 
                           value="<?= htmlspecialchars($_POST['line_user_id'] ?? '') ?>" maxlength="100">
                    <small class="form-text">กรอก LINE User ID เพื่อเชื่อมโยงกับ LINE Bot (ไม่บังคับ)</small>
                </div>
            </div>

            <!-- ข้อมูลห้องพัก -->
            <div class="form-section">
                <h3>🏠 ข้อมูลห้องพัก</h3>
                
                <?php if (empty($available_rooms)): ?>
                    <div class="alert alert-warning">
                        <p>⚠️ ไม่มีห้องว่างในขณะนี้</p>
                        <p>กรุณาเพิ่มห้องใหม่หรือรอให้มีห้องว่าง</p>
                        <a href="../rooms/add.php" class="btn btn-primary">เพิ่มห้องใหม่</a>
                    </div>
                <?php else: ?>
                    <div class="form-group">
                        <label for="room_id">เลือกห้อง <span class="required">*</span></label>
                        <select id="room_id" name="room_id" class="form-control" required onchange="updateRoomInfo()">
                            <option value="">-- เลือกห้อง --</option>
                            <?php foreach ($available_rooms as $room): ?>
                                <option value="<?= $room['id'] ?>" 
                                        data-rent="<?= $room['monthly_rent'] ?>"
                                        data-deposit="<?= $room['deposit'] ?>"
                                        data-type="<?= htmlspecialchars($room['room_type']) ?>"
                                        <?= (intval($_POST['room_id'] ?? 0) === intval($room['id'])) ? 'selected' : '' ?>>
                                    ห้อง <?= htmlspecialchars($room['room_number']) ?> 
                                    (<?= htmlspecialchars($room['room_type']) ?>) - 
                                    ฿<?= number_format($room['monthly_rent']) ?>/เดือน
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div id="room-info" class="room-info" style="display: none;">
                        <div class="info-cards">
                            <div class="info-card">
                                <span class="info-label">ค่าเช่า/เดือน:</span>
                                <span id="room-rent" class="info-value">฿0</span>
                            </div>
                            <div class="info-card">
                                <span class="info-label">เงินมัดจำ:</span>
                                <span id="room-deposit" class="info-value">฿0</span>
                            </div>
                            <div class="info-card">
                                <span class="info-label">ประเภทห้อง:</span>
                                <span id="room-type" class="info-value">-</span>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ข้อมูลสัญญา -->
            <div class="form-section">
                <h3>📋 ข้อมูลสัญญาเช่า</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="move_in_date">วันที่เข้าพัก <span class="required">*</span></label>
                        <input type="date" id="move_in_date" name="move_in_date" class="form-control" 
                               value="<?= $_POST['move_in_date'] ?? date('Y-m-d') ?>" 
                               min="<?= date('Y-m-d') ?>" required onchange="updateContractEnd()">
                    </div>
                    
                    <div class="form-group">
                        <label for="contract_months">ระยะเวลาสัญญา (เดือน) <span class="required">*</span></label>
                        <select id="contract_months" name="contract_months" class="form-control" required onchange="updateContractEnd()">
                            <option value="6" <?= (intval($_POST['contract_months'] ?? 12) === 6) ? 'selected' : '' ?>>6 เดือน</option>
                            <option value="12" <?= (intval($_POST['contract_months'] ?? 12) === 12) ? 'selected' : '' ?>>12 เดือน</option>
                            <option value="24" <?= (intval($_POST['contract_months'] ?? 12) === 24) ? 'selected' : '' ?>>24 เดือน</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>วันสิ้นสุดสัญญา:</label>
                    <div id="contract-end-date" class="contract-end-info">
                        คำนวณอัตโนมัติเมื่อเลือกวันที่เข้าพักและระยะเวลาสัญญา
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="deposit_amount">จำนวนเงินมัดจำที่รับ (บาท)</label>
                    <input type="number" id="deposit_amount" name="deposit_amount" class="form-control" 
                           value="<?= $_POST['deposit_amount'] ?? '' ?>" min="0" step="0.01">
                    <small class="form-text">ระบุจำนวนเงินมัดจำที่รับจากผู้เช่าจริง</small>
                </div>
            </div>

            <!-- หมายเหตุ -->
            <div class="form-section">
                <h3>📝 หมายเหตุ</h3>
                
                <div class="form-group">
                    <label for="notes">หมายเหตุเพิ่มเติม</label>
                    <textarea id="notes" name="notes" class="form-control" rows="4" 
                              placeholder="ระบุข้อมูลเพิ่มเติม เช่น ข้อตกลงพิเศษ, เงื่อนไขการเช่า..."><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <!-- Form Actions -->
        <div class="form-actions">
            <button type="submit" class="btn btn-primary btn-lg">
                <i class="icon">💾</i> บันทึกข้อมูล
            </button>
            <a href="index.php" class="btn btn-secondary btn-lg">
                <i class="icon">❌</i> ยกเลิก
            </a>
        </div>
    </form>
</div>

<style>
.add-tenant {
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
    border: 1px solid #f5c6cb;
    color: #721c24;
}

.alert-warning {
    background-color: #fff3cd;
    border: 1px solid #ffeaa7;
    color: #856404;
}

.alert h4 {
    margin: 0 0 10px 0;
}

.alert ul {
    margin: 0;
    padding-left: 20px;
}

.tenant-form {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    overflow: hidden;
}

.form-sections {
    padding: 0;
}

.form-section {
    padding: 30px;
    border-bottom: 1px solid #e9ecef;
}

.form-section:last-child {
    border-bottom: none;
}

.form-section h3 {
    margin: 0 0 20px 0;
    color: #2c3e50;
    font-size: 1.3rem;
    padding-bottom: 10px;
    border-bottom: 2px solid #e9ecef;
}

.form-row {
    display: flex;
    gap: 20px;
    margin-bottom: 0;
}

.form-row .form-group {
    flex: 1;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: #2c3e50;
}

.required {
    color: #dc3545;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 2px solid #e9ecef;
    border-radius: 8px;
    font-size: 1rem;
    transition: border-color 0.2s;
}

.form-control:focus {
    outline: none;
    border-color: #007bff;
    box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
}

.form-text {
    font-size: 0.875rem;
    color: #6c757d;
    margin-top: 5px;
}

.room-info {
    margin-top: 15px;
    padding: 15px;
    background-color: #f8f9fa;
    border-radius: 8px;
}

.info-cards {
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
}

.info-card {
    flex: 1;
    min-width: 150px;
    padding: 15px;
    background: white;
    border-radius: 8px;
    text-align: center;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.info-label {
    display: block;
    font-size: 0.875rem;
    color: #6c757d;
    margin-bottom: 5px;
}

.info-value {
    display: block;
    font-size: 1.1rem;
    font-weight: 600;
    color: #2c3e50;
}

.contract-end-info {
    padding: 12px;
    background-color: #e3f2fd;
    border-radius: 8px;
    color: #1565c0;
    font-weight: 500;
}

.form-actions {
    padding: 30px;
    background-color: #f8f9fa;
    display: flex;
    gap: 15px;
    justify-content: center;
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 8px;
    text-decoration: none;
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.btn-lg {
    padding: 15px 30px;
    font-size: 1.1rem;
}

.btn-primary {
    background-color: #007bff;
    color: white;
}

.btn-secondary {
    background-color: #6c757d;
    color: white;
}

.btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
    text-decoration: none;
    color: inherit;
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        text-align: center;
        gap: 15px;
    }
    
    .form-row {
        flex-direction: column;
        gap: 0;
    }
    
    .info-cards {
        flex-direction: column;
    }
    
    .form-actions {
        flex-direction: column;
    }
    
    .btn {
        justify-content: center;
    }
}
</style>

<script>
// Debug: Add form submission logging
document.addEventListener('DOMContentLoaded', function() {
    const form = document.querySelector('form');
    if (form) {
        form.addEventListener('submit', function(e) {
            console.log('Form submission detected');
            console.log('Form data:', new FormData(form));
        });
    }
});

function updateRoomInfo() {
    const roomSelect = document.getElementById('room_id');
    const selectedOption = roomSelect.options[roomSelect.selectedIndex];
    const roomInfo = document.getElementById('room-info');
    
    if (selectedOption.value) {
        const rent = selectedOption.dataset.rent;
        const deposit = selectedOption.dataset.deposit;
        const type = selectedOption.dataset.type;
        
        document.getElementById('room-rent').textContent = '฿' + parseInt(rent).toLocaleString();
        document.getElementById('room-deposit').textContent = '฿' + parseInt(deposit).toLocaleString();
        document.getElementById('room-type').textContent = type;
        
        // อัพเดทจำนวนเงินมัดจำในฟอร์ม
        document.getElementById('deposit_amount').value = deposit;
        
        roomInfo.style.display = 'block';
    } else {
        roomInfo.style.display = 'none';
    }
}

function updateContractEnd() {
    const moveInDate = document.getElementById('move_in_date').value;
    const contractMonths = document.getElementById('contract_months').value;
    const contractEndDiv = document.getElementById('contract-end-date');
    
    if (moveInDate && contractMonths) {
        const moveIn = new Date(moveInDate);
        const contractEnd = new Date(moveIn);
        contractEnd.setMonth(contractEnd.getMonth() + parseInt(contractMonths));
        
        const options = { 
            year: 'numeric', 
            month: 'long', 
            day: 'numeric',
            locale: 'th-TH'
        };
        
        contractEndDiv.innerHTML = `
            <strong>📅 ${contractEnd.toLocaleDateString('th-TH', options)}</strong>
            <br><small>สัญญาหมดอายุในอีก ${contractMonths} เดือน</small>
        `;
        contractEndDiv.className = 'contract-end-info active';
    } else {
        contractEndDiv.textContent = 'คำนวณอัตโนมัติเมื่อเลือกวันที่เข้าพักและระยะเวลาสัญญา';
        contractEndDiv.className = 'contract-end-info';
    }
}

// เรียกใช้ฟังก์ชันเมื่อโหลดหน้า
document.addEventListener('DOMContentLoaded', function() {
    updateRoomInfo();
    updateContractEnd();
    
    // Format ID card input
    const idCardInput = document.getElementById('id_card');
    idCardInput.addEventListener('input', function(e) {
        // Remove non-digits
        let value = e.target.value.replace(/\D/g, '');
        // Limit to 13 digits
        if (value.length > 13) {
            value = value.slice(0, 13);
        }
        e.target.value = value;
    });
});
</script>

<?php include '../../includes/footer.php'; ?>