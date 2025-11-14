<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
define('SYSTEM_ACCESS', true);
require_once 'config/config.php';
require_once 'line/rich_menu.php';

echo "เริ่มต้นสคริปต์...\n";

try {
    // สร้าง instance ของ RichMenuManager
    $richMenu = new RichMenuManager();
    echo "สร้าง RichMenuManager สำเร็จ\n";
} catch (Exception $e) {
    echo "Error creating RichMenuManager: " . $e->getMessage() . "\n";
    exit(1);
}

// กำหนดเส้นทางสำหรับไฟล์ PNG
$guestPngPath = __DIR__ . '/assets/images/guest_rich_menu.png';
$tenantPngPath = __DIR__ . '/assets/images/tenant_rich_menu.png';

echo "กำลังสร้างไฟล์ PNG สำหรับ Rich Menu...\n";

// สร้างไฟล์ PNG สำหรับ Guest
echo "สร้างไฟล์ guest_rich_menu.png...\n";
$guestResult = $richMenu->createBasicPngImage($guestPngPath);
if ($guestResult) {
    echo "✓ สร้าง guest_rich_menu.png สำเร็จ\n";
    echo "ขนาดไฟล์: " . number_format(filesize($guestPngPath)) . " bytes\n";
} else {
    echo "✗ ไม่สามารถสร้าง guest_rich_menu.png ได้\n";
}

// สร้างไฟล์ PNG สำหรับ Tenant
echo "\nสร้างไฟล์ tenant_rich_menu.png...\n";
$tenantResult = $richMenu->createBasicPngImage($tenantPngPath);
if ($tenantResult) {
    echo "✓ สร้าง tenant_rich_menu.png สำเร็จ\n";
    echo "ขนาดไฟล์: " . number_format(filesize($tenantPngPath)) . " bytes\n";
} else {
    echo "✗ ไม่สามารถสร้าง tenant_rich_menu.png ได้\n";
}

// ตรวจสอบประเภทไฟล์
echo "\nตรวจสอบประเภทไฟล์:\n";
if (file_exists($guestPngPath)) {
    $guestFileInfo = getimagesize($guestPngPath);
    echo "guest_rich_menu.png: " . $guestFileInfo['mime'] . " (" . $guestFileInfo[0] . "x" . $guestFileInfo[1] . ")\n";
}

if (file_exists($tenantPngPath)) {
    $tenantFileInfo = getimagesize($tenantPngPath);
    echo "tenant_rich_menu.png: " . $tenantFileInfo['mime'] . " (" . $tenantFileInfo[0] . "x" . $tenantFileInfo[1] . ")\n";
}

echo "\nเสร็จสิ้น!\n";
?>