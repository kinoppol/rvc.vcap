<?php
declare(strict_types=1);

require_once APP_DIR . '/pages/auth.php';
require_once APP_DIR . '/pages/student.php';

const STAFF_ROLES = ['staff', 'committee', 'admin'];

/** กำหนดสิทธิ์ให้บุคลากรที่ซิงค์จาก RVC-ONE */
function set_staff_role(int $id, string $role): bool
{
    if (!in_array($role, STAFF_ROLES, true) || $id === (int)current_user()['id']) return false;
    $old = val("SELECT role FROM users WHERE id=? AND oa_user_id IS NOT NULL AND role IN ('staff','committee','admin')", [$id]);
    if ($old === null) return false;
    update('users', ['role' => $role], 'id=?', [$id]);
    audit('user_role', "$old → $role", $id);
    return true;
}

function run_oa_sync(bool $full): void
{
    set_time_limit(0);
    ignore_user_abort(true);
    session_write_close(); // ไม่ให้แท็บอื่นค้างระหว่างรอ RVC-ONE
    try {
        $msg = ['ซิงค์แล้ว — ' . oa_sync_summary(oa_sync($full)), 'ok'];
    } catch (OaException $ex) {
        $msg = ['ซิงค์ไม่สำเร็จ — ' . $ex->getMessage(), 'bad'];
    }
    session_start();
    flash(...$msg);
}

function set_user_status(int $id, string $status): bool
{
    if (!in_array($status, ['active', 'disabled'], true) || $id === (int)current_user()['id']) return false;
    q('UPDATE users SET status=?, oa_prev_status=NULL WHERE id=?', [$status, $id]);
    audit('user_status', $status, $id);
    return true;
}

/** นำเข้า CSV: รหัสนักศึกษา,ชื่อ-นามสกุล,รหัสผ่านเริ่มต้น,สถานศึกษา,ระดับ,สาขาวิชา */
function import_students(string $path): array
{
    $h = fopen($path, 'r');
    $ok = 0;
    $skip = [];
    $line = 0;
    while (($r = fgetcsv($h, 2000, ',', '"', '')) !== false) {
        $line++;
        if ($line === 1) {
            $r[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$r[0]);
            if (!preg_match('/^[A-Za-z0-9_.\-]{3,60}$/', trim($r[0]))) continue; // แถวหัวตาราง
        }
        [$code, $name, $pass, $college, $level, $major] = array_map(fn($v) => trim((string)$v), array_pad($r, 6, ''));
        if ($code === '' && $name === '') continue;
        if (!mb_check_encoding(implode('', $r), 'UTF-8')) { $skip[] = "แถว $line: ไฟล์ต้องเป็น UTF-8"; continue; }
        if (!preg_match('/^[A-Za-z0-9_.\-]{3,60}$/', $code) || $name === '' || strlen($pass) < 8) { $skip[] = "แถว $line: ข้อมูลไม่ครบหรือรหัสผ่านสั้นกว่า 8 ตัว"; continue; }
        if (val('SELECT 1 FROM users WHERE username=?', [$code])) { $skip[] = "แถว $line: $code มีอยู่แล้ว"; continue; }
        $id = create_user('student', $code, $pass, mb_substr($name, 0, 150), 'active', ['must_change_password' => 1]);
        update('profiles', ['student_code' => mb_substr($code, 0, 20), 'college' => mb_substr($college, 0, 200), 'level' => mb_substr($level, 0, 20), 'major' => mb_substr($major, 0, 150)], 'user_id=?', [$id]);
        $ok++;
    }
    fclose($h);
    return [$ok, $skip];
}

