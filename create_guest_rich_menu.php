<?php
echo "เริ่มต้นการสร้าง Rich Menu สำหรับ Guest...\n";

// กำหนด constant สำหรับการเข้าถึงระบบ
define('SYSTEM_ACCESS', true);

try {
    require_once 'line/rich_menu.php';
    echo "โหลด RichMenuManager สำเร็จ\n";
    
    // สร้าง Rich Menu Manager
    $richMenu = new RichMenuManager();
    echo "สร้าง RichMenuManager instance สำเร็จ\n";
    
    // ตรวจสอบ Rich Menu ที่มีอยู่
    echo "\nกำลังตรวจสอบ Rich Menu ที่มีอยู่...\n";
    $existingMenus = $richMenu->getRichMenuList();
    echo "ตรวจสอบ Rich Menu - HTTP Code: {$existingMenus['http_code']}\n";
    
    if ($existingMenus['http_code'] == 200 && isset($existingMenus['response']['richmenus'])) {
        $menuCount = count($existingMenus['response']['richmenus']);
        echo "พบ Rich Menu ที่มีอยู่: $menuCount รายการ\n";
        
        // ลบ Rich Menu เก่าทั้งหมด
        foreach ($existingMenus['response']['richmenus'] as $menu) {
            echo "กำลังลบ Rich Menu ID: {$menu['richMenuId']}...\n";
            $deleteResult = $richMenu->deleteRichMenu($menu['richMenuId']);
            echo "ลบ Rich Menu - HTTP Code: {$deleteResult['http_code']}\n";
        }
    } else {
        echo "ไม่พบ Rich Menu เก่า หรือเกิดข้อผิดพลาด\n";
        if (isset($existingMenus['response'])) {
            echo "Response: " . print_r($existingMenus['response'], true) . "\n";
        }
    }
    
    // สร้าง Rich Menu ใหม่สำหรับ Guest
    echo "\nกำลังสร้าง Rich Menu ใหม่สำหรับ Guest...\n";
    $guestMenuId = $richMenu->createGuestRichMenu();
    
    if ($guestMenuId) {
        echo "สร้าง Rich Menu สำเร็จ - ID: $guestMenuId\n";
        
        // สร้างรูปภาพ Rich Menu
        echo "\nกำลังสร้างรูปภาพ Rich Menu...\n";
        $imagePath = '/tmp/guest_rich_menu.png';
        
        // สร้างรูปภาพขนาด 2500x1686 pixels
        $width = 2500;
        $height = 1686;
        $image = imagecreatetruecolor($width, $height);
        
        if (!$image) {
            throw new Exception("ไม่สามารถสร้างรูปภาพได้");
        }
        
        // สีพื้นหลัง
        $backgroundColor = imagecolorallocate($image, 41, 128, 185); // สีน้ำเงิน
        imagefill($image, 0, 0, $backgroundColor);
        
        // สีข้อความ
        $textColor = imagecolorallocate($image, 255, 255, 255); // สีขาว
        $borderColor = imagecolorallocate($image, 255, 255, 255); // สีขาวสำหรับเส้นขอบ
        
        // วาดเส้นแบ่งพื้นที่ (แบ่งเป็น 3 ส่วน)
        $sectionWidth = $width / 3;
        
        // เส้นแบ่งแนวตั้ง
        imageline($image, $sectionWidth, 0, $sectionWidth, $height, $borderColor);
        imageline($image, $sectionWidth * 2, 0, $sectionWidth * 2, $height, $borderColor);
        
        // เพิ่มข้อความในแต่ละส่วน
        $fontSize = 5; // ขนาดฟอนต์ built-in
        
        // ส่วนที่ 1: ลงทะเบียน
        $text1 = 'REGISTER';
        $text1Thai = 'ลงทะเบียน';
        $textWidth1 = imagefontwidth($fontSize) * strlen($text1);
        $textHeight1 = imagefontheight($fontSize);
        $x1 = ($sectionWidth - $textWidth1) / 2;
        $y1 = ($height - $textHeight1 * 3) / 2;
        imagestring($image, $fontSize, $x1, $y1, $text1, $textColor);
        
        // คำนวณตำแหน่งข้อความไทย
        $thaiTextWidth1 = imagefontwidth($fontSize) * 12; // ประมาณความกว้างข้อความไทย
        $x1Thai = ($sectionWidth - $thaiTextWidth1) / 2;
        imagestring($image, $fontSize, $x1Thai, $y1 + 40, $text1Thai, $textColor);
        
        // ส่วนที่ 2: ช่วยเหลือ
        $text2 = 'HELP';
        $text2Thai = 'ช่วยเหลือ';
        $textWidth2 = imagefontwidth($fontSize) * strlen($text2);
        $x2 = $sectionWidth + ($sectionWidth - $textWidth2) / 2;
        imagestring($image, $fontSize, $x2, $y1, $text2, $textColor);
        
        $thaiTextWidth2 = imagefontwidth($fontSize) * 10;
        $x2Thai = $sectionWidth + ($sectionWidth - $thaiTextWidth2) / 2;
        imagestring($image, $fontSize, $x2Thai, $y1 + 40, $text2Thai, $textColor);
        
        // ส่วนที่ 3: ติดต่อ
        $text3 = 'CONTACT';
        $text3Thai = 'ติดต่อ';
        $textWidth3 = imagefontwidth($fontSize) * strlen($text3);
        $x3 = ($sectionWidth * 2) + ($sectionWidth - $textWidth3) / 2;
        imagestring($image, $fontSize, $x3, $y1, $text3, $textColor);
        
        $thaiTextWidth3 = imagefontwidth($fontSize) * 8;
        $x3Thai = ($sectionWidth * 2) + ($sectionWidth - $thaiTextWidth3) / 2;
        imagestring($image, $fontSize, $x3Thai, $y1 + 40, $text3Thai, $textColor);
        
        // บันทึกรูปภาพ
        $saveResult = imagepng($image, $imagePath, 6); // compression level 6
        imagedestroy($image);
        
        if (!$saveResult) {
            throw new Exception("ไม่สามารถบันทึกรูปภาพได้");
        }
        
        $fileSize = filesize($imagePath);
        echo "สร้างรูปภาพสำเร็จ - ขนาด: $fileSize bytes\n";
        echo "ไฟล์รูปภาพ: $imagePath\n";
        
        // รอ 3 วินาทีก่อนอัพโหลด
        echo "รอ 3 วินาทีก่อนอัพโหลด...\n";
        sleep(3);
        
        // อัพโหลดรูปภาพ
        echo "กำลังอัพโหลดรูปภาพ...\n";
        $uploadResult = $richMenu->uploadRichMenuImage($guestMenuId, $imagePath);
        echo "อัพโหลดรูปภาพ - HTTP Code: {$uploadResult['http_code']}\n";
        
        if ($uploadResult['http_code'] == 200) {
            echo "อัพโหลดรูปภาพสำเร็จ!\n";
            
            // รอ 3 วินาทีก่อนตั้งเป็น default
            echo "รอ 3 วินาทีก่อนตั้งเป็น default...\n";
            sleep(3);
            
            // ตั้งเป็น Rich Menu เริ่มต้น
            echo "กำลังตั้งเป็น Rich Menu เริ่มต้น...\n";
            $setDefaultResult = $richMenu->setDefaultRichMenu($guestMenuId);
            echo "ตั้งเป็น default - HTTP Code: {$setDefaultResult['http_code']}\n";
            
            if ($setDefaultResult['http_code'] == 200) {
                echo "\n✅ สำเร็จ! ตั้งเป็น Rich Menu เริ่มต้นแล้ว\n";
                echo "Rich Menu ID: $guestMenuId\n";
            } else {
                echo "❌ ไม่สามารถตั้งเป็น Rich Menu เริ่มต้นได้\n";
                if (isset($setDefaultResult['response'])) {
                    echo "Response: " . print_r($setDefaultResult['response'], true) . "\n";
                }
            }
        } else {
            echo "❌ ไม่สามารถอัพโหลดรูปภาพได้\n";
            if (isset($uploadResult['response'])) {
                echo "Response: " . print_r($uploadResult['response'], true) . "\n";
            }
        }
        
        // ลบไฟล์ชั่วคราว
        if (file_exists($imagePath)) {
            unlink($imagePath);
            echo "ลบไฟล์ชั่วคราวแล้ว\n";
        }
        
    } else {
        echo "❌ ไม่สามารถสร้าง Rich Menu ได้\n";
        echo "createGuestRichMenu() returned: " . var_export($guestMenuId, true) . "\n";
    }
    
} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
    echo "Stack trace: " . $e->getTraceAsString() . "\n";
}

echo "\n🏁 เสร็จสิ้นการทำงาน\n";
?>