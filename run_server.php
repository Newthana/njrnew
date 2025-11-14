<?php
/**
 * Run Server Script - สคริปต์สำหรับรันเซิร์ฟเวอร์
 * ใช้สำหรับเริ่มต้นระบบและตรวจสอบสถานะ
 */

define('SYSTEM_ACCESS', true);
require_once 'includes/init.php';

$db = Database::getInstance();

echo "<h1>🚀 ระบบจัดการหอพัก - Server Status</h1>";
echo "<hr>";

// ตรวจสอบสถานะระบบ
echo "<h2>📊 สถานะระบบ</h2>";
echo "<div style='background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 10px 0;'>";

// เวลาปัจจุบัน
echo "🕐 เวลาปัจจุบัน: " . date('Y-m-d H:i:s') . "<br>";

// สถานะฐานข้อมูล
try {
    $db_status = $db->selectOne("SELECT NOW() as current_time");
    echo "✅ ฐานข้อมูล: เชื่อมต่อสำเร็จ (" . $db_status['current_time'] . ")<br>";
} catch (Exception $e) {
    echo "❌ ฐานข้อมูล: ไม่สามารถเชื่อมต่อได้<br>";
}

// สถิติระบบ
try {
    $stats = [];
    $stats['total_rooms'] = $db->selectOne("SELECT COUNT(*) as count FROM rooms")['count'] ?? 0;
    $stats['occupied_rooms'] = $db->selectOne("SELECT COUNT(*) as count FROM contracts WHERE status = 'active'")['count'] ?? 0;
    $stats['total_tenants'] = $db->selectOne("SELECT COUNT(*) as count FROM tenants WHERE status = 'active'")['count'] ?? 0;
    $stats['pending_bills'] = $db->selectOne("SELECT COUNT(*) as count FROM bills WHERE status = 'pending'")['count'] ?? 0;
    $stats['maintenance_requests'] = $db->selectOne("SELECT COUNT(*) as count FROM maintenance_requests WHERE status = 'pending'")['count'] ?? 0;
    
    echo "🏠 ห้องทั้งหมด: {$stats['total_rooms']} ห้อง<br>";
    echo "🔑 ห้องที่มีผู้เช่า: {$stats['occupied_rooms']} ห้อง<br>";
    echo "👥 ผู้เช่าทั้งหมด: {$stats['total_tenants']} คน<br>";
    echo "💰 บิลค้างชำระ: {$stats['pending_bills']} บิล<br>";
    echo "🔧 คำขอซ่อมแซม: {$stats['maintenance_requests']} รายการ<br>";
} catch (Exception $e) {
    echo "❌ ไม่สามารถดึงสถิติระบบได้<br>";
}

echo "</div>";

// ลิงก์ที่สำคัญ
echo "<h2>🔗 ลิงก์ที่สำคัญ</h2>";
echo "<div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin: 10px 0;'>";

$links = [
    ['title' => '🏠 หน้าแรก Admin', 'url' => 'admin/', 'desc' => 'หน้าแดชบอร์ดหลัก'],
    ['title' => '👥 จัดการผู้เช่า', 'url' => 'admin/tenants/', 'desc' => 'เพิ่ม/แก้ไข/ลบผู้เช่า'],
    ['title' => '🏠 จัดการห้องพัก', 'url' => 'admin/rooms/', 'desc' => 'จัดการข้อมูลห้องพัก'],
    ['title' => '💰 จัดการบิล', 'url' => 'admin/bills/', 'desc' => 'สร้างและจัดการบิล'],
    ['title' => '💳 จัดการการชำระเงิน', 'url' => 'admin/payments/', 'desc' => 'บันทึกการชำระเงิน'],
    ['title' => '🔧 จัดการซ่อมแซม', 'url' => 'admin/maintenance/', 'desc' => 'จัดการคำขอซ่อมแซม'],
    ['title' => '📊 รายงาน', 'url' => 'admin/reports/', 'desc' => 'ดูรายงานต่างๆ'],
    ['title' => '🔔 การแจ้งเตือน', 'url' => 'admin/notifications/', 'desc' => 'ส่งการแจ้งเตือน LINE'],
    ['title' => '⚙️ ตั้งค่า', 'url' => 'admin/settings/', 'desc' => 'ตั้งค่าระบบ'],
    ['title' => '🔧 Setup', 'url' => 'setup.php', 'desc' => 'ตรวจสอบการติดตั้ง']
];

foreach ($links as $link) {
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 5px; padding: 10px;'>";
    echo "<h4 style='margin: 0 0 5px 0;'><a href='{$link['url']}' style='text-decoration: none;'>{$link['title']}</a></h4>";
    echo "<p style='margin: 0; font-size: 12px; color: #666;'>{$link['desc']}</p>";
    echo "</div>";
}

echo "</div>";

// ข้อมูล Webhook
echo "<h2>🔗 Webhook Information</h2>";
echo "<div style='background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
echo "<strong>Webhook URL:</strong><br>";
echo "<code>" . (isset($_SERVER['HTTPS']) ? 'https' : 'http') . "://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . "/webhook.php</code><br><br>";
echo "<small>ใช้ URL นี้ในการตั้งค่า LINE Webhook</small>";
echo "</div>";

// ข้อมูลเซิร์ฟเวอร์
echo "<h2>🖥️ ข้อมูลเซิร์ฟเวอร์</h2>";
echo "<div style='background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
echo "PHP Version: " . phpversion() . "<br>";
echo "Server: " . $_SERVER['SERVER_SOFTWARE'] . "<br>";
echo "Document Root: " . $_SERVER['DOCUMENT_ROOT'] . "<br>";
echo "Current Path: " . __DIR__ . "<br>";
echo "</div>";

echo "<hr>";
echo "<p style='text-align: center; color: #666;'>ระบบจัดการหอพัก v1.0 | " . date('Y') . "</p>";
?>