function page_users(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = input('action');
        $id = (int)input('id');
        if ($action === 'status') {
            flash(set_user_status($id, input('status')) ? 'อัปเดตสถานะแล้ว' : 'ไม่สามารถเปลี่ยนสถานะบัญชีนี้', 'ok');
        } elseif ($action === 'role') {
            $ok = set_staff_role($id, input('role'));
            flash($ok ? 'เปลี่ยนสิทธิ์แล้ว' : 'ไม่สามารถเปลี่ยนสิทธิ์บัญชีนี้', $ok ? 'ok' : 'bad');
        } elseif ($action === 'oa_sync') {
            run_oa_sync(input('mode') === 'full');
        } elseif ($action === 'reset') {
            $temp = bin2hex(random_bytes(5));
            update('users', ['password_hash' => password_hash($temp, PASSWORD_DEFAULT), 'must_change_password' => 1], 'id=? AND id<>?', [$id, current_user()['id']]);
            audit('password_reset', '', $id);
            flash("รหัสผ่านชั่วคราว: $temp (แสดงครั้งเดียว ผู้ใช้ต้องเปลี่ยนเมื่อเข้าสู่ระบบ)", 'warn');
        } elseif ($action === 'create') {
            $role = input('role');
            $name = input('username', 60);
            $pass = (string)($_POST['password'] ?? '');
            if (!isset(ROLES[$role]) || !preg_match('/^[A-Za-z0-9_.\-]{3,60}$/', $name) || strlen($pass) < 8 || input('display_name') === '') flash('ข้อมูลไม่ครบ (รหัสผ่าน 8 ตัวขึ้นไป)', 'bad');
            elseif (val('SELECT 1 FROM users WHERE username=?', [$name])) flash('ชื่อผู้ใช้ซ้ำ', 'bad');
            else {
                audit('user_create', $role, create_user($role, $name, $pass, input('display_name', 150), 'active', ['org_name' => input('org_name', 200), 'must_change_password' => 1]));
                flash('สร้างบัญชีแล้ว');
            }
        } elseif ($action === 'import' && is_uploaded_file($_FILES['csv']['tmp_name'] ?? '')) {
            set_time_limit(300);
            [$ok, $skip] = import_students($_FILES['csv']['tmp_name']);
            audit('import_students', "$ok รายการ");
            flash("นำเข้าสำเร็จ $ok คน");
            foreach (array_slice($skip, 0, 10) as $m) flash($m, 'warn');
        }
        redirect(list_url('users'));
    }
    $roleSelect = function (string $selected = '', array $only = []) {
        echo '<select name="role">';
        foreach ($only ?: array_keys(ROLES) as $k) echo '<option value="' . $k . '"' . ($k === $selected ? ' selected' : '') . '>' . e(ROLES[$k]) . '</option>';
        echo '</select>';
    };
    $statuses = ['active' => 'ใช้งาน', 'pending' => 'รออนุมัติ', 'disabled' => 'ระงับ'];
    $d = dt_load(['page' => 'users', 'select' => 'u.*', 'from' => 'users u', 'order' => "u.status='pending' DESC, u.id DESC",
        'search' => ['u.username', 'u.display_name', 'u.org_name', 'u.email', 'u.phone'], 'placeholder' => 'ค้นหาชื่อผู้ใช้ ชื่อ หน่วยงาน อีเมล หรือโทรศัพท์',
        'filters' => ['role' => ['ทุกประเภท', ROLES, 'u.role=?'], 'status' => ['ทุกสถานะ', $statuses, 'u.status=?'],
            'source' => ['ทุกแหล่งบัญชี', ['oa' => 'RVC-ONE', 'local' => 'เฉพาะ VCAP'], ['oa' => 'u.oa_user_id IS NOT NULL', 'local' => 'u.oa_user_id IS NULL']]],
        'sort' => ['username' => 'u.username', 'name' => 'u.display_name', 'role' => 'u.role', 'status' => 'u.status', 'login' => 'u.last_login_at']]);
    page('ผู้ใช้งาน', function () use ($d, $roleSelect, $statuses) {
        $me = (int)current_user()['id'];
        page_head('ผู้ใช้งาน', function () {
            modal_button('m-sync', 'ซิงค์ RVC-ONE', 'refresh');
            modal_button('m-import', 'นำเข้า CSV', 'inbox');
            modal_button('m-create', 'เพิ่มบัญชี', 'plus', 'btn primary');
        });
        modal('m-create', 'เพิ่มบัญชี', function () use ($roleSelect) { ?>
          <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="create">
            <div class="grid2">
              <label>ประเภท<?php $roleSelect(); ?></label>
              <label>ชื่อผู้ใช้<input name="username" required></label>
              <label>ชื่อ-นามสกุล<input name="display_name" required></label>
              <label>รหัสผ่านเริ่มต้น<input name="password" required minlength="8"></label>
            </div><label>หน่วยงาน<input name="org_name"></label><div class="row end"><button class="btn primary">สร้างบัญชี</button></div></form>
        <?php });
        modal('m-import', 'นำเข้านักศึกษาจาก CSV', function () { ?>
          <form method="post" enctype="multipart/form-data" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="import">
            <p class="muted">คอลัมน์: รหัสนักศึกษา, ชื่อ-นามสกุล, รหัสผ่านเริ่มต้น (8 ตัวขึ้นไป), สถานศึกษา, ระดับ, สาขาวิชา<br>บันทึกไฟล์เป็น CSV UTF-8 ผู้ใช้ต้องเปลี่ยนรหัสผ่านเมื่อเข้าครั้งแรก</p>
            <input type="file" name="csv" accept=".csv" required><div class="row end"><button class="btn primary">นำเข้า</button></div></form>
        <?php });
        modal('m-sync', 'ซิงค์รายชื่อจาก RVC-ONE', function () {
            $last = json_decode(setting('oa_sync_last'), true);
            if (!oa_enabled()): ?><div class="alert warn">ยังไม่ได้บันทึก client secret <a href="<?= url('oa_settings') ?>">ตั้งค่าการเชื่อมต่อ RVC-ONE</a></div>
            <?php else: ?>
              <p class="muted"><?= $last ? 'ล่าสุด ' . e(thai_date($last['at'], true)) . ' — ' . e($last['summary']) : 'ยังไม่เคยซิงค์' ?></p>
              <form method="post" class="row wrap end" data-busy="กำลังซิงค์จาก RVC-ONE อาจใช้เวลาหลายนาที"><?= csrf_field() ?><input type="hidden" name="action" value="oa_sync">
                <button class="btn" name="mode" value="full">ซิงค์ทั้งหมดใหม่</button><button class="btn primary" name="mode" value="changes">ซิงค์รายการที่เปลี่ยน</button></form>
            <?php endif;
        });
        dt_table($d, [['ชื่อผู้ใช้', 'username'], ['ชื่อ', 'name'], ['ประเภท', 'role'], ['สถานะ', 'status'], ['เข้าใช้ล่าสุด', 'login'], ['']], function (array $u) use ($me, $roleSelect, $statuses) {
            $id = (int)$u['id']; ?>
          <td><?= e($u['username']) ?></td>
          <td><?= e($u['display_name']) ?><br><small class="muted"><?= e(implode(' · ', array_filter([$u['org_name'], $u['org_detail'], $u['phone'], $u['email']]))) ?></small></td>
          <td><?= e(ROLES[$u['role']]) ?><?php if (!empty($u['oa_user_id'])): ?><br><small class="muted">RVC-ONE</small><?php endif; ?></td>
          <td><span class="badge <?= ['active' => 'ok', 'pending' => 'warn', 'disabled' => 'bad'][$u['status']] ?>"><?= $statuses[$u['status']] ?></span></td>
          <td class="nowrap muted"><?= e(thai_date($u['last_login_at'], true)) ?: '-' ?></td>
          <td><div class="row end">
            <?php if ($u['role'] === 'student'): ?><a class="btn tiny" href="<?= url('portfolio', ['id' => $id]) ?>">e-Portfolio</a><?php endif;
            if ($u['status'] === 'active' && $u['role'] !== 'admin') impersonate_button($id, $u['display_name']);
            if ($id !== $me):
                if (!empty($u['oa_user_id']) && in_array($u['role'], STAFF_ROLES, true)) {
                    modal_button("m-role-$id", 'สิทธิ์', '', 'btn tiny');
                    modal("m-role-$id", 'กำหนดสิทธิ์: ' . $u['display_name'], function () use ($id, $u, $roleSelect) { ?>
                      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= $id ?>">
                        <label>สิทธิ์<?php $roleSelect($u['role'], STAFF_ROLES); ?></label>
                        <p class="muted">กรรมการทุนเห็นข้อมูลครอบครัวของผู้สมัครทุน และผู้ดูแลเห็นข้อมูลทั้งหมด</p>
                        <div class="row end"><button class="btn primary">บันทึกสิทธิ์</button></div></form>
                    <?php });
                } ?>
              <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="status" value="<?= $u['status'] === 'active' ? 'disabled' : 'active' ?>">
                <button class="btn tiny <?= $u['status'] === 'pending' ? 'primary' : '' ?>" name="action" value="status"><?= ['active' => 'ระงับ', 'pending' => 'อนุมัติ', 'disabled' => 'เปิดใช้'][$u['status']] ?></button>
                <button class="btn tiny" name="action" value="reset" data-confirm="ตั้งรหัสผ่านชั่วคราวให้บัญชีนี้?">รีเซ็ตรหัส</button></form>
            <?php endif; ?></div></td>
        <?php });
    });
}

