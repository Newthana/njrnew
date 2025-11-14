<?php
/**
 * แก้ไขปัญหา Rich Menu โดยสร้างใหม่และทดสอบ
 */

require_once __DIR__ . '/line/rich_menu.php';

$richMenuManager = new RichMenuManager();

echo "=== ลบ Rich Menu เก่าทั้งหมด ===\n";
$menuList = $richMenuManager->getRichMenuList();

if ($menuList['success']) {
    foreach ($menuList['response']['richmenus'] as $menu) {
        echo "กำลังลบ Rich Menu: {$menu['name']} (ID: {$menu['richMenuId']})\n";
        $deleteResult = $richMenuManager->deleteRichMenu($menu['richMenuId']);
        if ($deleteResult['success']) {
            echo "✅ ลบสำเร็จ\n";
        } else {
            echo "❌ ลบไม่สำเร็จ: " . json_encode($deleteResult['response']) . "\n";
        }
    }
} else {
    echo "ไม่สามารถดึงรายการ Rich Menu ได้\n";
}

echo "\n=== สร้าง Rich Menu ใหม่ ===\n";
$setupResults = $richMenuManager->setupAllRichMenus();

foreach ($setupResults as $type => $result) {
    echo "\n{$type} Rich Menu:\n";
    if (is_array($result) && isset($result['success']) && $result['success']) {
        echo "✅ สร้างสำเร็จ - ID: {$result['rich_menu_id']}\n";
    } else {
        echo "❌ สร้างไม่สำเร็จ\n";
        if (is_array($result)) {
            echo "HTTP Code: " . ($result['http_code'] ?? 'N/A') . "\n";
            echo "Response: " . json_encode($result['response'] ?? $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
        } else {
            echo "Result: " . json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
        }
    }
}

echo "\n=== ตรวจสอบ Rich Menu ใหม่ ===\n";
$newMenuList = $richMenuManager->getRichMenuList();

if ($newMenuList['success']) {
    echo "พบ Rich Menu ใหม่ทั้งหมด: " . count($newMenuList['response']['richmenus']) . " รายการ\n";
    
    foreach ($newMenuList['response']['richmenus'] as $menu) {
        echo "- ID: {$menu['richMenuId']}\n";
        echo "  Name: {$menu['name']}\n";
        echo "  Chat Bar Text: {$menu['chatBarText']}\n";
        echo "\n";
    }
} else {
    echo "ไม่สามารถดึงรายการ Rich Menu ใหม่ได้\n";
}

echo "\n=== ทดสอบ autoAssignRichMenu กับ Rich Menu ใหม่ ===\n";
$testUserId = 'U490f0175d322d2d8748e0bb296907906';
$result = $richMenuManager->autoAssignRichMenu($testUserId);
echo "ผลการทดสอบ: " . json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

echo "\n=== เสร็จสิ้น ===\n";
?>