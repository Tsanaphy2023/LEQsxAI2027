# คู่มือเชื่อมต่อ GitHub Pages ↔ Google Sheets Real-Time Database (`LEQs-xAI2027`)

ชุดเชื่อมต่อนี้ช่วยให้เว็บ Static ของ **LEQs × xAI Agri-Envi 2027** บน GitHub Pages ใช้ **Google Sheets** เป็นฐานข้อมูลออนไลน์แบบ Near Real-Time พร้อมสำรองไฟล์ `.json` ลง Google Drive และมี **Offline Queue** ใน `localStorage` อัตโนมัติ

## ขั้นตอนการติดตั้ง (ใช้เวลา ~3 นาที)

### 1. สร้าง Google Sheet ด้วยบัญชี `@gmail.com` ส่วนตัว
> หลีกเลี่ยงบัญชีองค์กร/มหาวิทยาลัย (เช่น `@rbru.ac.th`) เพราะนโยบาย Google Workspace มักบล็อก Web App สาธารณะ (เกิด `HTTP 403`)

1. สร้าง Google Sheet ใหม่ตั้งชื่อ เช่น `LEQs-xAI2027-Database`
2. ไปที่เมนู **Extensions > Apps Script**
3. ลบโค้ดเดิมออกแล้วคัดลอกโค้ดทั้งหมดจากไฟล์ `cloud/gsheets_backend.gs` มาวาง
4. แก้ไขค่า `ADMIN_KEY` จาก `'CHANGE_ME_LEQS_ADMIN_KEY'` เป็นรหัสลับของคุณเอง แล้วกด **Save**

### 2. Deploy เป็น Web App
1. กด **Deploy > New deployment**
2. เลือกประเภทเป็น **Web app**
3. ตั้งค่า:
   - **Execute as**: `Me (ฉัน)`
   - **Who has access**: **`Anyone (ทุกคน)`**
4. กด **Deploy** → อนุญาตสิทธิ์ → คัดลอก **Web app URL** ที่ลงท้ายด้วย `/exec`

### 3. นำ URL มาเชื่อมต่อกับเว็บไซต์
เลือกได้ 2 วิธี:
- **สำหรับทุกคนบน GitHub Pages (แนะนำ)**: เปิดไฟล์ `data/cloud-config.json` แล้ววาง URL ลงในช่อง `"gas_webapp_url"` จากนั้น `git push`
- **ทดสอบเฉพาะเครื่องทันที**: เปิดหน้าเว็บไปที่หัวข้อ **05 แผนพัฒนา (Roadmap)** → กดปุ่ม **⚙️ เชื่อมต่อ Google Sheets** → วาง URL แล้วกดทดสอบและบันทึก

### 4. ทดสอบ Endpoint จริง
รันคำสั่งนี้ใน Terminal หรือเปิดในหน้าต่าง Incognito:
```bash
curl -sL "<GAS_WEBAPP_URL>?action=ping"
```
ต้องได้ผลลัพธ์ JSON:
```json
{"ok":true,"service":"LEQs-xAI2027 GSheets DB","tables":["RoadmapProgress","ServiceRequests","VisitorLogs","Settings"],"timestamp":"..."}
```
*(หากได้หน้า HTML `<!DOCTYPE html>` แสดงว่าสิทธิ์ Deploy ยังไม่เป็น `Anyone` หรือใช้บัญชีองค์กร)*

## ตารางข้อมูลที่สร้างให้อัตโนมัติใน Google Sheets
| ชื่อชีต (Table) | คอลัมน์ | การใช้งาน |
| :--- | :--- | :--- |
| `RoadmapProgress` | `task_id, done, updated_by, updated_at` | ซิงก์สถานะเช็กลิสต์แผนพัฒนา 4 ระยะแบบเรียลไทม์ |
| `ServiceRequests` | `id, tracking_code, customer_name, org, phone, email, service_type, sample_count, status, notes, payload_json, created_at, updated_at` | รองรับคำขอบริการ/ใบเสนอราคาจากฝั่ง Static หรือ Dual-Sync |
| `VisitorLogs` | `id, page, event, payload_json, created_at` | เก็บประวัติกิจกรรม/สถิติการใช้งาน |
| `Settings` | `key, value, updated_at` | เก็บค่าตั้งค่ากลางของเว็บไซต์ |
