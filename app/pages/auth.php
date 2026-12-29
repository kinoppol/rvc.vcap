<?php
declare(strict_types=1);

function start_user_session(array $u, bool $sso = false): void
{
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$u['id']] + ($sso ? ['sso' => true] : []);
    q('UPDATE users SET last_login_at=NOW() WHERE id=?', [$u['id']]);
    current_user(true);
    audit('login', $sso ? 'RVC-ONE' : '');
}

function page_login(): void
{
    if (current_user()) redirect(url());
    $ssoOnly = sso_only();
    $back = url('login', $ssoOnly ? ['admin' => 1] : []);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = input('username', 60);
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $fails = (int)val('SELECT COUNT(*) FROM login_attempts WHERE username=? AND ip=? AND created_at > NOW() - INTERVAL 15 MINUTE', [$name, $ip]);
        if ($fails >= 8) {
            flash('ลองผิดหลายครั้งเกินไป กรุณารอ 15 นาที', 'bad');
            redirect($back);
        }
        $u = row('SELECT * FROM users WHERE username=?', [$name]);
        if ($u && password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
            if ($ssoOnly && $u['role'] !== 'admin') {
                flash('บัญชีนี้ต้องลงชื่อเข้าใช้ผ่านระบบ RVC-ONE การใช้รหัสผ่านเปิดเฉพาะผู้ดูแลระบบ', 'warn');
                redirect(url('login'));
            }
            if ($u['status'] !== 'active') {
                flash($u['status'] === 'pending' ? 'บัญชีนี้รอผู้ดูแลอนุมัติ' : 'บัญชีนี้ถูกระงับการใช้งาน', 'warn');
                redirect(url('login'));
            }
            start_user_session($u);
            q('DELETE FROM login_attempts WHERE username=? OR created_at < NOW() - INTERVAL 1 DAY', [$name]);
            redirect(url());
        }
        insert('login_attempts', ['username' => $name, 'ip' => $ip]);
        flash('ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง', 'bad');
        redirect($back);
    }
    $adminForm = $ssoOnly && isset($_GET['admin']);
    page('เข้าสู่ระบบ', function () use ($ssoOnly, $adminForm) { ?>
      <div class="card auth">
        <h1><?= $adminForm ? 'เข้าสู่ระบบสำหรับผู้ดูแล' : 'เข้าสู่ระบบ' ?></h1>
        <?php if ($adminForm): ?>
          <p class="muted">ใช้เมื่อ RVC-ONE มีปัญหา เฉพาะบัญชีผู้ดูแลระบบ</p>
        <?php elseif (oa_enabled()): ?>
          <a class="btn primary block" href="auth/login.php">ลงชื่อเข้าใช้ผ่านระบบ RVC-ONE</a>
          <?php if (!$ssoOnly): ?><p class="muted center">หรือใช้บัญชีของ VCAP</p><?php endif; ?>
        <?php endif; ?>
        <?php if (!$ssoOnly || $adminForm): ?>
        <form method="post" class="form">
          <?= csrf_field() ?>
          <label><?= $adminForm ? 'ชื่อผู้ใช้' : 'ชื่อผู้ใช้ (นักศึกษาใช้รหัสประจำตัว)' ?><input name="username" required autofocus autocomplete="username"></label>
          <label>รหัสผ่าน<input type="password" name="password" required autocomplete="current-password"></label>
          <button class="btn primary block">เข้าสู่ระบบ</button>
        </form>
        <?php endif; ?>
        <?php if ($adminForm): ?><p class="muted center"><a href="<?= url('login') ?>">กลับไปเข้าสู่ระบบผ่าน RVC-ONE</a></p>
        <?php elseif ($ssoOnly): ?><p class="muted center" style="margin-top:16px"><a href="<?= url('login', ['admin' => 1]) ?>">ลงชื่อเข้าใช้ด้วยรหัสผ่าน (เฉพาะผู้ดูแลระบบ)</a></p>
        <?php else: ?><p class="muted center">ยังไม่มีบัญชี? <a href="<?= url('register') ?>">สมัครใช้งาน</a></p><?php endif; ?>
      </div>
    <?php });
}

