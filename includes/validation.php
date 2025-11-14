<?php
/**
 * ไฟล์ตรวจสอบความถูกต้องของข้อมูล
 * Data Validation Functions
 */

// ป้องกันการเข้าถึงไฟล์โดยตรง
if (!defined('SYSTEM_ACCESS')) {
    die('Direct access not allowed');
}

/**
 * คลาสสำหรับตรวจสอบความถูกต้องของข้อมูล
 */
class Validator {
    private $errors = [];
    private $data = [];
    
    public function __construct($data = []) {
        $this->data = $data;
    }
    
    /**
     * ตรวจสอบว่าฟิลด์ไม่ว่าง
     */
    public function required($field, $message = null) {
        $message = $message ?: "กรุณากรอก{$field}";
        
        if (!isset($this->data[$field]) || empty(trim($this->data[$field]))) {
            $this->errors[$field] = $message;
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบความยาวขั้นต่ำ
     */
    public function minLength($field, $length, $message = null) {
        $message = $message ?: "{$field} ต้องมีอย่างน้อย {$length} ตัวอักษร";
        
        if (isset($this->data[$field]) && strlen($this->data[$field]) < $length) {
            $this->errors[$field] = $message;
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบความยาวสูงสุด
     */
    public function maxLength($field, $length, $message = null) {
        $message = $message ?: "{$field} ต้องไม่เกิน {$length} ตัวอักษร";
        
        if (isset($this->data[$field]) && strlen($this->data[$field]) > $length) {
            $this->errors[$field] = $message;
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบรูปแบบอีเมล
     */
    public function email($field, $message = null) {
        $message = $message ?: "รูปแบบอีเมลไม่ถูกต้อง";
        
        if (isset($this->data[$field]) && !filter_var($this->data[$field], FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field] = $message;
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบรูปแบบเบอร์โทรศัพท์
     */
    public function phone($field, $message = null) {
        $message = $message ?: "รูปแบบเบอร์โทรศัพท์ไม่ถูกต้อง";
        
        if (isset($this->data[$field])) {
            $phone = preg_replace('/[^0-9]/', '', $this->data[$field]);
            if (!preg_match('/^[0-9]{9,10}$/', $phone)) {
                $this->errors[$field] = $message;
            }
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบตัวเลข
     */
    public function numeric($field, $message = null) {
        $message = $message ?: "{$field} ต้องเป็นตัวเลข";
        
        if (isset($this->data[$field]) && !is_numeric($this->data[$field])) {
            $this->errors[$field] = $message;
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบจำนวนเงิน
     */
    public function money($field, $message = null) {
        $message = $message ?: "{$field} ต้องเป็นจำนวนเงินที่ถูกต้อง";
        
        if (isset($this->data[$field])) {
            $value = floatval($this->data[$field]);
            if ($value < 0) {
                $this->errors[$field] = $message;
            }
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบค่าขั้นต่ำ
     */
    public function min($field, $min, $message = null) {
        $message = $message ?: "{$field} ต้องมีค่าอย่างน้อย {$min}";
        
        if (isset($this->data[$field]) && floatval($this->data[$field]) < $min) {
            $this->errors[$field] = $message;
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบค่าสูงสุด
     */
    public function max($field, $max, $message = null) {
        $message = $message ?: "{$field} ต้องมีค่าไม่เกิน {$max}";
        
        if (isset($this->data[$field]) && floatval($this->data[$field]) > $max) {
            $this->errors[$field] = $message;
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบรูปแบบวันที่
     */
    public function date($field, $format = 'Y-m-d', $message = null) {
        $message = $message ?: "รูปแบบวันที่ไม่ถูกต้อง";
        
        if (isset($this->data[$field])) {
            $date = DateTime::createFromFormat($format, $this->data[$field]);
            if (!$date || $date->format($format) !== $this->data[$field]) {
                $this->errors[$field] = $message;
            }
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบว่าค่าอยู่ในรายการที่กำหนด
     */
    public function in($field, $values, $message = null) {
        $message = $message ?: "{$field} มีค่าไม่ถูกต้อง";
        
        if (isset($this->data[$field]) && !in_array($this->data[$field], $values)) {
            $this->errors[$field] = $message;
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบรูปแบบด้วย Regular Expression
     */
    public function pattern($field, $pattern, $message = null) {
        $message = $message ?: "{$field} มีรูปแบบไม่ถูกต้อง";
        
        if (isset($this->data[$field]) && !preg_match($pattern, $this->data[$field])) {
            $this->errors[$field] = $message;
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบว่าค่าตรงกัน
     */
    public function match($field, $matchField, $message = null) {
        $message = $message ?: "{$field} ไม่ตรงกัน";
        
        if (isset($this->data[$field]) && isset($this->data[$matchField])) {
            if ($this->data[$field] !== $this->data[$matchField]) {
                $this->errors[$field] = $message;
            }
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบความเป็นเอกลักษณ์ในฐานข้อมูล
     */
    public function unique($field, $table, $column = null, $excludeId = null, $message = null) {
        $column = $column ?: $field;
        $message = $message ?: "{$field} นี้มีอยู่ในระบบแล้ว";
        
        if (isset($this->data[$field])) {
            try {
                $db = Database::getInstance();
                $sql = "SELECT COUNT(*) as count FROM {$table} WHERE {$column} = ?";
                $params = [$this->data[$field]];
                
                if ($excludeId) {
                    $sql .= " AND id != ?";
                    $params[] = $excludeId;
                }
                
                $result = $db->selectOne($sql, $params);
                
                if ($result && $result['count'] > 0) {
                    $this->errors[$field] = $message;
                }
            } catch (Exception $e) {
                logMessage("Unique validation error: " . $e->getMessage(), 'ERROR');
            }
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบว่ามีข้อมูลในฐานข้อมูล
     */
    public function exists($field, $table, $column = null, $message = null) {
        $column = $column ?: $field;
        $message = $message ?: "{$field} ไม่พบในระบบ";
        
        if (isset($this->data[$field])) {
            try {
                $db = Database::getInstance();
                $sql = "SELECT COUNT(*) as count FROM {$table} WHERE {$column} = ?";
                $result = $db->selectOne($sql, [$this->data[$field]]);
                
                if (!$result || $result['count'] == 0) {
                    $this->errors[$field] = $message;
                }
            } catch (Exception $e) {
                logMessage("Exists validation error: " . $e->getMessage(), 'ERROR');
            }
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบไฟล์อัพโหลด
     */
    public function file($field, $allowedTypes = [], $maxSize = null, $message = null) {
        $maxSize = $maxSize ?: UPLOAD_MAX_SIZE;
        $allowedTypes = $allowedTypes ?: ALLOWED_IMAGE_TYPES;
        
        if (isset($_FILES[$field]) && $_FILES[$field]['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES[$field];
            
            // ตรวจสอบข้อผิดพลาดในการอัพโหลด
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $this->errors[$field] = $message ?: "เกิดข้อผิดพลาดในการอัพโหลดไฟล์";
                return $this;
            }
            
            // ตรวจสอบขนาดไฟล์
            if ($file['size'] > $maxSize) {
                $this->errors[$field] = "ไฟล์มีขนาดใหญ่เกินไป (สูงสุด " . formatFileSize($maxSize) . ")";
                return $this;
            }
            
            // ตรวจสอบประเภทไฟล์
            $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($fileExtension, $allowedTypes)) {
                $this->errors[$field] = "ประเภทไฟล์ไม่ได้รับอนุญาต (อนุญาต: " . implode(', ', $allowedTypes) . ")";
                return $this;
            }
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบรหัสผ่าน
     */
    public function password($field, $message = null) {
        $message = $message ?: "รหัสผ่านต้องมีอย่างน้อย " . PASSWORD_MIN_LENGTH . " ตัวอักษร";
        
        if (isset($this->data[$field])) {
            if (strlen($this->data[$field]) < PASSWORD_MIN_LENGTH) {
                $this->errors[$field] = $message;
            }
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบรหัสผ่านที่แข็งแรง
     */
    public function strongPassword($field, $message = null) {
        $message = $message ?: "รหัสผ่านต้องมีตัวอักษรพิมพ์เล็ก พิมพ์ใหญ่ ตัวเลข และอักขระพิเศษ";
        
        if (isset($this->data[$field])) {
            $password = $this->data[$field];
            
            if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/', $password)) {
                $this->errors[$field] = $message;
            }
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบเลขบัตรประชาชน
     */
    public function idCard($field, $message = null) {
        $message = $message ?: "เลขบัตรประชาชนไม่ถูกต้อง";
        
        if (isset($this->data[$field])) {
            $id = preg_replace('/[^0-9]/', '', $this->data[$field]);
            
            if (strlen($id) !== 13) {
                $this->errors[$field] = $message;
                return $this;
            }
            
            // ตรวจสอบ checksum
            $sum = 0;
            for ($i = 0; $i < 12; $i++) {
                $sum += intval($id[$i]) * (13 - $i);
            }
            
            $checkDigit = (11 - ($sum % 11)) % 10;
            
            if ($checkDigit != intval($id[12])) {
                $this->errors[$field] = $message;
            }
        }
        
        return $this;
    }
    
    /**
     * ตรวจสอบ CSRF Token
     */
    public function csrfToken($field = 'csrf_token', $message = null) {
        $message = $message ?: "Token ไม่ถูกต้อง";
        
        if (!isset($this->data[$field]) || !validateCSRFToken($this->data[$field])) {
            $this->errors[$field] = $message;
        }
        
        return $this;
    }
    
    /**
     * เพิ่มข้อผิดพลาดแบบกำหนดเอง
     */
    public function addError($field, $message) {
        $this->errors[$field] = $message;
        return $this;
    }
    
    /**
     * ตรวจสอบว่ามีข้อผิดพลาดหรือไม่
     */
    public function hasErrors() {
        return !empty($this->errors);
    }
    
    /**
     * รับข้อผิดพลาดทั้งหมด
     */
    public function getErrors() {
        return $this->errors;
    }
    
    /**
     * รับข้อผิดพลาดของฟิลด์เฉพาะ
     */
    public function getError($field) {
        return $this->errors[$field] ?? null;
    }
    
    /**
     * รับข้อผิดพลาดแรก
     */
    public function getFirstError() {
        return !empty($this->errors) ? reset($this->errors) : null;
    }
    
    /**
     * ล้างข้อผิดพลาด
     */
    public function clearErrors() {
        $this->errors = [];
        return $this;
    }
}

/**
 * ฟังก์ชันช่วยสำหรับแปลงขนาดไฟล์
 */
function formatFileSize($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    
    $bytes /= (1 << (10 * $pow));
    
    return round($bytes, 2) . ' ' . $units[$pow];
}

/**
 * ฟังก์ชันตรวจสอบข้อมูลแบบง่าย
 */
function validate($data, $rules) {
    $validator = new Validator($data);
    
    foreach ($rules as $field => $fieldRules) {
        foreach ($fieldRules as $rule => $params) {
            if (is_numeric($rule)) {
                // กรณีที่ไม่มี parameter
                $validator->$params($field);
            } else {
                // กรณีที่มี parameter
                if (is_array($params)) {
                    $validator->$rule($field, ...$params);
                } else {
                    $validator->$rule($field, $params);
                }
            }
        }
    }
    
    return $validator;
}

?>