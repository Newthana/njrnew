<?php
/**
 * API - ดึงข้อมูลการอ่านมิเตอร์ครั้งก่อน
 * Get Previous Meter Reading API
 */

define('SYSTEM_ACCESS', true);
require_once '../../includes/init.php';
require_once '../../includes/auth.php';

// ตรวจสอบสิทธิ์
if (!isLoggedIn() || !isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// ตรวจสอบ HTTP Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Set content type
header('Content-Type: application/json');

try {
    $db = Database::getInstance();
    
    $room_id = intval($_POST['room_id'] ?? 0);
    $meter_type = $_POST['meter_type'] ?? '';
    
    // Validation
    if ($room_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid room ID']);
        exit;
    }
    
    if (!in_array($meter_type, ['electric', 'water'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid meter type']);
        exit;
    }
    
    // ดึงข้อมูลการอ่านครั้งล่าสุด
    $previous_reading = $db->selectOne(
        "SELECT current_reading, reading_date, rate_per_unit
         FROM meter_readings 
         WHERE room_id = ? AND meter_type = ? 
         ORDER BY reading_date DESC, id DESC 
         LIMIT 1",
        [$room_id, $meter_type]
    );
    
    if ($previous_reading) {
        // Format date for display
        $reading_date = new DateTime($previous_reading['reading_date']);
        $previous_reading['reading_date'] = $reading_date->format('d/m/Y');
        
        echo json_encode([
            'success' => true,
            'reading' => $previous_reading
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'reading' => null,
            'message' => 'No previous reading found'
        ]);
    }
    
} catch (Exception $e) {
    error_log('Get Previous Reading Error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error occurred'
    ]);
}
?>