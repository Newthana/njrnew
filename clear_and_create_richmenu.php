<?php
// Clear and Create New Rich Menu for Dormitory System
// ล้าง Rich Menu เดิมและสร้าง Rich Menu ใหม่สำหรับระบบหอพัก

// กำหนด SYSTEM_ACCESS เพื่อให้สามารถเข้าถึงไฟล์ config ได้
define('SYSTEM_ACCESS', true);

require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

session_start();

// ตรวจสอบการเข้าสู่ระบบ
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// ดึงการตั้งค่า LINE API จากฐานข้อมูล
try {
    $stmt = $pdo->query("SELECT line_channel_access_token, line_channel_secret, line_enabled FROM settings LIMIT 1");
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$settings || empty($settings['line_channel_access_token']) || !$settings['line_enabled']) {
        die('<div style="color: red; text-align: center; margin: 50px;"><h2>กรุณาตั้งค่า LINE API ก่อนใช้งาน</h2><p>ไปที่ <a href="admin/settings/index.php">การตั้งค่าระบบ</a> เพื่อตั้งค่า LINE API</p></div>');
    }
    
    // กำหนดค่าคงที่สำหรับใช้งาน
    define('LINE_CHANNEL_ACCESS_TOKEN', $settings['line_channel_access_token']);
    define('LINE_CHANNEL_SECRET', $settings['line_channel_secret']);
    
} catch (Exception $e) {
    die('<div style="color: red; text-align: center; margin: 50px;"><h2>เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล</h2><p>' . htmlspecialchars($e->getMessage()) . '</p></div>');
}

// ฟังก์ชันสำหรับดึงรายการ Rich Menu ทั้งหมด
function getAllRichMenus() {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/richmenu/list');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode == 200) {
        return json_decode($response, true);
    }
    return false;
}

// ฟังก์ชันสำหรับลบ Rich Menu
function deleteRichMenu($menuId) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/richmenu/' . $menuId);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return $httpCode == 200;
}

// ฟังก์ชันสำหรับสร้าง Rich Menu
function createRichMenu($menuData) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/richmenu');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($menuData));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN,
        'Content-Type: application/json'
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode == 200) {
        return json_decode($response, true);
    }
    return false;
}

// ฟังก์ชันสำหรับอัพโหลดรูปภาพ Rich Menu
function uploadRichMenuImage($menuId, $imagePath) {
    if (!file_exists($imagePath)) {
        return false;
    }
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://api-data.line.me/v2/bot/richmenu/' . $menuId . '/content');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, file_get_contents($imagePath));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN,
        'Content-Type: image/png'
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return $httpCode == 200;
}

// ฟังก์ชันสำหรับตั้งค่า Default Rich Menu
function setDefaultRichMenu($menuId) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://api.line.me/v2/bot/user/all/richmenu/' . $menuId);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . LINE_CHANNEL_ACCESS_TOKEN
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return $httpCode == 200;
}

