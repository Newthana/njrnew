<?php
/**
 * Create Rich Menu Images - สร้างรูปภาพสำหรับ Rich Menu
 * ใช้สำหรับสร้างและจัดการ Rich Menu สำหรับระบบหอพัก
 */

define('SYSTEM_ACCESS', true);
require_once 'config/database.php';

// LINE API Configuration
if (!defined('CHANNEL_ACCESS_TOKEN')) {
    define('CHANNEL_ACCESS_TOKEN', 'YOUR_CHANNEL_ACCESS_TOKEN_HERE');
}
if (!defined('CHANNEL_SECRET')) {
    define('CHANNEL_SECRET', 'YOUR_CHANNEL_SECRET_HERE');
}

// ตรวจสอบการตั้งค่า LINE API
if (!defined('CHANNEL_ACCESS_TOKEN') || empty(CHANNEL_ACCESS_TOKEN)) {
    die('❌ กรุณาตั้งค่า LINE API ก่อนใช้งาน');
}

$action = $_GET['action'] ?? 'menu';

// ตรวจสอบว่าเป็น AJAX request หรือไม่
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    header('Content-Type: application/json');
    
    switch ($action) {
        case 'delete_menu':
            $menuId = $_GET['menu_id'] ?? '';
            if (!$menuId) {
                echo json_encode(['success' => false, 'message' => 'ไม่ได้ระบุ Menu ID']);
                exit;
            }
            $result = deleteRichMenuById($menuId);
            echo json_encode($result);
            exit;
        default:
            echo json_encode(['success' => false, 'message' => 'Action ไม่ถูกต้อง']);
            exit;
    }
}

echo "<h1>🎨 สร้าง Rich Menu สำหรับระบบหอพัก</h1>";
echo "<hr>";

switch ($action) {
    case 'menu':
        showMainMenu();
        break;
    case 'create_guest':
        createGuestRichMenu();
        break;
    case 'create_tenant':
        createTenantRichMenu();
        break;
    case 'create_admin':
        createAdminRichMenu();
        break;
    case 'list_menus':
        listRichMenus();
        break;
    case 'delete_menu':
        deleteRichMenu();
        break;
    case 'set_default':
        setDefaultRichMenu();
        break;
    default:
        showMainMenu();
}

