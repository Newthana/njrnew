<?php
/**
 * Admin - รายการห้องพัก
 * Room Management - List All Rooms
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
$success = '';

// จัดการการลบห้อง
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $room_id = intval($_GET['delete']);
    
    // ตรวจสอบว่าห้องมีผู้เช่าอยู่หรือไม่
    $tenant_check = $db->selectOne(
        "SELECT COUNT(*) as count FROM tenants WHERE room_id = ? AND status = 'active'",
        [$room_id]
    );
    
    if ($tenant_check['count'] > 0) {
        $errors[] = 'ไม่สามารถลบห้องที่มีผู้เช่าอยู่ได้';
    } else {
        try {
            $db->delete("DELETE FROM rooms WHERE id = ?", [$room_id]);
            $success = 'ลบห้องเรียบร้อยแล้ว';
        } catch (Exception $e) {
            $errors[] = 'เกิดข้อผิดพลาดในการลบห้อง: ' . $e->getMessage();
        }
    }
}

// ดึงข้อมูลห้องทั้งหมด
$rooms = $db->select(
    "SELECT r.*, 
            t.first_name, t.last_name, t.phone,
            CASE 
                WHEN r.status = 'occupied' THEN CONCAT(t.first_name, ' ', t.last_name)
                ELSE NULL 
            END as tenant_name
     FROM rooms r
     LEFT JOIN tenants t ON r.id = t.room_id AND t.status = 'active'
     ORDER BY CAST(r.room_number AS UNSIGNED)"
);

// สถิติห้อง
$room_stats = [
    'total' => count($rooms),
    'available' => count(array_filter($rooms, fn($r) => $r['status'] === 'available')),
    'occupied' => count(array_filter($rooms, fn($r) => $r['status'] === 'occupied')),
    'maintenance' => count(array_filter($rooms, fn($r) => $r['status'] === 'maintenance'))
];

$pageTitle = 'จัดการห้องพัก';
include '../../includes/header.php';
?>

<div class="room-management">
    <!-- Header Section -->
    <div class="page-header">
        <div class="header-content">
            <h1>🏠 จัดการห้องพัก</h1>
            <p>จัดการข้อมูลห้องพักทั้งหมด</p>
        </div>
        <div class="header-actions">
            <a href="add.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> เพิ่มห้องใหม่
            </a>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="stats-grid mb-4">
        <div class="stat-card total">
            <div class="stat-icon">🏠</div>
            <div class="stat-content">
                <h3><?= $room_stats['total'] ?></h3>
                <p>ห้องทั้งหมด</p>
            </div>
        </div>
        
        <div class="stat-card available">
            <div class="stat-icon">✅</div>
            <div class="stat-content">
                <h3><?= $room_stats['available'] ?></h3>
                <p>ห้องว่าง</p>
            </div>
        </div>
        
        <div class="stat-card occupied">
            <div class="stat-icon">👥</div>
            <div class="stat-content">
                <h3><?= $room_stats['occupied'] ?></h3>
                <p>มีผู้เช่า</p>
            </div>
        </div>
        
        <div class="stat-card maintenance">
            <div class="stat-icon">🔧</div>
            <div class="stat-content">
                <h3><?= $room_stats['maintenance'] ?></h3>
                <p>ซ่อมแซม</p>
            </div>
        </div>
    </div>

    <!-- Rooms Table -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">รายการห้องพัก</h5>
        </div>
        <div class="card-body">
            <?php if (empty($rooms)): ?>
                <div class="text-center py-4">
                    <p class="text-muted">ยังไม่มีข้อมูลห้องพัก</p>
                    <a href="add.php" class="btn btn-primary">เพิ่มห้องแรก</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>รูปภาพ</th>
                                <th>หมายเลขห้อง</th>
                                <th>ประเภท</th>
                                <th>ชั้น</th>
                                <th>ค่าเช่า/เดือน</th>
                                <th>เงินมัดจำ</th>
                                <th>สถานะ</th>
                                <th>ผู้เช่า</th>
                                <th>การจัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rooms as $room): ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($room['room_image'])): ?>
                                            <img src="../../uploads/rooms/<?= htmlspecialchars($room['room_image']) ?>" 
                                                 alt="รูปห้อง <?= htmlspecialchars($room['room_number']) ?>" 
                                                 class="room-thumbnail"
                                                 onclick="showImageModal('../../uploads/rooms/<?= htmlspecialchars($room['room_image']) ?>', 'ห้อง <?= htmlspecialchars($room['room_number']) ?>')">
                                        <?php else: ?>
                                            <div class="no-image">
                                                <i class="fas fa-image text-muted"></i>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($room['room_number']) ?></strong>
                                    </td>
                                    <td>
                                        <?php
                                        $room_types = [
                                            'single' => 'เดี่ยว',
                                            'double' => 'คู่', 
                                            'vip' => 'VIP'
                                        ];
                                        echo $room_types[$room['room_type']] ?? $room['room_type'];
                                        ?>
                                    </td>
                                    <td><?= $room['floor_number'] ?></td>
                                    <td>฿<?= number_format($room['monthly_rent'], 2) ?></td>
                                    <td>฿<?= number_format($room['deposit'], 2) ?></td>
                                    <td>
                                        <?php
                                        $status_classes = [
                                            'available' => 'success',
                                            'occupied' => 'primary',
                                            'maintenance' => 'warning'
                                        ];
                                        $status_texts = [
                                            'available' => 'ว่าง',
                                            'occupied' => 'มีผู้เช่า',
                                            'maintenance' => 'ซ่อมแซม'
                                        ];
                                        $class = $status_classes[$room['status']] ?? 'secondary';
                                        $text = $status_texts[$room['status']] ?? $room['status'];
                                        ?>
                                        <span class="badge bg-<?= $class ?>"><?= $text ?></span>
                                    </td>
                                    <td>
                                        <?php if ($room['tenant_name']): ?>
                                            <div>
                                                <strong><?= htmlspecialchars($room['tenant_name']) ?></strong>
                                                <?php if ($room['phone']): ?>
                                                    <br><small class="text-muted"><?= htmlspecialchars($room['phone']) ?></small>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="edit.php?id=<?= $room['id'] ?>" 
                                               class="btn btn-sm btn-outline-primary" 
                                               title="แก้ไข">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            
                                            <?php if ($room['status'] !== 'occupied'): ?>
                                                <button type="button" 
                                                        class="btn btn-sm btn-outline-danger" 
                                                        onclick="confirmDelete(<?= $room['id'] ?>, '<?= htmlspecialchars($room['room_number']) ?>')" 
                                                        title="ลบ">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Image Modal -->
<div class="modal fade" id="imageModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="imageModalTitle">รูปภาพห้อง</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img id="modalImage" src="" alt="" class="img-fluid">
            </div>
        </div>
    </div>
</div>

<style>
.room-management {
    padding: 20px;
}

.room-thumbnail {
    width: 60px;
    height: 45px;
    object-fit: cover;
    border-radius: 4px;
    cursor: pointer;
    transition: transform 0.2s;
}

.room-thumbnail:hover {
    transform: scale(1.1);
}

.no-image {
    width: 60px;
    height: 45px;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: #f8f9fa;
    border: 1px dashed #dee2e6;
    border-radius: 4px;
}

.no-image i {
    font-size: 20px;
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

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    gap: 15px;
    transition: transform 0.2s;
}

.stat-card:hover {
    transform: translateY(-2px);
}

.stat-card.total {
    border-left: 4px solid #6c757d;
}

.stat-card.available {
    border-left: 4px solid #28a745;
}

.stat-card.occupied {
    border-left: 4px solid #007bff;
}

.stat-card.maintenance {
    border-left: 4px solid #ffc107;
}

.stat-icon {
    font-size: 2rem;
}

.stat-content h3 {
    margin: 0;
    font-size: 1.8rem;
    font-weight: bold;
}

.stat-content p {
    margin: 0;
    color: #6c757d;
    font-size: 0.9rem;
}

.card {
    border: none;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border-radius: 10px;
}

.card-header {
    background: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
    border-radius: 10px 10px 0 0 !important;
}

.table th {
    background: #f8f9fa;
    border-top: none;
    font-weight: 600;
    color: #495057;
}

.btn-group .btn {
    margin-right: 5px;
}

.btn-group .btn:last-child {
    margin-right: 0;
}
</style>

<script>
function confirmDelete(roomId, roomNumber) {
    if (confirm(`คุณแน่ใจหรือไม่ที่จะลบห้อง ${roomNumber}?\n\nการดำเนินการนี้ไม่สามารถยกเลิกได้`)) {
        window.location.href = `?delete=${roomId}`;
    }
}

// Show image modal
function showImageModal(imageSrc, title) {
    document.getElementById('modalImage').src = imageSrc;
    document.getElementById('imageModalTitle').textContent = title;
    const modal = new bootstrap.Modal(document.getElementById('imageModal'));
    modal.show();
}

// Auto hide alerts
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.opacity = '0';
            setTimeout(() => {
                alert.remove();
            }, 300);
        }, 5000);
    });
});
</script>

<?php include '../../includes/footer.php'; ?>