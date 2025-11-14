<?php
/**
 * แก้ไขปัญหา Rich Menu Default ที่หายไป
 * สร้างรูปภาพและอัปโหลดให้ Rich Menu ที่มีอยู่
 */

echo "=== แก้ไขปัญหา Rich Menu Default ===\n";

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
            echo "       Chat Bar: {$menu['chatBarText']}\n\n";
        }
        
        // สร้างรูปภาพสำหรับแต่ละ Rich Menu
        foreach ($menus as $menu) {
            $menuId = $menu['richMenuId'];
            $menuName = $menu['name'];
            
            echo "2. กำลังสร้างรูปภาพสำหรับ: $menuName\n";
            
            // สร้างรูปภาพตามประเภท menu
            $imagePath = null;
            if (strpos($menuName, 'Guest') !== false) {
                $imagePath = createGuestMenuImage();
            } elseif (strpos($menuName, 'Tenant') !== false) {
                $imagePath = createTenantMenuImage();
            } elseif (strpos($menuName, 'Admin') !== false) {
                $imagePath = createAdminMenuImage();
            }
            
            if ($imagePath && file_exists($imagePath)) {
                echo "   ✅ สร้างรูปภาพสำเร็จ: $imagePath\n";
                
                // อัปโหลดรูปภาพ
                echo "   กำลังอัปโหลดรูปภาพ...\n";
                $uploadResult = $richMenu->uploadRichMenuImage($menuId, $imagePath);
                
                if ($uploadResult['http_code'] == 200) {
                    echo "   ✅ อัปโหลดรูปภาพสำเร็จ!\n";
                    
                    // ถ้าเป็น Guest Menu ให้ตั้งเป็น default
                    if (strpos($menuName, 'Guest') !== false) {
                        echo "   กำลังตั้งเป็น Default Rich Menu...\n";
                        sleep(2); // รอให้ระบบประมวลผล
                        
                        $setDefaultResult = $richMenu->setDefaultRichMenu($menuId);
                        
                        if ($setDefaultResult['http_code'] == 200) {
                            echo "   ✅ ตั้งเป็น Default Rich Menu สำเร็จ!\n";
                        } else {
                            echo "   ❌ ไม่สามารถตั้งเป็น Default ได้ - HTTP Code: {$setDefaultResult['http_code']}\n";
                            if (isset($setDefaultResult['response'])) {
                                echo "   Response: " . $setDefaultResult['response'] . "\n";
                            }
                        }
                    }
                } else {
                    echo "   ❌ อัปโหลดรูปภาพไม่สำเร็จ - HTTP Code: {$uploadResult['http_code']}\n";
                    if (isset($uploadResult['response'])) {
                        echo "   Response: " . $uploadResult['response'] . "\n";
                    }
                }
                
                // ลบไฟล์ชั่วคราว
                if (file_exists($imagePath)) {
                    unlink($imagePath);
                }
            } else {
                echo "   ❌ ไม่สามารถสร้างรูปภาพได้\n";
            }
            
            echo "\n";
        }
    } else {
        echo "❌ ไม่สามารถดึงรายการ Rich Menu ได้\n";
        echo "HTTP Code: {$existingMenus['http_code']}\n";
    }
    
} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

/**
 * สร้างรูปภาพสำหรับ Guest Menu
 */
function createGuestMenuImage() {
    $width = 2500;
    $height = 1686;
    $image = imagecreatetruecolor($width, $height);
    
    if (!$image) return false;
    
    // สีพื้นหลัง - น้ำเงิน
    $backgroundColor = imagecolorallocate($image, 41, 128, 185);
    imagefill($image, 0, 0, $backgroundColor);
    
    // สีข้อความ - ขาว
    $textColor = imagecolorallocate($image, 255, 255, 255);
    
    // สีเส้นแบ่ง
    $lineColor = imagecolorallocate($image, 255, 255, 255);
    
    // วาดเส้นแบ่งแนวตั้ง (กลาง)
    imageline($image, 1250, 0, 1250, 843, $lineColor);
    
    // วาดเส้นแบ่งแนวนอน
    imageline($image, 0, 843, 2500, 843, $lineColor);
    
    // เพิ่มข้อความ
    $fontSize = 5;
    
    // ลงทะเบียน (ซ้ายบน)
    $text1 = 'REGISTER';
    $text1Thai = 'ลงทะเบียน';
    imagestring($image, $fontSize, 500, 350, $text1, $textColor);
    imagestring($image, $fontSize, 480, 400, $text1Thai, $textColor);
    
    // ช่วยเหลือ (ขวาบน)
    $text2 = 'HELP';
    $text2Thai = 'ช่วยเหลือ';
    imagestring($image, $fontSize, 1750, 350, $text2, $textColor);
    imagestring($image, $fontSize, 1720, 400, $text2Thai, $textColor);
    
    // ติดต่อ (ล่าง)
    $text3 = 'CONTACT';
    $text3Thai = 'ติดต่อ';
    imagestring($image, $fontSize, 1200, 1200, $text3, $textColor);
    imagestring($image, $fontSize, 1180, 1250, $text3Thai, $textColor);
    
    $imagePath = '/tmp/guest_menu_' . time() . '.png';
    $result = imagepng($image, $imagePath);
    imagedestroy($image);
    
    return $result ? $imagePath : false;
}