function showMainMenu() {
    echo "<h2>🎨 เมนูสร้าง Rich Menu</h2>";
    
    // ตรวจสอบสถานะ LINE API
    $apiStatus = testLineAPI();
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; margin: 20px 0; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #007bff;'>📊 สถานะ LINE API</h3>";
    
    if ($apiStatus['success']) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
        echo "✅ LINE API เชื่อมต่อได้";
        echo "</div>";
        
        if (isset($apiStatus['bot_info'])) {
            echo "<p><strong>Bot Name:</strong> {$apiStatus['bot_info']['displayName']}<br>";
            echo "<strong>User ID:</strong> {$apiStatus['bot_info']['userId']}</p>";
        }
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
        echo "❌ LINE API เชื่อมต่อไม่ได้: {$apiStatus['error']}";
        echo "</div>";
        echo "<p style='color: #666;'>กรุณาตรวจสอบการตั้งค่า LINE API ในไฟล์ config</p>";
    }
    
    echo "</div>";
    
    // Rich Menu ที่มีอยู่
    $existingMenus = getCurrentRichMenus();
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; margin: 20px 0; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #28a745;'>📋 Rich Menu ที่มีอยู่</h3>";
    
    if ($existingMenus && count($existingMenus) > 0) {
        echo "<p>จำนวน Rich Menu: <strong>" . count($existingMenus) . "</strong> เมนู</p>";
        
        echo "<div style='overflow-x: auto;'>";
        echo "<table style='width: 100%; border-collapse: collapse; margin-top: 10px;'>";
        echo "<thead>";
        echo "<tr style='background: #f8f9fa;'>";
        echo "<th style='padding: 8px; border: 1px solid #ddd; text-align: left;'>ชื่อ</th>";
        echo "<th style='padding: 8px; border: 1px solid #ddd; text-align: center;'>ขนาด</th>";
        echo "<th style='padding: 8px; border: 1px solid #ddd; text-align: center;'>สถานะ</th>";
        echo "<th style='padding: 8px; border: 1px solid #ddd; text-align: center;'>การจัดการ</th>";
        echo "</tr>";
        echo "</thead>";
        echo "<tbody>";
        
        $defaultMenu = getDefaultRichMenu();
        
        foreach ($existingMenus as $menu) {
            $isDefault = $defaultMenu && $defaultMenu['richMenuId'] == $menu['richMenuId'];
            
            echo "<tr>";
            echo "<td style='padding: 8px; border: 1px solid #ddd;'><strong>{$menu['name']}</strong></td>";
            echo "<td style='padding: 8px; border: 1px solid #ddd; text-align: center;'>{$menu['size']['width']}x{$menu['size']['height']}</td>";
            echo "<td style='padding: 8px; border: 1px solid #ddd; text-align: center;'>";
            
            if ($isDefault) {
                echo "<span style='background: #28a745; color: white; padding: 2px 6px; border-radius: 10px; font-size: 11px;'>เมนูหลัก</span>";
            } else {
                echo "<span style='background: #6c757d; color: white; padding: 2px 6px; border-radius: 10px; font-size: 11px;'>ไม่ใช้งาน</span>";
            }
            
            echo "</td>";
            echo "<td style='padding: 8px; border: 1px solid #ddd; text-align: center;'>";
            
            if (!$isDefault) {
                echo "<a href='?action=set_default&menu_id={$menu['richMenuId']}' style='background: #007bff; color: white; padding: 2px 6px; text-decoration: none; border-radius: 3px; font-size: 11px; margin-right: 3px;'>🎯 ตั้งเป็นหลัก</a>";
            }
            
            echo "<a href='javascript:void(0)' onclick='confirmDelete(\"{$menu['richMenuId']}\", \"{$menu['name']}\")' style='background: #dc3545; color: white; padding: 2px 6px; text-decoration: none; border-radius: 3px; font-size: 11px;'>🗑️ ลบ</a>";
            echo "</td>";
            echo "</tr>";
        }
        
        echo "</tbody>";
        echo "</table>";
        echo "</div>";
        
        echo "<div style='margin-top: 15px;'>";
        echo "<a href='?action=list_menus' style='background: #17a2b8; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px;'>📋 ดูรายละเอียด</a>";
        echo "</div>";
    } else {
        echo "<p style='color: #666;'>ยังไม่มี Rich Menu</p>";
    }
    
    echo "</div>";
    
    // เมนูสร้าง Rich Menu
    echo "<div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin: 20px 0;'>";
    
    // Guest Rich Menu
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #6c757d;'>👤 Rich Menu สำหรับผู้เยี่ยมชม</h3>";
    echo "<p style='color: #666; font-size: 14px;'>เมนูสำหรับผู้ที่ยังไม่ได้ลงทะเบียน<br>- ดูข้อมูลห้องพัก<br>- ติดต่อสอบถาม<br>- ลงทะเบียน</p>";
    echo "<div style='margin-top: 15px;'>";
    echo "<a href='?action=create_guest' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px; width: 100%; display: inline-block; text-align: center;'>🎨 สร้าง Guest Menu</a>";
    echo "</div>";
    echo "</div>";
    
    // Tenant Rich Menu
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #007bff;'>🏠 Rich Menu สำหรับผู้เช่า</h3>";
    echo "<p style='color: #666; font-size: 14px;'>เมนูสำหรับผู้เช่าที่ลงทะเบียนแล้ว<br>- ดูบิล/ค่าใช้จ่าย<br>- แจ้งปัญหา/ซ่อมแซม<br>- ข้อมูลส่วนตัว</p>";
    echo "<div style='margin-top: 15px;'>";
    echo "<a href='?action=create_tenant' style='background: #007bff; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px; width: 100%; display: inline-block; text-align: center;'>🎨 สร้าง Tenant Menu</a>";
    echo "</div>";
    echo "</div>";
    
    // Admin Rich Menu
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 12px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #dc3545;'>⚙️ Rich Menu สำหรับผู้ดูแล</h3>";
    echo "<p style='color: #666; font-size: 14px;'>เมนูสำหรับผู้ดูแลระบบ<br>- จัดการห้องพัก<br>- ดูรายงาน<br>- ตั้งค่าระบบ</p>";
    echo "<div style='margin-top: 15px;'>";
    echo "<a href='?action=create_admin' style='background: #dc3545; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px; width: 100%; display: inline-block; text-align: center;'>🎨 สร้าง Admin Menu</a>";
    echo "</div>";
    echo "</div>";
    
    echo "</div>";
    
    // JavaScript for confirmation
    echo "<script>";
    echo "function confirmDelete(menuId, menuName) {";
    echo "  if (confirm('ต้องการลบ Rich Menu \"' + menuName + '\" หรือไม่?')) {";
    echo "    window.location.href = '?action=delete_menu&menu_id=' + encodeURIComponent(menuId);";
    echo "  }";
    echo "}";
    echo "</script>";
}

