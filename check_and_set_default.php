<?php
echo "=== ตรวจสอบและตั้งค่า Default Rich Menu ===\n";

// กำหนด constant สำหรับการเข้าถึงระบบ
define('SYSTEM_ACCESS', true);

try {
    require_once 'line/rich_menu.php';
    
    $richMenu = new RichMenuManager();
    
    echo "1. กำลังตรวจสอบ Rich Menu ที่มีอยู่...\n";
    $existingMenus = $richMenu->getRichMenuList();
    
    if ($existingMenus['http_code'] == 200 && isset($existingMenus['response']['richmenus'])) {
        $menus = $existingMenus['response']['richmenus'];
        echo "   พบ Rich Menu: " . count($menus) . " รายการ\n";
        
        foreach ($menus as $index => $menu) {
            echo "   [" . ($index + 1) . "] ID: {$menu['richMenuId']}\n";
            echo "       ชื่อ: {$menu['name']}\n";
            echo "       Chat Bar: {$menu['chatBarText']}\n";
            echo "       ขนาด: {$menu['size']['width']}x{$menu['size']['height']}\n";
            echo "\n";
        }
        
        // หา Rich Menu ที่เป็น Guest Menu
        $guestMenuId = null;
        foreach ($menus as $menu) {
            if (strpos($menu['name'], 'Guest') !== false) {
                $guestMenuId = $menu['richMenuId'];
                echo "2. พบ Guest Rich Menu: $guestMenuId\n";
                break;
            }
        }
        
        if ($guestMenuId) {
            echo "3. กำลังตั้งเป็น Default Rich Menu...\n";
            $setDefaultResult = $richMenu->setDefaultRichMenu($guestMenuId);
            
            echo "   HTTP Code: {$setDefaultResult['http_code']}\n";
            
            if ($setDefaultResult['success']) {
                echo "   ✅ ตั้งเป็น Default Rich Menu สำเร็จ!\n";
            } else {
                echo "   ❌ ไม่สามารถตั้งเป็น Default Rich Menu ได้\n";
                echo "   Response: {$setDefaultResult['response']}\n";
                
                // ลองใช้ API อื่น
                echo "\n4. ลองใช้ API แบบอื่น...\n";
                $url = 'https://api.line.me/v2/bot/user/all/richmenu/' . $guestMenuId;
                
                $headers = [
                    'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN
                ];
                
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                echo "   Alternative API HTTP Code: $httpCode\n";
                echo "   Alternative API Response: $response\n";
            }
        } else {
            echo "2. ❌ ไม่พบ Guest Rich Menu\n";
        }
        
    } else {
        echo "   ❌ ไม่สามารถดึงรายการ Rich Menu ได้\n";
        echo "   HTTP Code: {$existingMenus['http_code']}\n";
    }
    
} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "\n=== เสร็จสิ้น ===\n";
?>