-- ระบบจัดการหอพัก (Dormitory Management System)
-- Database Schema for MySQL 8.0+
-- Created: 2024

-- สร้างฐานข้อมูล
CREATE DATABASE IF NOT EXISTS dormitory_management 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE dormitory_management;

-- ตาราง users (ผู้ใช้ระบบ - Admin)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'manager') DEFAULT 'admin',
    status ENUM('active', 'inactive') DEFAULT 'active',
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ตาราง rooms (ข้อมูลห้องพัก)
CREATE TABLE rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_number VARCHAR(10) NOT NULL UNIQUE,
    room_type ENUM('single', 'double', 'vip') NOT NULL,
    floor_number INT NOT NULL,
    monthly_rent DECIMAL(10,2) NOT NULL,
    deposit DECIMAL(10,2) NOT NULL,
    water_rate DECIMAL(5,2) DEFAULT 18.00,
    electric_rate DECIMAL(5,2) DEFAULT 8.00,
    status ENUM('available', 'occupied', 'maintenance') DEFAULT 'available',
    description TEXT,
    room_image VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ตาราง tenants (ข้อมูลผู้เช่า)
CREATE TABLE tenants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    phone VARCHAR(15) NOT NULL,
    email VARCHAR(100),
    id_card VARCHAR(13) NOT NULL UNIQUE,
    emergency_contact VARCHAR(15),
    emergency_name VARCHAR(100),
    move_in_date DATE NOT NULL,
    move_out_date DATE NULL,
    status ENUM('active', 'moved_out', 'terminated') DEFAULT 'active',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL
);

-- ตาราง contracts (ข้อมูลสัญญาเช่า)
CREATE TABLE contracts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NOT NULL,
    contract_number VARCHAR(20) NOT NULL UNIQUE,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    deposit_amount DECIMAL(10,2) NOT NULL,
    monthly_rent DECIMAL(10,2) NOT NULL,
    status ENUM('active', 'expired', 'terminated') DEFAULT 'active',
    contract_file VARCHAR(255),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- ตาราง meter_readings (บันทึกมิเตอร์น้ำ-ไฟ)
CREATE TABLE meter_readings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    reading_date DATE NOT NULL,
    reading_month VARCHAR(7) NOT NULL, -- Format: YYYY-MM
    water_previous DECIMAL(8,2) DEFAULT 0,
    water_current DECIMAL(8,2) NOT NULL,
    water_usage DECIMAL(8,2) GENERATED ALWAYS AS (water_current - water_previous) STORED,
    electric_previous DECIMAL(8,2) DEFAULT 0,
    electric_current DECIMAL(8,2) NOT NULL,
    electric_usage DECIMAL(8,2) GENERATED ALWAYS AS (electric_current - electric_previous) STORED,
    notes TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY unique_room_month (room_id, reading_month)
);

