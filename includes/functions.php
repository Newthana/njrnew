<?php
/**
 * ไฟล์ฟังก์ชันทั่วไปสำหรับระบบจัดการหอพัก
 * General Functions for Dormitory Management System
 */

// ป้องกันการเข้าถึงไฟล์โดยตรง
if (!defined('SYSTEM_ACCESS')) {
    die('Direct access not allowed');
}

/**
 * ฟังก์ชันแปลงวันที่เป็นภาษาไทย
 */
function formatThaiDate($date, $format = 'full') {
    if (empty($date) || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return '-';
    }
    
    $timestamp = is_numeric($date) ? $date : strtotime($date);
    
    $thaiMonths = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม'
    ];
    
    $thaiDays = [
        'Sunday' => 'อาทิตย์', 'Monday' => 'จันทร์', 'Tuesday' => 'อังคาร',
        'Wednesday' => 'พุธ', 'Thursday' => 'พฤหัสบดี', 'Friday' => 'ศุกร์', 'Saturday' => 'เสาร์'
    ];
    
    $day = date('j', $timestamp);
    $month = $thaiMonths[(int)date('n', $timestamp)];
    $year = date('Y', $timestamp) + 543;
    $dayName = $thaiDays[date('l', $timestamp)];
    
    switch ($format) {
        case 'short':
            return "{$day} {$month} {$year}";
        case 'full':
            return "วัน{$dayName}ที่ {$day} {$month} พ.ศ. {$year}";
        case 'datetime':
            $time = date('H:i', $timestamp);
            return "{$day} {$month} {$year} เวลา {$time} น.";
        default:
            return "{$day} {$month} {$year}";
    }
}

/**
 * ฟังก์ชันแปลงตัวเลขเป็นภาษาไทย
 */
function formatThaiNumber($number) {
    return number_format($number, 2, '.', ',');
}

/**
 * ฟังก์ชันแปลงเงินเป็นข้อความ
 */
function formatMoney($amount, $currency = 'บาท') {
    return number_format($amount, 2) . ' ' . $currency;
}

/**
 * ฟังก์ชันสร้าง UUID
 */
function generateUUID() {
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}

/**
 * ฟังก์ชันสร้างรหัสอ้างอิง
 */
function generateReferenceCode($prefix = '', $length = 8) {
    $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $code = '';
    
    for ($i = 0; $i < $length; $i++) {
        $code .= $characters[rand(0, strlen($characters) - 1)];
    }
    
    return $prefix . $code;
}

/**
 * ฟังก์ชันตรวจสอบอีเมล
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * ฟังก์ชันตรวจสอบเบอร์โทรศัพท์
 */
function isValidPhone($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    return preg_match('/^[0-9]{9,10}$/', $phone);
}

/**
 * ฟังก์ชันจัดรูปแบบเบอร์โทรศัพท์
 */
function formatPhone($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    if (strlen($phone) === 10) {
        return substr($phone, 0, 3) . '-' . substr($phone, 3, 3) . '-' . substr($phone, 6);
    } elseif (strlen($phone) === 9) {
        return substr($phone, 0, 2) . '-' . substr($phone, 2, 3) . '-' . substr($phone, 5);
    }
    
    return $phone;
}

/**
 * ฟังก์ชันคำนวณอายุ
 */
function calculateAge($birthdate) {
    $birth = new DateTime($birthdate);
    $today = new DateTime();
    $age = $today->diff($birth);
    return $age->y;
}

/**
 * ฟังก์ชันสร้างรหัสผ่านแบบสุ่ม
 */
function generateRandomPassword($length = 8) {
    $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
    $password = '';
    
    for ($i = 0; $i < $length; $i++) {
        $password .= $characters[rand(0, strlen($characters) - 1)];
    }
    
    return $password;
}

/**
 * ฟังก์ชันอัพโหลดไฟล์
 */
