<?php
declare(strict_types=1);

function me(): array
{
    $u = current_user();
    return ensure_profile((int)$u['id'], $u['display_name'], $u['username']);
}

function colleges(): array
{
    return array_filter(array_map('trim', explode("\n", setting('colleges', implode("\n", [
        'วิทยาลัยอาชีวศึกษาร้อยเอ็ด', 'วิทยาลัยเทคนิคร้อยเอ็ด', 'วิทยาลัยการอาชีพพนมไพร', 'วิทยาลัยการอาชีพเกษตรวิสัย',
        'วิทยาลัยเกษตรและเทคโนโลยีร้อยเอ็ด', 'วิทยาลัยสารพัดช่างร้อยเอ็ด'])))));
}

function page_profile(): void
{
    $p = me();
    $uid = (int)$p['user_id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = [];
        foreach (['student_code' => 20, 'prefix' => 20, 'name_th' => 150, 'name_en' => 150, 'nickname' => 50, 'headline' => 200, 'phone' => 30, 'email' => 150,
                     'line_id' => 60, 'address' => 400, 'college' => 200, 'level' => 20, 'major' => 150, 'department' => 150, 'year_level' => 10, 'study_status' => 30, 'seeking' => 30] as $k => $max) {
            $data[$k] = input($k, $max);
        }
        $data['about'] = input('about', 3000);
        $errors = [];
        if ($data['name_th'] === '') $errors[] = 'กรุณากรอกชื่อ-นามสกุล';
        $bd = input('birthdate');
        $data['birthdate'] = preg_match('/^\d{4}-\d\d-\d\d$/', $bd) && strtotime($bd) ? $bd : null;
        $gpa = input('gpa');
        $data['gpa'] = is_numeric($gpa) && $gpa >= 0 && $gpa <= 4 ? $gpa : null;
        $gy = input('grad_year');
        $data['grad_year'] = ctype_digit($gy) && $gy >= 2480 && $gy <= 2700 ? $gy : null;
        $cid = preg_replace('/\D/', '', input('citizen_id', 20));
        if ($cid !== '') {
            if (strlen($cid) !== 13) $errors[] = 'เลขประจำตัวประชาชนต้องมี 13 หลัก';
            else $data['citizen_id_enc'] = encrypt_secret($cid);
        }
        try {
            $photo = store_upload('photo', true);
            if ($photo) {
                delete_upload($p['photo']);
                $data['photo'] = $photo;
            }
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
        if ($errors) {
            foreach ($errors as $m) flash($m, 'bad');
        } else {
            update('profiles', $data, 'user_id=?', [$uid]);
            update('users', ['display_name' => $data['name_th']], 'id=?', [$uid]);
            flash('บันทึกข้อมูลแล้ว');
        }
        redirect(url('profile'));
    }
    page('ข้อมูลส่วนตัว', function () use ($p) {
        $f = function (string $k, string $label, string $type = 'text', string $extra = '') use ($p) {
            echo '<label>' . e($label) . '<input type="' . $type . '" name="' . $k . '" value="' . e($p[$k]) . '" ' . $extra . '></label>';
        };
        $s = function (string $k, string $label, array $opts) use ($p) {
            echo '<label>' . e($label) . '<select name="' . $k . '"><option value="">- เลือก -</option>';
            foreach ($opts as $o) echo '<option' . ($p[$k] === $o ? ' selected' : '') . '>' . e($o) . '</option>';
            echo '</select></label>';
        }; ?>
      <h1>ข้อมูลส่วนตัว</h1>
      <form method="post" enctype="multipart/form-data" class="form">
        <?= csrf_field() ?>
        <div class="card form">
          <div class="row"><?= avatar_html($p, 'lg') ?><label class="grow">รูปถ่าย (JPG/PNG/WEBP ไม่เกิน 5 MB แนะนำชุดนักศึกษา)<input type="file" name="photo" accept="image/*"></label></div>
          <div class="grid3"><?php $s('prefix', 'คำนำหน้า', ['นาย', 'นางสาว', 'นาง']); $f('name_th', 'ชื่อ-นามสกุล (ไทย)', 'text', 'required'); $f('name_en', 'ชื่อ-นามสกุล (อังกฤษ)'); ?></div>
          <div class="grid3"><?php $f('nickname', 'ชื่อเล่น'); $f('birthdate', 'วันเกิด', 'date');
            echo '<label>เลขประชาชน (ใช้ส่ง V-COP เท่านั้น ไม่แสดงในแฟ้ม)<input name="citizen_id" inputmode="numeric" maxlength="17" autocomplete="off" placeholder="' . ($p['citizen_id_enc'] ? 'บันทึกแล้ว เว้นว่างถ้าไม่เปลี่ยน' : '13 หลัก') . '"></label>'; ?></div>
          <?php $f('headline', 'คำแนะนำตัวสั้น ๆ', 'text', 'placeholder="เช่น นักศึกษา ปวส. ไอที สนใจงานพัฒนาเว็บ"'); ?>
          <label>เกี่ยวกับฉัน<textarea name="about" rows="4"><?= e($p['about']) ?></textarea></label>
        </div>
        <div class="card form">
          <h2>การศึกษาปัจจุบัน</h2>
          <div class="grid3"><?php $f('student_code', 'รหัสนักศึกษา');
            echo '<label>สถานศึกษา<input name="college" list="colleges" value="' . e($p['college']) . '"><datalist id="colleges">';
            foreach (colleges() as $c) echo '<option value="' . e($c) . '">';
            echo '</datalist></label>';
            $s('level', 'ระดับ', ['ปวช.', 'ปวส.', 'ปริญญาตรี']); ?></div>
          <div class="grid3"><?php $f('department', 'ประเภทวิชา / คณะ'); $f('major', 'สาขาวิชา'); $f('year_level', 'ชั้นปี'); ?></div>
          <div class="grid4"><?php $f('gpa', 'เกรดเฉลี่ยสะสม', 'number', 'step="0.01" min="0" max="4"'); $s('study_status', 'สถานะ', ['กำลังศึกษา', 'กำลังฝึกงาน', 'สำเร็จการศึกษา']);
            $f('grad_year', 'ปีที่จบ (พ.ศ.)', 'number'); $s('seeking', 'กำลังมองหา', ['หาที่ฝึกงาน', 'หางานทำ', 'หางานพาร์ตไทม์', 'ศึกษาต่อ']); ?></div>
        </div>
        <div class="card form">
          <h2>การติดต่อ</h2>
          <div class="grid3"><?php $f('phone', 'โทรศัพท์', 'tel'); $f('email', 'อีเมล', 'email'); $f('line_id', 'LINE ID'); ?></div>
          <?php $f('address', 'ที่อยู่'); ?>
        </div>
        <div class="row"><button class="btn primary">บันทึก</button></div>
      </form>
    <?php });
}

function page_section(): void
{
    $p = me();
    $uid = (int)$p['user_id'];
    $k = (string)($_GET['s'] ?? 'educations');
    if (!isset(sections()[$k])) abort(404);
    $sec = sections()[$k];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int)input('id');
        try {
            if (input('action') === 'delete') {
                section_delete($k, $uid, $id);
                flash('ลบรายการแล้ว');
            } else {
                [$data, $errors] = section_validate($k, $_POST);
                if ($errors) {
                    foreach ($errors as $m) flash($m, 'bad');
                } else {
                    $file = store_upload('attachment');
                    if ($file) {
                        if ($id) delete_upload(val("SELECT attachment FROM `$k` WHERE id=? AND user_id=?", [$id, $uid]));
                        $data['attachment'] = $file;
                    }
                    section_save($k, $uid, $data, $id);
                    flash('บันทึกแล้ว');
                }
            }
        } catch (RuntimeException $ex) {
            if ($ex instanceof PDOException) throw $ex;
            flash($ex->getMessage(), 'bad');
        }
        redirect(list_url('section'));
    }
    $edit = isset($_GET['edit']) ? row("SELECT * FROM `$k` WHERE id=? AND user_id=?", [(int)$_GET['edit'], $uid]) : null;
    $title = array_values(array_intersect(['title', 'position', 'institution', 'name'], array_keys($sec['fields'])))[0];
    $text = array_keys(array_filter($sec['fields'], fn($f) => in_array($f[1], ['text', 'textarea', 'select'], true)));
    $d = dt_load(['page' => 'section', 'keep' => ['s' => $k], 'select' => '*', 'from' => "`$k`", 'where' => ['user_id=?'], 'params' => [$uid], 'order' => $sec['order'],
        'search' => array_map(fn($c) => "`$c`", $text), 'placeholder' => 'ค้นหาในหมวดนี้', 'empty' => 'ยังไม่มีรายการ กด "เพิ่มรายการ" เพื่อเริ่ม',
        'filters' => ['verified' => ['ทุกสถานะการตรวจ', ['yes' => 'ตรวจสอบแล้ว', 'no' => 'ยังไม่ตรวจสอบ'], ['yes' => 'verified_at IS NOT NULL', 'no' => 'verified_at IS NULL']]],
        'sort' => ['title' => "`$title`", 'added' => 'id']]);
    page($sec['label'], function () use ($k, $sec, $edit, $d, $title) {
        page_head('แฟ้มผลงาน', fn() => modal_button($edit ? 'm-new' : 'm-item', 'เพิ่มรายการ', 'plus', 'btn primary')); ?>
      <div class="tabs"><?php foreach (sections() as $key => $s): ?><a class="<?= $key === $k ? 'on' : '' ?>" href="<?= url('section', ['s' => $key]) ?>"><?= icon($s['icon']) ?><?= e($s['label']) ?></a><?php endforeach; ?></div>
      <?php
        modal($edit ? 'm-new' : 'm-item', 'เพิ่ม' . $sec['label'], fn() => section_form($sec, null));
        if ($edit) modal('m-item', 'แก้ไขรายการ', fn() => section_form($sec, $edit), true);
        dt_table($d, [['รายการ', 'title'], ['รายละเอียด'], ['หลักฐาน'], ['']], function (array $i) use ($k, $sec, $title) {
            $values = [];
            foreach ($sec['fields'] as $name => [, $type]) if ($name !== $title && (string)($i[$name] ?? '') !== '') $values[] = match ($type) { 'date' => e(thai_date($i[$name])), 'url' => link_html($i[$name]), default => e($i[$name]) }; ?>
          <td><b><?= e($i[$title]) ?></b></td><td class="muted"><?= implode(' · ', $values) ?></td>
          <td class="nowrap"><?php if ($i['attachment']): ?><a target="_blank" href="<?= url('file', ['f' => $i['attachment']]) ?>"><?= icon('paperclip') ?> ดูหลักฐาน</a><?php else: ?><span class="muted">-</span><?php endif; ?>
            <?= $i['verified_at'] ? '<br><span class="verified">✔ ตรวจสอบแล้ว</span>' : '' ?></td>
          <td><div class="row end"><a class="btn small" href="<?= url('section', ['s' => $k, 'edit' => $i['id']]) ?>">แก้ไข</a>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>"><button class="btn small danger" data-confirm="ลบรายการนี้?">ลบ</button></form></div></td>
        <?php });
    });
}

