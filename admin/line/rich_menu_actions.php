<?php
define('SYSTEM_ACCESS', true);
/**
 * Rich Menu Actions Handler
 * จัดการ AJAX requests สำหรับ Rich Menu
 */

session_start();
require_once '../../config/database.php';
require_once '../../line/rich_menu.php';

// ตรวจสอบการเข้าสู่ระบบ
require_once '../../includes/auth.php';
if (!isLoggedIn() || !isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง']);
    exit;
}

header('Content-Type: application/json');

try {
    $richMenuManager = new RichMenuManager();
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'delete':
            $richMenuId = $_POST['rich_menu_id'] ?? '';
            
            if (empty($richMenuId)) {
                throw new Exception('ไม่พบ Rich Menu ID');
            }
            
            // เพิ่ม debug log
            error_log("Attempting to delete Rich Menu ID: " . $richMenuId);
            
            $result = $richMenuManager->deleteRichMenu($richMenuId);
            
            // เพิ่ม debug log สำหรับผลลัพธ์
            error_log("Delete result: " . json_encode($result));
            
            // Debug: Log the complete result
            error_log('[DEBUG] Delete result: ' . json_encode($result));
            
            if ($result['success']) {
                $response = ['success' => true, 'message' => 'ลบ Rich Menu สำเร็จ'];
            } else {
                $errorMsg = 'ลบ Rich Menu ไม่สำเร็จ';
                if (!empty($result['http_code'])) {
                    $errorMsg .= ' (HTTP: ' . $result['http_code'] . ')';
                }
                if (!empty($result['response'])) {
                    $errorMsg .= ' - ' . $result['response'];
                }
                $response = ['success' => false, 'message' => $errorMsg];
            }
            
            // Debug: Log the response being sent
            error_log('[DEBUG] Sending response: ' . json_encode($response));
            
            // Set proper content type
            header('Content-Type: application/json');
            echo json_encode($response, JSON_UNESCAPED_UNICODE);
            break;
            
        case 'set_default':
            $richMenuId = $_POST['rich_menu_id'] ?? '';
            
            if (empty($richMenuId)) {
                throw new Exception('ไม่พบ Rich Menu ID');
            }
            
            $result = $richMenuManager->setDefaultRichMenu($richMenuId);
            
            if (is_array($result) && isset($result['success']) ? $result['success'] : $result) {
                echo json_encode(['success' => true, 'message' => 'ตั้งค่า Default Rich Menu สำเร็จ']);
            } else {
                echo json_encode(['success' => false, 'message' => 'ตั้งค่า Default Rich Menu ล้มเหลว']);
            }
            break;
            
        case 'link_user':
            $richMenuId = $_POST['rich_menu_id'] ?? '';
            $userId = $_POST['user_id'] ?? '';
            
            if (empty($richMenuId) || empty($userId)) {
                throw new Exception('ข้อมูลไม่ครบถ้วน');
            }
            
            $result = $richMenuManager->linkRichMenuToUser($userId, $richMenuId);
            
            if (is_array($result) && isset($result['success']) ? $result['success'] : $result) {
                echo json_encode(['success' => true, 'message' => 'เชื่อมต่อ Rich Menu กับผู้ใช้สำเร็จ']);
            } else {
                echo json_encode(['success' => false, 'message' => 'เชื่อมต่อ Rich Menu กับผู้ใช้ล้มเหลว']);
            }
            break;
            
        case 'unlink_user':
            $userId = $_POST['user_id'] ?? '';
            
            if (empty($userId)) {
                throw new Exception('ไม่พบ User ID');
            }
            
            $result = $richMenuManager->unlinkRichMenuFromUser($userId);
            
            if (is_array($result) && isset($result['success']) ? $result['success'] : $result) {
                echo json_encode(['success' => true, 'message' => 'ยกเลิกการเชื่อมต่อ Rich Menu สำเร็จ']);
            } else {
                echo json_encode(['success' => false, 'message' => 'ยกเลิกการเชื่อมต่อ Rich Menu ล้มเหลว']);
            }
            break;
            
        default:
            throw new Exception('Action ไม่ถูกต้อง');
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>