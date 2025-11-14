<?php
/**
 * Admin - ส่งออกรายงานการเข้าพัก PDF
 * Occupancy Report Export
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

// รับพารามิเตอร์
$view = $_GET['view'] ?? 'current';
$room_type = $_GET['room_type'] ?? 'all';
$period = $_GET['period'] ?? '12';

// สถิติการเข้าพักปัจจุบัน
$currentStats = $db->selectOne(
    "SELECT 
        COUNT(r.id) as total_rooms,
        COUNT(CASE WHEN r.status = 'occupied' THEN 1 END) as occupied_rooms,
        COUNT(CASE WHEN r.status = 'available' THEN 1 END) as available_rooms,
        COUNT(CASE WHEN r.status = 'maintenance' THEN 1 END) as maintenance_rooms,
        ROUND((COUNT(CASE WHEN r.status = 'occupied' THEN 1 END) / COUNT(r.id)) * 100, 2) as occupancy_rate
     FROM rooms r"
);

// สถิติตามประเภทห้อง
$occupancyByType = $db->select(
    "SELECT 
        r.room_type,
        COUNT(r.id) as total_rooms,
        COUNT(CASE WHEN r.status = 'occupied' THEN 1 END) as occupied_rooms,
        COUNT(CASE WHEN r.status = 'available' THEN 1 END) as available_rooms,
        COUNT(CASE WHEN r.status = 'maintenance' THEN 1 END) as maintenance_rooms,
        ROUND((COUNT(CASE WHEN r.status = 'occupied' THEN 1 END) / COUNT(r.id)) * 100, 2) as occupancy_rate,
        AVG(r.monthly_rent) as avg_rent
     FROM rooms r
     GROUP BY r.room_type
     ORDER BY occupancy_rate DESC"
);

// สถิติรายได้
$revenueStats = $db->selectOne(
    "SELECT 
        SUM(CASE WHEN r.status = 'occupied' THEN r.monthly_rent ELSE 0 END) as current_monthly_revenue,
        SUM(r.monthly_rent) as potential_monthly_revenue,
        AVG(CASE WHEN r.status = 'occupied' THEN r.monthly_rent END) as avg_occupied_rent,
        AVG(r.monthly_rent) as avg_total_rent
     FROM rooms r"
);

// ห้องที่ว่างนานที่สุด
$longestVacant = $db->select(
    "SELECT 
        r.room_number,
        r.room_type,
        r.monthly_rent,
        r.status,
        COALESCE(
            DATEDIFF(CURDATE(), 
                (SELECT MAX(t.move_out_date) 
                 FROM tenants t 
                 WHERE t.room_id = r.id AND t.move_out_date IS NOT NULL)
            ), 
            DATEDIFF(CURDATE(), r.created_at)
        ) as vacant_days
     FROM rooms r
     WHERE r.status = 'available'
     ORDER BY vacant_days DESC
     LIMIT 10"
);

// ผู้เช่าที่อยู่นานที่สุด
$longestTenants = $db->select(
    "SELECT 
        CONCAT(t.first_name, ' ', t.last_name) as tenant_name,
        r.room_number,
        r.room_type,
        t.created_at as move_in_date,
        DATEDIFF(CURDATE(), t.created_at) as stay_days,
        t.phone
     FROM tenants t
     INNER JOIN rooms r ON t.room_id = r.id
     WHERE t.status = 'active'
     ORDER BY stay_days DESC
     LIMIT 10"
);

// ตั้งค่า header สำหรับ PDF
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายงานการเข้าพัก - <?= date('d/m/Y H:i') ?></title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap');
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Sarabun', sans-serif;
            font-size: 14px;
            line-height: 1.6;
            color: #333;
            background: white;
        }
        
        .container {
            max-width: 210mm;
            margin: 0 auto;
            padding: 20px;
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #007bff;
            padding-bottom: 20px;
        }
        
        .header h1 {
            color: #007bff;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .header .subtitle {
            color: #6c757d;
            font-size: 16px;
        }
        
        .header .date {
            color: #6c757d;
            font-size: 12px;
            margin-top: 10px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            border-left: 4px solid;
        }
        
        .stat-card.occupied {
            border-left-color: #28a745;
        }
        
        .stat-card.available {
            border-left-color: #ffc107;
        }
        
        .stat-card.maintenance {
            border-left-color: #dc3545;
        }
        
        .stat-card.revenue {
            border-left-color: #007bff;
        }
        
        .stat-number {
            font-size: 28px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #6c757d;
            font-weight: 500;
            font-size: 12px;
        }
        
        .section {
            margin-bottom: 30px;
        }
        
        .section-title {
            font-size: 18px;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 15px;
            padding-bottom: 8px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            background: white;
        }
        
        .table th,
        .table td {
            padding: 12px 8px;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }
        
        .table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #495057;
            font-size: 12px;
        }
        
        .table td {
            font-size: 13px;
        }
        
        .text-center {
            text-align: center;
        }
        
        .text-right {
            text-align: right;
        }
        
        .badge {
            display: inline-block;
            padding: 4px 8px;
            font-size: 11px;
            font-weight: 500;
            border-radius: 4px;
            color: white;
        }
        
        .badge.bg-success {
            background-color: #28a745;
        }
        
        .badge.bg-warning {
            background-color: #ffc107;
            color: #212529;
        }
        
        .badge.bg-danger {
            background-color: #dc3545;
        }
        
        .badge.bg-secondary {
            background-color: #6c757d;
        }
        
        .progress {
            width: 100px;
            height: 16px;
            background-color: #e9ecef;
            border-radius: 8px;
            overflow: hidden;
            display: inline-block;
        }
        
        .progress-bar {
            height: 100%;
            background-color: #28a745;
            color: white;
            font-size: 10px;
            line-height: 16px;
            text-align: center;
        }
        
        .revenue-summary {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .revenue-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .revenue-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }
        
        .revenue-label {
            color: #6c757d;
            font-weight: 500;
        }
        
        .revenue-value {
            font-weight: 600;
        }
        
        .text-success {
            color: #28a745;
        }
        
        .text-primary {
            color: #007bff;
        }
        
        .text-danger {
            color: #dc3545;
        }
        
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #dee2e6;
            text-align: center;
            color: #6c757d;
            font-size: 12px;
        }
        
        @media print {
            body {
                font-size: 12px;
            }
            
            .container {
                padding: 10px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }
            
            .stat-card {
                padding: 15px;
            }
            
            .stat-number {
                font-size: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>🏠 รายงานการเข้าพัก</h1>
            <div class="subtitle">สถิติและรายงานการเข้าพักของหอพัก</div>
            <div class="date">สร้างเมื่อ: <?= date('d/m/Y H:i:s') ?></div>
        </div>

        <!-- สถิติรวม -->
        <div class="stats-grid">
            <div class="stat-card occupied">
                <div class="stat-number"><?= $currentStats['occupied_rooms'] ?></div>
                <div class="stat-label">ห้องที่มีผู้เช่า</div>
            </div>
            
            <div class="stat-card available">
                <div class="stat-number"><?= $currentStats['available_rooms'] ?></div>
                <div class="stat-label">ห้องว่าง</div>
            </div>
            
            <div class="stat-card maintenance">
                <div class="stat-number"><?= $currentStats['maintenance_rooms'] ?></div>
                <div class="stat-label">ห้องซ่อมแซม</div>
            </div>
            
            <div class="stat-card revenue">
                <div class="stat-number"><?= $currentStats['occupancy_rate'] ?>%</div>
                <div class="stat-label">อัตราการเข้าพัก</div>
            </div>
        </div>

        <!-- สถิติรายได้ -->
        <div class="section">
            <h2 class="section-title">💰 สถิติรายได้</h2>
            <div class="revenue-summary">
                <div class="revenue-item">
                    <span class="revenue-label">รายได้ปัจจุบัน/เดือน</span>
                    <span class="revenue-value text-success">฿<?= number_format($revenueStats['current_monthly_revenue'], 0) ?></span>
                </div>
                <div class="revenue-item">
                    <span class="revenue-label">รายได้สูงสุดที่เป็นไปได้</span>
                    <span class="revenue-value text-primary">฿<?= number_format($revenueStats['potential_monthly_revenue'], 0) ?></span>
                </div>
                <div class="revenue-item">
                    <span class="revenue-label">รายได้ที่สูญเสีย</span>
                    <span class="revenue-value text-danger">฿<?= number_format($revenueStats['potential_monthly_revenue'] - $revenueStats['current_monthly_revenue'], 0) ?></span>
                </div>
                <div class="revenue-item">
                    <span class="revenue-label">ค่าเช่าเฉลี่ย (ห้องที่มีผู้เช่า)</span>
                    <span class="revenue-value">฿<?= number_format($revenueStats['avg_occupied_rent'] ?? 0, 0) ?></span>
                </div>
            </div>
        </div>

        <!-- รายละเอียดตามประเภทห้อง -->
        <div class="section">
            <h2 class="section-title">🏷️ รายละเอียดตามประเภทห้อง</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>ประเภทห้อง</th>
                        <th class="text-center">ห้องทั้งหมด</th>
                        <th class="text-center">มีผู้เช่า</th>
                        <th class="text-center">ห้องว่าง</th>
                        <th class="text-center">ซ่อมแซม</th>
                        <th class="text-center">อัตราการเข้าพัก</th>
                        <th class="text-right">ค่าเช่าเฉลี่ย</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($occupancyByType as $type): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($type['room_type']) ?></strong></td>
                            <td class="text-center">
                                <span class="badge bg-secondary"><?= $type['total_rooms'] ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-success"><?= $type['occupied_rooms'] ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-warning"><?= $type['available_rooms'] ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-danger"><?= $type['maintenance_rooms'] ?></span>
                            </td>
                            <td class="text-center">
                                <div class="progress">
                                    <div class="progress-bar" style="width: <?= $type['occupancy_rate'] ?>%">
                                        <?= $type['occupancy_rate'] ?>%
                                    </div>
                                </div>
                            </td>
                            <td class="text-right">
                                <strong>฿<?= number_format($type['avg_rent'], 0) ?></strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- ห้องที่ว่างนานที่สุด -->
        <div class="section">
            <h2 class="section-title">⏰ ห้องที่ว่างนานที่สุด (10 อันดับแรก)</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>ห้อง</th>
                        <th>ประเภทห้อง</th>
                        <th class="text-right">ค่าเช่า/เดือน</th>
                        <th class="text-center">จำนวนวันที่ว่าง</th>
                        <th class="text-right">รายได้ที่สูญเสีย</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($longestVacant as $room): ?>
                        <tr>
                            <td><strong>ห้อง <?= htmlspecialchars($room['room_number']) ?></strong></td>
                            <td><?= htmlspecialchars($room['room_type']) ?></td>
                            <td class="text-right">฿<?= number_format($room['monthly_rent'], 0) ?></td>
                            <td class="text-center">
                                <span class="badge bg-warning"><?= $room['vacant_days'] ?> วัน</span>
                            </td>
                            <td class="text-right text-danger">
                                <strong>฿<?= number_format(($room['monthly_rent'] / 30) * $room['vacant_days'], 0) ?></strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- ผู้เช่าที่อยู่นานที่สุด -->
        <div class="section">
            <h2 class="section-title">🏆 ผู้เช่าที่อยู่นานที่สุด (10 อันดับแรก)</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>ชื่อผู้เช่า</th>
                        <th>ห้อง</th>
                        <th>ประเภทห้อง</th>
                        <th>วันที่เข้าพัก</th>
                        <th class="text-center">จำนวนวันที่อยู่</th>
                        <th>เบอร์โทร</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($longestTenants as $tenant): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($tenant['tenant_name']) ?></strong></td>
                            <td>ห้อง <?= htmlspecialchars($tenant['room_number']) ?></td>
                            <td><?= htmlspecialchars($tenant['room_type']) ?></td>
                            <td><?= date('d/m/Y', strtotime($tenant['move_in_date'])) ?></td>
                            <td class="text-center">
                                <span class="badge bg-success"><?= $tenant['stay_days'] ?> วัน</span>
                                <br><small>(<?= round($tenant['stay_days'] / 30, 1) ?> เดือน)</small>
                            </td>
                            <td><?= htmlspecialchars($tenant['phone'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p>รายงานนี้สร้างโดยระบบจัดการหอพัก • สร้างเมื่อ <?= date('d/m/Y H:i:s') ?></p>
            <p>ข้อมูลอาจมีการเปลี่ยนแปลงตามสถานการณ์จริง</p>
        </div>
    </div>

    <script>
        // Auto print when page loads
        window.onload = function() {
            setTimeout(function() {
                window.print();
            }, 1000);
        };
    </script>
</body>
</html>