function section_form(array $sec, ?array $edit): void
{ ?>
  <form method="post" enctype="multipart/form-data" class="form">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="grid2">
      <?php foreach ($sec['fields'] as $name => $f):
          [$label, $type] = $f;
          $v = e($edit[$name] ?? '');
          $req = !empty($f[3]) ? 'required' : ''; ?>
        <label class="<?= $type === 'textarea' ? 'full' : '' ?>"><?= e($label) ?><?= $req ? ' *' : '' ?>
          <?php if ($type === 'select'): ?><select name="<?= $name ?>" <?= $req ?>><option value="">- เลือก -</option><?php foreach ($f[2] as $o): ?><option <?= ($edit[$name] ?? '') === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select>
          <?php elseif ($type === 'textarea'): ?><textarea name="<?= $name ?>" rows="3"><?= $v ?></textarea>
          <?php else: ?><input name="<?= $name ?>" value="<?= $v ?>" <?= $req ?> type="<?= ['date' => 'date', 'year' => 'number', 'number' => 'number', 'gpa' => 'number', 'url' => 'url'][$type] ?? 'text' ?>" <?= $type === 'gpa' ? 'step="0.01" min="0" max="4"' : ($type === 'year' ? 'min="2480" max="2700"' : '') ?>>
          <?php endif; ?>
          <?php if (!empty($f[4])): ?><small class="muted"><?= e($f[4]) ?></small><?php endif; ?>
        </label>
      <?php endforeach; ?>
      <label class="full">ไฟล์หลักฐาน (รูปหรือ PDF ไม่เกิน 5 MB) <?= !empty($edit['attachment']) ? '— มีไฟล์แล้ว เลือกใหม่เพื่อแทนที่' : '' ?><input type="file" name="attachment" accept="image/*,application/pdf"></label>
    </div>
    <?php if (!empty($edit['verified_at'])): ?><p class="alert warn">รายการนี้ผ่านการตรวจสอบแล้ว เมื่อแก้ไขจะต้องตรวจสอบใหม่</p><?php endif; ?>
    <div class="row end"><button class="btn primary">บันทึก</button></div>
  </form>
<?php }

