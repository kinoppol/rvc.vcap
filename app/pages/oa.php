<?php
declare(strict_types=1);

/** ตั้งค่า client secret ของ RVC-ONE (ไม่แสดงค่าที่บันทึกไว้) */
function page_oa_settings(): void
{
    $fixed = oa_config('OA_CLIENT_SECRET') !== '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = input('action');
        if ($action === 'test') {
            try {
                oa_check_secret(oa_secret());
                flash('เชื่อมต่อ RVC-ONE ได้ client secret ถูกต้อง');
            } catch (OaException $ex) {
                flash('ทดสอบไม่ผ่าน — ' . $ex->getMessage(), 'bad');
            }
        } elseif ($action === 'login_mode') {
            save_login_mode(input('mode') === 'sso' ? 'sso' : 'both');
        } elseif ($fixed) {
            flash('secret ถูกกำหนดที่ config.php หรือ environment variable ต้องแก้ที่นั่น', 'bad');
        } elseif ($action === 'clear') {
            set_setting('oa_client_secret_enc', '');
            set_setting('login_mode', 'both');
            audit('oa_secret', 'ลบ');
            flash('ลบ client secret แล้ว ปิดการเข้าสู่ระบบผ่าน RVC-ONE และการซิงค์');
        } elseif ($action === 'save') {
            $secret = input('client_secret', 500);
            if (!preg_match('/^[\x21-\x7E]{8,300}$/D', $secret)) flash('client secret ไม่ถูกต้อง ตรวจว่าคัดลอกมาครบและไม่มีช่องว่าง', 'bad');
            elseif ((string)config('APP_KEY') === '') flash('ไม่มี APP_KEY ใน config.php จึงเข้ารหัสไม่ได้', 'bad');
            else save_oa_secret($secret);
        }
        redirect(url('oa_settings'));
    }
    $ready = oa_enabled();
    page('เชื่อมต่อ RVC-ONE', function () use ($fixed, $ready) {
        $start = preg_replace('~callback\.php$~', 'login.php', oa_config('OA_REDIRECT_URI')); ?>
      <h1>เชื่อมต่อ RVC-ONE</h1>
      <div class="card"><h2>Client secret <span class="nowrap badge <?= $ready ? 'ok' : 'warn' ?>"><?= $ready ? 'ตั้งค่าแล้ว' : 'ยังไม่ได้ตั้งค่า' ?></span></h2>
        <p class="muted">คัดลอกจาก RVC-ONE หน้าแก้ไขแอป แท็บ «การเชื่อมต่อ SSO» ใช้กับทั้งการเข้าสู่ระบบและการซิงค์ผู้ใช้</p>
        <?php if ($fixed): ?><div class="alert warn">ใช้ค่าจาก config.php หรือ environment variable อยู่ ต้องแก้ที่นั่น</div>
        <?php else: ?>
          <?php modal_button('m-secret', $ready ? 'เปลี่ยน secret' : 'บันทึก secret', 'key', 'btn primary');
          modal('m-secret', 'Client secret ของ RVC-ONE', function () use ($ready) { ?>
          <form method="post" class="form" autocomplete="off" data-busy="กำลังตรวจสอบกับ RVC-ONE"><?= csrf_field() ?><input type="hidden" name="action" value="save">
            <label><?= $ready ? 'secret ใหม่ (แทนที่ค่าเดิม)' : 'Client secret' ?><input type="password" name="client_secret" required minlength="8" maxlength="300" autocomplete="new-password" spellcheck="false"></label>
            <p class="muted">ระบบตรวจกับ RVC-ONE ก่อนบันทึก เก็บแบบเข้ารหัส และไม่แสดงค่านี้อีก</p>
            <div class="row"><button class="btn primary">ตรวจสอบและบันทึก</button></div></form>
          <?php }); ?>
        <?php endif; ?>
        <?php if ($ready): ?><div class="row" style="margin-top:12px">
          <form method="post" data-busy="กำลังทดสอบการเชื่อมต่อ"><?= csrf_field() ?><input type="hidden" name="action" value="test"><button class="btn">ทดสอบการเชื่อมต่อ</button></form>
          <?php if (!$fixed): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear"><button class="btn danger" data-confirm="ลบ client secret? ผู้ใช้จะเข้าสู่ระบบผ่าน RVC-ONE ไม่ได้จนกว่าจะบันทึกใหม่">ลบ secret</button></form><?php endif; ?>
        </div><?php endif; ?></div>
      <div class="card"><h2>วิธีลงชื่อเข้าใช้</h2>
        <?php if (!$ready): ?><p class="muted">บันทึก client secret ก่อน จึงจะเลือกวิธีลงชื่อเข้าใช้ได้ ขณะนี้ใช้รหัสผ่านของ VCAP</p>
        <?php else:
            $only = sso_only();
            $locked = rows("SELECT role, COUNT(*) n FROM users WHERE status='active' AND role<>'admin' AND oa_user_id IS NULL GROUP BY role"); ?>
          <form method="post" class="form" data-busy="กำลังตรวจสอบกับ RVC-ONE"><?= csrf_field() ?><input type="hidden" name="action" value="login_mode">
            <label class="check"><input type="radio" name="mode" value="both" <?= $only ? '' : 'checked' ?>> RVC-ONE หรือรหัสผ่านของ VCAP</label>
            <label class="check"><input type="radio" name="mode" value="sso" <?= $only ? 'checked' : '' ?>> RVC-ONE เท่านั้น (ผู้ดูแลระบบยังใช้รหัสผ่านได้จากลิงก์ในหน้าเข้าสู่ระบบ)</label>
            <div class="alert warn">เมื่อเลือก RVC-ONE เท่านั้น ระบบจะปิดรับสมัครบัญชี และผู้ที่ไม่มีบัญชี RVC-ONE เช่น สถานประกอบการ จะเข้าใช้ไม่ได้
              <?php if ($locked): ?><br>บัญชีที่ใช้งานอยู่แต่ยังไม่ผูกกับ RVC-ONE: <b><?= e(implode(', ', array_map(fn($r) => ROLES[$r['role']] . ' ' . $r['n'] . ' บัญชี', $locked))) ?></b><?php endif; ?></div>
            <div class="row"><button class="btn primary">บันทึกวิธีลงชื่อเข้าใช้</button></div></form>
        <?php endif; ?></div>
      <div class="card"><h2>ค่าสำหรับกรอกที่ RVC-ONE</h2>
        <dl class="dl"><dt>Client ID</dt><dd><code><?= e(oa_config('OA_CLIENT_ID')) ?></code></dd>
          <dt>Redirect URI</dt><dd><code><?= e(oa_config('OA_REDIRECT_URI')) ?></code></dd>
          <dt>URL เริ่ม SSO ของแอป</dt><dd><code><?= e($start) ?></code></dd></dl></div>
    <?php });
}

