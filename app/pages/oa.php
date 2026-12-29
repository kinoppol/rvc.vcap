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
        } elseif ($fixed) {
            flash('secret ถูกกำหนดที่ config.php หรือ environment variable ต้องแก้ที่นั่น', 'bad');
        } elseif ($action === 'clear') {
            set_setting('oa_client_secret_enc', '');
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
          <form method="post" class="form" autocomplete="off" data-busy="กำลังตรวจสอบกับ RVC-ONE"><?= csrf_field() ?><input type="hidden" name="action" value="save">
            <label><?= $ready ? 'secret ใหม่ (แทนที่ค่าเดิม)' : 'Client secret' ?><input type="password" name="client_secret" required minlength="8" maxlength="300" autocomplete="new-password" spellcheck="false"></label>
            <p class="muted">ระบบตรวจกับ RVC-ONE ก่อนบันทึก เก็บแบบเข้ารหัส และไม่แสดงค่านี้อีก</p>
            <div class="row"><button class="btn primary">ตรวจสอบและบันทึก</button></div></form>
        <?php endif; ?>
        <?php if ($ready): ?><div class="row" style="margin-top:12px">
          <form method="post" data-busy="กำลังทดสอบการเชื่อมต่อ"><?= csrf_field() ?><input type="hidden" name="action" value="test"><button class="btn">ทดสอบการเชื่อมต่อ</button></form>
          <?php if (!$fixed): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear"><button class="btn danger" data-confirm="ลบ client secret? ผู้ใช้จะเข้าสู่ระบบผ่าน RVC-ONE ไม่ได้จนกว่าจะบันทึกใหม่">ลบ secret</button></form><?php endif; ?>
        </div><?php endif; ?></div>
      <div class="card"><h2>ค่าสำหรับกรอกที่ RVC-ONE</h2>
        <dl class="dl"><dt>Client ID</dt><dd><code><?= e(oa_config('OA_CLIENT_ID')) ?></code></dd>
          <dt>Redirect URI</dt><dd><code><?= e(oa_config('OA_REDIRECT_URI')) ?></code></dd>
          <dt>URL เริ่ม SSO ของแอป</dt><dd><code><?= e($start) ?></code></dd></dl></div>
    <?php });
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