function page_family(): void
{
    $p = me();
    $uid = (int)$p['user_id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = [];
        foreach (family_fields() as $k => $f) {
            $v = input($k, $f[1] === 'textarea' ? 3000 : 150);
            $data[$k] = match ($f[1]) {
                'money' => $v !== '' && ctype_digit($v) ? min((int)$v, 10000000) : null,
                'count' => $v !== '' && ctype_digit($v) ? min((int)$v, 30) : null,
                'select' => in_array($v, $f[2], true) ? $v : '',
                'textarea' => $v === '' ? null : $v,
                default => $v,
            };
        }
        $cols = array_keys($data);
        q('INSERT INTO families(user_id,`' . implode('`,`', $cols) . '`) VALUES(?' . str_repeat(',?', count($cols)) . ') ON DUPLICATE KEY UPDATE '
            . implode(',', array_map(fn($c) => "`$c`=VALUES(`$c`)", $cols)), [$uid, ...array_values($data)]);
        flash('บันทึกข้อมูลครอบครัวแล้ว');
        redirect(url('family'));
    }
    $cur = row('SELECT * FROM families WHERE user_id=?', [$uid]) ?? [];
    page('ข้อมูลครอบครัว', function () use ($cur) { ?>
      <h1>ข้อมูลสภาพครอบครัว</h1>
      <div class="alert info">ข้อมูลนี้ไม่แสดงใน e-Portfolio ไม่แสดงต่อสถานประกอบการ และไม่ปรากฏเมื่อสแกน QR ผู้ที่เห็นได้คือคุณ ผู้ดูแลระบบ และกรรมการทุนการศึกษาเฉพาะเมื่อคุณสมัครขอทุน</div>
      <form method="post" class="card form">
        <?= csrf_field() ?>
        <div class="grid3">
          <?php foreach (family_fields() as $k => $f):
              [$label, $type] = $f;
              $v = $cur[$k] ?? ''; ?>
            <label class="<?= $type === 'textarea' ? 'full' : '' ?>"><?= e($label) ?><?= $type === 'money' ? ' (บาท)' : '' ?>
              <?php if ($type === 'select'): ?><select name="<?= $k ?>"><option value="">- เลือก -</option><?php foreach ($f[2] as $o): ?><option <?= $v === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select>
              <?php elseif ($type === 'textarea'): ?><textarea name="<?= $k ?>" rows="4"><?= e($v) ?></textarea>
              <?php else: ?><input name="<?= $k ?>" value="<?= e($v) ?>" <?= in_array($type, ['money', 'count'], true) ? 'type="number" min="0"' : '' ?>><?php endif; ?>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="row"><button class="btn primary">บันทึก</button></div>
      </form>
    <?php });
}

