<?php
/**
 * จัดการคำขอย้ายออกล่วงหน้า
 * Move Out Requests Management
 */

// เริ่มต้น session และโหลดไฟล์ที่จำเป็น
define('SYSTEM_ACCESS', true);
require_once '../../includes/init.php';
require_once '../../includes/auth.php';

// ตรวจสอบการเข้าสู่ระบบและสิทธิ์แอดมิน
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../../login.php');
    exit;
}

$db = Database::getInstance();

$pageTitle = 'จัดการคำขอย้ายออก';

// จัดการการอัปเดตสถานะ
if ($_POST && isset($_POST['action'])) {
    $requestId = (int)$_POST['request_id'];
    $action = $_POST['action'];
    $adminNote = $_POST['admin_note'] ?? '';
    
    if (in_array($action, ['approved', 'rejected'])) {
        try {
            // อัปเดตสถานะคำขอ
            $db->update(
                "UPDATE move_out_requests 
                 SET status = ?, admin_note = ?, processed_by = ?, processed_at = NOW() 
                 WHERE id = ?",
                [$action, $adminNote, $_SESSION['user_id'], $requestId]
            );
            
            // ดึงข้อมูลคำขอเพื่อส่งการแจ้งเตือน
            $request = $db->selectOne(
                "SELECT mor.*, t.first_name, t.last_name, lu.line_user_id, r.room_number
                 FROM move_out_requests mor
                 JOIN tenants t ON mor.tenant_id = t.id
                 JOIN rooms r ON t.room_id = r.id
                 LEFT JOIN line_users lu ON t.id = lu.tenant_id
                 WHERE mor.id = ?",
                [$requestId]
            );
            
            if ($request && $request['line_user_id']) {
                // ส่งการแจ้งเตือนไปยังผู้เช่า
                require_once '../../line/line_api.php';
                $lineAPI = new LineAPI();
                
                $statusText = $action === 'approved' ? '✅ อนุมัติ' : '❌ ไม่อนุมัติ';
                $moveOutDate = date('d/m/Y', strtotime($request['requested_move_out_date']));
                
                $message = [
                    'type' => 'text',
                    'text' => "📋 ผลการพิจารณาคำขอย้ายออก\n\n{$statusText}\n\n📅 วันที่ขอย้ายออก: {$moveOutDate}\n📝 เหตุผล: {$request['reason']}" . 
                             ($adminNote ? "\n\n💬 หมายเหตุจากเจ้าหน้าที่: {$adminNote}" : '') .
                             ($action === 'approved' ? "\n\n✅ กรุณาติดต่อเจ้าหน้าที่เพื่อดำเนินการขั้นตอนต่อไป" : '')
                ];
                
                $lineAPI->pushMessage($request['line_user_id'], $message);
            }
            
            $success = $action === 'approved' ? 'อนุมัติคำขอเรียบร้อยแล้ว' : 'ปฏิเสธคำขอเรียบร้อยแล้ว';
            
        } catch (Exception $e) {
            $error = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }
}

// ตัวกรองและการค้นหา
$status = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// สร้าง WHERE clause
$whereConditions = [];
$params = [];

if ($status !== 'all') {
    $whereConditions[] = "mor.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $whereConditions[] = "(t.first_name LIKE ? OR t.last_name LIKE ? OR r.room_number LIKE ?)";
    $searchTerm = "%{$search}%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// ดึงข้อมูลคำขอย้ายออก
$requests = $db->select(
    "SELECT mor.*, t.first_name, t.last_name, r.room_number, u.username as processed_by_name
     FROM move_out_requests mor
     JOIN tenants t ON mor.tenant_id = t.id
     JOIN rooms r ON t.room_id = r.id
     LEFT JOIN users u ON mor.processed_by = u.id
     {$whereClause}
     ORDER BY mor.created_at DESC
     LIMIT {$limit} OFFSET {$offset}",
    $params
);

// นับจำนวนทั้งหมดสำหรับ pagination
$totalCount = $db->selectOne(
    "SELECT COUNT(*) as count
     FROM move_out_requests mor
     JOIN tenants t ON mor.tenant_id = t.id
     JOIN rooms r ON t.room_id = r.id
     {$whereClause}",
    $params
)['count'];

$totalPages = ceil($totalCount / $limit);

// สถิติ
$stats = [
    'pending' => $db->selectOne("SELECT COUNT(*) as count FROM move_out_requests WHERE status = 'pending'")['count'],
    'approved' => $db->selectOne("SELECT COUNT(*) as count FROM move_out_requests WHERE status = 'approved'")['count'],
    'rejected' => $db->selectOne("SELECT COUNT(*) as count FROM move_out_requests WHERE status = 'rejected'")['count']
];
$stats['total'] = $stats['pending'] + $stats['approved'] + $stats['rejected'];

include '../../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <h4 class="page-title"><?= $pageTitle ?></h4>
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="../index.php">หน้าหลัก</a></li>
                        <li class="breadcrumb-item active"><?= $pageTitle ?></li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <?php if (isset($success)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="mdi mdi-check-all me-2"></i><?= $success ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="mdi mdi-block-helper me-2"></i><?= $error ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- สถิติ -->
    <div class="row">
        <div class="col-md-3">
            <div class="card widget-flat">
                <div class="card-body">
                    <div class="float-end">
                        <i class="mdi mdi-account-multiple widget-icon"></i>
                    </div>
                    <h5 class="text-muted fw-normal mt-0" title="คำขอทั้งหมด">คำขอทั้งหมด</h5>
                    <h3 class="mt-3 mb-3"><?= number_format($stats['total']) ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card widget-flat">
                <div class="card-body">
                    <div class="float-end">
                        <i class="mdi mdi-clock-outline widget-icon bg-warning-lighten text-warning"></i>
                    </div>
                    <h5 class="text-muted fw-normal mt-0" title="รอการอนุมัติ">รอการอนุมัติ</h5>
                    <h3 class="mt-3 mb-3"><?= number_format($stats['pending']) ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card widget-flat">
                <div class="card-body">
                    <div class="float-end">
                        <i class="mdi mdi-check-circle widget-icon bg-success-lighten text-success"></i>
                    </div>
                    <h5 class="text-muted fw-normal mt-0" title="อนุมัติแล้ว">อนุมัติแล้ว</h5>
                    <h3 class="mt-3 mb-3"><?= number_format($stats['approved']) ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card widget-flat">
                <div class="card-body">
                    <div class="float-end">
                        <i class="mdi mdi-close-circle widget-icon bg-danger-lighten text-danger"></i>
                    </div>
                    <h5 class="text-muted fw-normal mt-0" title="ปฏิเสธ">ปฏิเสธ</h5>
                    <h3 class="mt-3 mb-3"><?= number_format($stats['rejected']) ?></h3>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <!-- ตัวกรองและการค้นหา -->
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <form method="GET" class="d-flex">
                                <input type="text" class="form-control me-2" name="search" 
                                       placeholder="ค้นหาชื่อผู้เช่าหรือเลขห้อง..." 
                                       value="<?= htmlspecialchars($search) ?>">
                                <input type="hidden" name="status" value="<?= $status ?>">
                                <button type="submit" class="btn btn-primary">
                                    <i class="mdi mdi-magnify"></i> ค้นหา
                                </button>
                            </form>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-end">
                                <div class="btn-group" role="group">
                                    <a href="?status=all&search=<?= urlencode($search) ?>" 
                                       class="btn <?= $status === 'all' ? 'btn-primary' : 'btn-outline-primary' ?>">ทั้งหมด</a>
                                    <a href="?status=pending&search=<?= urlencode($search) ?>" 
                                       class="btn <?= $status === 'pending' ? 'btn-warning' : 'btn-outline-warning' ?>">รอการอนุมัติ</a>
                                    <a href="?status=approved&search=<?= urlencode($search) ?>" 
                                       class="btn <?= $status === 'approved' ? 'btn-success' : 'btn-outline-success' ?>">อนุมัติแล้ว</a>
                                    <a href="?status=rejected&search=<?= urlencode($search) ?>" 
                                       class="btn <?= $status === 'rejected' ? 'btn-danger' : 'btn-outline-danger' ?>">ปฏิเสธ</a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ตารางข้อมูล -->
                    <div class="table-responsive">
                        <table class="table table-centered table-nowrap mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>ผู้เช่า</th>
                                    <th>ห้อง</th>
                                    <th>วันที่ขอย้ายออก</th>
                                    <th>เหตุผล</th>
                                    <th>วันที่แจ้ง</th>
                                    <th>สถานะ</th>
                                    <th>ผู้อนุมัติ</th>
                                    <th>การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($requests)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-4">
                                            <i class="mdi mdi-information-outline me-2"></i>ไม่พบข้อมูลคำขอย้ายออก
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($requests as $request): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="avatar-sm bg-light rounded-circle me-2 d-flex align-items-center justify-content-center">
                                                        <i class="mdi mdi-account"></i>
                                                    </div>
                                                    <div>
                                                        <h6 class="mb-0"><?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?></h6>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge bg-info"><?= htmlspecialchars($request['room_number']) ?></span>
                                            </td>
                                            <td>
                                                <span class="fw-semibold"><?= date('d/m/Y', strtotime($request['requested_move_out_date'])) ?></span>
                                            </td>
                                            <td>
                                                <span class="text-muted" title="<?= htmlspecialchars($request['reason']) ?>">
                                                    <?= mb_strlen($request['reason']) > 30 ? mb_substr(htmlspecialchars($request['reason']), 0, 30) . '...' : htmlspecialchars($request['reason']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <small class="text-muted"><?= date('d/m/Y H:i', strtotime($request['created_at'])) ?></small>
                                            </td>
                                            <td>
                                                <?php
                                                $statusClass = [
                                                    'pending' => 'warning',
                                                    'approved' => 'success',
                                                    'rejected' => 'danger'
                                                ];
                                                $statusText = [
                                                    'pending' => 'รอการอนุมัติ',
                                                    'approved' => 'อนุมัติแล้ว',
                                                    'rejected' => 'ปฏิเสธ'
                                                ];
                                                ?>
                                                <span class="badge bg-<?= $statusClass[$request['status']] ?>">
                                                    <?= $statusText[$request['status']] ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($request['processed_by_name']): ?>
                                                    <small class="text-muted">
                                                        <?= htmlspecialchars($request['processed_by_name']) ?><br>
                                                        <span class="text-muted"><?= $request['processed_at'] ? date('d/m/Y H:i', strtotime($request['processed_at'])) : '' ?></span>
                                                    </small>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($request['status'] === 'pending'): ?>
                                                    <button type="button" class="btn btn-sm btn-success me-1" 
                                                            onclick="showApprovalModal(<?= $request['id'] ?>, 'approved', '<?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?>')">
                                                        <i class="mdi mdi-check"></i> อนุมัติ
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-danger" 
                                                            onclick="showApprovalModal(<?= $request['id'] ?>, 'rejected', '<?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?>')">
                                                        <i class="mdi mdi-close"></i> ปฏิเสธ
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" 
                                                            onclick="showDetailModal(<?= htmlspecialchars(json_encode($request)) ?>)">
                                                        <i class="mdi mdi-eye"></i> ดูรายละเอียด
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <div class="d-flex justify-content-between align-items-center mt-3">
                            <div>
                                <small class="text-muted">
                                    แสดง <?= number_format($offset + 1) ?> - <?= number_format(min($offset + $limit, $totalCount)) ?> 
                                    จาก <?= number_format($totalCount) ?> รายการ
                                </small>
                            </div>
                            <nav>
                                <ul class="pagination pagination-sm mb-0">
                                    <?php if ($page > 1): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?= $page - 1 ?>&status=<?= $status ?>&search=<?= urlencode($search) ?>">
                                                <i class="mdi mdi-chevron-left"></i>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    
                                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                            <a class="page-link" href="?page=<?= $i ?>&status=<?= $status ?>&search=<?= urlencode($search) ?>">
                                                <?= $i ?>
                                            </a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <?php if ($page < $totalPages): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?= $page + 1 ?>&status=<?= $status ?>&search=<?= urlencode($search) ?>">
                                                <i class="mdi mdi-chevron-right"></i>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal สำหรับอนุมัติ/ปฏิเสธ -->
<div class="modal fade" id="approvalModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="approvalModalTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="request_id" id="approvalRequestId">
                    <input type="hidden" name="action" id="approvalAction">
                    
                    <div class="mb-3">
                        <label class="form-label">ผู้เช่า</label>
                        <p class="form-control-plaintext" id="approvalTenantName"></p>
                    </div>
                    
                    <div class="mb-3">
                        <label for="admin_note" class="form-label">หมายเหตุ <span class="text-muted">(ไม่บังคับ)</span></label>
                        <textarea class="form-control" name="admin_note" id="admin_note" rows="3" 
                                  placeholder="ระบุหมายเหตุเพิ่มเติม..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn" id="approvalSubmitBtn">ยืนยัน</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal สำหรับดูรายละเอียด -->
<div class="modal fade" id="detailModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">รายละเอียดคำขอย้ายออก</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="detailModalBody">
                <!-- เนื้อหาจะถูกเพิ่มด้วย JavaScript -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>

<script>
function showApprovalModal(requestId, action, tenantName) {
    document.getElementById('approvalRequestId').value = requestId;
    document.getElementById('approvalAction').value = action;
    document.getElementById('approvalTenantName').textContent = tenantName;
    document.getElementById('admin_note').value = '';
    
    const modal = document.getElementById('approvalModal');
    const title = document.getElementById('approvalModalTitle');
    const submitBtn = document.getElementById('approvalSubmitBtn');
    
    if (action === 'approved') {
        title.textContent = 'อนุมัติคำขอย้ายออก';
        submitBtn.textContent = 'อนุมัติ';
        submitBtn.className = 'btn btn-success';
    } else {
        title.textContent = 'ปฏิเสธคำขอย้ายออก';
        submitBtn.textContent = 'ปฏิเสธ';
        submitBtn.className = 'btn btn-danger';
    }
    
    new bootstrap.Modal(modal).show();
}

function showDetailModal(request) {
    const statusText = {
        'pending': 'รอการอนุมัติ',
        'approved': 'อนุมัติแล้ว',
        'rejected': 'ปฏิเสธ'
    };
    
    const statusClass = {
        'pending': 'warning',
        'approved': 'success',
        'rejected': 'danger'
    };
    
    const moveOutDate = new Date(request.requested_move_out_date).toLocaleDateString('th-TH');
    const createdDate = new Date(request.created_at).toLocaleString('th-TH');
    const processedDate = request.processed_at ? new Date(request.processed_at).toLocaleString('th-TH') : '-';
    
    const content = `
        <div class="row">
            <div class="col-md-6">
                <h6>ข้อมูลผู้เช่า</h6>
                <p><strong>ชื่อ:</strong> ${request.first_name} ${request.last_name}</p>
                <p><strong>ห้อง:</strong> ${request.room_number}</p>
            </div>
            <div class="col-md-6">
                <h6>ข้อมูลคำขอ</h6>
                <p><strong>วันที่ขอย้ายออก:</strong> ${moveOutDate}</p>
                <p><strong>วันที่แจ้ง:</strong> ${createdDate}</p>
                <p><strong>สถานะ:</strong> <span class="badge bg-${statusClass[request.status]}">${statusText[request.status]}</span></p>
            </div>
        </div>
        <div class="row mt-3">
            <div class="col-12">
                <h6>เหตุผล</h6>
                <p class="bg-light p-3 rounded">${request.reason}</p>
            </div>
        </div>
        ${request.admin_note ? `
        <div class="row mt-3">
            <div class="col-12">
                <h6>หมายเหตุจากเจ้าหน้าที่</h6>
                <p class="bg-light p-3 rounded">${request.admin_note}</p>
            </div>
        </div>
        ` : ''}
        ${request.processed_by_name ? `
        <div class="row mt-3">
            <div class="col-12">
                <h6>ข้อมูลการอนุมัติ</h6>
                <p><strong>ผู้อนุมัติ:</strong> ${request.processed_by_name}</p>
                <p><strong>วันที่อนุมัติ:</strong> ${processedDate}</p>
            </div>
        </div>
        ` : ''}
    `;
    
    document.getElementById('detailModalBody').innerHTML = content;
    new bootstrap.Modal(document.getElementById('detailModal')).show();
}
</script>

<?php include '../../includes/footer.php'; ?>