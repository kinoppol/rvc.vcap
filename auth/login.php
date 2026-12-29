<?php
declare(strict_types=1);

// จุดเริ่ม SSO: ใช้ URL นี้กรอกในช่อง "URL เริ่ม SSO ของแอป" ที่ RVC-ONE
require dirname(__DIR__) . '/app/bootstrap.php';

if (!oa_enabled()) {
    flash('ยังไม่ได้ตั้งค่าการเข้าสู่ระบบผ่าน RVC-ONE กรุณาแจ้งผู้ดูแลระบบ', 'warn');
    redirect('../' . url('login'));
}
redirect(oa_authorize_url());