function createGuestRichMenu() {
    echo "<h2>👤 สร้าง Rich Menu สำหรับผู้เยี่ยมชม</h2>";
    
    $result = createRichMenuForGuest();
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>🎨 กำลังสร้าง Guest Rich Menu...</h3>";
    
    if ($result['success']) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "✅ สร้าง Guest Rich Menu สำเร็จ<br>";
        echo "📋 Menu ID: {$result['menu_id']}<br>";
        echo "🎯 ตั้งเป็นเมนูหลักแล้ว: " . ($result['set_default'] ? 'ใช่' : 'ไม่');
        echo "</div>";
        
        echo "<h4>📝 รายละเอียด Rich Menu:</h4>";
        echo "<ul>";
        echo "<li><strong>ชื่อ:</strong> Guest Menu - ผู้เยี่ยมชม</li>";
        echo "<li><strong>ขนาด:</strong> 2500x1686 pixels</li>";
        echo "<li><strong>พื้นที่คลิก:</strong> 6 ปุ่ม</li>";
        echo "<li><strong>ฟีเจอร์:</strong> ดูห้องพัก, ติดต่อสอบถาม, ลงทะเบียน, ข้อมูลทั่วไป</li>";
        echo "</ul>";
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่สามารถสร้าง Guest Rich Menu ได้<br>";
        echo "Error: {$result['error']}";
        echo "</div>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function createTenantRichMenu() {
    echo "<h2>🏠 สร้าง Rich Menu สำหรับผู้เช่า</h2>";
    
    $result = createRichMenuForTenant();
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>🎨 กำลังสร้าง Tenant Rich Menu...</h3>";
    
    if ($result['success']) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "✅ สร้าง Tenant Rich Menu สำเร็จ<br>";
        echo "📋 Menu ID: {$result['menu_id']}<br>";
        echo "🎯 ตั้งเป็นเมนูหลักแล้ว: " . ($result['set_default'] ? 'ใช่' : 'ไม่');
        echo "</div>";
        
        echo "<h4>📝 รายละเอียด Rich Menu:</h4>";
        echo "<ul>";
        echo "<li><strong>ชื่อ:</strong> Tenant Menu - ผู้เช่า</li>";
        echo "<li><strong>ขนาด:</strong> 2500x1686 pixels</li>";
        echo "<li><strong>พื้นที่คลิก:</strong> 6 ปุ่ม</li>";
        echo "<li><strong>ฟีเจอร์:</strong> ดูบิล, แจ้งปัญหา, ข้อมูลส่วนตัว, ติดต่อผู้ดูแล</li>";
        echo "</ul>";
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่สามารถสร้าง Tenant Rich Menu ได้<br>";
        echo "Error: {$result['error']}";
        echo "</div>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function createAdminRichMenu() {
    echo "<h2>⚙️ สร้าง Rich Menu สำหรับผู้ดูแล</h2>";
    
    $result = createRichMenuForAdmin();
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>🎨 กำลังสร้าง Admin Rich Menu...</h3>";
    
    if ($result['success']) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "✅ สร้าง Admin Rich Menu สำเร็จ<br>";
        echo "📋 Menu ID: {$result['menu_id']}<br>";
        echo "🎯 ตั้งเป็นเมนูหลักแล้ว: " . ($result['set_default'] ? 'ใช่' : 'ไม่');
        echo "</div>";
        
        echo "<h4>📝 รายละเอียด Rich Menu:</h4>";
        echo "<ul>";
        echo "<li><strong>ชื่อ:</strong> Admin Menu - ผู้ดูแล</li>";
        echo "<li><strong>ขนาด:</strong> 2500x1686 pixels</li>";
        echo "<li><strong>พื้นที่คลิก:</strong> 6 ปุ่ม</li>";
        echo "<li><strong>ฟีเจอร์:</strong> จัดการห้อง, ดูรายงาน, จัดการผู้เช่า, ตั้งค่าระบบ</li>";
        echo "</ul>";
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่สามารถสร้าง Admin Rich Menu ได้<br>";
        echo "Error: {$result['error']}";
        echo "</div>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function listRichMenus() {
    echo "<h2>📋 รายการ Rich Menu ทั้งหมด</h2>";
    
    $menus = getCurrentRichMenus();
    $defaultMenu = getDefaultRichMenu();
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>📋 Rich Menu ทั้งหมด</h3>";
    
    if ($menus && count($menus) > 0) {
        foreach ($menus as $menu) {
            $isDefault = $defaultMenu && $defaultMenu['richMenuId'] == $menu['richMenuId'];
            
            echo "<div style='border: 1px solid #ddd; border-radius: 8px; padding: 15px; margin: 15px 0; background: " . ($isDefault ? '#f8f9fa' : 'white') . ";'>";
            echo "<h4 style='margin: 0 0 10px 0; color: #007bff;'>" . htmlspecialchars($menu['name']) . "";
            
            if ($isDefault) {
                echo " <span style='background: #28a745; color: white; padding: 2px 8px; border-radius: 12px; font-size: 12px;'>เมนูหลัก</span>";
            }
            
            echo "</h4>";
            
            echo "<div style='display: grid; grid-template-columns: 1fr 1fr; gap: 15px;'>";
            
            echo "<div>";
            echo "<p><strong>Rich Menu ID:</strong><br><code style='font-size: 12px; background: #f8f9fa; padding: 2px 4px; border-radius: 3px;'>" . $menu['richMenuId'] . "</code></p>";
            echo "<p><strong>ขนาด:</strong> {$menu['size']['width']} x {$menu['size']['height']} pixels</p>";
            echo "<p><strong>จำนวนพื้นที่:</strong> " . count($menu['areas']) . " พื้นที่</p>";
            echo "</div>";
            
            echo "<div>";
            echo "<p><strong>การแสดงผล:</strong></p>";
            echo "<ul style='margin: 5px 0; padding-left: 20px; font-size: 14px;'>";
            echo "<li>แสดงใน Chat: " . ($menu['chatBarText'] ? 'ใช่' : 'ไม่') . "</li>";
            echo "<li>เลือกได้: " . ($menu['selected'] ? 'ใช่' : 'ไม่') . "</li>";
            echo "</ul>";
            echo "</div>";
            
            echo "</div>";
            
            // แสดงพื้นที่คลิก
            if (!empty($menu['areas'])) {
                echo "<h5 style='margin: 15px 0 10px 0; color: #6c757d;'>🎯 พื้นที่คลิก:</h5>";
                echo "<div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px;'>";
                
                foreach ($menu['areas'] as $index => $area) {
                    echo "<div style='background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 4px; padding: 10px;'>";
                    echo "<strong>พื้นที่ " . ($index + 1) . ":</strong><br>";
                    
                    if (isset($area['action']['type'])) {
                        switch ($area['action']['type']) {
                            case 'postback':
                                echo "<small>📤 Postback: " . htmlspecialchars($area['action']['data'] ?? '') . "</small>";
                                break;
                            case 'message':
                                echo "<small>💬 Message: " . htmlspecialchars($area['action']['text'] ?? '') . "</small>";
                                break;
                            case 'uri':
                                echo "<small>🔗 URI: " . htmlspecialchars($area['action']['uri'] ?? '') . "</small>";
                                break;
                            default:
                                echo "<small>❓ " . htmlspecialchars($area['action']['type']) . "</small>";
                        }
                    }
                    
                    echo "</div>";
                }
                
                echo "</div>";
            }
            
            // ปุ่มจัดการ
            echo "<div style='margin-top: 15px; text-align: right;'>";
            
            if (!$isDefault) {
                echo "<a href='?action=set_default&menu_id={$menu['richMenuId']}' style='background: #007bff; color: white; padding: 6px 12px; text-decoration: none; border-radius: 4px; font-size: 14px; margin-right: 10px;'>🎯 ตั้งเป็นเมนูหลัก</a>";
            }
            
            echo "<a href='javascript:void(0)' onclick='confirmDelete(\"{$menu['richMenuId']}\", \"{$menu['name']}\")' style='background: #dc3545; color: white; padding: 6px 12px; text-decoration: none; border-radius: 4px; font-size: 14px;'>🗑️ ลบ</a>";
            echo "</div>";
            
            echo "</div>";
        }
    } else {
        echo "<p style='color: #666; text-align: center; padding: 20px;'>ไม่มี Rich Menu</p>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
    
    // JavaScript for confirmation
    echo "<script>";
    echo "function confirmDelete(menuId, menuName) {";
    echo "  if (confirm('ต้องการลบ Rich Menu \"' + menuName + '\" หรือไม่?')) {";
    echo "    window.location.href = '?action=delete_menu&menu_id=' + encodeURIComponent(menuId);";
    echo "  }";
    echo "}";
    echo "</script>";
}

function deleteRichMenu() {
    $menuId = $_GET['menu_id'] ?? '';
    
    if (!$menuId) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่ได้ระบุ Menu ID";
        echo "</div>";
        return;
    }
    
    echo "<h2>🗑️ ลบ Rich Menu</h2>";
    
    $result = deleteRichMenuById($menuId);
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>🗑️ กำลังลบ Rich Menu...</h3>";
    
    if ($result['success']) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "✅ ลบ Rich Menu สำเร็จ<br>";
        echo "📋 Menu ID: {$menuId}";
        echo "</div>";
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่สามารถลบ Rich Menu ได้<br>";
        echo "Error: {$result['error']}";
        echo "</div>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

function setDefaultRichMenu() {
    $menuId = $_GET['menu_id'] ?? '';
    
    if (!$menuId) {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่ได้ระบุ Menu ID";
        echo "</div>";
        return;
    }
    
    echo "<h2>🎯 ตั้งเป็นเมนูหลัก</h2>";
    
    $result = setDefaultRichMenuById($menuId);
    
    echo "<div style='background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin: 20px 0;'>";
    echo "<h3>🎯 กำลังตั้งเป็นเมนูหลัก...</h3>";
    
    if ($result['success']) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "✅ ตั้งเป็นเมนูหลักสำเร็จ<br>";
        echo "📋 Menu ID: {$menuId}";
        echo "</div>";
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0;'>";
        echo "❌ ไม่สามารถตั้งเป็นเมนูหลักได้<br>";
        echo "Error: {$result['error']}";
        echo "</div>";
    }
    
    echo "</div>";
    
    echo "<div style='margin: 15px 0;'>";
    echo "<a href='?action=menu' style='background: #6c757d; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px;'>← กลับ</a>";
    echo "</div>";
}

