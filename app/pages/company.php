<?php
declare(strict_types=1);

require_once APP_DIR . '/pages/student.php';

const OPENING_KINDS = ['ฝึกงาน', 'ฝึกอาชีพ (ทวิภาคี)', 'งานประจำ', 'งานพาร์ตไทม์'];

function search_students(string $kw, string $college, string $level, bool $all): array
{
    $where = ["u.status='active'"];
    $params = [];
    if (!$all) $where[] = 'p.open_to_companies=1';
    if ($kw !== '') {
        $like = '%' . addcslashes($kw, '%_\\') . '%';
        $where[] = '(p.name_th LIKE ? OR p.major LIKE ? OR p.headline LIKE ? OR p.student_code LIKE ? OR EXISTS(SELECT 1 FROM skills s WHERE s.user_id=p.user_id AND s.name LIKE ?))';
        array_push($params, $like, $like, $like, $all ? $like : "\0", $like);
    }
    if ($college !== '') { $where[] = 'p.college=?'; $params[] = $college; }
    if ($level !== '') { $where[] = 'p.level=?'; $params[] = $level; }
    return rows('SELECT p.* FROM profiles p JOIN users u ON u.id=p.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY p.updated_at DESC LIMIT 60', $params);
}

function page_students(): void
{
    $admin = current_user()['role'] === 'admin';
    $base = "u.status='active'" . ($admin ? '' : ' AND p.open_to_companies=1');
    $from = 'profiles p JOIN users u ON u.id=p.user_id';
    $same = fn(array $l) => array_combine($l, $l);
    $pick = fn(string $c) => $same(array_column(rows("SELECT DISTINCT p.$c v FROM $from WHERE $base AND p.$c<>'' ORDER BY v"), 'v'));
    $d = dt_load(['page' => 'students', 'select' => 'p.*', 'from' => $from, 'where' => [$base], 'order' => 'p.updated_at DESC, p.user_id DESC',
        'search' => ['p.name_th', 'p.major', 'p.department', 'p.headline', 'EXISTS(SELECT 1 FROM skills s WHERE s.user_id=p.user_id AND s.name LIKE ?)', ...($admin ? ['p.student_code'] : [])],
        'placeholder' => 'ชื่อ สาขา หรือทักษะ เช่น เชื่อมโลหะ, PHP', 'empty' => 'ยังไม่มีแฟ้มนักศึกษา',
        'filters' => ['college' => ['ทุกสถานศึกษา', $pick('college'), 'p.college=?'], 'department' => ['ทุกแผนก', $pick('department'), 'p.department=?'],
            'level' => ['ทุกระดับ', $same(['ปวช.', 'ปวส.', 'ปริญญาตรี']), 'p.level=?'], 'seeking' => ['ทุกความต้องการ', $pick('seeking'), 'p.seeking=?']],
        'sort' => ['name' => 'p.name_th', 'level' => 'p.level', 'college' => 'p.college', 'updated' => 'p.updated_at'] + ($admin ? ['code' => 'p.student_code'] : [])]);
    $title = $admin ? 'แฟ้มนักศึกษา' : 'ค้นหานักศึกษา';
    page($title, function () use ($d, $title, $admin) {
        page_head($title);
        $cols = [['นักศึกษา', 'name'], ['ระดับ / สาขา', 'level'], ['สถานศึกษา', 'college'], ['กำลังมองหา'], ['อัปเดต', 'updated'], ['']];
        if ($admin) array_unshift($cols, ['รหัส', 'code']);
        dt_table($d, $cols, function (array $p) use ($admin) {
            if ($admin): ?><td><?= e($p['student_code']) ?></td><?php endif; ?>
          <td><div class="cell-user"><?= avatar_html($p, '') ?><div><b><?= e($p['name_th']) ?></b><?php if ($p['headline']): ?><br><small class="muted"><?= e($p['headline']) ?></small><?php endif; ?></div></div></td>
          <td><?= e(trim($p['level'] . ' ' . $p['major'])) ?: '-' ?><?php if ($p['department']): ?><br><small class="muted"><?= e($p['department']) ?></small><?php endif; ?></td>
          <td><?= e($p['college']) ?></td><td><?php if ($p['seeking']): ?><span class="pill nowrap"><?= e($p['seeking']) ?></span><?php endif; ?></td>
          <td class="nowrap muted"><?= e(thai_date($p['updated_at'])) ?></td>
          <td><div class="row end"><a class="btn small" href="<?= url('portfolio', ['id' => $p['user_id']]) ?>">ดู e-Portfolio</a><?php if ($admin) { share_button($p, 'btn small'); impersonate_button((int)$p['user_id'], $p['name_th'], 'btn small'); } ?></div></td>
        <?php });
    });
}

