<?php
/**
 * LINE Integration Management
 * หน้าจัดการระบบ LINE Integration
 */

session_start();
define('SYSTEM_ACCESS', true);
require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../line/line_api.php';
require_once '../../line/rich_menu.php';
require_once '../../line/notification.php';

// ตรวจสอบการเข้าสู่ระบบ
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../../login.php');
    exit;
}

$db = Database::getInstance();
$lineAPI = new LineAPI();
$richMenuManager = new RichMenuManager();
$notification = new LineNotification();

$message = '';
$messageType = '';

// จัดการ Actions
if ($_POST) {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'test_connection':
            try {
                $profile = $lineAPI->getUserProfile('test');
                $message = 'การเชื่อมต่อ LINE API สำเร็จ';
                $messageType = 'success';
            } catch (Exception $e) {
                $message = 'การเชื่อมต่อ LINE API ล้มเหลว: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'create_rich_menu':
            $menuType = $_POST['menu_type'] ?? 'guest';
            try {
                $result = null;
                switch ($menuType) {
                    case 'guest':
                        $result = $richMenuManager->createGuestRichMenu();
                        break;
                    case 'tenant':
                        $result = $richMenuManager->createTenantRichMenu();
                        break;
                    case 'admin':
                        $result = $richMenuManager->createAdminRichMenu();
                        break;
                    default:
                        throw new Exception('ประเภท Rich Menu ไม่ถูกต้อง');
                }
                
                if ($result) {
                    $message = 'สร้าง Rich Menu ประเภท ' . $menuType . ' สำเร็จ (ID: ' . $result . ')';
                    $messageType = 'success';
                } else {
                    $message = 'สร้าง Rich Menu ล้มเหลว';
                    $messageType = 'error';
                }
            } catch (Exception $e) {
                $message = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'set_default_menu':
            $richMenuId = $_POST['rich_menu_id'] ?? '';
            try {
                if (empty($richMenuId)) {
                    throw new Exception('กรุณาเลือก Rich Menu');
                }
                
                // ตรวจสอบชื่อ Rich Menu เพื่อกำหนดรูปภาพที่ถูกต้อง
                $menuDetails = $richMenuManager->getRichMenuDetails($richMenuId);
                if ($menuDetails && isset($menuDetails['response']['name'])) {
                    $menuName = $menuDetails['response']['name'];
                    
                    // กำหนดไฟล์รูปภาพตามชื่อ menu
                    $imagePath = null;
                    if (strpos($menuName, 'Guest') !== false) {
                        $imagePath = __DIR__ . '/../../assets/images/guest_rich_menu.png';
                    } elseif (strpos($menuName, 'Tenant') !== false) {
                        $imagePath = __DIR__ . '/../../assets/images/tenant_rich_menu.png';
                    }
                    
                    // อัพโหลดรูปภาพก่อนตั้งเป็น default
                    if ($imagePath && file_exists($imagePath)) {
                        $uploadResult = $richMenuManager->uploadRichMenuImage($richMenuId, $imagePath);
                        
                        // ตรวจสอบผลการอัพโหลด
                         if ($uploadResult['http_code'] == 200) {
                             // อัพโหลดสำเร็จ
                             $result = $richMenuManager->setDefaultRichMenu($richMenuId);
                             
                             if ($result['success']) {
                                 $message = 'ตั้งค่า Default Rich Menu สำเร็จ (พร้อมอัพโหลดรูปภาพใหม่)';
                                 $messageType = 'success';
                             } else {
                                 $message = 'อัพโหลดรูปภาพสำเร็จ แต่ไม่สามารถตั้งค่า Default ได้ (HTTP Code: ' . $result['http_code'] . ')';
                                 $messageType = 'error';
                             }
                         } elseif ($uploadResult['http_code'] == 400 && 
                                   (strpos($uploadResult['response'], 'already has an image') !== false || 
                                    strpos($uploadResult['response'], 'An image has already been uploaded') !== false)) {
                             // มีรูปภาพอยู่แล้ว ข้ามการอัพโหลดและตั้งค่า Default ต่อไป
                             $result = $richMenuManager->setDefaultRichMenu($richMenuId);
                             
                             if ($result['success']) {
                                 $message = 'ตั้งค่า Default Rich Menu สำเร็จ (ใช้รูปภาพที่มีอยู่แล้ว)';
                                 $messageType = 'success';
                             } else {
                                 $message = 'Rich Menu มีรูปภาพอยู่แล้ว แต่ไม่สามารถตั้งค่า Default ได้ (HTTP Code: ' . $result['http_code'] . ')';
                                 $messageType = 'error';
                             }
                         } else {
                             $message = 'ไม่สามารถอัพโหลดรูปภาพได้ (HTTP Code: ' . $uploadResult['http_code'] . ') - ' . $uploadResult['response'];
                             $messageType = 'error';
                         }
                    } else {
                        $message = 'ไม่พบไฟล์รูปภาพ Rich Menu: ' . ($imagePath ?: 'ไม่ระบุ');
                        $messageType = 'error';
                    }
                } else {
                    $message = 'ไม่สามารถดึงข้อมูล Rich Menu ได้';
                    $messageType = 'error';
                }
            } catch (Exception $e) {
                $message = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'send_test_notification':
            $notificationType = $_POST['notification_type'] ?? 'general';
            $testMessage = $_POST['test_message'] ?? 'ทดสอบการส่งข้อความ';
            
            try {
                // ส่งข้อความทดสอบไปยัง Admin (ถ้ามี LINE User ID)
                $admin = $db->selectOne(
                    "SELECT line_user_id FROM users WHERE role = 'admin' AND line_user_id IS NOT NULL LIMIT 1"
                );
                
                if ($admin && $admin['line_user_id']) {
                    $result = $notification->sendGeneralNotification(
                        $admin['line_user_id'],
                        'ทดสอบระบบ',
                        $testMessage
                    );
                    
                    if ($result) {
                        $message = 'ส่งข้อความทดสอบสำเร็จ';
                        $messageType = 'success';
                    } else {
                        $message = 'ส่งข้อความทดสอบล้มเหลว';
                        $messageType = 'error';
                    }
                } else {
                    $message = 'ไม่พบ Admin ที่มี LINE User ID';
                    $messageType = 'warning';
                }
            } catch (Exception $e) {
                $message = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'send_payment_reminders':
            try {
                $result = $notification->sendAutomaticPaymentReminders();
                $message = "ส่งการแจ้งเตือนการชำระเงินสำเร็จ จำนวน {$result} รายการ";
                $messageType = 'success';
            } catch (Exception $e) {
                $message = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
    }
}

// ดึงข้อมูลสถิติ
$stats = [
    'total_line_users' => $db->selectOne("SELECT COUNT(*) as count FROM line_users WHERE status = 'active'")['count'] ?? 0,
    'total_notifications' => $db->selectOne("SELECT COUNT(*) as count FROM line_notifications WHERE DATE(created_at) = CURDATE()")['count'] ?? 0,
    'pending_payments' => $db->selectOne("SELECT COUNT(*) as count FROM payments WHERE status = 'pending' AND due_date <= CURDATE()")['count'] ?? 0,
    'maintenance_requests' => $db->selectOne("SELECT COUNT(*) as count FROM maintenance_requests WHERE status IN ('new', 'in_progress')")['count'] ?? 0
];

// ดึงรายการ Rich Menus
$richMenuResult = $richMenuManager->getRichMenuList();
$richMenus = [];
if ($richMenuResult['success'] && isset($richMenuResult['response']['richmenus'])) {
    $richMenus = $richMenuResult['response']['richmenus'];
}

// ดึงประวัติการแจ้งเตือนล่าสุด
$recentNotifications = $db->select(
    "SELECT ln.*, t.name as tenant_name, r.room_number 
     FROM line_notifications ln
     LEFT JOIN tenants t ON ln.tenant_id = t.id
     LEFT JOIN rooms r ON t.room_id = r.id
     ORDER BY ln.created_at DESC 
     LIMIT 10"
);

$pageTitle = 'จัดการระบบ LINE';
include '../../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <h4 class="page-title">📱 จัดการระบบ LINE Integration</h4>
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="../dashboard.php">หน้าหลัก</a></li>
                        <li class="breadcrumb-item active">จัดการ LINE</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <?php if ($message): ?>
    <div class="row">
        <div class="col-12">
            <div class="alert alert-<?php echo $messageType === 'error' ? 'danger' : ($messageType === 'warning' ? 'warning' : 'success'); ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- สถิติ -->
    <div class="row">
        <div class="col-xl-3 col-md-6">
            <div class="card">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-6">
                            <h5 class="text-muted fw-normal mt-0 text-truncate" title="ผู้ใช้ LINE">ผู้ใช้ LINE</h5>
                            <h3 class="my-2 py-1"><?php echo number_format($stats['total_line_users']); ?></h3>
                            <p class="mb-0 text-muted">
                                <span class="text-nowrap">ผู้ใช้ที่เชื่อมต่อ LINE</span>
                            </p>
                        </div>
                        <div class="col-6">
                            <div class="text-end">
                                <div id="line-users-chart" data-colors="#4fc6e1"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-6">
                            <h5 class="text-muted fw-normal mt-0 text-truncate" title="การแจ้งเตือนวันนี้">แจ้งเตือนวันนี้</h5>
                            <h3 class="my-2 py-1"><?php echo number_format($stats['total_notifications']); ?></h3>
                            <p class="mb-0 text-muted">
                                <span class="text-nowrap">ข้อความที่ส่งวันนี้</span>
                            </p>
                        </div>
                        <div class="col-6">
                            <div class="text-end">
                                <div id="notifications-chart" data-colors="#f77e53"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-6">
                            <h5 class="text-muted fw-normal mt-0 text-truncate" title="ค้างชำระ">ค้างชำระ</h5>
                            <h3 class="my-2 py-1"><?php echo number_format($stats['pending_payments']); ?></h3>
                            <p class="mb-0 text-muted">
                                <span class="text-nowrap">รายการค้างชำระ</span>
                            </p>
                        </div>
                        <div class="col-6">
                            <div class="text-end">
                                <div id="pending-payments-chart" data-colors="#ffbc00"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-6">
                            <h5 class="text-muted fw-normal mt-0 text-truncate" title="แจ้งซ่อม">แจ้งซ่อม</h5>
                            <h3 class="my-2 py-1"><?php echo number_format($stats['maintenance_requests']); ?></h3>
                            <p class="mb-0 text-muted">
                                <span class="text-nowrap">รายการแจ้งซ่อม</span>
                            </p>
                        </div>
                        <div class="col-6">
                            <div class="text-end">
                                <div id="maintenance-chart" data-colors="#43d39e"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- การจัดการ Rich Menu -->
        <div class="col-xl-6">
            <div class="card">
                <div class="card-header">
                    <h4 class="header-title">🎛️ จัดการ Rich Menu</h4>
                </div>
                <div class="card-body">
                    <form method="POST" class="mb-3">
                        <input type="hidden" name="action" value="create_rich_menu">
                        <div class="row">
                            <div class="col-md-8">
                                <select name="menu_type" class="form-select" required>
                                    <option value="guest">Guest Menu (ผู้เยี่ยมชม)</option>
                                    <option value="tenant">Tenant Menu (ผู้เช่า)</option>
                                   
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="mdi mdi-plus"></i> สร้าง Rich Menu
                                </button>
                            </div>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-sm table-striped">
                            <thead>
                                <tr>
                                    <th>Rich Menu ID</th>
                                    <th>ชื่อ</th>
                                    <th>สถานะ</th>
                                    <th>การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($richMenus)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted">ไม่มี Rich Menu</td>
                                </tr>
                                <?php else: ?>
                                    <?php foreach ($richMenus as $menu): ?>
                                    <tr>
                                        <td><small><?php echo htmlspecialchars(isset($menu['richMenuId']) && $menu['richMenuId'] ? substr($menu['richMenuId'], 0, 20) : 'N/A'); ?>...</small></td>
                                        <td><?php echo htmlspecialchars($menu['name']); ?></td>
                                        <td>
                                            <span class="badge bg-success">ใช้งาน</span>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button class="btn btn-sm btn-outline-primary" onclick="setDefaultMenu('<?php echo $menu['richMenuId']; ?>')" title="ตั้งเป็นเมนูหลัก">
                                                    <i class="mdi mdi-star"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" onclick="deleteRichMenu('<?php echo $menu['richMenuId']; ?>')" title="ลบ">
                                                    <i class="mdi mdi-delete"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- การทดสอบระบบ -->
        <div class="col-xl-6">
            <div class="card">
                <div class="card-header">
                    <h4 class="header-title">🧪 ทดสอบระบบ</h4>
                </div>
                <div class="card-body">
                    <!-- ทดสอบการเชื่อมต่อ -->
                    <form method="POST" class="mb-3">
                        <input type="hidden" name="action" value="test_connection">
                        <button type="submit" class="btn btn-info w-100 mb-2">
                            <i class="mdi mdi-wifi"></i> ทดสอบการเชื่อมต่อ LINE API
                        </button>
                    </form>

                    <!-- ทดสอบการส่งข้อความ -->
                    <form method="POST" class="mb-3">
                        <input type="hidden" name="action" value="send_test_notification">
                        <div class="mb-2">
                            <select name="notification_type" class="form-select form-select-sm">
                                <option value="general">ข้อความทั่วไป</option>
                                <option value="payment">แจ้งเตือนการชำระ</option>
                                <option value="maintenance">แจ้งเตือนการซ่อม</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <textarea name="test_message" class="form-control form-control-sm" rows="2" placeholder="ข้อความทดสอบ">ทดสอบการส่งข้อความจากระบบ</textarea>
                        </div>
                        <button type="submit" class="btn btn-warning w-100">
                            <i class="mdi mdi-send"></i> ส่งข้อความทดสอบ
                        </button>
                    </form>

                    <!-- ส่งการแจ้งเตือนการชำระเงิน -->
                    <form method="POST">
                        <input type="hidden" name="action" value="send_payment_reminders">
                        <button type="submit" class="btn btn-success w-100" onclick="return confirm('ต้องการส่งการแจ้งเตือนการชำระเงินให้ผู้ค้างชำระทั้งหมด?')">
                            <i class="mdi mdi-bell"></i> ส่งแจ้งเตือนการชำระเงิน
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- ประวัติการแจ้งเตือน -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h4 class="header-title">📋 ประวัติการแจ้งเตือนล่าสุด</h4>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-sm">
                            <thead>
                                <tr>
                                    <th>วันที่</th>
                                    <th>ผู้รับ</th>
                                    <th>ห้อง</th>
                                    <th>ประเภท</th>
                                    <th>หัวข้อ</th>
                                    <th>สถานะ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentNotifications)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted">ไม่มีประวัติการแจ้งเตือน</td>
                                </tr>
                                <?php else: ?>
                                    <?php foreach ($recentNotifications as $notification): ?>
                                    <tr>
                                        <td><?php echo date('d/m/Y H:i', strtotime($notification['created_at'])); ?></td>
                                        <td><?php echo htmlspecialchars($notification['tenant_name'] ?: 'ทั่วไป'); ?></td>
                                        <td><?php echo htmlspecialchars($notification['room_number'] ?: '-'); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $notification['notification_type'] === 'payment' ? 'warning' : 
                                                    ($notification['notification_type'] === 'maintenance' ? 'info' : 'secondary'); 
                                            ?>">
                                                <?php echo htmlspecialchars($notification['notification_type']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($notification['title']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $notification['status'] === 'sent' ? 'success' : 'danger'; ?>">
                                                <?php echo $notification['status'] === 'sent' ? 'ส่งแล้ว' : 'ล้มเหลว'; ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// ลบ Rich Menu
function deleteRichMenu(richMenuId) {
    if (confirm('ต้องการลบ Rich Menu นี้หรือไม่?')) {
        fetch('rich_menu_actions.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'action=delete&rich_menu_id=' + encodeURIComponent(richMenuId)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('ลบ Rich Menu สำเร็จ');
                location.reload();
            } else {
                alert('เกิดข้อผิดพลาด: ' + (data.message || 'ไม่สามารถลบ Rich Menu ได้'));
            }
        })
        .catch(error => {
            alert('เกิดข้อผิดพลาด: ' + error.message);
        });
    }
}

function setDefaultMenu(richMenuId) {
    if (confirm('ต้องการตั้งเป็นเมนูหลักหรือไม่?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.style.display = 'none';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'set_default_menu';
        
        const menuIdInput = document.createElement('input');
        menuIdInput.type = 'hidden';
        menuIdInput.name = 'rich_menu_id';
        menuIdInput.value = richMenuId;
        
        form.appendChild(actionInput);
        form.appendChild(menuIdInput);
        document.body.appendChild(form);
        form.submit();
    }
}

// Auto-hide alerts
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        const bsAlert = new bootstrap.Alert(alert);
        bsAlert.close();
    });
}, 5000);
</script>

<style>
.card {
    box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
    border: 1px solid rgba(0, 0, 0, 0.125);
}

.card-header {
    background-color: #f8f9fa;
    border-bottom: 1px solid rgba(0, 0, 0, 0.125);
}

.badge {
    font-size: 0.75em;
}

.table-sm th,
.table-sm td {
    padding: 0.5rem;
}

.btn-sm {
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
}

.alert {
    border: none;
    border-radius: 0.375rem;
}

.page-title-box {
    margin-bottom: 1.5rem;
}

.text-truncate {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>

<?php include '../../includes/footer.php'; ?>