function uploadFile($file, $targetDir, $allowedTypes = [], $maxSize = null) {
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
        return ['success' => false, 'message' => 'ไม่พบไฟล์ที่อัพโหลด'];
    }
    
    $maxSize = $maxSize ?: UPLOAD_MAX_SIZE;
    $allowedTypes = $allowedTypes ?: ALLOWED_IMAGE_TYPES;
    
    // ตรวจสอบขนาดไฟล์
    if ($file['size'] > $maxSize) {
        return ['success' => false, 'message' => 'ไฟล์มีขนาดใหญ่เกินไป'];
    }
    
    // ตรวจสอบประเภทไฟล์
    $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($fileExtension, $allowedTypes)) {
        return ['success' => false, 'message' => 'ประเภทไฟล์ไม่ได้รับอนุญาต'];
    }
    
    // สร้างชื่อไฟล์ใหม่
    $fileName = uniqid() . '.' . $fileExtension;
    $targetPath = $targetDir . $fileName;
    
    // สร้างโฟลเดอร์ถ้าไม่มี
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    
    // อัพโหลดไฟล์
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return [
            'success' => true,
            'message' => 'อัพโหลดไฟล์สำเร็จ',
            'filename' => $fileName,
            'path' => $targetPath
        ];
    }
    
    return ['success' => false, 'message' => 'ไม่สามารถอัพโหลดไฟล์ได้'];
}

/**
 * ฟังก์ชันลบไฟล์
 */
function deleteFile($filePath) {
    if (file_exists($filePath)) {
        return unlink($filePath);
    }
    return false;
}

/**
 * ฟังก์ชันสร้าง Pagination
 */
