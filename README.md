# ระบบจัดการหอพัก (Dormitory Management System)

## ภาพรวมโปรเจกต์
ระบบจัดการหอพักสำหรับเจ้าของหอพัก พร้อมเชื่อมต่อกับ LINE Official Account เพื่ออำนวยความสะดวกให้ผู้เช่า

## โครงสร้างโปรเจกต์

```
projectLinebook/
├── README.md                    # คู่มือโปรเจกต์
├── SPECIFICATION.md             # เอกสาร Specification
├── LINE_API_GUIDE.md           # คู่มือ LINE API
├── database.sql                # ไฟล์สร้างฐานข้อมูล
├── database_er_diagram.svg     # ER Diagram
├── index.php                   # หน้าแรกของระบบ
├── login.php                   # หน้าเข้าสู่ระบบ
├── logout.php                  # ออกจากระบบ
│
├── config/                     # ไฟล์การตั้งค่า
│   ├── database.php           # การเชื่อมต่อฐานข้อมูล
│   ├── config.php             # การตั้งค่าทั่วไป
│   └── session.php            # จัดการ Session
│
├── includes/                   # ไฟล์ที่ใช้ร่วมกัน
│   ├── header.php             # Header HTML
│   ├── footer.php             # Footer HTML
│   ├── sidebar.php            # Sidebar เมนู
│   └── functions.php          # ฟังก์ชันทั่วไป
│
├── admin/                      # ระบบหลังบ้าน (Admin Panel)
│   ├── dashboard.php          # หน้า Dashboard
│   ├── rooms/                 # จัดการห้องพัก
│   │   ├── index.php         # รายการห้องพัก
│   │   ├── add.php           # เพิ่มห้องพัก
│   │   ├── edit.php          # แก้ไขห้องพัก
│   │   └── delete.php        # ลบห้องพัก
│   ├── tenants/               # จัดการผู้เช่า
│   │   ├── index.php         # รายการผู้เช่า
│   │   ├── add.php           # เพิ่มผู้เช่า
│   │   ├── edit.php          # แก้ไขผู้เช่า
│   │   └── view.php          # ดูข้อมูลผู้เช่า
│   ├── bills/                 # จัดการใบแจ้งหนี้
│   │   ├── index.php         # รายการใบแจ้งหนี้
│   │   ├── generate.php      # สร้างใบแจ้งหนี้
│   │   ├── view.php          # ดูใบแจ้งหนี้
│   │   └── print.php         # พิมพ์ใบแจ้งหนี้
│   ├── payments/              # จัดการการชำระเงิน
│   │   ├── index.php         # รายการการชำระ
│   │   ├── add.php           # บันทึกการชำระ
│   │   └── receipt.php       # ใบเสร็จ
│   ├── meters/                # จัดการมิเตอร์
│   │   ├── index.php         # รายการมิเตอร์
│   │   ├── reading.php       # บันทึกมิเตอร์
│   │   └── history.php       # ประวัติมิเตอร์
│   ├── maintenance/           # จัดการแจ้งซ่อม
│   │   ├── index.php         # รายการแจ้งซ่อม
│   │   ├── view.php          # ดูรายละเอียด
│   │   └── update.php        # อัพเดทสถานะ
│   ├── reports/               # รายงาน
│   │   ├── revenue.php       # รายงานรายรับ
│   │   ├── occupancy.php     # รายงานการเข้าพัก
│   │   └── outstanding.php   # รายงานค้างชำระ
│   └── settings/              # การตั้งค่า
│       ├── profile.php       # ข้อมูลส่วนตัว
│       ├── line.php          # ตั้งค่า LINE
│       └── system.php        # ตั้งค่าระบบ
│
├── line/                       # LINE API Integration
│   ├── config.php             # การตั้งค่า LINE
│   ├── webhook.php            # รับข้อความจาก LINE
│   ├── line_api.php           # คลาส LINE API
│   ├── message_handler.php    # จัดการข้อความ
│   └── templates/             # Template ข้อความ
│       ├── welcome.php
│       ├── bill_info.php
│       ├── room_info.php
│       └── maintenance.php
│
├── assets/                     # ไฟล์ Static
│   ├── css/                   # ไฟล์ CSS
│   │   ├── bootstrap.min.css
│   │   ├── admin.css
│   │   └── style.css
│   ├── js/                    # ไฟล์ JavaScript
│   │   ├── bootstrap.min.js
│   │   ├── jquery.min.js
│   │   └── admin.js
│   └── images/                # รูปภาพ
│       ├── logo.png
│       └── rooms/             # รูปห้องพัก
│
├── templates/                  # Template HTML
│   ├── bill_template.php      # Template ใบแจ้งหนี้
│   ├── receipt_template.php   # Template ใบเสร็จ
│   └── contract_template.php  # Template สัญญา
│
├── cron/                       # Cron Jobs
│   ├── bill_reminder.php      # แจ้งเตือนใบแจ้งหนี้
│   ├── generate_bills.php     # สร้างใบแจ้งหนี้อัตโนมัติ
│   └── backup_database.php    # สำรองข้อมูล
│
└── logs/                       # ไฟล์ Log
    ├── error.log              # Log ข้อผิดพลาด
    ├── access.log             # Log การเข้าใช้
    └── line_webhook.log       # Log LINE Webhook
```

