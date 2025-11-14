<?php
/**
 * Admin - ลบข้อมูลมิเตอร์
 * Meter Management - Delete Meter Reading
 */

define('SYSTEM_ACCESS', true);
require_once '../../includes/init.php';
require_once '../../includes/auth.php';

// ตรวจสอบสิทธิ์
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../../login.php');
    exit;
}

$db = Database::getInstance();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $id = (int)$_POST['id'];
    
    try {
        // ลบข้อมูลการอ่านมิเตอร์
        $result = $db->delete("DELETE FROM meter_readings WHERE id = ?", [$id]);
        
        if ($result) {
            header('Location: index.php?success=delete');
            exit;
        } else {
            header('Location: index.php?error=delete_failed');
            exit;
        }
    } catch (Exception $e) {
        header('Location: index.php?error=' . urlencode($e->getMessage()));
        exit;
    }
} else {
    header('Location: index.php?error=invalid_data');
    exit;
}
?>