/**
 * สร้างรูปภาพสำหรับ Tenant Menu
 */
function createTenantMenuImage() {
    $width = 2500;
    $height = 1686;
    $image = imagecreatetruecolor($width, $height);
    
    if (!$image) return false;
    
    // สีพื้นหลัง - เขียว
    $backgroundColor = imagecolorallocate($image, 39, 174, 96);
    imagefill($image, 0, 0, $backgroundColor);
    
    // สีข้อความ - ขาว
    $textColor = imagecolorallocate($image, 255, 255, 255);
    
    // สีเส้นแบ่ง
    $lineColor = imagecolorallocate($image, 255, 255, 255);
    
    // วาดเส้นแบ่งแนวตั้ง
    imageline($image, 833, 0, 833, 843, $lineColor);
    imageline($image, 1667, 0, 1667, 843, $lineColor);
    
    // วาดเส้นแบ่งแนวนอน
    imageline($image, 0, 843, 2500, 843, $lineColor);
    
    // เพิ่มข้อความ
    $fontSize = 5;
    
    // ค่าใช้จ่าย (ซ้าย)
    imagestring($image, $fontSize, 300, 350, 'EXPENSES', $textColor);
    imagestring($image, $fontSize, 280, 400, 'ค่าใช้จ่าย', $textColor);
    
    // แจ้งซ่อม (กลาง)
    imagestring($image, $fontSize, 1150, 350, 'REPAIR', $textColor);
    imagestring($image, $fontSize, 1130, 400, 'แจ้งซ่อม', $textColor);
    
    // ข้อมูลห้อง (ขวา)
    imagestring($image, $fontSize, 1950, 350, 'ROOM INFO', $textColor);
    imagestring($image, $fontSize, 1930, 400, 'ข้อมูลห้อง', $textColor);
    
    // ประวัติ (ล่างซ้าย)
    imagestring($image, $fontSize, 300, 1200, 'HISTORY', $textColor);
    imagestring($image, $fontSize, 300, 1250, 'ประวัติ', $textColor);
    
    // การแจ้งเตือน (ล่างขวา)
    imagestring($image, $fontSize, 1800, 1200, 'NOTIFICATIONS', $textColor);
    imagestring($image, $fontSize, 1780, 1250, 'การแจ้งเตือน', $textColor);
    
    $imagePath = '/tmp/tenant_menu_' . time() . '.png';
    $result = imagepng($image, $imagePath);
    imagedestroy($image);
    
    return $result ? $imagePath : false;
}

/**
 * สร้างรูปภาพสำหรับ Admin Menu
 */
function createAdminMenuImage() {
    $width = 2500;
    $height = 1686;
    $image = imagecreatetruecolor($width, $height);
    
    if (!$image) return false;
    
    // สีพื้นหลัง - แดง
    $backgroundColor = imagecolorallocate($image, 231, 76, 60);
    imagefill($image, 0, 0, $backgroundColor);
    
    // สีข้อความ - ขาว
    $textColor = imagecolorallocate($image, 255, 255, 255);
    
    // สีเส้นแบ่ง
    $lineColor = imagecolorallocate($image, 255, 255, 255);
    
    // วาดเส้นแบ่งแนวตั้ง
    imageline($image, 833, 0, 833, 843, $lineColor);
    imageline($image, 1667, 0, 1667, 843, $lineColor);
    
    // วาดเส้นแบ่งแนวนอน
    imageline($image, 0, 843, 2500, 843, $lineColor);
    
    // เพิ่มข้อความ
    $fontSize = 5;
    
    // รายงานรายรับ (ซ้าย)
    imagestring($image, $fontSize, 250, 350, 'INCOME REPORT', $textColor);
    imagestring($image, $fontSize, 230, 400, 'รายงานรายรับ', $textColor);
    
    // ผู้ค้างชำระ (กลาง)
    imagestring($image, $fontSize, 1100, 350, 'OVERDUE', $textColor);
    imagestring($image, $fontSize, 1080, 400, 'ผู้ค้างชำระ', $textColor);
    
    // สถานะห้อง (ขวา)
    imagestring($image, $fontSize, 1900, 350, 'ROOM STATUS', $textColor);
    imagestring($image, $fontSize, 1880, 400, 'สถานะห้อง', $textColor);
    
    // จัดการผู้ใช้ (ล่างซ้าย)
    imagestring($image, $fontSize, 250, 1200, 'USER MANAGEMENT', $textColor);
    imagestring($image, $fontSize, 230, 1250, 'จัดการผู้ใช้', $textColor);
    
    // ตั้งค่าระบบ (ล่างขวา)
    imagestring($image, $fontSize, 1750, 1200, 'SYSTEM SETTINGS', $textColor);
    imagestring($image, $fontSize, 1730, 1250, 'ตั้งค่าระบบ', $textColor);
    
    $imagePath = '/tmp/admin_menu_' . time() . '.png';
    $result = imagepng($image, $imagePath);
    imagedestroy($image);
    
    return $result ? $imagePath : false;
}

echo "\n=== เสร็จสิ้น ===\n";
?>