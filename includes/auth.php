<?php
/**
 * ไฟล์จัดการการยืนยันตัวตนและสิทธิ์การเข้าถึง
 * Authentication and Authorization Management
 */

// ป้องกันการเข้าถึงไฟล์โดยตรง
if (!defined('SYSTEM_ACCESS')) {
    die('Direct access not allowed');
}

/**
 * ตรวจสอบว่าผู้ใช้ล็อกอินแล้วหรือไม่
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * ตรวจสอบว่าผู้ใช้เป็น Admin หรือไม่
 */
function isAdmin() {
    return isLoggedIn() && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

/**
 * ตรวจสอบว่าผู้ใช้เป็น Owner หรือไม่
 */
function isOwner() {
    return isLoggedIn() && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'owner';
}

/**
 * ตรวจสอบว่าผู้ใช้เป็น Staff หรือไม่
 */
function isStaff() {
    return isLoggedIn() && isset($_SESSION['user_role']) && in_array($_SESSION['user_role'], ['admin', 'owner', 'staff']);
}

/**
 * รับข้อมูลผู้ใช้ปัจจุบัน
 */
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    return [
        'id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? '',
        'full_name' => $_SESSION['full_name'] ?? '',
        'email' => $_SESSION['email'] ?? '',
        'role' => $_SESSION['user_role'] ?? '',
        'last_login' => $_SESSION['last_login'] ?? ''
    ];
}

/**
 * ล็อกอินผู้ใช้
 */
function loginUser($username, $password, $remember = false) {
    try {
        $db = Database::getInstance();
        
        // ตรวจสอบจำนวนครั้งที่พยายามล็อกอินผิด
        if (isLoginLocked($username)) {
            return [
                'success' => false,
                'message' => 'บัญชีถูกล็อก กรุณารอ ' . (LOGIN_LOCKOUT_TIME / 60) . ' นาที'
            ];
        }
        
        // ค้นหาผู้ใช้
        $sql = "SELECT * FROM users WHERE username = ? AND status = 'active'";
        $user = $db->selectOne($sql, [$username]);
        
        if (!$user) {
            recordFailedLogin($username);
            return [
                'success' => false,
                'message' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง'
            ];
        }
        
        // ตรวจสอบรหัสผ่าน
        if (!password_verify($password, $user['password'])) {
            recordFailedLogin($username);
            return [
                'success' => false,
                'message' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง'
            ];
        }
        
        // ล็อกอินสำเร็จ
        clearFailedLogins($username);
        
        // สร้าง session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['last_login'] = date('Y-m-d H:i:s');
        
        // อัพเดทเวลาล็อกอินล่าสุด
        $updateSql = "UPDATE users SET last_login = NOW(), login_count = login_count + 1 WHERE id = ?";
        $db->update($updateSql, [$user['id']]);
        
        // จัดการ Remember Me
        if ($remember) {
            $token = generateRememberToken();
            setcookie('remember_token', $token, time() + (86400 * 30), '/', '', true, true); // 30 วัน
            
            // บันทึก token ในฐานข้อมูล
            $tokenSql = "UPDATE users SET remember_token = ? WHERE id = ?";
            $db->update($tokenSql, [hash('sha256', $token), $user['id']]);
        }
        
        // บันทึก log
        logMessage("User login: {$username} (ID: {$user['id']})", 'INFO');
        
        return [
            'success' => true,
            'message' => 'เข้าสู่ระบบสำเร็จ',
            'user' => getCurrentUser()
        ];
        
    } catch (Exception $e) {
        logMessage("Login error: " . $e->getMessage(), 'ERROR');
        return [
            'success' => false,
            'message' => 'เกิดข้อผิดพลาดในระบบ'
        ];
    }
}

/**
 * ออกจากระบบ
 */
function logoutUser() {
    $user = getCurrentUser();
    
    // ลบ remember token
    if (isset($_COOKIE['remember_token'])) {
        setcookie('remember_token', '', time() - 3600, '/', '', true, true);
        
        if ($user) {
            $db = Database::getInstance();
            $db->update('users', ['remember_token' => null], ['id' => $user['id']]);
        }
    }
    
    // บันทึก log
    if ($user) {
        logMessage("User logout: {$user['username']} (ID: {$user['id']})", 'INFO');
    }
    
    // ลบ session
    session_unset();
    session_destroy();
    
    // เริ่ม session ใหม่
    session_start();
}

/**
 * ตรวจสอบ Remember Me Token
 */