function page_share(): void
{
    $p = me();
    $uid = (int)$p['user_id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (input('action') === 'reset') {
            update('profiles', ['share_token' => bin2hex(random_bytes(16))], 'user_id=?', [$uid]);
            flash('สร้างลิงก์ใหม่แล้ว QR บนเอกสารเก่าจะใช้ไม่ได้');
        } else {
            $data = [];
            foreach (['share_enabled', 'open_to_companies', 'show_contact', 'show_address', 'consent_vcop'] as $k) $data[$k] = empty($_POST[$k]) ? 0 : 1;
            $data['consent_at'] = date('Y-m-d H:i:s');
            update('profiles', $data, 'user_id=?', [$uid]);
            audit('consent_change', json_encode($data), $uid);
            flash('บันทึกการตั้งค่าแล้ว');
        }
        redirect(url('share'));
    }
    $views = dt_load(['page' => 'share', 'select' => 'a.detail, a.created_at', 'from' => 'audit_logs a', 'where' => ["a.action='view_portfolio'", 'a.target_user_id=?'], 'params' => [$uid],
        'order' => 'a.id DESC', 'sort' => ['time' => 'a.id', 'who' => 'a.detail'], 'empty' => 'ยังไม่มีผู้เข้าชม', 'per' => 10]);
    page('การเปิดเผยข้อมูล', function () use ($p, $views) {
        $link = base_url() . url('view', ['t' => $p['share_token']]);
        $c = fn(string $k, string $label) => print('<label class="check"><input type="checkbox" name="' . $k . '" value="1" ' . ($p[$k] ? 'checked' : '') . '> ' . $label . '</label>'); ?>
      <h1>การเปิดเผยข้อมูล</h1>
      <form method="post" class="card form">
        <?= csrf_field() ?>
        <?php $c('share_enabled', '<b>เปิดลิงก์ / QR-Code</b> — ใครมีลิงก์หรือสแกน QR จะดูแฟ้มได้โดยไม่ต้องเข้าสู่ระบบ');
        $c('open_to_companies', '<b>ให้สถานประกอบการที่ลงทะเบียนค้นหาฉันได้</b>');
        $c('show_contact', 'แสดงข้อมูลติดต่อ (โทรศัพท์ อีเมล LINE)');
        $c('show_address', 'แสดงที่อยู่');
        $c('consent_vcop', 'ยินยอมให้ส่งข้อมูลการศึกษาและการมีงานทำของฉันต่อไปยังระบบ V-COP ของ สอศ.'); ?>
        <div class="row"><button class="btn primary">บันทึก</button></div>
      </form>
      <div class="card">
        <h2>ลิงก์ e-Portfolio ของฉัน</h2>
        <?php if ($p['share_enabled']): ?>
          <div class="row"><div data-qr="<?= e($link) ?>" class="qr-box"></div>
            <div class="grow"><input readonly value="<?= e($link) ?>" data-select><div class="row"><a class="btn" target="_blank" href="<?= e($link) ?>">เปิดดู</a><button type="button" class="btn" data-copy="<?= e($link) ?>">คัดลอกลิงก์</button></div></div></div>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><button class="btn danger small" data-confirm="ลิงก์และ QR เดิมจะใช้ไม่ได้ ยืนยัน?">ยกเลิกลิงก์เดิมและสร้างใหม่</button></form>
        <?php else: ?><p class="muted">ปิดอยู่ เปิดตัวเลือกแรกด้านบนแล้วบันทึกเพื่อใช้ลิงก์และ QR</p><?php endif; ?>
      </div>
      <h2 class="sec-title">ผู้เข้าชมล่าสุด</h2>
      <?php dt_table($views, [['ผู้เข้าชม', 'who'], ['เวลา', 'time']], function (array $v) { ?><td><?= e($v['detail']) ?></td><td class="nowrap muted"><?= e(thai_date($v['created_at'], true)) ?></td><?php }); ?>
    <?php });
}