function page_openings(): void
{
    $u = current_user();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int)input('id');
        if (input('action') === 'toggle') {
            q('UPDATE openings SET is_open=1-is_open WHERE id=? AND company_id=?', [$id, $u['id']]);
        } else {
            $kind = input('kind');
            $title = input('title', 250);
            if ($title === '' || !in_array($kind, OPENING_KINDS, true)) flash('กรุณากรอกชื่อตำแหน่งและประเภท', 'bad');
            else {
                insert('openings', ['company_id' => $u['id'], 'kind' => $kind, 'title' => $title, 'detail' => input('detail', 3000), 'location' => input('location', 250),
                    'seats' => ctype_digit(input('seats')) && input('seats') !== '' ? min((int)input('seats'), 1000) : null,
                    'close_date' => preg_match('/^\d{4}-\d\d-\d\d$/', input('close_date')) ? input('close_date') : null]);
                flash('ลงประกาศแล้ว');
            }
        }
        redirect(list_url('openings'));
    }
    $d = dt_load(['page' => 'openings', 'select' => "o.*, (SELECT COUNT(*) FROM applications a WHERE a.opening_id=o.id AND a.status<>'withdrawn') n", 'from' => 'openings o',
        'where' => ['o.company_id=?'], 'params' => [$u['id']], 'order' => 'o.id DESC', 'search' => ['o.title', 'o.detail', 'o.location'], 'placeholder' => 'ค้นหาตำแหน่งหรือสถานที่',
        'empty' => 'ยังไม่มีประกาศ กด "ลงประกาศ" เพื่อเริ่มรับสมัคร',
        'filters' => ['kind' => ['ทุกประเภท', array_combine(OPENING_KINDS, OPENING_KINDS), 'o.kind=?'], 'open' => ['ทุกสถานะ', ['1' => 'เปิดรับ', '0' => 'ปิด'], 'o.is_open=?']],
        'sort' => ['title' => 'o.title', 'kind' => 'o.kind', 'close' => 'o.close_date', 'n' => 'n']]);
    page('ประกาศรับสมัคร', function () use ($d) {
        page_head('ประกาศรับสมัคร', fn() => modal_button('m-create', 'ลงประกาศ', 'plus', 'btn primary'));
        modal('m-create', 'ลงประกาศใหม่', function () { ?>
          <form method="post" class="form"><?= csrf_field() ?>
            <div class="grid2">
              <label>ตำแหน่ง *<input name="title" required></label>
              <label>ประเภท *<select name="kind"><?php foreach (OPENING_KINDS as $k): ?><option><?= e($k) ?></option><?php endforeach; ?></select></label>
              <label>สถานที่ทำงาน<input name="location"></label>
              <label>จำนวนที่รับ<input type="number" name="seats" min="1"></label>
              <label>ปิดรับ<input type="date" name="close_date"></label>
              <label class="full">รายละเอียด คุณสมบัติ สวัสดิการ<textarea name="detail" rows="4"></textarea></label>
            </div><div class="row end"><button class="btn primary">ลงประกาศ</button></div>
          </form>
        <?php });
        dt_table($d, [['ตำแหน่ง', 'title'], ['ประเภท', 'kind'], ['ผู้สมัคร', 'n', 'right'], ['ปิดรับ', 'close'], ['สถานะ'], ['']], function (array $o) { ?>
          <td><b><?= e($o['title']) ?></b><?php if ($o['location']): ?><br><small class="muted"><?= e($o['location']) ?></small><?php endif; ?></td>
          <td><?= e($o['kind']) ?></td><td class="right"><a href="<?= url('applicants', ['opening' => $o['id']]) ?>"><?= (int)$o['n'] ?></a></td><td class="nowrap"><?= e(thai_date($o['close_date'])) ?: '-' ?></td>
          <td><span class="badge <?= $o['is_open'] ? 'ok' : '' ?>"><?= $o['is_open'] ? 'เปิดรับ' : 'ปิด' ?></span></td>
          <td class="right"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><button class="btn small"><?= $o['is_open'] ? 'ปิดรับ' : 'เปิดรับ' ?></button></form></td>
        <?php });
    });
}