function checkRememberToken() {
    if (!isset($_COOKIE['remember_token']) || isLoggedIn()) {
        return false;
    }
    
    try {
        $token = $_COOKIE['remember_token'];
        $hashedToken = hash('sha256', $token);
        
        $db = Database::getInstance();
        $sql = "SELECT * FROM users WHERE remember_token = ? AND status = 'active'";
        $user = $db->selectOne($sql, [$hashedToken]);
        
        if ($user) {
            // สร้าง session อัตโนมัติ
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['last_login'] = date('Y-m-d H:i:s');
            
            logMessage("Auto login via remember token: {$user['username']}", 'INFO');
            return true;
        }
    } catch (Exception $e) {
        logMessage("Remember token error: " . $e->getMessage(), 'ERROR');
    }
    
    return false;
}

/**
 * สร้าง Remember Token
 */
function generateRememberToken() {
    return bin2hex(random_bytes(32));
}

/**
 * ตรวจสอบว่าบัญชีถูกล็อกหรือไม่
 */
function isLoginLocked($username) {
    if (!isset($_SESSION['failed_logins'][$username])) {
        return false;
    }
    
    $failedData = $_SESSION['failed_logins'][$username];
    
    if ($failedData['count'] >= MAX_LOGIN_ATTEMPTS) {
        $timeDiff = time() - $failedData['last_attempt'];
        return $timeDiff < LOGIN_LOCKOUT_TIME;
    }
    
    return false;
}

/**
 * บันทึกการล็อกอินผิด
 */
function recordFailedLogin($username) {
    if (!isset($_SESSION['failed_logins'])) {
        $_SESSION['failed_logins'] = [];
    }
    
    if (!isset($_SESSION['failed_logins'][$username])) {
        $_SESSION['failed_logins'][$username] = [
            'count' => 0,
            'last_attempt' => 0
        ];
    }
    
    $_SESSION['failed_logins'][$username]['count']++;
    $_SESSION['failed_logins'][$username]['last_attempt'] = time();
    
    logMessage("Failed login attempt: {$username} (Attempt: {$_SESSION['failed_logins'][$username]['count']})", 'WARNING');
}

/**
 * ล้างข้อมูลการล็อกอินผิด
 */
function clearFailedLogins($username) {
    if (isset($_SESSION['failed_logins'][$username])) {
        unset($_SESSION['failed_logins'][$username]);
    }
}

/**
 * เปลี่ยนรหัสผ่าน
 */
function changePassword($userId, $currentPassword, $newPassword) {
    try {
        $db = Database::getInstance();
        
        // ตรวจสอบรหัสผ่านปัจจุบัน
        $user = $db->selectOne("SELECT password FROM users WHERE id = ?", [$userId]);
        
        if (!$user || !password_verify($currentPassword, $user['password'])) {
            return [
                'success' => false,
                'message' => 'รหัสผ่านปัจจุบันไม่ถูกต้อง'
            ];
        }
        
        // ตรวจสอบความแข็งแรงของรหัสผ่านใหม่
        if (strlen($newPassword) < PASSWORD_MIN_LENGTH) {
            return [
                'success' => false,
                'message' => 'รหัสผ่านต้องมีอย่างน้อย ' . PASSWORD_MIN_LENGTH . ' ตัวอักษร'
            ];
        }
        
        // อัพเดทรหัสผ่าน
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $result = $db->update(
            "UPDATE users SET password = ?, password_changed_at = NOW() WHERE id = ?",
            [$hashedPassword, $userId]
        );
        
        if ($result) {
            logMessage("Password changed for user ID: {$userId}", 'INFO');
            return [
                'success' => true,
                'message' => 'เปลี่ยนรหัสผ่านสำเร็จ'
            ];
        }
        
        return [
            'success' => false,
            'message' => 'ไม่สามารถเปลี่ยนรหัสผ่านได้'
        ];
        
    } catch (Exception $e) {
        logMessage("Change password error: " . $e->getMessage(), 'ERROR');
        return [
            'success' => false,
            'message' => 'เกิดข้อผิดพลาดในระบบ'
        ];
    }
}

/**
 * ตรวจสอบสิทธิ์การเข้าถึงข้อมูลผู้เช่า
 */
function canAccessTenant($tenantId) {
    if (!isLoggedIn()) {
        return false;
    }
    
    // Admin และ Owner สามารถเข้าถึงได้ทั้งหมด
    if (isAdmin() || isOwner()) {
        return true;
    }
    
    // Staff ตรวจสอบสิทธิ์เพิ่มเติม (ถ้ามี)
    if (isStaff()) {
        return true;
    }
    
    return false;
}

/**
 * ตรวจสอบ Remember Token เมื่อโหลดหน้า
 */
if (!isLoggedIn()) {
    checkRememberToken();
}

?>