function page_print(): void
{
    $p = me();
    $uid = (int)$p['user_id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (input('action') === 'enable') {
            update('profiles', ['share_enabled' => 1, 'consent_at' => date('Y-m-d H:i:s')], 'user_id=?', [$uid]);
            flash('เปิดลิงก์ / QR แล้ว');
        } elseif (isset(THEMES[input('theme')])) {
            update('profiles', ['theme' => input('theme')], 'user_id=?', [$uid]);
        }
        redirect(url('print'));
    }
    page('ดู / พิมพ์ Portfolio', function () use ($p) { ?>
      <div class="no-print">
        <h1>เลือกรูปแบบ e-Portfolio</h1>
        <form method="post" class="themes"><?= csrf_field() ?>
          <?php foreach (THEMES as $k => [$name, $desc]): ?>
            <button name="theme" value="<?= $k ?>" class="theme-card theme-<?= $k ?> <?= $p['theme'] === $k ? 'on' : '' ?>"><i></i><b><?= e($name) ?></b><small><?= e($desc) ?></small></button>
          <?php endforeach; ?>
        </form>
        <?php if (!$p['share_enabled']): ?>
          <form method="post" class="alert warn row"><?= csrf_field() ?><input type="hidden" name="action" value="enable">
            <span class="grow">ยังไม่เปิดลิงก์สาธารณะ เอกสารจึงยังไม่มี QR-Code (ผู้ที่สแกนจะเห็นแฟ้มของคุณได้)</span><button class="btn">เปิดและใส่ QR</button></form>
        <?php elseif (preg_match('~//(localhost|127\.)~', base_url())): ?>
          <div class="alert warn">QR ชี้ไปที่ localhost ซึ่งโทรศัพท์เครื่องอื่นเปิดไม่ได้ ให้ผู้ดูแลตั้งค่า "URL ของระบบ" ในเมนูตั้งค่า</div>
        <?php endif; ?>
        <div class="toolbar"><button class="btn primary" data-print><?= icon('printer') ?> พิมพ์ / บันทึกเป็น PDF</button><span class="muted">ในหน้าต่างพิมพ์ เลือกกระดาษ A4 และเปิด "กราฟิกพื้นหลัง"</span></div>
      </div>
      <?php render_portfolio($p, ['contact' => true, 'files' => false, 'qr' => $p['share_enabled'] ? base_url() . url('view', ['t' => $p['share_token']]) : '']);
    });
}