function page_verify(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('students'));
    $k = input('s');
    $uid = (int)input('uid');
    if (isset(sections()[$k])) {
        $on = input('on') === '1';
        update($k, ['verified_at' => $on ? date('Y-m-d H:i:s') : null, 'verified_by' => $on ? current_user()['id'] : null], 'id=? AND user_id=?', [(int)input('id'), $uid]);
        audit('verify', "$k #" . (int)input('id') . ($on ? ' รับรอง' : ' ยกเลิก'), $uid);
    }
    redirect(url('portfolio', ['id' => $uid]));
}

function page_settings(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $base = input('base_url', 300);
        if ($base !== '' && !preg_match('~^https?://[^\s?#]+$~i', $base)) flash('URL ต้องขึ้นต้นด้วย http:// หรือ https://', 'bad');
        else {
            set_setting('base_url', $base);
            set_setting('colleges', input('colleges', 4000));
            set_setting('student_register', empty($_POST['student_register']) ? '0' : '1');
            audit('settings');
            flash('บันทึกการตั้งค่าแล้ว');
        }
        redirect(url('settings'));
    }
    page('ตั้งค่า', function () { ?>
      <h1>ตั้งค่าระบบ</h1>
      <form method="post" class="card form"><?= csrf_field() ?>
        <label>URL ของระบบ (ใช้สร้างลิงก์และ QR-Code)<input name="base_url" value="<?= e(setting('base_url')) ?>" placeholder="https://example.ac.th/rvc.vcap/"></label>
        <p class="muted">ค่าที่ระบบตรวจพบตอนนี้: <?= e(base_url()) ?></p>
        <label>รายชื่อสถานศึกษา (บรรทัดละ 1 แห่ง)<textarea name="colleges" rows="8"><?= e(implode("\n", colleges())) ?></textarea></label>
        <label class="check"><input type="checkbox" name="student_register" value="1" <?= setting('student_register', '1') === '1' ? 'checked' : '' ?>> ให้นักศึกษาสมัครบัญชีเองได้ (ต้องรออนุมัติ)</label>
        <div class="row"><button class="btn primary">บันทึก</button></div>
      </form>
    <?php });
}