// Helper Functions
function testLineAPI() {
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/info');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . CHANNEL_ACCESS_TOKEN
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode == 200) {
            $botInfo = json_decode($response, true);
            return [
                'success' => true,
                'bot_info' => $botInfo
            ];
        } else {
            return [
                'success' => false,
                'error' => 'HTTP ' . $httpCode . ': ' . $response
            ];
        }
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

function getCurrentRichMenus() {
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/richmenu/list');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . CHANNEL_ACCESS_TOKEN
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode == 200) {
            $data = json_decode($response, true);
            return $data['richmenus'] ?? [];
        }
        
        return [];
    } catch (Exception $e) {
        return [];
    }
}

function getDefaultRichMenu() {
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/user/all/richmenu');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . CHANNEL_ACCESS_TOKEN
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode == 200) {
            return json_decode($response, true);
        }
        
        return null;
    } catch (Exception $e) {
        return null;
    }
}

function createRichMenuForGuest() {
    $richMenuData = [
        'size' => [
            'width' => 2500,
            'height' => 1686
        ],
        'selected' => false,
        'name' => 'Guest Menu - ผู้เยี่ยมชม',
        'chatBarText' => 'เมนู',
        'areas' => [
            [
                'bounds' => [
                    'x' => 0,
                    'y' => 0,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ดูห้องพัก'
                ]
            ],
            [
                'bounds' => [
                    'x' => 833,
                    'y' => 0,
                    'width' => 834,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ติดต่อสอบถาม'
                ]
            ],
            [
                'bounds' => [
                    'x' => 1667,
                    'y' => 0,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ลงทะเบียน'
                ]
            ],
            [
                'bounds' => [
                    'x' => 0,
                    'y' => 843,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ข้อมูลทั่วไป'
                ]
            ],
            [
                'bounds' => [
                    'x' => 833,
                    'y' => 843,
                    'width' => 834,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ราคาห้องพัก'
                ]
            ],
            [
                'bounds' => [
                    'x' => 1667,
                    'y' => 843,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ช่วยเหลือ'
                ]
            ]
        ]
    ];
    
    return createRichMenuWithImage($richMenuData, 'guest');
}