function set_application_status(int $companyId, int $appId, string $status): bool
{
    if (!in_array($status, ['reviewing', 'interview', 'accepted', 'rejected'], true)) return false;
    return q("UPDATE applications a JOIN openings o ON o.id=a.opening_id SET a.status=? WHERE a.id=? AND o.company_id=? AND a.status<>'withdrawn'", [$status, $appId, $companyId])->rowCount() > 0;
}

function page_applicants(): void
{
    $u = current_user();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (set_application_status((int)$u['id'], (int)input('id'), input('status'))) flash('อัปเดตสถานะแล้ว');
        redirect(list_url('applicants'));
    }
    $openings = array_column(rows('SELECT id, title FROM openings WHERE company_id=? ORDER BY id DESC', [$u['id']]), 'title', 'id');
    $statuses = array_intersect_key(APP_STATUS, array_flip(['submitted', 'reviewing', 'interview', 'accepted', 'rejected']));
    $d = dt_load(['page' => 'applicants', 'select' => 'a.*, o.title, p.name_th, p.level, p.major, p.college',
        'from' => 'applications a JOIN openings o ON o.id=a.opening_id JOIN profiles p ON p.user_id=a.user_id',
        'where' => ['o.company_id=?', "a.status<>'withdrawn'"], 'params' => [$u['id']], 'order' => 'a.id DESC',
        'search' => ['p.name_th', 'p.major', 'p.college', 'a.message'], 'placeholder' => 'ค้นหาชื่อ สาขา หรือสถานศึกษา', 'empty' => 'ยังไม่มีผู้สมัคร',
        'filters' => ['opening' => ['ทุกประกาศ', $openings, 'a.opening_id=?'], 'status' => ['ทุกสถานะ', $statuses, 'a.status=?']],
        'sort' => ['name' => 'p.name_th', 'title' => 'o.title', 'date' => 'a.id', 'status' => 'a.status']]);
    page('ผู้สมัคร', function () use ($d) {
        page_head('ผู้สมัคร');
        dt_table($d, [['ผู้สมัคร', 'name'], ['ตำแหน่ง', 'title'], ['วันที่สมัคร', 'date'], ['สถานะ', 'status'], ['']], function (array $a) {
            $id = (int)$a['id']; ?>
          <td><b><?= e($a['name_th']) ?></b><br><small class="muted"><?= e(trim($a['level'] . ' ' . $a['major'] . ' ' . $a['college'])) ?></small></td>
          <td><?= e($a['title']) ?></td><td class="nowrap"><?= e(thai_date($a['created_at'])) ?></td><td><?= status_badge($a['status']) ?></td>
          <td><div class="row end"><a class="btn small" href="<?= url('portfolio', ['id' => $a['user_id']]) ?>">ดูแฟ้ม</a><?php
            modal_button("m-app-$id", 'พิจารณา', '', 'btn small primary');
            modal("m-app-$id", $a['name_th'], function () use ($a, $id) { ?>
              <p class="muted"><?= e($a['title']) ?></p>
              <?php if ($a['message']): ?><p><?= nl2br(e($a['message'])) ?></p><?php endif; ?>
              <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
                <label>สถานะ<select name="status"><?php foreach (['reviewing', 'interview', 'accepted', 'rejected'] as $s): ?><option value="<?= $s ?>" <?= $a['status'] === $s ? 'selected' : '' ?>><?= APP_STATUS[$s] ?></option><?php endforeach; ?></select></label>
                <div class="row end"><button class="btn primary">บันทึก</button></div></form>
            <?php }); ?></div></td>
        <?php });
    });
}