function vcop_rows(): array
{
    $out = [];
    foreach (rows("SELECT p.* FROM profiles p JOIN users u ON u.id=p.user_id WHERE u.status='active' AND p.consent_vcop=1 ORDER BY p.college, p.student_code") as $p) {
        $exp = row('SELECT * FROM experiences WHERE user_id=? ORDER BY COALESCE(end_date,\'9999-12-31\') DESC, start_date DESC LIMIT 1', [$p['user_id']]) ?? [];
        $out[] = [
            'citizen_id' => decrypt_secret($p['citizen_id_enc']), 'student_code' => $p['student_code'], 'prefix' => $p['prefix'], 'name_th' => $p['name_th'],
            'birthdate' => $p['birthdate'], 'college' => $p['college'], 'level' => $p['level'], 'department' => $p['department'], 'major' => $p['major'],
            'gpa' => $p['gpa'], 'study_status' => $p['study_status'], 'grad_year' => $p['grad_year'], 'seeking' => $p['seeking'],
            'phone' => $p['phone'], 'email' => $p['email'], 'line_id' => $p['line_id'],
            'latest_work_type' => $exp['kind'] ?? '', 'latest_position' => $exp['position'] ?? '', 'latest_organization' => $exp['organization'] ?? '',
            'latest_start' => $exp['start_date'] ?? '', 'latest_end' => $exp['end_date'] ?? '',
        ];
    }
    return $out;
}

