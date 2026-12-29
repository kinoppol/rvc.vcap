# VCAP — Vocational Career Portfolio
ระบบ e-Portfolio นักเรียนนักศึกษาอาชีวศึกษาจังหวัดร้อยเอ็ด (PHP 8.2+, MariaDB 10+, ไม่ต้องใช้ Composer)

## ติดตั้ง
1. วางโฟลเดอร์ใน web root (เช่น `C:\xampp\htdocs\rvc.vcap`) เปิด Apache และ MySQL
2. เปิด `http://localhost/rvc.vcap/install.php` กรอกฐานข้อมูลและบัญชี admin
3. เมนู **ตั้งค่า** ใส่ "URL ของระบบ" ที่โทรศัพท์เข้าถึงได้ เพื่อให้ QR-Code ใช้งานได้

ติดตั้งซ้ำ: เปิด `install.php` ขณะเข้าสู่ระบบเป็น admin หรือใช้ `APP_KEY` ใน `config.php`

## บทบาท
| บทบาท | ทำอะไรได้ |
|---|---|
| นักเรียนนักศึกษา | กรอกแฟ้มผลงาน เลือกธีม พิมพ์พร้อม QR สมัครงาน/ฝึกงาน/ทุน กำหนดการเปิดเผยข้อมูล |
| สถานประกอบการ | ลงประกาศ ค้นหาผู้ที่เปิดรับ ดูผู้สมัคร |
| กรรมการทุน | ดูใบสมัคร ข้อมูลครอบครัว ให้คะแนน อนุมัติ |
| ครูและบุคลากร | บัญชีเริ่มต้นของ staff จาก RVC-ONE ไม่เห็นข้อมูลนักศึกษาจนกว่าผู้ดูแลจะเปลี่ยนสิทธิ์ที่เมนูผู้ใช้งาน |
| ผู้ดูแล | จัดการผู้ใช้ นำเข้า CSV รับรองหลักฐาน ส่งออก V-COP ตั้งค่า AI migrations อัปเดต |

## เชื่อมต่อ RVC-ONE (SSO และซิงค์ผู้ใช้)
1. เมนู **Migrations** รัน `002_rvc_one`
2. เมนู **เชื่อมต่อ RVC-ONE** วาง client secret แล้วบันทึก (เข้ารหัสด้วย `APP_KEY` ถ้า `APP_KEY` เปลี่ยนต้องบันทึกใหม่)
   หรือตั้ง `OA_CLIENT_SECRET` ใน environment variable หรือ `config.php` ซึ่งจะถูกใช้ก่อนค่าจากหน้าเว็บ ห้าม commit

   ค่าอื่น (endpoint, client_id, redirect_uri) อยู่ที่ `OA_DEFAULTS` ใน `app/oa.php` แก้ทับด้วยคีย์เดียวกันใน `config.php` ได้
3. ที่ RVC-ONE กรอก "URL เริ่ม SSO ของแอป" เป็น `https://vcap.rvc.ac.th/web/auth/login.php`
   ส่วน callback คือ `https://vcap.rvc.ac.th/web/auth/callback.php` ระบบจึงต้องติดตั้งไว้ที่ `/web/`
4. ซิงค์รอบแรก: `php app/cli/sync-users.php` แล้วตั้งให้รันทุกชั่วโมงด้วยผู้ใช้เดียวกับเว็บเซิร์ฟเวอร์

   ```
   # Linux (crontab -u www-data -e) แก้ path ให้ตรงกับเครื่อง
   15 * * * * php /var/www/html/web/app/cli/sync-users.php >/dev/null
   ```
   ```
   :: Windows
   schtasks /Create /SC HOURLY /TN "VCAP user sync" /TR "C:\xampp\php\php.exe C:\xampp\htdocs\rvc.vcap\app\cli\sync-users.php"
   ```

- ดึงทั้งหมดใหม่: `php app/cli/sync-users.php --full` หรือปุ่มที่เมนู **ผู้ใช้งาน** (หน้าแรกอาจใช้หลายนาที ถ้า proxy ตัดก่อนให้ใช้คำสั่ง) ต้องทำเมื่อผู้ดูแล RVC-ONE เปิดสิทธิ์ช่องข้อมูลหรือประเภทผู้ใช้เพิ่ม
- ผลแต่ละรอบอยู่ที่ `storage/logs/oa-sync.log` ถ้ารอบล้ม จะเริ่มจากจุดเดิมในรอบถัดไป
- จับคู่ด้วย `users.oa_user_id` บัญชีนักศึกษาเดิมจะถูกผูกเมื่อชื่อผู้ใช้ตรงกับรหัสนักศึกษา **และ** ชื่อตรงกัน ไม่เช่นนั้นสร้างบัญชีใหม่ชื่อ `rvc-<id>` บัญชี admin/กรรมการเดิมไม่ถูกผูกอัตโนมัติ
- ชื่อ แผนก รหัสนักศึกษา และตำแหน่ง ยึดตาม RVC-ONE ส่วนโทรศัพท์ อีเมล และวันเกิด เติมเฉพาะช่องว่าง ไม่บันทึกเลขประชาชน ตารางเรียน และผลการเรียน
- ผู้ที่ถูกระงับใน RVC-ONE จะถูกระงับที่นี่ และเปิดคืนเมื่อ RVC-ONE เปิด ยกเว้นบัญชีที่ผู้ดูแล VCAP ระงับเอง

## พัฒนาต่อ
- เปลี่ยนโครงสร้างฐานข้อมูล: เพิ่มไฟล์ `migrations/00N_ชื่อ.sql` แล้วรันที่เมนู Migrations
- ปุ่มอัปเดตระบบใช้ `git fetch` + `reset --hard origin/main` ไฟล์ที่แก้บนเซิร์ฟเวอร์จะถูกทับ (`config.php` และ `storage/` ไม่ถูกแตะ)
  ปิดได้ด้วย `'SELF_UPDATE' => false` และถ้าเว็บเซิร์ฟเวอร์หา git ไม่เจอ ให้ตั้ง `'GIT_BIN' => 'C:/Program Files/Git/cmd/git.exe'`
- หมวดข้อมูลแฟ้มผลงานนิยามใน `app/sections.php`

## ความปลอดภัยและข้อมูลส่วนบุคคล
- ข้อมูลครอบครัวและเลขประชาชนไม่อยู่ในแฟ้มสาธารณะและไม่ส่งให้ผู้ช่วย AI
- ถ้าใช้ nginx ต้องกันการเข้าถึง `app/`, `storage/`, `migrations/`, `.git/` เอง (`.htaccess` ใช้ได้เฉพาะ Apache)
- ใช้งานจริงควรเป็น HTTPS (การรับเสียงจากไมโครโฟนต้องใช้ HTTPS หรือ localhost)

## ไลบรารีภายนอก
`assets/js/qrcode.js` — qrcode-generator โดย Kazuhiko Arase (MIT)