function page_register(): void
{
    if (current_user()) redirect(url());
    if (sso_only()) {
        flash('ระบบเปิดให้เข้าใช้ผ่าน RVC-ONE เท่านั้น จึงปิดรับสมัครบัญชี', 'warn');
        redirect(url('login'));
    }
    $allowed = ['company' => 'สถานประกอบการ', 'committee' => 'กรรมการทุนการศึกษา'];
    if (setting('student_register', '1') === '1') $allowed = ['student' => 'นักเรียน/นักศึกษา'] + $allowed;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $role = input('role');
        $name = input('username', 60);
        $pass = (string)($_POST['password'] ?? '');
        $display = input('display_name', 150);
        $errors = [];
        if (!isset($allowed[$role])) $errors[] = 'ประเภทผู้ใช้ไม่ถูกต้อง';
        if (!preg_match('/^[A-Za-z0-9_.\-]{3,60}$/', $name)) $errors[] = 'ชื่อผู้ใช้ต้องเป็น A-Z หรือ 0-9 อย่างน้อย 3 ตัว';
        if (strlen($pass) < 8) $errors[] = 'รหัสผ่านต้องยาวอย่างน้อย 8 ตัวอักษร';
        if ($display === '') $errors[] = 'กรุณากรอกชื่อ-นามสกุล';
        if ($role !== 'student' && input('org_name') === '') $errors[] = 'กรุณากรอกชื่อหน่วยงาน/สถานประกอบการ';
        if (empty($_POST['accept'])) $errors[] = 'กรุณายอมรับข้อตกลงการใช้ข้อมูล';
        if (!$errors && val('SELECT id FROM users WHERE username=?', [$name])) $errors[] = 'ชื่อผู้ใช้นี้ถูกใช้แล้ว';
        if ($errors) {
            foreach ($errors as $m) flash($m, 'bad');
            $_SESSION['old'] = array_intersect_key($_POST, array_flip(['role', 'username', 'display_name', 'org_name', 'org_detail', 'phone', 'email']));
            redirect(url('register'));
        }
        create_user($role, $name, $pass, $display, 'pending', [
            'org_name' => input('org_name', 200), 'org_detail' => input('org_detail', 500),
            'phone' => input('phone', 30), 'email' => input('email', 150),
        ]);
        flash('ส่งคำขอสมัครแล้ว รอผู้ดูแลระบบอนุมัติก่อนเข้าใช้งาน');
        redirect(url('login'));
    }
    $old = $_SESSION['old'] ?? [];
    unset($_SESSION['old']);
    page('สมัครใช้งาน', function () use ($allowed, $old) {
        $v = fn($k) => e($old[$k] ?? ''); ?>
      <div class="card auth wide">
        <h1>สมัครใช้งาน</h1>
        <form method="post" class="form">
          <?= csrf_field() ?>
          <label>ประเภทผู้ใช้<select name="role" data-role-select>
            <?php foreach ($allowed as $k => $l): ?><option value="<?= $k ?>" <?= ($old['role'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
          </select></label>
          <div class="grid2">
            <label>ชื่อผู้ใช้ (นักศึกษาใช้รหัสประจำตัว)<input name="username" value="<?= $v('username') ?>" required></label>
            <label>รหัสผ่าน (8 ตัวขึ้นไป)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
          </div>
          <label>ชื่อ-นามสกุล<input name="display_name" value="<?= $v('display_name') ?>" required></label>
          <div data-org class="form">
            <label>ชื่อหน่วยงาน / สถานประกอบการ<input name="org_name" value="<?= $v('org_name') ?>"></label>
            <label>รายละเอียด (ประเภทกิจการ ที่ตั้ง หรือตำแหน่งกรรมการ)<input name="org_detail" value="<?= $v('org_detail') ?>"></label>
          </div>
          <div class="grid2">
            <label>โทรศัพท์<input name="phone" value="<?= $v('phone') ?>"></label>
            <label>อีเมล<input type="email" name="email" value="<?= $v('email') ?>"></label>
          </div>
          <label class="check"><input type="checkbox" name="accept" value="1" required> ข้าพเจ้ายอมรับการเก็บและใช้ข้อมูลตามวัตถุประสงค์ของระบบ และจะไม่นำข้อมูลของผู้อื่นไปใช้นอกเหนือการพิจารณารับสมัครงาน ฝึกงาน หรือทุนการศึกษา</label>
          <button class="btn primary block">ส่งคำขอสมัคร</button>
        </form>
      </div>
    <?php });
}

function create_user(string $role, string $username, string $password, string $display, string $status = 'active', array $extra = []): int
{
    $id = insert('users', ['username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role' => $role, 'status' => $status, 'display_name' => $display] + $extra);
    if ($role === 'student') ensure_profile($id, $display, $username);
    return $id;
}

/** ผู้ดูแลเข้าใช้งานในฐานะผู้ใช้อื่น ไม่อนุญาตให้สวมสิทธิ์ผู้ดูแลด้วยกัน */
function page_impersonate(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('users'));
    $admin = current_user();
    $t = row("SELECT * FROM users WHERE id=? AND status='active' AND role<>'admin'", [(int)input('id')]);
    if (!$t) {
        flash('สวมสิทธิ์ได้เฉพาะบัญชีที่ใช้งานอยู่และไม่ใช่ผู้ดูแลระบบ', 'bad');
        redirect(url('users'));
    }
    audit('impersonate_start', "{$t['username']} ({$t['display_name']})", (int)$t['id']);
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$t['id'], 'impersonator' => (int)$admin['id'], 'impersonator_sso' => !empty($_SESSION['sso'])];
    redirect(url());
}