/** กันสูตรทำงานเมื่อเปิด CSV ด้วย Excel */
function csv_safe(mixed $v): string
{
    $v = (string)$v;
    return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
}

function page_export(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = vcop_rows();
        $format = input('format') === 'json' ? 'json' : 'csv';
        audit('export_vcop', count($data) . " รายการ ($format)");
        header('Cache-Control: no-store');
        header('Content-Disposition: attachment; filename="vcap-vcop-' . date('Ymd-His') . ".$format\"");
        if ($format === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['generated_at' => date('c'), 'students' => $data], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        } else {
            header('Content-Type: text/csv; charset=utf-8');
            $h = fopen('php://output', 'w');
            fwrite($h, "\xEF\xBB\xBF");
            if ($data) fputcsv($h, array_keys($data[0]), ',', '"', '');
            foreach ($data as $r) fputcsv($h, array_map('csv_safe', $r), ',', '"', '');
        }
        exit;
    }
    $n = (int)val("SELECT COUNT(*) FROM profiles p JOIN users u ON u.id=p.user_id WHERE u.status='active' AND p.consent_vcop=1");
    page('ส่งออก V-COP', function () use ($n) { ?>
      <h1>ส่งออกข้อมูลสำหรับ V-COP</h1>
      <div class="card">
        <p>มีนักศึกษาที่ยินยอมให้ส่งข้อมูล <b><?= $n ?></b> คน</p>
        <div class="alert warn">ไฟล์มีเลขประจำตัวประชาชนและข้อมูลติดต่อ เก็บในที่ปลอดภัยและลบเมื่อส่งเสร็จ ระบบยังไม่ได้เชื่อมต่อ <a href="https://v-cop.go.th/" target="_blank" rel="noopener">v-cop.go.th</a> โดยอัตโนมัติ ให้ตรวจคอลัมน์ให้ตรงกับแบบฟอร์มของ V-COP ก่อนนำเข้า</div>
        <form method="post" class="row"><?= csrf_field() ?><button class="btn primary" name="format" value="csv">ดาวน์โหลด CSV</button><button class="btn" name="format" value="json">ดาวน์โหลด JSON</button></form>
      </div>
    <?php });
}

function page_audit(): void
{
    $actions = array_column(rows('SELECT DISTINCT action FROM audit_logs ORDER BY action'), 'action', 'action');
    $d = dt_load(['page' => 'audit', 'select' => 'a.*, u.username, u.display_name', 'from' => 'audit_logs a LEFT JOIN users u ON u.id=a.user_id', 'order' => 'a.id DESC',
        'search' => ['u.username', 'u.display_name', 'a.detail', 'a.ip'], 'placeholder' => 'ค้นหาผู้ใช้ รายละเอียด หรือ IP',
        'filters' => ['action' => ['ทุกการกระทำ', $actions, 'a.action=?'],
            'days' => ['ทุกช่วงเวลา', ['1' => '24 ชั่วโมงล่าสุด', '7' => '7 วันล่าสุด', '30' => '30 วันล่าสุด'], 'a.created_at > NOW() - INTERVAL ? DAY']],
        'sort' => ['time' => 'a.id', 'user' => 'u.username', 'action' => 'a.action']]);
    page('บันทึกการใช้งาน', function () use ($d) {
        page_head('บันทึกการใช้งาน');
        dt_table($d, [['เวลา', 'time'], ['ผู้ใช้', 'user'], ['การกระทำ', 'action'], ['รายละเอียด'], ['IP']], function (array $a) { ?>
          <td class="nowrap"><?= e(thai_date($a['created_at'], true)) ?></td><td><?= e($a['username'] ?? '-') ?></td><td><?= e($a['action']) ?></td>
          <td><?= e(mb_strimwidth((string)$a['detail'], 0, 200, '…')) ?></td><td><?= e($a['ip']) ?></td>
        <?php });
    });
}