// ฟังก์ชันสำหรับสร้างรูปภาพ Rich Menu แบบ SVG
function createRichMenuSVG($type, $filename) {
    $colors = [
        'guest' => ['primary' => '#4A90E2', 'secondary' => '#7BB3F0', 'text' => '#FFFFFF'],
        'tenant' => ['primary' => '#50C878', 'secondary' => '#7ED495', 'text' => '#FFFFFF'],
        'admin' => ['primary' => '#FF6B6B', 'secondary' => '#FF8E8E', 'text' => '#FFFFFF']
    ];
    
    $menus = [
        'guest' => [
            ['text' => '🏠 ดูห้องว่าง', 'action' => 'rooms'],
            ['text' => '📞 ติดต่อสอบถาม', 'action' => 'contact'],
            ['text' => '📋 เงื่อนไขการเช่า', 'action' => 'terms'],
            ['text' => '📍 ที่ตั้ง', 'action' => 'location'],
            ['text' => '💰 ราคาห้อง', 'action' => 'pricing'],
            ['text' => '📸 รูปภาพห้อง', 'action' => 'gallery']
        ],
        'tenant' => [
            ['text' => '💳 ดูบิล', 'action' => 'bills'],
            ['text' => '💰 ชำระเงิน', 'action' => 'payment'],
            ['text' => '🔧 แจ้งปัญหา', 'action' => 'maintenance'],
            ['text' => '👤 ข้อมูลส่วนตัว', 'action' => 'profile'],
            ['text' => '📊 ประวัติการใช้', 'action' => 'history'],
            ['text' => '📞 ติดต่อเจ้าของ', 'action' => 'contact_owner']
        ],
        'admin' => [
            ['text' => '🏠 จัดการห้อง', 'action' => 'manage_rooms'],
            ['text' => '👥 จัดการผู้เช่า', 'action' => 'manage_tenants'],
            ['text' => '💰 จัดการเงิน', 'action' => 'manage_payments'],
            ['text' => '📊 รายงาน', 'action' => 'reports'],
            ['text' => '🔧 ซ่อมบำรุง', 'action' => 'maintenance_admin'],
            ['text' => '⚙️ ตั้งค่า', 'action' => 'settings']
        ]
    ];
    
    $color = $colors[$type];
    $menuItems = $menus[$type];
    
    $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $svg .= '<svg width="2500" height="1686" viewBox="0 0 2500 1686" xmlns="http://www.w3.org/2000/svg">' . "\n";
    
    // Background gradient
    $svg .= '<defs>' . "\n";
    $svg .= '<linearGradient id="bgGradient" x1="0%" y1="0%" x2="100%" y2="100%">' . "\n";
    $svg .= '<stop offset="0%" style="stop-color:' . $color['primary'] . ';stop-opacity:1" />' . "\n";
    $svg .= '<stop offset="100%" style="stop-color:' . $color['secondary'] . ';stop-opacity:1" />' . "\n";
    $svg .= '</linearGradient>' . "\n";
    $svg .= '</defs>' . "\n";
    
    // Background
    $svg .= '<rect width="2500" height="1686" fill="url(#bgGradient)"/>' . "\n";
    
    // Grid layout (2x3)
    $cellWidth = 2500 / 3;
    $cellHeight = 1686 / 2;
    
    for ($i = 0; $i < 6; $i++) {
        $row = floor($i / 3);
        $col = $i % 3;
        $x = $col * $cellWidth;
        $y = $row * $cellHeight;
        
        // Cell background with hover effect
        $svg .= '<rect x="' . $x . '" y="' . $y . '" width="' . $cellWidth . '" height="' . $cellHeight . '" ' .
                'fill="rgba(255,255,255,0.1)" stroke="rgba(255,255,255,0.3)" stroke-width="2"/>' . "\n";
        
        // Icon circle
        $centerX = $x + $cellWidth / 2;
        $centerY = $y + $cellHeight / 2 - 30;
        $svg .= '<circle cx="' . $centerX . '" cy="' . $centerY . '" r="40" ' .
                'fill="rgba(255,255,255,0.2)" stroke="' . $color['text'] . '" stroke-width="3"/>' . "\n";
        
        // Text
        if (isset($menuItems[$i])) {
            $text = $menuItems[$i]['text'];
            $svg .= '<text x="' . $centerX . '" y="' . ($centerY + 80) . '" ' .
                    'text-anchor="middle" fill="' . $color['text'] . '" ' .
                    'font-family="Arial, sans-serif" font-size="32" font-weight="bold">' . 
                    htmlspecialchars($text) . '</text>' . "\n";
        }
    }
    
    $svg .= '</svg>';
    
    // Save to file
    $filepath = 'assets/images/' . $filename;
    if (!is_dir('assets/images/')) {
        mkdir('assets/images/', 0755, true);
    }
    
    file_put_contents($filepath, $svg);
    return $filepath;
}

