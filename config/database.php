<?php
/**
 * คลาสจัดการฐานข้อมูลสำหรับระบบจัดการหอพัก
 * Database Management Class for Dormitory Management System
 */

// ป้องกันการเข้าถึงไฟล์โดยตรง
if (!defined('SYSTEM_ACCESS')) {
    die('Direct access not allowed');
}

// โหลดการตั้งค่าฐานข้อมูล
require_once __DIR__ . '/config.php';

class Database {
    private static $instance = null;
    private $connection;
    private $host;
    private $port;
    private $dbname;
    private $username;
    private $password;
    private $charset;
    
    private function __construct() {
        $this->host = DB_HOST;
        $this->port = defined('DB_PORT') ? DB_PORT : 3306;
        $this->dbname = DB_NAME;
        $this->username = DB_USER;
        $this->password = DB_PASS;
        $this->charset = DB_CHARSET;
        
        $this->connect();
    }
    
    /**
     * Singleton pattern - รับ instance เดียวของ Database
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * เชื่อมต่อฐานข้อมูล
     */
    private function connect() {
        try {
            $dsn = "mysql:host={$this->host};port={$this->port};dbname={$this->dbname};charset={$this->charset}";
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_PERSISTENT => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$this->charset}"
            ];
            
            $this->connection = new PDO($dsn, $this->username, $this->password, $options);
            
            // ตั้งค่า timezone
            $this->connection->exec("SET time_zone = '+07:00'");
            
        } catch (PDOException $e) {
            $this->logError("Database connection failed: " . $e->getMessage());
            throw new Exception("ไม่สามารถเชื่อมต่อฐานข้อมูลได้");
        }
    }
    
    /**
     * รับ PDO connection
     */
    public function getConnection() {
        // ตรวจสอบการเชื่อมต่อ
        if ($this->connection === null) {
            $this->connect();
        }
        
        try {
            $this->connection->query('SELECT 1');
        } catch (PDOException $e) {
            $this->connect();
        }
        
        return $this->connection;
    }
    
    /**
     * Execute SELECT query
     */
    public function select($sql, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            $this->logError("Select query failed: " . $e->getMessage() . " SQL: " . $sql);
            return false;
        }
    }
    
    /**
     * Execute SELECT query และรับผลลัพธ์แถวเดียว
     */
    public function selectOne($sql, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch();
        } catch (PDOException $e) {
            $this->logError("SelectOne query failed: " . $e->getMessage() . " SQL: " . $sql);
            return false;
        }
    }
    
    /**
     * Execute INSERT query
     */
    public function insert($sql, $params = []) {
        try {
            // ใช้ connection เดียวกันตลอดทั้งกระบวนการ
            $conn = $this->getConnection();
            
            $stmt = $conn->prepare($sql);
            $result = $stmt->execute($params);
            
            if ($result) {
                // ใช้ connection เดียวกันกับที่ execute
                $lastId = $conn->lastInsertId();
                return $lastId;
            }
            return false;
        } catch (PDOException $e) {
            $this->logError("Insert query failed: " . $e->getMessage() . " SQL: " . $sql);
            return false;
        }
    }
    
    /**
     * Execute UPDATE query
     */
    public function update($sql, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($sql);
            $result = $stmt->execute($params);
            
            if ($result) {
                return $stmt->rowCount();
            }
            return false;
        } catch (PDOException $e) {
            $this->logError("Update query failed: " . $e->getMessage() . " SQL: " . $sql);
            return false;
        }
    }
    
    /**
     * Execute DELETE query
     */
    public function delete($sql, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($sql);
            $result = $stmt->execute($params);
            
            if ($result) {
                return $stmt->rowCount();
            }
            return false;
        } catch (PDOException $e) {
            $this->logError("Delete query failed: " . $e->getMessage() . " SQL: " . $sql);
            return false;
        }
    }
    
    /**
     * เริ่ม Transaction
     */
    public function beginTransaction() {
        return $this->getConnection()->beginTransaction();
    }
    
    /**
     * Commit Transaction
     */
    public function commit() {
        return $this->getConnection()->commit();
    }
    
    /**
     * Rollback Transaction
     */
    public function rollback() {
        return $this->getConnection()->rollback();
    }
    
    /**
     * ตรวจสอบว่าอยู่ใน Transaction หรือไม่
     */
    public function inTransaction() {
        return $this->getConnection()->inTransaction();
    }
    
    /**
     * Execute raw query
     */
    public function query($sql, $params = []) {
        try {
            if (empty($params)) {
                return $this->getConnection()->query($sql);
            } else {
                $stmt = $this->getConnection()->prepare($sql);
                $stmt->execute($params);
                return $stmt;
            }
        } catch (PDOException $e) {
            $this->logError("Raw query failed: " . $e->getMessage() . " SQL: " . $sql);
            return false;
        }
    }
    
    /**
     * นับจำนวนแถว
     */
    public function count($table, $where = '', $params = []) {
        $sql = "SELECT COUNT(*) as total FROM {$table}";
        if (!empty($where)) {
            $sql .= " WHERE {$where}";
        }
        
        $result = $this->selectOne($sql, $params);
        return $result ? (int)$result['total'] : 0;
    }
    
    /**
     * ตรวจสอบว่ามีข้อมูลหรือไม่
     */
    public function exists($table, $where, $params = []) {
        return $this->count($table, $where, $params) > 0;
    }
    
    /**
     * สร้าง WHERE clause จาก array
     */
    public function buildWhere($conditions) {
        if (empty($conditions)) {
            return ['', []];
        }
        
        $where = [];
        $params = [];
        
        foreach ($conditions as $field => $value) {
            if (is_array($value)) {
                $placeholders = str_repeat('?,', count($value) - 1) . '?';
                $where[] = "{$field} IN ({$placeholders})";
                $params = array_merge($params, $value);
            } else {
                $where[] = "{$field} = ?";
                $params[] = $value;
            }
        }
        
        return [implode(' AND ', $where), $params];
    }
    
    /**
     * บันทึก Error Log
     */
    private function logError($message) {
        if (defined('LOG_PATH') && defined('DEBUG_MODE') && DEBUG_MODE) {
            $logFile = LOG_PATH . 'database_' . date('Y-m-d') . '.log';
            $timestamp = date('Y-m-d H:i:s');
            $logMessage = "[{$timestamp}] {$message}" . PHP_EOL;
            
            if (!is_dir(LOG_PATH)) {
                mkdir(LOG_PATH, 0755, true);
            }
            
            file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
        }
    }
    
    /**
     * ป้องกัน cloning
     */
    private function __clone() {}
    
    /**
     * ป้องกัน unserialization
     */
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
}

/**
 * Helper function สำหรับรับ Database instance
 */
function getDB() {
    return Database::getInstance();
}

?>