-- ตาราง bills (ใบแจ้งหนี้)
CREATE TABLE bills (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NOT NULL,
    meter_reading_id INT,
    bill_number VARCHAR(20) NOT NULL UNIQUE,
    bill_month VARCHAR(7) NOT NULL, -- Format: YYYY-MM
    rent_amount DECIMAL(10,2) NOT NULL,
    water_amount DECIMAL(10,2) DEFAULT 0,
    electric_amount DECIMAL(10,2) DEFAULT 0,
    other_charges DECIMAL(10,2) DEFAULT 0,
    discount DECIMAL(10,2) DEFAULT 0,
    total_amount DECIMAL(10,2) GENERATED ALWAYS AS (rent_amount + water_amount + electric_amount + other_charges - discount) STORED,
    due_date DATE NOT NULL,
    status ENUM('pending', 'paid', 'overdue', 'cancelled') DEFAULT 'pending',
    notes TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    FOREIGN KEY (meter_reading_id) REFERENCES meter_readings(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ตาราง payments (บันทึกการชำระเงิน)
CREATE TABLE payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bill_id INT NOT NULL,
    payment_date DATE NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method ENUM('cash', 'bank_transfer', 'mobile_banking', 'other') NOT NULL,
    reference_number VARCHAR(50),
    status ENUM('confirmed', 'pending', 'cancelled') DEFAULT 'confirmed',
    receipt_image VARCHAR(255),
    notes TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ตาราง maintenance_requests (แจ้งซ่อม)
CREATE TABLE maintenance_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NOT NULL,
    request_number VARCHAR(20) NOT NULL UNIQUE,
    title VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    category ENUM('plumbing', 'electrical', 'air_conditioning', 'furniture', 'other') NOT NULL,
    priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
    status ENUM('pending', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
    request_image VARCHAR(255),
    assigned_to VARCHAR(100),
    estimated_cost DECIMAL(10,2),
    actual_cost DECIMAL(10,2),
    completed_date DATE NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- ตาราง line_users (เชื่อมโยง LINE User ID)
CREATE TABLE line_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NOT NULL UNIQUE,
    line_user_id VARCHAR(100) NOT NULL UNIQUE,
    display_name VARCHAR(100),
    picture_url VARCHAR(255),
    status_message TEXT,
    is_verified BOOLEAN DEFAULT FALSE,
    verification_code VARCHAR(6),
    verification_expires TIMESTAMP NULL,
    last_activity TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- ตาราง notifications (ข้อความแจ้งเตือน)
CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT,
    title VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('bill_reminder', 'payment_confirmation', 'maintenance_update', 'general', 'urgent') NOT NULL,
    is_read BOOLEAN DEFAULT FALSE,
    sent_via ENUM('line', 'email', 'sms', 'system') DEFAULT 'system',
    sent_at TIMESTAMP NULL,
    read_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- ตาราง system_settings (การตั้งค่าระบบ)
CREATE TABLE system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(50) NOT NULL UNIQUE,
    setting_value TEXT NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ตาราง line_webhook_logs (บันทึก LINE Webhook)
CREATE TABLE line_webhook_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(50) NOT NULL,
    user_id VARCHAR(100),
    message_type VARCHAR(50),
    message_text TEXT,
    response_text TEXT,
    status ENUM('success', 'error') DEFAULT 'success',
    error_message TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- สร้าง Index เพื่อเพิ่มประสิทธิภาพ
CREATE INDEX idx_rooms_status ON rooms(status);
CREATE INDEX idx_tenants_status ON tenants(status);
CREATE INDEX idx_tenants_room ON tenants(room_id);
CREATE INDEX idx_bills_status ON bills(status);
CREATE INDEX idx_bills_month ON bills(bill_month);
CREATE INDEX idx_bills_due_date ON bills(due_date);
CREATE INDEX idx_payments_date ON payments(payment_date);
CREATE INDEX idx_maintenance_status ON maintenance_requests(status);
CREATE INDEX idx_notifications_read ON notifications(is_read);
CREATE INDEX idx_line_users_line_id ON line_users(line_user_id);

-- ข้อมูลเริ่มต้น
-- สร้าง Admin User (password: admin123)
INSERT INTO users (username, password, email, full_name, role) VALUES 
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin@dormitory.com', 'ผู้ดูแลระบบ', 'admin');

-- การตั้งค่าระบบเริ่มต้น
INSERT INTO system_settings (setting_key, setting_value, description) VALUES 
('dormitory_name', 'หอพักตัวอย่าง', 'ชื่อหอพัก'),
('line_channel_access_token', '', 'LINE Channel Access Token'),
('line_channel_secret', '', 'LINE Channel Secret'),
('default_water_rate', '18.00', 'อัตราค่าน้ำต่อหน่วย (บาท)'),
('default_electric_rate', '8.00', 'อัตราค่าไฟต่อหน่วย (บาท)'),
('bill_due_days', '7', 'จำนวนวันครบกำหนดชำระ'),
('notification_enabled', '1', 'เปิดใช้งานการแจ้งเตือน'),
('auto_bill_generation', '1', 'สร้างใบแจ้งหนี้อัตโนมัติ');

-- ข้อมูลห้องพักตัวอย่าง
INSERT INTO rooms (room_number, room_type, floor_number, monthly_rent, deposit, status) VALUES 
('101', 'single', 1, 3500.00, 3500.00, 'available'),
('102', 'single', 1, 3500.00, 3500.00, 'available'),
('103', 'double', 1, 5000.00, 5000.00, 'available'),
('201', 'single', 2, 3500.00, 3500.00, 'available'),
('202', 'vip', 2, 7000.00, 7000.00, 'available');

-- Triggers สำหรับอัพเดทสถานะห้องอัตโนมัติ
DELIMITER //

CREATE TRIGGER update_room_status_after_tenant_insert
AFTER INSERT ON tenants
FOR EACH ROW
BEGIN
    IF NEW.room_id IS NOT NULL AND NEW.status = 'active' THEN
        UPDATE rooms SET status = 'occupied' WHERE id = NEW.room_id;
    END IF;
END//

CREATE TRIGGER update_room_status_after_tenant_update
AFTER UPDATE ON tenants
FOR EACH ROW
BEGIN
    -- ถ้าผู้เช่าย้ายออก
    IF OLD.status = 'active' AND NEW.status IN ('moved_out', 'terminated') THEN
        UPDATE rooms SET status = 'available' WHERE id = OLD.room_id;
    END IF;
    
    -- ถ้าผู้เช่าย้ายเข้า
    IF OLD.status != 'active' AND NEW.status = 'active' AND NEW.room_id IS NOT NULL THEN
        UPDATE rooms SET status = 'occupied' WHERE id = NEW.room_id;
    END IF;
END//

CREATE TRIGGER update_bill_status_after_payment
AFTER INSERT ON payments
FOR EACH ROW
BEGIN
    DECLARE bill_total DECIMAL(10,2);
    DECLARE paid_total DECIMAL(10,2);
    
    SELECT total_amount INTO bill_total FROM bills WHERE id = NEW.bill_id;
    SELECT COALESCE(SUM(amount), 0) INTO paid_total FROM payments WHERE bill_id = NEW.bill_id AND status = 'confirmed';
    
    IF paid_total >= bill_total THEN
        UPDATE bills SET status = 'paid' WHERE id = NEW.bill_id;
    END IF;
END//

DELIMITER ;

-- Views สำหรับรายงาน
CREATE VIEW view_tenant_summary AS
SELECT 
    t.id,
    t.first_name,
    t.last_name,
    r.room_number,
    r.room_type,
    r.monthly_rent,
    t.phone,
    t.move_in_date,
    t.status,
    lu.line_user_id IS NOT NULL as has_line_account
FROM tenants t
LEFT JOIN rooms r ON t.room_id = r.id
LEFT JOIN line_users lu ON t.id = lu.tenant_id
WHERE t.status = 'active';

CREATE VIEW view_monthly_revenue AS
SELECT 
    DATE_FORMAT(p.payment_date, '%Y-%m') as payment_month,
    COUNT(p.id) as payment_count,
    SUM(p.amount) as total_revenue,
    AVG(p.amount) as average_payment
FROM payments p
WHERE p.status = 'confirmed'
GROUP BY DATE_FORMAT(p.payment_date, '%Y-%m')
ORDER BY payment_month DESC;

CREATE VIEW view_outstanding_bills AS
SELECT 
    b.id,
    b.bill_number,
    t.first_name,
    t.last_name,
    r.room_number,
    b.bill_month,
    b.total_amount,
    b.due_date,
    DATEDIFF(CURDATE(), b.due_date) as days_overdue,
    COALESCE(SUM(p.amount), 0) as paid_amount,
    (b.total_amount - COALESCE(SUM(p.amount), 0)) as outstanding_amount
FROM bills b
JOIN tenants t ON b.tenant_id = t.id
JOIN rooms r ON t.room_id = r.id
LEFT JOIN payments p ON b.id = p.bill_id AND p.status = 'confirmed'
WHERE b.status IN ('pending', 'overdue')
GROUP BY b.id
HAVING outstanding_amount > 0
ORDER BY b.due_date ASC;

-- สิ้นสุดการสร้างฐานข้อมูล
SELECT 'Database created successfully!' as status;