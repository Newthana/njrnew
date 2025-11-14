<?php
/**
 * Debug Rich Menu - ตรวจสอบและแก้ไขปัญหา
 */

require_once __DIR__ . '/line/config.php';

$testUserId = 'U490f0175d322d2d8748e0bb296907906';

echo "=== Debug Rich Menu ===\n";

// 1. ตรวจสอบรายการ Rich Menu ที่มีอยู่
echo "1. ตรวจสอบรายการ Rich Menu:\n";
$listUrl = LINE_RICHMENU_URL . '/list';
echo "URL: {$listUrl}\n";

$headers = getLineHeaders();
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $listUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: {$httpCode}\n";
echo "Response: {$response}\n\n";

if ($httpCode == 200) {
    $data = json_decode($response, true);
    if (isset($data['richmenus']) && count($data['richmenus']) > 0) {
        echo "พบ Rich Menu " . count($data['richmenus']) . " รายการ:\n";
        
        $tenantMenuId = null;
        foreach ($data['richmenus'] as $menu) {
            echo "- ID: {$menu['richMenuId']}\n";
            echo "  Name: {$menu['name']}\n";
            echo "  Chat Bar Text: {$menu['chatBarText']}\n\n";
            
            // หา tenant menu
            if (stripos($menu['name'], 'tenant') !== false) {
                $tenantMenuId = $menu['richMenuId'];
            }
        }
        
        // 2. ทดสอบ Link Rich Menu กับ ID ที่ถูกต้อง
        if ($tenantMenuId) {
            echo "2. ทดสอบ Link Tenant Rich Menu:\n";
            echo "Tenant Menu ID: {$tenantMenuId}\n";
            
            $linkUrl = LINE_RICHMENU_URL . '/' . $tenantMenuId . '/user/' . $testUserId;
            echo "URL: {$linkUrl}\n";
            
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $linkUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_POST, true);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            echo "HTTP Code: {$httpCode}\n";
            echo "Response: {$response}\n";
            
            if ($httpCode == 200 || $httpCode == 204) {
                echo "✅ Link Rich Menu สำเร็จ!\n";
            } else {
                echo "❌ Link Rich Menu ไม่สำเร็จ\n";
            }
        } else {
            echo "❌ ไม่พบ Tenant Rich Menu\n";
        }
    } else {
        echo "❌ ไม่พบ Rich Menu ใดๆ\n";
    }
} else {
    echo "❌ ไม่สามารถดึงรายการ Rich Menu ได้\n";
}

echo "\n=== เสร็จสิ้น ===\n";
?>