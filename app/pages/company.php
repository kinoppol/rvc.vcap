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
    $kw = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
    $college = mb_substr((string)($_GET['college'] ?? ''), 0, 200);
    $level = mb_substr((string)($_GET['level'] ?? ''), 0, 20);
    $list = search_students($kw, $college, $level, $admin);
    page($admin ? 'แฟ้มนักศึกษา' : 'ค้นหานักศึกษา', function () use ($list, $kw, $college, $level, $admin) { ?>
      <h1><?= $admin ? 'แฟ้มนักศึกษา' : 'ค้นหานักศึกษา' ?></h1>
      <form class="card row wrap"><input type="hidden" name="p" value="students">
        <input class="grow" name="q" value="<?= e($kw) ?>" placeholder="ชื่อ สาขา หรือทักษะ เช่น เชื่อมโลหะ, PHP">
        <select name="college"><option value="">ทุกสถานศึกษา</option><?php foreach (colleges() as $c): ?><option <?= $c === $college ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select>
        <select name="level"><option value="">ทุกระดับ</option><?php foreach (['ปวช.', 'ปวส.', 'ปริญญาตรี'] as $l): ?><option <?= $l === $level ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <button class="btn primary">ค้นหา</button>
      </form>
      <?php if (!$list): ?><div class="card empty">ไม่พบรายการ</div><?php endif; ?>
      <div class="grid3">
        <?php foreach ($list as $p): ?>
          <a class="card person" href="<?= url('portfolio', ['id' => $p['user_id']]) ?>">
            <?= avatar_html($p, 'lg') ?><h3><?= e($p['name_th']) ?></h3>
            <p><?= e(trim($p['level'] . ' ' . $p['major'])) ?></p><p class="muted"><?= e($p['college']) ?></p>
            <?php if ($p['seeking']): ?><span class="pill"><?= e($p['seeking']) ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php });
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
        redirect(url('openings'));
    }
    $list = rows('SELECT o.*, (SELECT COUNT(*) FROM applications a WHERE a.opening_id=o.id AND a.status<>\'withdrawn\') n FROM openings o WHERE company_id=? ORDER BY id DESC', [$u['id']]);
    page('ประกาศรับสมัคร', function () use ($list) { ?>
      <h1>ประกาศรับสมัคร</h1>
      <form method="post" class="card form"><h2>ลงประกาศใหม่</h2><?= csrf_field() ?>
        <div class="grid2">
          <label>ตำแหน่ง *<input name="title" required></label>
          <label>ประเภท *<select name="kind"><?php foreach (OPENING_KINDS as $k): ?><option><?= e($k) ?></option><?php endforeach; ?></select></label>
          <label>สถานที่ทำงาน<input name="location"></label>
          <label>จำนวนที่รับ<input type="number" name="seats" min="1"></label>
          <label>ปิดรับ<input type="date" name="close_date"></label>
          <label class="full">รายละเอียด คุณสมบัติ สวัสดิการ<textarea name="detail" rows="4"></textarea></label>
        </div><div class="row"><button class="btn primary">ลงประกาศ</button></div>
      </form>
      <?php foreach ($list as $o): ?>
        <div class="card item"><div class="grow"><h3><?= e($o['title']) ?> <span class="badge <?= $o['is_open'] ? 'ok' : '' ?>"><?= $o['is_open'] ? 'เปิดรับ' : 'ปิด' ?></span></h3>
          <p class="muted"><?= e($o['kind']) ?> · ผู้สมัคร <?= (int)$o['n'] ?> คน</p></div>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><button class="btn small"><?= $o['is_open'] ? 'ปิดรับ' : 'เปิดรับ' ?></button></form>
        </div>
      <?php endforeach;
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
        redirect(url('applicants'));
    }
    $list = rows("SELECT a.*, o.title, p.name_th, p.level, p.major, p.college FROM applications a JOIN openings o ON o.id=a.opening_id
        JOIN profiles p ON p.user_id=a.user_id WHERE o.company_id=? AND a.status<>'withdrawn' ORDER BY a.id DESC", [$u['id']]);
    page('ผู้สมัคร', function () use ($list) { ?>
      <h1>ผู้สมัคร</h1>
      <?php if (!$list): ?><div class="card empty">ยังไม่มีผู้สมัคร</div><?php endif;
      foreach ($list as $a): ?>
        <div class="card item">
          <div class="grow"><h3><a href="<?= url('portfolio', ['id' => $a['user_id']]) ?>"><?= e($a['name_th']) ?></a> <?= status_badge($a['status']) ?></h3>
            <p class="muted"><?= e($a['title']) ?> · <?= e($a['level'] . ' ' . $a['major'] . ' ' . $a['college']) ?> · <?= e(thai_date($a['created_at'])) ?></p>
            <?php if ($a['message']): ?><p><?= nl2br(e($a['message'])) ?></p><?php endif; ?></div>
          <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <select name="status"><?php foreach (['reviewing', 'interview', 'accepted', 'rejected'] as $s): ?><option value="<?= $s ?>" <?= $a['status'] === $s ? 'selected' : '' ?>><?= APP_STATUS[$s] ?></option><?php endforeach; ?></select>
            <button class="btn small">บันทึก</button></form>
        </div>
      <?php endforeach;
    });
}