const APP_STATUS = ['submitted' => 'ส่งแล้ว', 'reviewing' => 'กำลังพิจารณา', 'interview' => 'นัดสัมภาษณ์', 'accepted' => 'ผ่านการคัดเลือก',
    'approved' => 'ได้รับทุน', 'rejected' => 'ไม่ผ่าน', 'withdrawn' => 'ถอนใบสมัคร'];

function status_badge(string $s): string
{
    $c = in_array($s, ['accepted', 'approved'], true) ? 'ok' : ($s === 'rejected' ? 'bad' : ($s === 'withdrawn' ? '' : 'warn'));
    return '<span class="badge ' . $c . '">' . e(APP_STATUS[$s] ?? $s) . '</span>';
}

function apply_opening(int $uid, int $openingId, string $message): void
{
    if (!val('SELECT 1 FROM openings WHERE id=? AND is_open=1 AND (close_date IS NULL OR close_date>=CURDATE())', [$openingId])) throw new RuntimeException('ประกาศนี้ปิดรับแล้ว');
    q("INSERT INTO applications(opening_id,user_id,message) VALUES(?,?,?) ON DUPLICATE KEY UPDATE message=IF(status='withdrawn',VALUES(message),message), status=IF(status='withdrawn','submitted',status)",
        [$openingId, $uid, mb_substr($message, 0, 2000)]);
}