/** เปิดโหมด RVC-ONE เท่านั้นได้เมื่อเชื่อมต่อผ่านจริง และยังมีผู้ดูแลที่ใช้รหัสผ่านได้ */
function save_login_mode(string $mode): void
{
    if ($mode === 'sso') {
        if (!val("SELECT 1 FROM users WHERE role='admin' AND status='active' AND password_hash<>? LIMIT 1", [OA_NO_PASSWORD])) {
            flash('ไม่ได้บันทึก — ต้องมีผู้ดูแลที่ใช้รหัสผ่านได้อย่างน้อย 1 บัญชี', 'bad');
            return;
        }
        try {
            oa_check_secret(oa_secret());
        } catch (OaException $ex) {
            flash('ไม่ได้บันทึก — ต้องเชื่อมต่อ RVC-ONE ให้ได้ก่อน: ' . $ex->getMessage(), 'bad');
            return;
        }
    }
    set_setting('login_mode', $mode);
    audit('login_mode', $mode);
    flash($mode === 'sso' ? 'บันทึกแล้ว ผู้ใช้ทั่วไปเข้าได้ผ่าน RVC-ONE เท่านั้น' : 'บันทึกแล้ว ใช้ได้ทั้ง RVC-ONE และรหัสผ่าน');
}

function save_oa_secret(#[SensitiveParameter] string $secret): void
{
    $warn = '';
    try {
        oa_check_secret($secret);
    } catch (OaException $ex) {
        if ($ex->error === 'invalid_client') {
            flash('ไม่ได้บันทึก — ' . $ex->getMessage(), 'bad');
            return;
        }
        $warn = $ex->getMessage(); // RVC-ONE ล่ม: บันทึกไว้ก่อน แล้วทดสอบภายหลังได้
    }
    set_setting('oa_client_secret_enc', encrypt_secret($secret));
    audit('oa_secret', 'บันทึก');
    if ($warn === '') flash('บันทึกแล้ว และ RVC-ONE ยืนยันว่า client secret ถูกต้อง');
    else flash("บันทึกแล้ว แต่ยังตรวจสอบไม่ได้ — $warn", 'warn');
}
