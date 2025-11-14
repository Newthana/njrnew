<?php
session_start();

// ลบ remember token ถ้ามี
if (isset($_COOKIE['remember_token'])) {
    setcookie('remember_token', '', time() - 3600, '/', '', false, true);
}

// ทำลาย session
session_destroy();

// เปลี่ยนเส้นทางไปหน้า login
header('Location: login.php?message=logout_success');
exit;
?>