function page_jobs(): void
{
    $uid = (int)me()['user_id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $oid = (int)input('opening_id');
        if (input('action') === 'withdraw') {
            q("UPDATE applications SET status='withdrawn' WHERE opening_id=? AND user_id=?", [$oid, $uid]);
            flash('ถอนใบสมัครแล้ว');
        } else {
            try {
                apply_opening($uid, $oid, input('message', 2000));
                flash('ส่งใบสมัครพร้อมแฟ้มผลงานแล้ว');
            } catch (RuntimeException $ex) {
                if ($ex instanceof PDOException) throw $ex;
                flash($ex->getMessage(), 'bad');
            }
        }
        redirect(list_url('jobs'));
    }
    require_once APP_DIR . '/pages/company.php';
    $d = dt_load(['page' => 'jobs', 'select' => 'o.*, u.org_name, u.display_name, a.status app_status',
        'from' => "openings o JOIN users u ON u.id=o.company_id AND u.status='active' LEFT JOIN applications a ON a.opening_id=o.id AND a.user_id=?", 'from_params' => [$uid],
        'where' => ['((o.is_open=1 AND (o.close_date IS NULL OR o.close_date>=CURDATE())) OR a.id IS NOT NULL)'], 'order' => 'o.id DESC',
        'search' => ['o.title', 'o.detail', 'o.location', 'u.org_name'], 'placeholder' => 'ค้นหาตำแหน่ง สถานประกอบการ หรือสถานที่', 'empty' => 'ยังไม่มีประกาศรับสมัคร',
        'filters' => ['kind' => ['ทุกประเภท', array_combine(OPENING_KINDS, OPENING_KINDS), 'o.kind=?'],
            'mine' => ['ทุกประกาศ', ['yes' => 'ที่ฉันสมัครแล้ว', 'no' => 'ที่ยังไม่ได้สมัคร'], ['yes' => "a.status<>'withdrawn'", 'no' => "(a.id IS NULL OR a.status='withdrawn')"]]],
        'sort' => ['title' => 'o.title', 'org' => 'u.org_name', 'kind' => 'o.kind', 'close' => 'o.close_date']]);
    page('สมัครงาน / ฝึกงาน', function () use ($d) {
        page_head('สมัครงาน / ฝึกงานฝึกอาชีพ');
        dt_table($d, [['ตำแหน่ง', 'title'], ['สถานประกอบการ', 'org'], ['ประเภท', 'kind'], ['ปิดรับ', 'close'], ['ใบสมัครของฉัน'], ['']], function (array $o) {
            $id = (int)$o['id'];
            $new = !$o['app_status'] || $o['app_status'] === 'withdrawn'; ?>
          <td><b><?= e($o['title']) ?></b><?php if ($o['seats']): ?><br><small class="muted">รับ <?= (int)$o['seats'] ?> คน</small><?php endif; ?></td>
          <td><?= e($o['org_name'] ?: $o['display_name']) ?><?php if ($o['location']): ?><br><small class="muted"><?= e($o['location']) ?></small><?php endif; ?></td>
          <td><?= e($o['kind']) ?></td><td class="nowrap"><?= e(thai_date($o['close_date'])) ?: '-' ?></td><td><?= $o['app_status'] ? status_badge($o['app_status']) : '<span class="muted">-</span>' ?></td>
          <td class="right"><?php
            modal_button("m-job-$id", $new ? 'ดูและสมัคร' : 'รายละเอียด', '', 'btn small' . ($new ? ' primary' : ''));
            modal("m-job-$id", $o['title'], function () use ($o, $id, $new) { ?>
              <p class="muted"><?= icon('building') ?> <?= e($o['org_name'] ?: $o['display_name']) ?> <?= $o['location'] ? '· ' . icon('pin') . ' ' . e($o['location']) : '' ?></p>
              <p><?= nl2br(e($o['detail'])) ?></p>
              <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="opening_id" value="<?= $id ?>">
                <?php if ($new): ?>
                  <label>ข้อความถึงสถานประกอบการ<textarea name="message" rows="3"></textarea></label>
                  <div class="row end"><button class="btn primary" data-confirm="สถานประกอบการจะเห็นแฟ้มผลงานและข้อมูลติดต่อของคุณ ยืนยันสมัคร?">สมัครด้วยแฟ้มผลงาน</button></div>
                <?php elseif (in_array($o['app_status'], ['submitted', 'reviewing'], true)): ?>
                  <input type="hidden" name="action" value="withdraw"><div class="row end"><button class="btn danger" data-confirm="ถอนใบสมัคร?">ถอนใบสมัคร</button></div>
                <?php endif; ?>
              </form>
            <?php }); ?></td>
        <?php });
    });
}