function page_unimpersonate(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !impersonator()) redirect(url());
    $t = current_user();
    session_regenerate_id(true);
    restore_admin_session();
    impersonator(true);
    current_user(true);
    audit('impersonate_end', "{$t['username']} ({$t['display_name']})", (int)$t['id']);
    flash('คืนสิทธิ์ผู้ดูแลระบบแล้ว');
    redirect(url('users'));
}

function page_logout(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (impersonator()) audit('impersonate_end', 'ออกจากระบบ', (int)current_user()['id']);
        $_SESSION = [];
        session_regenerate_id(true);
    }
    redirect(url());
}

function page_password(): void
{
    $u = current_user();
    if (impersonator()) {
        flash('เปลี่ยนรหัสผ่านของผู้อื่นระหว่างสวมสิทธิ์ไม่ได้', 'warn');
        redirect(url());
    }
    if ($u['password_hash'] === OA_NO_PASSWORD) {
        flash('บัญชีนี้เข้าสู่ระบบผ่าน RVC-ONE กรุณาเปลี่ยนรหัสผ่านที่ RVC-ONE', 'warn');
        redirect(url());
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $new = (string)($_POST['new'] ?? '');
        if (!password_verify((string)($_POST['current'] ?? ''), $u['password_hash'])) flash('รหัสผ่านเดิมไม่ถูกต้อง', 'bad');
        elseif (strlen($new) < 8 || $new !== (string)($_POST['new2'] ?? '')) flash('รหัสผ่านใหม่ต้องยาว 8 ตัวขึ้นไปและตรงกันทั้งสองช่อง', 'bad');
        elseif (password_verify($new, $u['password_hash'])) flash('รหัสผ่านใหม่ต้องไม่ซ้ำรหัสเดิม', 'bad');
        else {
            update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT), 'must_change_password' => 0], 'id=?', [$u['id']]);
            session_regenerate_id(true);
            audit('password_change');
            flash('เปลี่ยนรหัสผ่านแล้ว');
            redirect(url());
        }
        redirect(url('password'));
    }
    page('เปลี่ยนรหัสผ่าน', function () { ?>
      <div class="card auth">
        <h1>เปลี่ยนรหัสผ่าน</h1>
        <form method="post" class="form">
          <?= csrf_field() ?>
          <label>รหัสผ่านเดิม<input type="password" name="current" required></label>
          <label>รหัสผ่านใหม่<input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
          <label>ยืนยันรหัสผ่านใหม่<input type="password" name="new2" required minlength="8" autocomplete="new-password"></label>
          <button class="btn primary block">บันทึก</button>
        </form>
      </div>
    <?php });
}

function page_home(): void
{
    $u = current_user();
    if (!$u) {
        page('หน้าแรก', function () { ?>
          <section class="hero">
            <span class="pill">e-Portfolio อาชีวศึกษาจังหวัดร้อยเอ็ด</span>
            <h1>เก็บทุกฝีมือ<br><em>ส่งต่อสู่การมีงานทำ</em></h1>
            <p>รวมประวัติการศึกษา การฝึกงาน ผลงาน และทักษะไว้ที่เดียว พิมพ์เป็นเอกสารสวย ๆ พร้อม QR Code ให้สถานประกอบการตรวจดูได้</p>
            <div class="row center"><a class="btn primary big" href="<?= url('login') ?>">เข้าสู่ระบบ</a><?php if (!sso_only()): ?><a class="btn big" href="<?= url('register') ?>">สมัครใช้งาน</a><?php endif; ?></div>
          </section>
          <div class="grid3">
            <div class="card feature"><span class="stat-ico"><?= icon('graduation') ?></span><h3>นักเรียนนักศึกษา</h3><p>สร้างแฟ้มผลงาน เลือกรูปแบบ พิมพ์สมัครงาน สมัครฝึกงาน และขอทุน</p></div>
            <div class="card feature"><span class="stat-ico"><?= icon('building') ?></span><h3>สถานประกอบการ</h3><p>ประกาศรับสมัคร ค้นหาผู้มีทักษะตรงงาน และดูแฟ้มผลงานของผู้ที่อนุญาต</p></div>
            <div class="card feature"><span class="stat-ico"><?= icon('award') ?></span><h3>กรรมการทุน</h3><p>พิจารณาใบสมัครพร้อมผลงานและข้อมูลครอบครัวที่ผู้สมัครยินยอมให้ดู</p></div>
          </div>
        <?php });
        return;
    }
    require APP_DIR . '/pages/dashboard.php';
    page_dashboard($u);
}