function createRichMenuForTenant() {
    $richMenuData = [
        'size' => [
            'width' => 2500,
            'height' => 1686
        ],
        'selected' => false,
        'name' => 'Tenant Menu - ผู้เช่า',
        'chatBarText' => 'เมนู',
        'areas' => [
            [
                'bounds' => [
                    'x' => 0,
                    'y' => 0,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ดูบิล'
                ]
            ],
            [
                'bounds' => [
                    'x' => 833,
                    'y' => 0,
                    'width' => 834,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'แจ้งปัญหา'
                ]
            ],
            [
                'bounds' => [
                    'x' => 1667,
                    'y' => 0,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ข้อมูลส่วนตัว'
                ]
            ],
            [
                'bounds' => [
                    'x' => 0,
                    'y' => 843,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ติดต่อผู้ดูแล'
                ]
            ],
            [
                'bounds' => [
                    'x' => 833,
                    'y' => 843,
                    'width' => 834,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ประวัติการชำระ'
                ]
            ],
            [
                'bounds' => [
                    'x' => 1667,
                    'y' => 843,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ช่วยเหลือ'
                ]
            ]
        ]
    ];
    
    return createRichMenuWithImage($richMenuData, 'tenant');
}

function createRichMenuForAdmin() {
    $richMenuData = [
        'size' => [
            'width' => 2500,
            'height' => 1686
        ],
        'selected' => false,
        'name' => 'Admin Menu - ผู้ดูแล',
        'chatBarText' => 'เมนูผู้ดูแล',
        'areas' => [
            [
                'bounds' => [
                    'x' => 0,
                    'y' => 0,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'จัดการห้อง'
                ]
            ],
            [
                'bounds' => [
                    'x' => 833,
                    'y' => 0,
                    'width' => 834,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ดูรายงาน'
                ]
            ],
            [
                'bounds' => [
                    'x' => 1667,
                    'y' => 0,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'จัดการผู้เช่า'
                ]
            ],
            [
                'bounds' => [
                    'x' => 0,
                    'y' => 843,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'ตั้งค่าระบบ'
                ]
            ],
            [
                'bounds' => [
                    'x' => 833,
                    'y' => 843,
                    'width' => 834,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'การแจ้งเตือน'
                ]
            ],
            [
                'bounds' => [
                    'x' => 1667,
                    'y' => 843,
                    'width' => 833,
                    'height' => 843
                ],
                'action' => [
                    'type' => 'message',
                    'text' => 'สถิติ'
                ]
            ]
        ]
    ];
    
    return createRichMenuWithImage($richMenuData, 'admin');
}