function createPagination($currentPage, $totalPages, $baseUrl, $params = []) {
    $pagination = '';
    $range = 2; // จำนวนหน้าที่แสดงรอบๆ หน้าปัจจุบัน
    
    if ($totalPages <= 1) {
        return $pagination;
    }
    
    $queryString = '';
    if (!empty($params)) {
        $queryString = '&' . http_build_query($params);
    }
    
    $pagination .= '<nav aria-label="Page navigation"><ul class="pagination">';
    
    // ปุ่มก่อนหน้า
    if ($currentPage > 1) {
        $prevPage = $currentPage - 1;
        $pagination .= '<li class="page-item"><a class="page-link" href="' . $baseUrl . '?page=' . $prevPage . $queryString . '">ก่อนหน้า</a></li>';
    }
    
    // หน้าแรก
    if ($currentPage > $range + 1) {
        $pagination .= '<li class="page-item"><a class="page-link" href="' . $baseUrl . '?page=1' . $queryString . '">1</a></li>';
        if ($currentPage > $range + 2) {
            $pagination .= '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
    }
    
    // หน้ารอบๆ หน้าปัจจุบัน
    for ($i = max(1, $currentPage - $range); $i <= min($totalPages, $currentPage + $range); $i++) {
        $active = ($i === $currentPage) ? ' active' : '';
        $pagination .= '<li class="page-item' . $active . '"><a class="page-link" href="' . $baseUrl . '?page=' . $i . $queryString . '">' . $i . '</a></li>';
    }
    
    // หน้าสุดท้าย
    if ($currentPage < $totalPages - $range) {
        if ($currentPage < $totalPages - $range - 1) {
            $pagination .= '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
        $pagination .= '<li class="page-item"><a class="page-link" href="' . $baseUrl . '?page=' . $totalPages . $queryString . '">' . $totalPages . '</a></li>';
    }
    
    // ปุ่มถัดไป
    if ($currentPage < $totalPages) {
        $nextPage = $currentPage + 1;
        $pagination .= '<li class="page-item"><a class="page-link" href="' . $baseUrl . '?page=' . $nextPage . $queryString . '">ถัดไป</a></li>';
    }
    
    $pagination .= '</ul></nav>';
    
    return $pagination;
}

/**
 * ฟังก์ชันแปลงสถานะเป็นข้อความภาษาไทย
 */
function getStatusText($status, $type = 'general') {
    $statusTexts = [
        'general' => [
            'active' => 'ใช้งาน',
            'inactive' => 'ไม่ใช้งาน',
            'pending' => 'รอดำเนินการ',
            'approved' => 'อนุมัติ',
            'rejected' => 'ปฏิเสธ'
        ],
        'room' => [
            'available' => 'ว่าง',
            'occupied' => 'มีผู้เช่า',
            'maintenance' => 'ซ่อมแซม',
            'reserved' => 'จอง'
        ],
        'bill' => [
            'unpaid' => 'ยังไม่ชำระ',
            'paid' => 'ชำระแล้ว',
            'overdue' => 'เกินกำหนด',
            'partial' => 'ชำระบางส่วน'
        ],
        'maintenance' => [
            'pending' => 'รอดำเนินการ',
            'in_progress' => 'กำลังดำเนินการ',
            'completed' => 'เสร็จสิ้น',
            'cancelled' => 'ยกเลิก'
        ]
    ];
    
    return $statusTexts[$type][$status] ?? $status;
}

/**
 * ฟังก์ชันแปลงสถานะเป็นสี Bootstrap
 */
function getStatusColor($status, $type = 'general') {
    $statusColors = [
        'general' => [
            'active' => 'success',
            'inactive' => 'secondary',
            'pending' => 'warning',
            'approved' => 'success',
            'rejected' => 'danger'
        ],
        'room' => [
            'available' => 'success',
            'occupied' => 'primary',
            'maintenance' => 'warning',
            'reserved' => 'info'
        ],
        'bill' => [
            'unpaid' => 'warning',
            'paid' => 'success',
            'overdue' => 'danger',
            'partial' => 'info'
        ],
        'maintenance' => [
            'pending' => 'warning',
            'in_progress' => 'info',
            'completed' => 'success',
            'cancelled' => 'secondary'
        ]
    ];
    
    return $statusColors[$type][$status] ?? 'secondary';
}

/**
 * ฟังก์ชันคำนวณค่าใช้จ่ายรายเดือน
 */
function calculateMonthlyBill($roomRent, $waterUnits, $electricUnits, $waterRate = null, $electricRate = null) {
    $waterRate = $waterRate ?: WATER_RATE_PER_UNIT;
    $electricRate = $electricRate ?: ELECTRIC_RATE_PER_UNIT;
    
    $waterCost = $waterUnits * $waterRate;
    $electricCost = $electricUnits * $electricRate;
    $totalAmount = $roomRent + $waterCost + $electricCost;
    
    return [
        'room_rent' => $roomRent,
        'water_cost' => $waterCost,
        'electric_cost' => $electricCost,
        'total_amount' => $totalAmount,
        'water_units' => $waterUnits,
        'electric_units' => $electricUnits
    ];
}

/**
 * ฟังก์ชันส่งอีเมล (ต้องติดตั้ง PHPMailer)
 */
function sendEmail($to, $subject, $body, $isHTML = true) {
    // ใช้ mail() function พื้นฐาน หรือ PHPMailer
    $headers = "From: " . SYSTEM_NAME . " <noreply@yourdomain.com>\r\n";
    $headers .= "Reply-To: noreply@yourdomain.com\r\n";
    
    if ($isHTML) {
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    } else {
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    }
    
    return mail($to, $subject, $body, $headers);
}

/**
 * ฟังก์ชันตรวจสอบว่าเป็นวันหยุดหรือไม่
 */
function isHoliday($date) {
    $holidays = [
        '01-01', // วันขึ้นปีใหม่
        '02-26', // วันมาฆบูชา (ปรับตามปี)
        '04-06', // วันจักรี
        '04-13', // วันสงกรานต์
        '05-01', // วันแรงงาน
        '05-04', // วันฉัตรมงคล
        '07-28', // วันเฉลิมพระชนมพรรษา
        '08-12', // วันแม่
        '10-13', // วันคล้ายวันสวรรคต
        '10-23', // วันปิยมหาราช
        '12-05', // วันพ่อ
        '12-10', // วันรัฐธรรมนูญ
        '12-31'  // วันสิ้นปี
    ];
    
    $checkDate = date('m-d', strtotime($date));
    return in_array($checkDate, $holidays);
}

?>