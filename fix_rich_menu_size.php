<?php
/**
 * แก้ไขปัญหาขนาดไฟล์ Rich Menu ที่ใหญ่เกินไป (HTTP 413)
 * ลดขนาดไฟล์รูปภาพให้เหมาะสมกับ LINE API
 */

echo "=== แก้ไขปัญหาขนาดไฟล์ Rich Menu ===\n";
echo "LINE Rich Menu จำกัดขนาดไฟล์ที่ 1MB (1,048,576 bytes)\n\n";

// ตรวจสอบขนาดไฟล์ปัจจุบัน
$imagePath = __DIR__ . '/assets/images/tenant_rich_menu.png';

if (file_exists($imagePath)) {
    $fileSize = filesize($imagePath);
    echo "ขนาดไฟล์ปัจจุบัน: " . number_format($fileSize) . " bytes (" . round($fileSize/1024/1024, 2) . " MB)\n";
    
    if ($fileSize > 1048576) {
        echo "❌ ไฟล์ใหญ่เกินไป! ต้องลดขนาด\n\n";
        
        // สร้างรูปภาพใหม่ที่มีขนาดเล็กลง
        echo "กำลังสร้างรูปภาพใหม่...\n";
        
        // อ่านรูปภาพเดิม
        $image = imagecreatefrompng($imagePath);
        if ($image) {
            $width = imagesx($image);
            $height = imagesy($image);
            echo "ขนาดรูปภาพ: {$width}x{$height} pixels\n";
            
            // ลดขนาดรูปภาพ (ย่อ pixels)
            $newWidth = intval($width * 0.8); // ลด 20%
            $newHeight = intval($height * 0.8);
            echo "ขนาดใหม่: {$newWidth}x{$newHeight} pixels\n";
            
            $newImage = imagecreatetruecolor($newWidth, $newHeight);
            
            // รักษาความโปร่งใส
            imagealphablending($newImage, false);
            imagesavealpha($newImage, true);
            $transparent = imagecolorallocatealpha($newImage, 255, 255, 255, 127);
            imagefill($newImage, 0, 0, $transparent);
            
            // ย่อรูปภาพ
            imagecopyresampled($newImage, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            
            // บันทึกด้วยการบีบอัดที่สูงขึ้น
            $backupPath = $imagePath . '.backup';
            rename($imagePath, $backupPath);
            
            // ลองบันทึกด้วยคุณภาพต่างๆ จนกว่าจะได้ขนาดที่เหมาะสม
            $quality = 6; // เริ่มจากคุณภาพปานกลาง (0-9, 9 = คุณภาพสูงสุด)
            $success = false;
            
            while ($quality >= 0 && !$success) {
                imagepng($newImage, $imagePath, $quality);
                $newSize = filesize($imagePath);
                
                echo "ทดสอบคุณภาพ $quality: " . number_format($newSize) . " bytes (" . round($newSize/1024/1024, 2) . " MB)\n";
                
                if ($newSize <= 1048576) {
                    $success = true;
                    echo "✅ สำเร็จ! ขนาดไฟล์: " . number_format($newSize) . " bytes\n";
                } else {
                    $quality--;
                }
            }
            
            if (!$success) {
                echo "❌ ไม่สามารถลดขนาดให้เพียงพอได้\n";
                rename($backupPath, $imagePath); // คืนไฟล์เดิม
            } else {
                unlink($backupPath); // ลบไฟล์สำรอง
                echo "\n🎉 แก้ไขสำเร็จ! ไฟล์ใหม่พร้อมใช้งาน\n";
            }
            
            imagedestroy($image);
            imagedestroy($newImage);
        } else {
            echo "❌ ไม่สามารถอ่านไฟล์รูปภาพได้\n";
        }
    } else {
        echo "✅ ขนาดไฟล์เหมาะสม\n";
    }
} else {
    echo "❌ ไม่พบไฟล์รูปภาพ\n";
}

echo "\n=== ขั้นตอนต่อไป ===\n";
echo "1. รันไฟล์นี้เพื่อลดขนาดรูปภาพ\n";
echo "2. รัน fix_default_richmenu.php เพื่ออัปโหลดรูปภาพใหม่\n";
echo "3. ทดสอบ Rich Menu ใน LINE\n";

?>