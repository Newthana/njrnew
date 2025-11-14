<?php
/**
 * ทดสอบการลบ Rich Menu
 */

session_start();
require_once '../../config/database.php';
require_once '../../line/rich_menu.php';

// ตรวจสอบการเข้าสู่ระบบ
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    die('ไม่มีสิทธิ์เข้าถึง');
}

header('Content-Type: text/html; charset=utf-8');

echo "<h2>ทดสอบการลบ Rich Menu</h2>";

try {
    $richMenuManager = new RichMenuManager();
    
    // ดึงรายการ Rich Menu ทั้งหมด
    echo "<h3>รายการ Rich Menu ปัจจุบัน:</h3>";
    $menuList = $richMenuManager->getRichMenuList();
    
    if ($menuList['success'] && isset($menuList['response']['richmenus'])) {
        echo "<ul>";
        foreach ($menuList['response']['richmenus'] as $menu) {
            echo "<li>ID: {$menu['richMenuId']} - Name: {$menu['name']}</li>";
        }
        echo "</ul>";
        
        // ทดสอบลบ Rich Menu แรก
        if (!empty($menuList['response']['richmenus'])) {
            $firstMenu = $menuList['response']['richmenus'][0];
            $richMenuId = $firstMenu['richMenuId'];
            
            echo "<h3>ทดสอบลบ Rich Menu: {$firstMenu['name']}</h3>";
            echo "<p>Rich Menu ID: {$richMenuId}</p>";
            
            if (isset($_GET['confirm']) && $_GET['confirm'] === 'yes') {
                $result = $richMenuManager->deleteRichMenu($richMenuId);
                
                echo "<h4>ผลลัพธ์การลบ:</h4>";
                echo "<pre>" . json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre>";
                
                if ($result['success']) {
                    echo "<p style='color: green;'>✅ ลบ Rich Menu สำเร็จ!</p>";
                } else {
                    echo "<p style='color: red;'>❌ ลบ Rich Menu ล้มเหลว</p>";
                    echo "<p>HTTP Code: {$result['http_code']}</p>";
                    echo "<p>Response: {$result['response']}</p>";
                    if (isset($result['curl_error']) && $result['curl_error']) {
                        echo "<p>cURL Error: {$result['curl_error']}</p>";
                    }
                }
            } else {
                echo "<p><a href='?confirm=yes' onclick='return confirm(\"ต้องการลบ Rich Menu นี้?\")'>คลิกเพื่อลบ Rich Menu นี้</a></p>";
            }
        }
    } else {
        echo "<p>ไม่พบ Rich Menu หรือเกิดข้อผิดพลาด</p>";
        echo "<pre>" . json_encode($menuList, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>เกิดข้อผิดพลาด: " . $e->getMessage() . "</p>";
}

echo "<p><a href='index.php'>กลับไปหน้าหลัก</a></p>";
?>