function page_scholarships(): void
{
    $uid = (int)me()['user_id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $sid = (int)input('scholarship_id');
        if (input('action') === 'withdraw') {
            q("UPDATE scholarship_applications SET status='withdrawn' WHERE scholarship_id=? AND user_id=? AND status IN ('submitted','reviewing')", [$sid, $uid]);
            flash('ถอนใบสมัครทุนแล้ว');
        } elseif (empty($_POST['consent'])) {
            flash('ต้องยินยอมให้กรรมการดูข้อมูลครอบครัวก่อนจึงสมัครทุนได้', 'bad');
        } elseif (!val('SELECT 1 FROM families WHERE user_id=?', [$uid])) {
            flash('กรุณากรอกข้อมูลครอบครัวก่อนสมัครทุน', 'warn');
            redirect(url('family'));
        } elseif (val('SELECT 1 FROM scholarships WHERE id=? AND is_open=1 AND (close_date IS NULL OR close_date>=CURDATE()) AND (open_date IS NULL OR open_date<=CURDATE())', [$sid])) {
            q("INSERT INTO scholarship_applications(scholarship_id,user_id,reason,family_consent_at) VALUES(?,?,?,NOW())
               ON DUPLICATE KEY UPDATE reason=IF(status='withdrawn',VALUES(reason),reason), status=IF(status='withdrawn','submitted',status)", [$sid, $uid, input('reason', 3000)]);
            flash('ส่งใบสมัครทุนแล้ว');
        } else {
            flash('ทุนนี้ยังไม่เปิดหรือปิดรับแล้ว', 'bad');
        }
        redirect(list_url('scholarships'));
    }
    $d = dt_load(['page' => 'scholarships', 'select' => 's.*, a.status app_status',
        'from' => 'scholarships s LEFT JOIN scholarship_applications a ON a.scholarship_id=s.id AND a.user_id=?', 'from_params' => [$uid],
        'where' => ['((s.is_open=1 AND (s.close_date IS NULL OR s.close_date>=CURDATE())) OR a.id IS NOT NULL)'], 'order' => 's.id DESC',
        'search' => ['s.title', 's.sponsor', 's.criteria'], 'placeholder' => 'ค้นหาชื่อทุนหรือผู้ให้ทุน', 'empty' => 'ยังไม่มีทุนที่เปิดรับ',
        'filters' => ['mine' => ['ทุกทุน', ['yes' => 'ที่ฉันสมัครแล้ว', 'no' => 'ที่ยังไม่ได้สมัคร'], ['yes' => "a.status<>'withdrawn'", 'no' => "(a.id IS NULL OR a.status='withdrawn')"]]],
        'sort' => ['title' => 's.title', 'amount' => 's.amount', 'close' => 's.close_date']]);
    page('ทุนการศึกษา', function () use ($d) {
        page_head('ทุนการศึกษา');
        dt_table($d, [['ทุน', 'title'], ['ทุนละ (บาท)', 'amount', 'right'], ['จำนวนทุน', '', 'right'], ['ปิดรับ', 'close'], ['ใบสมัครของฉัน'], ['']], function (array $s) {
            $id = (int)$s['id'];
            $new = !$s['app_status'] || $s['app_status'] === 'withdrawn'; ?>
          <td><b><?= e($s['title']) ?></b><?php if ($s['sponsor']): ?><br><small class="muted"><?= e($s['sponsor']) ?></small><?php endif; ?></td>
          <td class="right"><?= $s['amount'] ? number_format((int)$s['amount']) : '-' ?></td><td class="right"><?= $s['seats'] ? (int)$s['seats'] : '-' ?></td>
          <td class="nowrap"><?= e(thai_date($s['close_date'])) ?: '-' ?></td><td><?= $s['app_status'] ? status_badge($s['app_status']) : '<span class="muted">-</span>' ?></td>
          <td class="right"><?php
            modal_button("m-sch-$id", $new ? 'ดูและสมัคร' : 'รายละเอียด', '', 'btn small' . ($new ? ' primary' : ''));
            modal("m-sch-$id", $s['title'], function () use ($s, $id, $new) { ?>
              <p class="muted"><?= e($s['sponsor']) ?></p><p><?= nl2br(e($s['criteria'])) ?></p>
              <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="scholarship_id" value="<?= $id ?>">
                <?php if ($new): ?>
                  <label>เหตุผลที่ขอรับทุน<textarea name="reason" rows="3" required></textarea></label>
                  <label class="check"><input type="checkbox" name="consent" value="1" required> ยินยอมให้กรรมการทุนดูแฟ้มผลงานและข้อมูลสภาพครอบครัวของฉันเพื่อพิจารณาทุน</label>
                  <div class="row end"><button class="btn primary">สมัครทุน</button></div>
                <?php elseif (in_array($s['app_status'], ['submitted', 'reviewing'], true)): ?>
                  <input type="hidden" name="action" value="withdraw"><div class="row end"><button class="btn danger" data-confirm="ถอนใบสมัครทุน?">ถอนใบสมัคร</button></div>
                <?php endif; ?>
              </form>
            <?php }); ?></td>
        <?php });
    });
}
