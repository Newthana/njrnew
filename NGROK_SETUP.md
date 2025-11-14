# การตั้งค่า ngrok สำหรับ LINE Bot

## ขั้นตอนการติดตั้งและใช้งาน ngrok

### 1. ติดตั้ง ngrok

#### วิธีที่ 1: ดาวน์โหลดจากเว็บไซต์
1. ไปที่ https://ngrok.com/download
2. ดาวน์โหลดไฟล์สำหรับ macOS
3. แตกไฟล์และย้ายไปยัง `/usr/local/bin/`

#### วิธีที่ 2: ใช้ Homebrew
```bash
brew install ngrok/ngrok/ngrok
```

### 2. สมัครสมาชิกและรับ Auth Token
1. สมัครสมาชิกที่ https://ngrok.com/
2. ไปที่ Dashboard และคัดลอก Auth Token
3. ตั้งค่า Auth Token:
```bash
ngrok config add-authtoken YOUR_AUTH_TOKEN
```

### 3. เริ่มใช้งาน ngrok

#### เนื่องจาก MAMP รันที่พอร์ต 8888
```bash
ngrok http 8888
```

### 4. ผลลัพธ์ที่ได้
หลังจากรันคำสั่งแล้ว จะเห็นหน้าจอแบบนี้:
```
ngrok                                                                                                                                                                                                                                   (Ctrl+C to quit)
                                                                                                                                                                                                                                        
Session Status                online                                                                                                                                                                                                    
Account                       your-email@example.com (Plan: Free)                                                                                                                                                                          
Version                       3.x.x                                                                                                                                                                                                         
Region                        United States (us)                                                                                                                                                                                            
Latency                       -                                                                                                                                                                                                             
Web Interface                 http://127.0.0.1:4040                                                                                                                                                                                        
Forwarding                    https://abc123def456.ngrok-free.app -> http://localhost:8888                                                                                                                                                 
                                                                                                                                                                                                                                        
Connections                   ttl     opn     rt1     rt5     p50     p90                                                                                                                                                               
                              0       0       0.00    0.00    0.00    0.00   
```

### 5. อัพเดท Webhook URL

#### คัดลอก URL จาก ngrok (ตัวอย่าง: `https://abc123def456.ngrok-free.app`)

#### แก้ไขไฟล์ `line/config.php`:
```php
// เปลี่ยนจาก
define('WEBHOOK_URL', 'https://your-ngrok-url.ngrok.io/projectLinebook/webhook.php');

// เป็น (ใส่ URL ที่ได้จาก ngrok)
define('WEBHOOK_URL', 'https://abc123def456.ngrok-free.app/projectLinebook/webhook.php');
```

### 6. ตั้งค่าใน LINE Developers Console

1. ไปที่ https://developers.line.biz/console/
2. เลือก Channel ของคุณ
3. ไปที่แท็บ "Messaging API"
4. ในส่วน "Webhook settings":
   - Webhook URL: `https://abc123def456.ngrok-free.app/projectLinebook/webhook.php`
   - เปิด "Use webhook": ON
   - เปิด "Redelivery": ON (ถ้าต้องการ)

### 7. ทดสอบการทำงาน

#### ทดสอบ Webhook
1. เปิด http://localhost:8888/projectLinebook/test_line.php
2. ตรวจสอบสถานะการเชื่อมต่อ
3. ทดสอบส่งข้อความผ่าน LINE Bot

#### ตรวจสอบ Log
- ngrok Web Interface: http://127.0.0.1:4040
- ดู Request/Response ที่เข้ามา

### 8. คำสั่งที่มีประโยชน์

#### รัน ngrok พร้อมกำหนด subdomain (สำหรับ Pro Plan)
```bash
ngrok http 8888 --subdomain=your-custom-name
```

#### รัน ngrok แบบ background
```bash
ngrok http 8888 > /dev/null &
```

#### ดู ngrok tunnels ที่กำลังรัน
```bash
curl http://localhost:4040/api/tunnels
```

### 9. การแก้ปัญหา

#### ปัญหา: "ngrok: command not found"
- ตรวจสอบว่าติดตั้ง ngrok แล้ว
- ตรวจสอบ PATH environment variable

#### ปัญหา: "tunnel session failed"
- ตรวจสอบ Auth Token
- ตรวจสอบการเชื่อมต่ออินเทอร์เน็ต

#### ปัญหา: "webhook verification failed"
- ตรวจสอบ Channel Secret ใน config.php
- ตรวจสอบ URL ใน LINE Developers Console

### 10. ข้อควรระวัง

- **Free Plan**: URL จะเปลี่ยนทุกครั้งที่รีสตาร์ท ngrok
- **Security**: อย่าแชร์ ngrok URL กับคนอื่น
- **Performance**: Free Plan มีข้อจำกัดเรื่องความเร็วและจำนวน connection

### 11. ตัวอย่างการใช้งานจริง

```bash
# 1. เริ่ม MAMP (พอร์ต 8888)
# 2. เริ่ม ngrok
ngrok http 8888

# 3. คัดลอก URL (เช่น https://abc123.ngrok-free.app)
# 4. อัพเดท config.php
# 5. อัพเดท LINE Developers Console
# 6. ทดสอบ
```

### 12. Alternative: ใช้ LocalTunnel (ฟรี)

หากไม่ต้องการใช้ ngrok สามารถใช้ LocalTunnel แทนได้:

```bash
# ติดตั้ง
npm install -g localtunnel

# ใช้งาน
lt --port 8888 --subdomain your-project-name
```

---

## สรุป

1. ติดตั้ง ngrok
2. รัน `ngrok http 8888`
3. คัดลอก HTTPS URL
4. อัพเดท `line/config.php`
5. ตั้งค่าใน LINE Developers Console
6. ทดสอบการทำงาน

**หมายเหตุ**: URL จาก ngrok (Free Plan) จะเปลี่ยนทุกครั้งที่รีสตาร์ท ดังนั้นต้องอัพเดทการตั้งค่าใหม่ทุกครั้ง