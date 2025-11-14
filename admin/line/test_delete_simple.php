<?php
session_start();
define('SYSTEM_ACCESS', true);
require_once '../../config/database.php';
require_once '../../includes/auth.php';

// ตรวจสอบการเข้าสู่ระบบ
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../../login.php');
    exit;
}

// ทดสอบการลบ Rich Menu
if (isset($_GET['delete']) && !empty($_GET['delete'])) {
    $richMenuId = $_GET['delete'];
    
    try {
        require_once '../../line/rich_menu.php';
        $richMenuManager = new RichMenuManager();
        
        echo "<h2>ทดสอบการลบ Rich Menu: $richMenuId</h2>";
        
        $result = $richMenuManager->deleteRichMenu($richMenuId);
        
        echo "<h3>ผลลัพธ์:</h3>";
        echo "<pre>" . json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre>";
        
        if ($result['success']) {
            echo "<p style='color: green;'>✅ ลบ Rich Menu สำเร็จ!</p>";
        } else {
            echo "<p style='color: red;'>❌ ลบ Rich Menu ไม่สำเร็จ</p>";
            echo "<p>HTTP Code: " . ($result['http_code'] ?? 'N/A') . "</p>";
            echo "<p>Response: " . ($result['response'] ?? 'N/A') . "</p>";
            echo "<p>cURL Error: " . ($result['curl_error'] ?? 'N/A') . "</p>";
        }
        
    } catch (Exception $e) {
        echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
    }
    
    echo "<br><a href='test_delete_simple.php'>← กลับ</a>";
    exit;
}

// แสดงรายการ Rich Menu
try {
    require_once '../../line/rich_menu.php';
    $richMenuManager = new RichMenuManager();
    $richMenus = $richMenuManager->getRichMenuList();
    
    echo "<h1>ทดสอบการลบ Rich Menu</h1>";
    
    if ($richMenus['success'] && !empty($richMenus['data'])) {
        echo "<h2>รายการ Rich Menu ที่มีอยู่:</h2>";
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>Rich Menu ID</th><th>Name</th><th>Action</th></tr>";
        
        foreach ($richMenus['data'] as $menu) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($menu['richMenuId']) . "</td>";
            echo "<td>" . htmlspecialchars($menu['name'] ?? 'N/A') . "</td>";
            echo "<td><a href='?delete=" . urlencode($menu['richMenuId']) . "' onclick='return confirm(\"ต้องการลบ Rich Menu นี้หรือไม่?\")' style='color: red;'>ลบ</a></td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>ไม่พบ Rich Menu หรือเกิดข้อผิดพลาด</p>";
        echo "<pre>" . json_encode($richMenus, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>

<style>
body { font-family: Arial, sans-serif; margin: 20px; }
table { margin: 20px 0; }
th, td { padding: 10px; text-align: left; }
th { background-color: #f0f0f0; }
</style>