// Rich Menu Configurations
$richMenuConfigs = [
    'guest' => [
        'size' => ['width' => 2500, 'height' => 1686],
        'selected' => false,
        'name' => 'Guest Menu - ระบบหอพัก',
        'chatBarText' => 'เมนูสำหรับผู้เยี่ยมชม',
        'areas' => [
            ['bounds' => ['x' => 0, 'y' => 0, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=rooms']],
            ['bounds' => ['x' => 833, 'y' => 0, 'width' => 834, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=contact']],
            ['bounds' => ['x' => 1667, 'y' => 0, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=terms']],
            ['bounds' => ['x' => 0, 'y' => 843, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=location']],
            ['bounds' => ['x' => 833, 'y' => 843, 'width' => 834, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=pricing']],
            ['bounds' => ['x' => 1667, 'y' => 843, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=gallery']]
        ]
    ],
    'tenant' => [
        'size' => ['width' => 2500, 'height' => 1686],
        'selected' => false,
        'name' => 'Tenant Menu - ระบบหอพัก',
        'chatBarText' => 'เมนูสำหรับผู้เช่า',
        'areas' => [
            ['bounds' => ['x' => 0, 'y' => 0, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=bills']],
            ['bounds' => ['x' => 833, 'y' => 0, 'width' => 834, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=payment']],
            ['bounds' => ['x' => 1667, 'y' => 0, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=maintenance']],
            ['bounds' => ['x' => 0, 'y' => 843, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=profile']],
            ['bounds' => ['x' => 833, 'y' => 843, 'width' => 834, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=history']],
            ['bounds' => ['x' => 1667, 'y' => 843, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=contact_owner']]
        ]
    ],
    'admin' => [
        'size' => ['width' => 2500, 'height' => 1686],
        'selected' => false,
        'name' => 'Admin Menu - ระบบหอพัก',
        'chatBarText' => 'เมนูสำหรับผู้ดูแล',
        'areas' => [
            ['bounds' => ['x' => 0, 'y' => 0, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=manage_rooms']],
            ['bounds' => ['x' => 833, 'y' => 0, 'width' => 834, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=manage_tenants']],
            ['bounds' => ['x' => 1667, 'y' => 0, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=manage_payments']],
            ['bounds' => ['x' => 0, 'y' => 843, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=reports']],
            ['bounds' => ['x' => 833, 'y' => 843, 'width' => 834, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=maintenance_admin']],
            ['bounds' => ['x' => 1667, 'y' => 843, 'width' => 833, 'height' => 843], 'action' => ['type' => 'postback', 'data' => 'action=settings']]
        ]
    ]
];

// Process actions
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'clear_all':
            $menus = getAllRichMenus();
            if ($menus && isset($menus['richmenus'])) {
                $deletedCount = 0;
                foreach ($menus['richmenus'] as $menu) {
                    if (deleteRichMenu($menu['richMenuId'])) {
                        $deletedCount++;
                    }
                }
                $message = "ลบ Rich Menu เรียบร้อยแล้ว จำนวน {$deletedCount} เมนู";
            } else {
                $error = "ไม่สามารถดึงรายการ Rich Menu ได้";
            }
            break;
            
        case 'create_all':
            $createdMenus = [];
            
            foreach (['guest', 'tenant', 'admin'] as $type) {
                // สร้างรูปภาพ
                $imagePath = createRichMenuSVG($type, $type . '_rich_menu.svg');
                
                // สร้าง Rich Menu
                $menuResult = createRichMenu($richMenuConfigs[$type]);
                if ($menuResult && isset($menuResult['richMenuId'])) {
                    $menuId = $menuResult['richMenuId'];
                    
                    // อัพโหลดรูปภาพ (แปลง SVG เป็น PNG ก่อน)
                    $pngPath = str_replace('.svg', '.png', $imagePath);
                    
                    // ใช้ ImageMagick หรือ GD library แปลง SVG เป็น PNG
                    // สำหรับตัวอย่างนี้ จะใช้ SVG โดยตรง
                    if (uploadRichMenuImage($menuId, $imagePath)) {
                        $createdMenus[] = $type . ' (ID: ' . $menuId . ')';
                        
                        // ตั้งค่า default สำหรับ guest menu
                        if ($type === 'guest') {
                            setDefaultRichMenu($menuId);
                        }
                    }
                }
            }
            
            if (!empty($createdMenus)) {
                $message = "สร้าง Rich Menu เรียบร้อยแล้ว: " . implode(', ', $createdMenus);
            } else {
                $error = "ไม่สามารถสร้าง Rich Menu ได้";
            }
            break;
    }
}

// Get current menus
$currentMenus = getAllRichMenus();
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clear & Create Rich Menu - ระบบหอพัก</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .header {
            background: linear-gradient(135deg, #4A90E2, #50C878);
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .header h1 {
            font-size: 2.5em;
            margin-bottom: 10px;
        }
        
        .header p {
            font-size: 1.2em;
            opacity: 0.9;
        }
        
        .content {
            padding: 40px;
        }
        
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: bold;
        }
        
        .alert.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .action-section {
            background: #f8f9fa;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 30px;
        }
        
        .action-section h2 {
            color: #333;
            margin-bottom: 20px;
            font-size: 1.8em;
        }
        
        .btn {
            display: inline-block;
            padding: 15px 30px;
            border: none;
            border-radius: 8px;
            font-size: 1.1em;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.3s ease;
            margin: 10px;
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #FF6B6B, #FF8E8E);
            color: white;
        }
        
        .btn-success {
            background: linear-gradient(135deg, #50C878, #7ED495);
            color: white;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.2);
        }
        
        .menu-list {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .menu-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .menu-item:last-child {
            border-bottom: none;
        }
        
        .menu-info h4 {
            color: #333;
            margin-bottom: 5px;
        }
        
        .menu-info p {
            color: #666;
            font-size: 0.9em;
        }
        
        .preview-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 30px;
        }
        
        .preview-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .preview-card h3 {
            color: #333;
            margin-bottom: 15px;
        }
        
        .preview-image {
            width: 100%;
            max-width: 250px;
            height: auto;
            border-radius: 8px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.2);
        }
        
        .navigation {
            text-align: center;
            margin-top: 30px;
        }
        
        .nav-link {
            display: inline-block;
            margin: 0 10px;
            padding: 10px 20px;
            background: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: background 0.3s ease;
        }
        
        .nav-link:hover {
            background: #5a6268;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🎨 Rich Menu Manager</h1>
            <p>ล้างและสร้าง Rich Menu ใหม่สำหรับระบบหอพัก</p>
        </div>
        
        <div class="content">
            <?php if ($message): ?>
                <div class="alert success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <div class="action-section">
                <h2>🗑️ ล้าง Rich Menu เดิม</h2>
                <p>ลบ Rich Menu ทั้งหมดที่มีอยู่ในระบบ</p>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="clear_all">
                    <button type="submit" class="btn btn-danger" onclick="return confirm('คุณแน่ใจหรือไม่ที่จะลบ Rich Menu ทั้งหมด?')">
                        🗑️ ล้าง Rich Menu ทั้งหมด
                    </button>
                </form>
            </div>
            
            <div class="action-section">
                <h2>✨ สร้าง Rich Menu ใหม่</h2>
                <p>สร้าง Rich Menu สวยงามสำหรับระบบหอพัก (Guest, Tenant, Admin)</p>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="create_all">
                    <button type="submit" class="btn btn-success">
                        ✨ สร้าง Rich Menu ใหม่ทั้งหมด
                    </button>
                </form>
            </div>
            
            <div class="action-section">
                <h2>📋 Rich Menu ปัจจุบัน</h2>
                <div class="menu-list">
                    <?php if ($currentMenus && isset($currentMenus['richmenus']) && !empty($currentMenus['richmenus'])): ?>
                        <?php foreach ($currentMenus['richmenus'] as $menu): ?>
                            <div class="menu-item">
                                <div class="menu-info">
                                    <h4><?php echo htmlspecialchars($menu['name']); ?></h4>
                                    <p>ID: <?php echo htmlspecialchars($menu['richMenuId']); ?></p>
                                    <p>ขนาด: <?php echo $menu['size']['width']; ?>x<?php echo $menu['size']['height']; ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="menu-item">
                            <p style="color: #666; text-align: center; width: 100%;">ไม่มี Rich Menu ในระบบ</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="preview-section">
                <div class="preview-card">
                    <h3>🏠 Guest Menu</h3>
                    <p>เมนูสำหรับผู้เยี่ยมชม</p>
                    <?php if (file_exists('assets/images/guest_rich_menu.svg')): ?>
                        <img src="assets/images/guest_rich_menu.svg" alt="Guest Menu" class="preview-image">
                    <?php else: ?>
                        <div style="background: #f8f9fa; padding: 50px; border-radius: 8px; color: #666;">
                            ยังไม่ได้สร้างรูปภาพ
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="preview-card">
                    <h3>👤 Tenant Menu</h3>
                    <p>เมนูสำหรับผู้เช่า</p>
                    <?php if (file_exists('assets/images/tenant_rich_menu.svg')): ?>
                        <img src="assets/images/tenant_rich_menu.svg" alt="Tenant Menu" class="preview-image">
                    <?php else: ?>
                        <div style="background: #f8f9fa; padding: 50px; border-radius: 8px; color: #666;">
                            ยังไม่ได้สร้างรูปภาพ
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="preview-card">
                    <h3>⚙️ Admin Menu</h3>
                    <p>เมนูสำหรับผู้ดูแล</p>
                    <?php if (file_exists('assets/images/admin_rich_menu.svg')): ?>
                        <img src="assets/images/admin_rich_menu.svg" alt="Admin Menu" class="preview-image">
                    <?php else: ?>
                        <div style="background: #f8f9fa; padding: 50px; border-radius: 8px; color: #666;">
                            ยังไม่ได้สร้างรูปภาพ
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="navigation">
                <a href="admin/index.php" class="nav-link">🏠 กลับหน้าหลัก</a>
                <a href="line_manager.php" class="nav-link">📱 จัดการ LINE</a>
                <a href="create_rich_menu_images.php" class="nav-link">🎨 สร้างรูปภาพ</a>
            </div>
        </div>
    </div>
    
    <script>
        // Auto refresh preview images
        setInterval(function() {
            const images = document.querySelectorAll('.preview-image');
            images.forEach(img => {
                const src = img.src;
                img.src = src + '?t=' + new Date().getTime();
            });
        }, 5000);
    </script>
</body>
</html>