function createRichMenuWithImage($richMenuData, $type) {
    try {
        // Step 1: Create Rich Menu
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/richmenu');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($richMenuData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . CHANNEL_ACCESS_TOKEN,
            'Content-Type: application/json'
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode != 200) {
            return [
                'success' => false,
                'error' => 'Failed to create rich menu: HTTP ' . $httpCode . ' - ' . $response
            ];
        }
        
        $result = json_decode($response, true);
        $richMenuId = $result['richMenuId'];
        
        // Step 2: Upload Image
        $imagePath = "assets/images/{$type}_rich_menu.svg";
        
        // Create image if not exists
        if (!file_exists($imagePath)) {
            createRichMenuImage($type, $imagePath);
        }
        
        // Convert SVG to PNG for LINE API
        $pngPath = str_replace('.svg', '.png', $imagePath);
        if (!convertSvgToPng($imagePath, $pngPath)) {
            // If conversion fails, create a simple PNG
            createSimplePng($pngPath, $type);
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api-data.line.me/v2/bot/richmenu/' . $richMenuId . '/content');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, file_get_contents($pngPath));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . CHANNEL_ACCESS_TOKEN,
            'Content-Type: image/png'
        ]);
        
        $uploadResponse = curl_exec($ch);
        $uploadHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($uploadHttpCode != 200) {
            // Delete the created rich menu if image upload fails
            deleteRichMenuById($richMenuId);
            return [
                'success' => false,
                'error' => 'Failed to upload image: HTTP ' . $uploadHttpCode . ' - ' . $uploadResponse
            ];
        }
        
        // Step 3: Set as default (optional)
        $setDefault = false;
        $currentDefault = getDefaultRichMenu();
        if (!$currentDefault) {
            $setDefaultResult = setDefaultRichMenuById($richMenuId);
            $setDefault = $setDefaultResult['success'];
        }
        
        return [
            'success' => true,
            'menu_id' => $richMenuId,
            'set_default' => $setDefault
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

function createRichMenuImage($type, $imagePath) {
    $colors = [
        'guest' => ['bg' => '#f8f9fa', 'text' => '#6c757d', 'accent' => '#6c757d'],
        'tenant' => ['bg' => '#e3f2fd', 'text' => '#1976d2', 'accent' => '#007bff'],
        'admin' => ['bg' => '#ffebee', 'text' => '#d32f2f', 'accent' => '#dc3545']
    ];
    
    $buttons = [
        'guest' => ['ดูห้องพัก', 'ติดต่อสอบถาม', 'ลงทะเบียน', 'ข้อมูลทั่วไป', 'ราคาห้องพัก', 'ช่วยเหลือ'],
        'tenant' => ['ดูบิล', 'แจ้งปัญหา', 'ข้อมูลส่วนตัว', 'ติดต่อผู้ดูแล', 'ประวัติการชำระ', 'ช่วยเหลือ'],
        'admin' => ['จัดการห้อง', 'ดูรายงาน', 'จัดการผู้เช่า', 'ตั้งค่าระบบ', 'การแจ้งเตือน', 'สถิติ']
    ];
    
    $color = $colors[$type];
    $buttonTexts = $buttons[$type];
    
    $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $svg .= '<svg width="2500" height="1686" viewBox="0 0 2500 1686" xmlns="http://www.w3.org/2000/svg">' . "\n";
    
    // Background
    $svg .= '<rect width="2500" height="1686" fill="' . $color['bg'] . '"/>' . "\n";
    
    // Grid lines
    $svg .= '<line x1="833" y1="0" x2="833" y2="1686" stroke="#dee2e6" stroke-width="2"/>' . "\n";
    $svg .= '<line x1="1667" y1="0" x2="1667" y2="1686" stroke="#dee2e6" stroke-width="2"/>' . "\n";
    $svg .= '<line x1="0" y1="843" x2="2500" y2="843" stroke="#dee2e6" stroke-width="2"/>' . "\n";
    
    // Buttons
    $positions = [
        [416, 421], [1250, 421], [2083, 421],
        [416, 1264], [1250, 1264], [2083, 1264]
    ];
    
    for ($i = 0; $i < 6; $i++) {
        $x = $positions[$i][0];
        $y = $positions[$i][1];
        $text = $buttonTexts[$i];
        
        // Button background
        $svg .= '<rect x="' . ($x - 300) . '" y="' . ($y - 100) . '" width="600" height="200" rx="20" fill="white" stroke="' . $color['accent'] . '" stroke-width="3" opacity="0.9"/>' . "\n";
        
        // Button text
        $svg .= '<text x="' . $x . '" y="' . ($y + 20) . '" text-anchor="middle" font-family="Arial, sans-serif" font-size="60" font-weight="bold" fill="' . $color['text'] . '">' . htmlspecialchars($text) . '</text>' . "\n";
    }
    
    $svg .= '</svg>';
    
    // Ensure directory exists
    $dir = dirname($imagePath);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    
    file_put_contents($imagePath, $svg);
}

function convertSvgToPng($svgPath, $pngPath) {
    // This is a simple fallback - in production you might want to use ImageMagick or similar
    return false;
}

function createSimplePng($pngPath, $type) {
    $width = 2500;
    $height = 1686;
    
    $image = imagecreatetruecolor($width, $height);
    
    // Colors
    $colors = [
        'guest' => ['bg' => [248, 249, 250], 'text' => [108, 117, 125], 'accent' => [108, 117, 125]],
        'tenant' => ['bg' => [227, 242, 253], 'text' => [25, 118, 210], 'accent' => [0, 123, 255]],
        'admin' => ['bg' => [255, 235, 238], 'text' => [211, 47, 47], 'accent' => [220, 53, 69]]
    ];
    
    $colorSet = $colors[$type];
    
    $bgColor = imagecolorallocate($image, $colorSet['bg'][0], $colorSet['bg'][1], $colorSet['bg'][2]);
    $textColor = imagecolorallocate($image, $colorSet['text'][0], $colorSet['text'][1], $colorSet['text'][2]);
    $accentColor = imagecolorallocate($image, $colorSet['accent'][0], $colorSet['accent'][1], $colorSet['accent'][2]);
    $whiteColor = imagecolorallocate($image, 255, 255, 255);
    
    // Fill background
    imagefill($image, 0, 0, $bgColor);
    
    // Draw grid
    imageline($image, 833, 0, 833, 1686, $accentColor);
    imageline($image, 1667, 0, 1667, 1686, $accentColor);
    imageline($image, 0, 843, 2500, 843, $accentColor);
    
    // Button texts
    $buttons = [
        'guest' => ['ดูห้องพัก', 'ติดต่อสอบถาม', 'ลงทะเบียน', 'ข้อมูลทั่วไป', 'ราคาห้องพัก', 'ช่วยเหลือ'],
        'tenant' => ['ดูบิล', 'แจ้งปัญหา', 'ข้อมูลส่วนตัว', 'ติดต่อผู้ดูแล', 'ประวัติการชำระ', 'ช่วยเหลือ'],
        'admin' => ['จัดการห้อง', 'ดูรายงาน', 'จัดการผู้เช่า', 'ตั้งค่าระบบ', 'การแจ้งเตือน', 'สถิติ']
    ];
    
    $buttonTexts = $buttons[$type];
    $positions = [
        [416, 421], [1250, 421], [2083, 421],
        [416, 1264], [1250, 1264], [2083, 1264]
    ];
    
    // Draw buttons
    for ($i = 0; $i < 6; $i++) {
        $x = $positions[$i][0];
        $y = $positions[$i][1];
        $text = $buttonTexts[$i];
        
        // Button background
        imagefilledrectangle($image, $x - 300, $y - 100, $x + 300, $y + 100, $whiteColor);
        imagerectangle($image, $x - 300, $y - 100, $x + 300, $y + 100, $accentColor);
        
        // Button text (simplified - just center text)
        $fontSize = 5;
        $textWidth = imagefontwidth($fontSize) * strlen($text);
        $textX = $x - ($textWidth / 2);
        $textY = $y - (imagefontheight($fontSize) / 2);
        
        imagestring($image, $fontSize, $textX, $textY, $text, $textColor);
    }
    
    // Ensure directory exists
    $dir = dirname($pngPath);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    
    imagepng($image, $pngPath);
    imagedestroy($image);
    
    return true;
}

function deleteRichMenuById($menuId) {
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/richmenu/' . $menuId);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . CHANNEL_ACCESS_TOKEN
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode == 200) {
            return [
                'success' => true
            ];
        } else {
            return [
                'success' => false,
                'error' => 'HTTP ' . $httpCode . ': ' . $response
            ];
        }
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

function setDefaultRichMenuById($menuId) {
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/user/all/richmenu/' . $menuId);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . CHANNEL_ACCESS_TOKEN
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode == 200) {
            return [
                'success' => true
            ];
        } else {
            return [
                'success' => false,
                'error' => 'HTTP ' . $httpCode . ': ' . $response
            ];
        }
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

echo "<hr>";
echo "<p style='text-align: center; color: #666;'>Rich Menu Creator | " . date('Y-m-d H:i:s') . "</p>";
?>