## ความต้องการระบบ
- PHP 8.0 หรือสูงกว่า
- MySQL 8.0 หรือสูงกว่า
- Apache/Nginx Web Server
- SSL Certificate (สำหรับ LINE Web hook)
- LINE Official Account

## การติดตั้ง

### 1. ติดตั้งฐานข้อมูล
```sql
-- Import ไฟล์ database.sql
mysql -u root -p < database.sql
```

### 2. ตั้งค่าการเชื่อมต่อฐานข้อมูล
```php
// แก้ไขไฟล์ config/database.php
define('DB_HOST', 'localhost');
define('DB_NAME', 'dormitory_management');
define('DB_USER', 'your_username');
define('DB_PASS', 'your_password');
```

### 3. ตั้งค่า LINE Official Account
1. ดูคู่มือใน `LINE_API_GUIDE.md`
2. แก้ไขไฟล์ `line/config.php`
3. ตั้งค่า Web hook URL: `https://yourdomain.com/line/webhook.php`

### 4. ตั้งค่าสิทธิ์ไฟล์
```bash
chmod 755 assets/images/rooms/
chmod 755 logs/
chmod 644 config/*.php
```

## การใช้งาน

### เข้าสู่ระบบ Admin
- URL: `http://yourdomain.com/login.php`
- Username: `admin`
- Password: `admin123`

### ฟีเจอร์หลัก
1. **จัดการห้องพัก** - เพิ่ม/แก้ไข/ลบข้อมูลห้อง
2. **จัดการผู้เช่า** - ลงทะเบียนผู้เช่าใหม่
3. **บันทึกมิเตอร์** - บันทึกค่าน้ำ-ไฟรายเดือน
4. **สร้างใบแจ้งหนี้** - คำนวณและออกใบแจ้งหนี้
5. **บันทึกการชำระ** - บันทึกการรับชำระเงิน
6. **รายงาน** - ดูรายงานรายรับและสถานะ
7. **LINE Integration** - ส่งแจ้งเตือนผ่าน LINE

## การพัฒนาต่อ

### เพิ่มฟีเจอร์ใหม่
1. สร้างไฟล์ใหม่ในโฟลเดอร์ `admin/`
2. เพิ่มเมนูใน `includes/sidebar.php`
3. อัพเดท database schema ถ้าจำเป็น

### การ Debug
1. เปิด error reporting ใน `config/config.php`
2. ตรวจสอบ log ในโฟลเดอร์ `logs/`
3. ใช้ browser developer tools

## การสำรองข้อมูล

### อัตโนมัติ (Cron Job)
```bash
# เพิ่มใน crontab
0 2 * * * php /path/to/cron/backup_database.php
```

### Manual
```bash
mysqldump -u root -p dormitory_management > backup_$(date +%Y%m%d).sql
```

## การแก้ไขปัญหา

### ปัญหาที่พบบ่อย
1. **ไม่สามารถเชื่อมต่อฐานข้อมูล** - ตรวจสอบ config/database.php
2. **LINE Web hook ไม่ทำงาน** - ตรวจสอบ SSL และ URL
3. **ไม่สามารถอัพโหลดรูป** - ตรวจสอบสิทธิ์โฟลเดอร์
4. **Session หมดอายุ** - ตรวจสอบการตั้งค่า PHP

## การติดต่อ
- Email: support@dormitory.com
- LINE: @dormitory_support

## License
MIT License - ใช้งานได้อย่างอิสระ