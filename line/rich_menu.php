<?php
/**
 * LINE Rich Menu Management
 * จัดการ Rich Menu สำหรับ LINE Official Account
 */

if (!defined('SYSTEM_ACCESS')) {
    define('SYSTEM_ACCESS', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/line_api.php';

class RichMenuManager {
    private $lineAPI;
    private $db;
    
    public function __construct() {
        $this->lineAPI = new LineAPI();
        $this->db = Database::getInstance();
    }
    
    /**
     * สร้าง Rich Menu สำหรับผู้ใช้ทั่วไป (ยังไม่ลงทะเบียน)
     */
    public function createGuestRichMenu() {
        $richMenuData = [
            'size' => [
                'width' => 2500,
                'height' => 1686
            ],
            'selected' => false,
            'name' => 'Guest Menu - Dormitory System',
            'chatBarText' => 'เมนู',
            'areas' => [
                // ลงทะเบียน
                [
                    'bounds' => [
                        'x' => 0,
                        'y' => 0,
                        'width' => 1250,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ลงทะเบียน'
                    ]
                ],
                // ช่วยเหลือ
                [
                    'bounds' => [
                        'x' => 1250,
                        'y' => 0,
                        'width' => 1250,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ช่วยเหลือ'
                    ]
                ],
                // ติดต่อ
                [
                    'bounds' => [
                        'x' => 0,
                        'y' => 843,
                        'width' => 2500,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ติดต่อ'
                    ]
                ]
            ]
        ];
        
        $result = $this->lineAPI->createRichMenu($richMenuData);
        return $result['success'] ? $result['response']['richMenuId'] : false;
    }
    
    /**
     * สร้าง Rich Menu สำหรับผู้เช่า (ลงทะเบียนแล้ว)
     */
    public function createTenantRichMenu() {
        $richMenuData = [
            'size' => [
                'width' => 2500,
                'height' => 1686
            ],
            'selected' => false,
            'name' => 'Tenant Menu - Dormitory System',
            'chatBarText' => 'เมนู',
            'areas' => [
                // ค่าใช้จ่าย
                [
                    'bounds' => [
                        'x' => 0,
                        'y' => 0,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ค่าใช้จ่าย'
                    ]
                ],
                // แจ้งซ่อม
                [
                    'bounds' => [
                        'x' => 833,
                        'y' => 0,
                        'width' => 834,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'แจ้งซ่อม'
                    ]
                ],
                // ข้อมูลห้อง
                [
                    'bounds' => [
                        'x' => 1667,
                        'y' => 0,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ข้อมูลห้อง'
                    ]
                ],
                // ติดต่อ
                [
                    'bounds' => [
                        'x' => 0,
                        'y' => 843,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ติดต่อ'
                    ]
                ],
                // สถานะ
                [
                    'bounds' => [
                        'x' => 833,
                        'y' => 843,
                        'width' => 834,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'สถานะ'
                    ]
                ],
                // ช่วยเหลือ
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
        
        $result = $this->lineAPI->createRichMenu($richMenuData);
        return $result['success'] ? $result['response']['richMenuId'] : false;
    }
    
    /**
     * สร้าง Rich Menu สำหรับผู้ดูแลระบบ
     */
    public function createAdminRichMenu() {
        $richMenuData = [
            'size' => [
                'width' => 2500,
                'height' => 1686
            ],
            'selected' => false,
            'name' => 'Admin Menu - Dormitory System',
            'chatBarText' => 'เมนูผู้ดูแล',
            'areas' => [
                // รายงานรายรับ
                [
                    'bounds' => [
                        'x' => 0,
                        'y' => 0,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'รายงานรายรับ'
                    ]
                ],
                // ผู้ค้างชำระ
                [
                    'bounds' => [
                        'x' => 833,
                        'y' => 0,
                        'width' => 834,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ผู้ค้างชำระ'
                    ]
                ],
                // สถานะห้อง
                [
                    'bounds' => [
                        'x' => 1667,
                        'y' => 0,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'สถานะห้อง'
                    ]
                ],
                // แจ้งซ่อม
                [
                    'bounds' => [
                        'x' => 0,
                        'y' => 843,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'รายการซ่อม'
                    ]
                ],
                // ส่งแจ้งเตือน
                [
                    'bounds' => [
                        'x' => 833,
                        'y' => 843,
                        'width' => 834,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ส่งแจ้งเตือน'
                    ]
                ],
                // ตั้งค่า
                [
                    'bounds' => [
                        'x' => 1667,
                        'y' => 843,
                        'width' => 833,
                        'height' => 843
                    ],
                    'action' => [
                        'type' => 'message',
                        'text' => 'ตั้งค่า'
                    ]
                ]
            ]
        ];
        
        $result = $this->lineAPI->createRichMenu($richMenuData);
        return $result['success'] ? $result['response']['richMenuId'] : false;
    }
    
    /**
     * อัพโหลดรูปภาพ Rich Menu
     */
    public function uploadRichMenuImage($richMenuId, $imagePath) {
        $url = 'https://api-data.line.me/v2/bot/richmenu/' . $richMenuId . '/content';
        
        // ตรวจสอบนามสกุลไฟล์และตั้งค่า Content-Type
        $fileExtension = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
        $contentType = 'image/png'; // default
        
        if ($fileExtension === 'jpg' || $fileExtension === 'jpeg') {
            $contentType = 'image/jpeg';
        } elseif ($fileExtension === 'png') {
            $contentType = 'image/png';
        } else {
            // สำหรับไฟล์อื่นๆ เช่น SVG ให้แปลงเป็น PNG ก่อน
            $tempPngPath = $this->convertToPng($imagePath);
            if (!$tempPngPath) {
                return [
                    'success' => false,
                    'http_code' => 0,
                    'response' => 'Cannot convert image to PNG format',
                    'error' => 'Unsupported image format'
                ];
            }
            $imagePath = $tempPngPath;
            $contentType = 'image/png';
        }
        
        $headers = [
            'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN,
            'Content-Type: ' . $contentType
        ];
        
        $imageData = file_get_contents($imagePath);
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $imageData);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_VERBOSE, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        // ลบไฟล์ชั่วคราวถ้ามี
        if (isset($tempPngPath) && file_exists($tempPngPath)) {
            unlink($tempPngPath);
        }
        
        return [
            'success' => ($httpCode >= 200 && $httpCode < 300),
            'http_code' => $httpCode,
            'response' => $response,
            'error' => $error
        ];
    }
    
    /**
     * แปลงไฟล์รูปภาพเป็น PNG
     */
    private function convertToPng($imagePath) {
        $fileExtension = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
        
        // สร้างไฟล์ชั่วคราว
        $tempPath = sys_get_temp_dir() . '/richmenu_' . uniqid() . '.png';
        
        try {
            if ($fileExtension === 'svg') {
                // สำหรับ SVG ใช้ ImageMagick หรือสร้างรูปภาพ PNG ขนาด 2500x1686
                if (extension_loaded('imagick') && class_exists('Imagick')) {
                    $imagickClass = 'Imagick';
                    $imagick = new $imagickClass();
                    $imagick->readImage($imagePath);
                    $imagick->setImageFormat('png');
                    // Use constant value directly instead of class constant
                    $imagick->resizeImage(2500, 1686, 22, 1); // FILTER_LANCZOS = 22
                    $imagick->writeImage($tempPath);
                    $imagick->clear();
                    return $tempPath;
                } else {
                    // ถ้าไม่มี ImageMagick ให้สร้างรูปภาพ PNG พื้นฐาน
                    return $this->createBasicPngImage($tempPath);
                }
            } else {
                // สำหรับไฟล์อื่นๆ ใช้ GD
                $sourceImage = null;
                
                switch ($fileExtension) {
                    case 'jpg':
                    case 'jpeg':
                        $sourceImage = imagecreatefromjpeg($imagePath);
                        break;
                    case 'gif':
                        $sourceImage = imagecreatefromgif($imagePath);
                        break;
                    case 'bmp':
                        if (function_exists('imagecreatefrombmp')) {
                            $sourceImage = imagecreatefrombmp($imagePath);
                        }
                        break;
                }
                
                if ($sourceImage) {
                    // ปรับขนาดเป็น 2500x1686
                    $resizedImage = imagecreatetruecolor(2500, 1686);
                    imagecopyresampled($resizedImage, $sourceImage, 0, 0, 0, 0, 2500, 1686, imagesx($sourceImage), imagesy($sourceImage));
                    
                    $result = imagepng($resizedImage, $tempPath);
                    imagedestroy($sourceImage);
                    imagedestroy($resizedImage);
                    
                    return $result ? $tempPath : false;
                }
            }
        } catch (Exception $e) {
            error_log('Error converting image: ' . $e->getMessage());
        }
        
        return false;
    }
    
    /**
     * สร้างรูปภาพ PNG พื้นฐานสำหรับ Rich Menu
     */
    public function createBasicPngImage($outputPath) {
        $width = 2500;
        $height = 1686;
        $image = imagecreatetruecolor($width, $height);
        
        if (!$image) {
            return false;
        }
        
        // สร้าง modern gradient background
        $startColor = [67, 56, 202];  // สีม่วงเข้ม (Indigo)
        $endColor = [139, 92, 246];   // สีม่วงอ่อน (Purple)
        
        for ($y = 0; $y < $height; $y++) {
            $ratio = $y / $height;
            $r = (int)($startColor[0] + ($endColor[0] - $startColor[0]) * $ratio);
            $g = (int)($startColor[1] + ($endColor[1] - $startColor[1]) * $ratio);
            $b = (int)($startColor[2] + ($endColor[2] - $startColor[2]) * $ratio);
            $color = imagecolorallocate($image, $r, $g, $b);
            imageline($image, 0, $y, $width, $y, $color);
        }
        
        // สีสำหรับการออกแบบ
        $whiteColor = imagecolorallocate($image, 255, 255, 255);
        $buttonColor = imagecolorallocate($image, 255, 255, 255); // ปุ่มสีขาว
        $buttonHoverColor = imagecolorallocate($image, 248, 250, 252); // สีขาวอ่อน
        $textColor = imagecolorallocate($image, 55, 65, 81); // สีเทาเข้ม
        $shadowColor = imagecolorallocate($image, 0, 0, 0);
        $accentColor = imagecolorallocate($image, 59, 130, 246); // สีน้ำเงิน accent
        
        // กำหนดขนาดและตำแหน่งของแต่ละส่วน
        $sectionWidth = $width / 3;
        $buttonHeight = $height - 120; // ลดความสูงเพื่อให้มี padding มากขึ้น
        $buttonY = 60; // เพิ่ม top padding
        
        // วาดปุ่มแต่ละส่วน
        $sections = [
            ['text' => 'Bills', 'thai' => 'ค่าใช้จ่าย', 'x' => 20],
            ['text' => 'Maintenance', 'thai' => 'แจ้งซ่อม', 'x' => $sectionWidth + 10],
            ['text' => 'Room Info', 'thai' => 'ข้อมูลห้อง', 'x' => ($sectionWidth * 2) + 10]
        ];
        
        foreach ($sections as $i => $section) {
            $buttonX = $section['x'];
            $buttonWidth = $sectionWidth - 60; // เพิ่ม margin ระหว่างปุ่ม
            
            // วาดเงาที่นุ่มขึ้น (multiple layers)
            $shadowAlpha = imagecolorallocatealpha($image, 0, 0, 0, 100);
            imagefilledrectangle($image, $buttonX + 8, $buttonY + 8, 
                               $buttonX + $buttonWidth + 8, $buttonY + $buttonHeight + 8, $shadowAlpha);
            imagefilledrectangle($image, $buttonX + 4, $buttonY + 4, 
                               $buttonX + $buttonWidth + 4, $buttonY + $buttonHeight + 4, $shadowAlpha);
            
            // วาดปุ่มหลักสีขาว
            imagefilledrectangle($image, $buttonX, $buttonY, 
                               $buttonX + $buttonWidth, $buttonY + $buttonHeight, $buttonColor);
            
            // วาดขอบปุ่มที่บางลง
            imagesetthickness($image, 2);
            imagerectangle($image, $buttonX, $buttonY, 
                         $buttonX + $buttonWidth, $buttonY + $buttonHeight, $accentColor);
            imagesetthickness($image, 1);
            
            // วาดแถบ accent ด้านบน
            imagefilledrectangle($image, $buttonX, $buttonY, 
                               $buttonX + $buttonWidth, $buttonY + 8, $accentColor);
            
            // คำนวณตำแหน่งข้อความให้อยู่กึ่งกลาง (ปรับสำหรับฟอนต์ใหญ่)
            $textX = round($buttonX + ($buttonWidth / 2) - (strlen($section['text']) * 15));
            $thaiTextX = round($buttonX + ($buttonWidth / 2) - (mb_strlen($section['thai']) * 18));
            $textY = round($buttonY + ($buttonHeight / 2) - 40);
            $thaiTextY = round($textY + 60);
            
            // สร้างฟอนต์ขนาดใหญ่ด้วย TTF (หากไม่มีใช้ imagestring ขนาดใหญ่สุด)
            if (function_exists('imagettftext')) {
                // ใช้ฟอนต์ built-in ขนาดใหญ่
                $fontSize = 24;
                $angle = 0;
                
                // วาดข้อความภาษาอังกฤษ
                $textBounds = imagettfbbox($fontSize, $angle, 5, $section['text']);
                $textWidth = $textBounds[4] - $textBounds[0];
                $textX = round($buttonX + ($buttonWidth / 2) - ($textWidth / 2));
                imagettftext($image, $fontSize, $angle, $textX, $textY, $textColor, 5, $section['text']);
                
                // วาดข้อความภาษาไทย
                $thaiFontSize = 20;
                $thaiTextBounds = imagettfbbox($thaiFontSize, $angle, 5, $section['thai']);
                $thaiTextWidth = $thaiTextBounds[4] - $thaiTextBounds[0];
                $thaiTextX = round($buttonX + ($buttonWidth / 2) - ($thaiTextWidth / 2));
                imagettftext($image, $thaiFontSize, $angle, $thaiTextX, $thaiTextY, $textColor, 5, $section['thai']);
            } else {
                // ใช้ imagestring ขนาดใหญ่สุด (5) และวาดหลายครั้งเพื่อให้หนา
                for ($i = 0; $i < 3; $i++) {
                    for ($j = 0; $j < 3; $j++) {
                        imagestring($image, 5, $textX + $i, $textY + $j, $section['text'], $textColor);
                        imagestring($image, 4, $thaiTextX + $i, $thaiTextY + $j, $section['thai'], $textColor);
                    }
                }
            }
            
            // เพิ่มไอคอนที่สวยขึ้น
            $iconY = $buttonY + 30;
            $iconX = $buttonX + ($buttonWidth / 2);
            
            // วาดไอคอนตามประเภทเมนู
            if ($i == 0) { // Bills - ไอคอนเงิน
                imagefilledellipse($image, $iconX, $iconY, 40, 40, $accentColor);
                imagefilledellipse($image, $iconX, $iconY, 30, 30, $whiteColor);
                imagestring($image, 3, $iconX - 5, $iconY - 8, '$', $accentColor);
            } elseif ($i == 1) { // Maintenance - ไอคอนเครื่องมือ
                imagefilledellipse($image, $iconX, $iconY, 40, 40, $accentColor);
                imagefilledellipse($image, $iconX, $iconY, 30, 30, $whiteColor);
                imagestring($image, 3, $iconX - 8, $iconY - 8, 'TOOL', $accentColor);
            } else { // Room Info - ไอคอนบ้าน
                imagefilledellipse($image, $iconX, $iconY, 40, 40, $accentColor);
                imagefilledellipse($image, $iconX, $iconY, 30, 30, $whiteColor);
                imagestring($image, 3, $iconX - 8, $iconY - 8, 'HOME', $accentColor);
            }
        }
        
        // บันทึกรูปภาพ
        $result = imagepng($image, $outputPath);
        imagedestroy($image);
        
        return $result ? $outputPath : false;
    }
    
    /**
     * ลิงก์ Rich Menu กับผู้ใช้
     */
    public function linkRichMenuToUser($userId, $richMenuId) {
        return $this->lineAPI->linkRichMenuToUser($userId, $richMenuId);
    }
    
    /**
     * ยกเลิกการลิงก์ Rich Menu
     */
    public function unlinkRichMenuFromUser($userId) {
        $url = LINE_RICHMENU_URL . '/user/' . $userId;
        
        $headers = [
            'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return [
            'success' => ($httpCode >= 200 && $httpCode < 300),
            'http_code' => $httpCode,
            'response' => $response
        ];
    }
    
    /**
     * ดึงรายการ Rich Menu ทั้งหมด
     */
    public function getRichMenuList() {
        $url = LINE_RICHMENU_URL . '/list';
        
        $headers = [
            'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return [
            'success' => ($httpCode >= 200 && $httpCode < 300),
            'http_code' => $httpCode,
            'response' => json_decode($response, true)
        ];
    }
    
    /**
     * ลบ Rich Menu
     */
    public function deleteRichMenu($richMenuId) {
        $url = LINE_RICHMENU_URL . '/' . $richMenuId;
        
        // Debug log
        error_log("Delete Rich Menu URL: " . $url);
        error_log("LINE_CHANNEL_ACCESS_TOKEN exists: " . (LINE_CHANNEL_ACCESS_TOKEN ? 'Yes' : 'No'));
        
        $headers = [
            'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        // Debug log
        error_log("cURL Response: " . $response);
        error_log("HTTP Code: " . $httpCode);
        if ($curlError) {
            error_log("cURL Error: " . $curlError);
        }
        
        return [
            'success' => ($httpCode >= 200 && $httpCode < 300),
            'http_code' => $httpCode,
            'response' => $response,
            'curl_error' => $curlError
        ];
    }
    
    /**
     * ดึงรายละเอียดของ Rich Menu
     */
    public function getRichMenuDetails($richMenuId) {
        $url = 'https://api.line.me/v2/bot/richmenu/' . $richMenuId;
        
        $headers = [
            'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return [
            'success' => ($httpCode >= 200 && $httpCode < 300),
            'http_code' => $httpCode,
            'response' => json_decode($response, true)
        ];
    }
    
    /**
     * ตั้งค่า Rich Menu เริ่มต้นสำหรับผู้ใช้ใหม่
     */
    public function setDefaultRichMenu($richMenuId) {
        // ตรวจสอบว่า Rich Menu มีรูปภาพหรือไม่ ถ้าไม่มีให้อัพโหลดก่อน
        $menuDetails = $this->getRichMenuDetails($richMenuId);
        if ($menuDetails && isset($menuDetails['response']['name'])) {
            $menuName = $menuDetails['response']['name'];
            
            // กำหนดไฟล์รูปภาพตามชื่อ menu
            $imagePath = null;
            if (strpos($menuName, 'Guest') !== false) {
                $imagePath = __DIR__ . '/../assets/images/guest_rich_menu.png';
            } elseif (strpos($menuName, 'Tenant') !== false) {
                $imagePath = __DIR__ . '/../assets/images/tenant_rich_menu.png';
            } 
            
            // อัพโหลดรูปภาพถ้ามีไฟล์ (ข้ามถ้ามีรูปภาพอยู่แล้ว)
             if ($imagePath && file_exists($imagePath)) {
                 $uploadResult = $this->uploadRichMenuImage($richMenuId, $imagePath);
                 // ถ้า HTTP 400 และข้อความว่ามีรูปภาพอยู่แล้ว ให้ข้ามไป
                 if ($uploadResult['http_code'] === 400 && 
                     strpos($uploadResult['response'], 'An image has already been uploaded') !== false) {
                     // ข้ามการอัพโหลด เพราะมีรูปภาพอยู่แล้ว
                 } elseif ($uploadResult['http_code'] !== 200) {
                     return [
                         'success' => false,
                         'http_code' => $uploadResult['http_code'],
                         'response' => 'Failed to upload image: ' . $uploadResult['response']
                     ];
                 }
             }
        }
        
        $url = 'https://api.line.me/v2/bot/user/all/richmenu/' . $richMenuId;
        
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
        
        return [
            'success' => ($httpCode >= 200 && $httpCode < 300),
            'http_code' => $httpCode,
            'response' => $response
        ];
    }
    
    /**
     * จัดการ Rich Menu อัตโนมัติตามประเภทผู้ใช้
     */
    public function autoAssignRichMenu($userId) {
        // ตรวจสอบประเภทผู้ใช้
        $user = $this->db->selectOne(
            "SELECT u.*, u.tenant_id FROM line_users u 
             WHERE u.line_user_id = ?", 
            [$userId]
        );
        
        if (!$user) {
            // ผู้ใช้ใหม่ - ใช้ Guest Menu
            $richMenuIds = $this->getRichMenuIdsByType();
            if (isset($richMenuIds['guest'])) {
                return $this->linkRichMenuToUser($userId, $richMenuIds['guest']);
            }
        } elseif ($user['tenant_id']) {
            // ผู้เช่า - ใช้ Tenant Menu
            $richMenuIds = $this->getRichMenuIdsByType();
            if (isset($richMenuIds['tenant'])) {
                return $this->linkRichMenuToUser($userId, $richMenuIds['tenant']);
            }
        } elseif ($user['is_admin']) {
            // ผู้ดูแล - ใช้ Admin Menu
            $richMenuIds = $this->getRichMenuIdsByType();
            if (isset($richMenuIds['admin'])) {
                return $this->linkRichMenuToUser($userId, $richMenuIds['admin']);
            }
        }
        
        return ['success' => false, 'message' => 'No suitable rich menu found'];
    }
    
    /**
     * ดึง Rich Menu ID ตามประเภท
     */
    private function getRichMenuIdsByType() {
        $richMenuIds = [];
        
        // ดึงรายการ Rich Menu ทั้งหมด
        $menuList = $this->getRichMenuList();
        
        if ($menuList['success'] && isset($menuList['response']['richmenus'])) {
            foreach ($menuList['response']['richmenus'] as $menu) {
                $name = strtolower($menu['name']);
                
                if (strpos($name, 'guest') !== false) {
                    $richMenuIds['guest'] = $menu['richMenuId'];
                } elseif (strpos($name, 'tenant') !== false) {
                    $richMenuIds['tenant'] = $menu['richMenuId'];
                } elseif (strpos($name, 'admin') !== false) {
                    $richMenuIds['admin'] = $menu['richMenuId'];
                }
            }
        }
        
        return $richMenuIds;
    }
    
    /**
     * สร้าง Rich Menu ทั้งหมดพร้อมรูปภาพ
     */
    public function setupAllRichMenus() {
        $results = [];
        
        // สร้าง Guest Rich Menu
        $guestResult = $this->createGuestRichMenu();
        $results['guest'] = $guestResult;
        
        // สร้าง Tenant Rich Menu
        $tenantResult = $this->createTenantRichMenu();
        $results['tenant'] = $tenantResult;
        
        // สร้าง Admin Rich Menu
        $adminResult = $this->createAdminRichMenu();
        $results['admin'] = $adminResult;
        
        return $results;
    }
}

/**
 * ฟังก์ชันช่วยเหลือ
 */

// logLineActivity function is already defined in config.php

// verifySignature function is already defined in config.php
?>