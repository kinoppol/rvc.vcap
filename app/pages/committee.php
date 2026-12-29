<?php
declare(strict_types=1);

require_once APP_DIR . '/pages/student.php';

function save_review(int $appId, int $reviewer, int $score, string $comment): void
{
    if (!val("SELECT 1 FROM scholarship_applications WHERE id=? AND status<>'withdrawn'", [$appId])) throw new RuntimeException('ไม่พบใบสมัคร');
    if ($score < 0 || $score > 100) throw new RuntimeException('คะแนนต้องอยู่ระหว่าง 0-100');
    q('INSERT INTO scholarship_reviews(application_id,reviewer_id,score,comment) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE score=VALUES(score), comment=VALUES(comment)',
        [$appId, $reviewer, $score, mb_substr($comment, 0, 1000)]);
    q("UPDATE scholarship_applications SET status='reviewing' WHERE id=? AND status='submitted'", [$appId]);
}

function page_reviews(): void
{
    $u = current_user();
    $id = (int)($_GET['id'] ?? 0);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if (input('action') === 'decide') {
                $s = input('status');
                if (in_array($s, ['reviewing', 'approved', 'rejected'], true)) {
                    q("UPDATE scholarship_applications SET status=? WHERE id=? AND status<>'withdrawn'", [$s, $id]);
                    audit('scholarship_decide', "application $id => $s");
                    flash('บันทึกผลการพิจารณาแล้ว');
                }
            } else {
                save_review($id, (int)$u['id'], (int)input('score'), input('comment', 1000));
                flash('บันทึกคะแนนแล้ว');
            }
        } catch (RuntimeException $ex) {
            if ($ex instanceof PDOException) throw $ex;
            flash($ex->getMessage(), 'bad');
        }
        redirect(url('reviews', ['id' => $id]));
    }

    if ($id) {
        $a = row("SELECT a.*, s.title, p.name_th FROM scholarship_applications a JOIN scholarships s ON s.id=a.scholarship_id JOIN profiles p ON p.user_id=a.user_id WHERE a.id=? AND a.status<>'withdrawn'", [$id]);
        if (!$a) abort(404);
        $p = row('SELECT * FROM profiles WHERE user_id=?', [$a['user_id']]);
        $reviews = rows('SELECT r.*, u.display_name FROM scholarship_reviews r JOIN users u ON u.id=r.reviewer_id WHERE application_id=? ORDER BY r.id', [$id]);
        audit('view_portfolio', ROLES[$u['role']] . ' พิจารณาทุน ' . $u['display_name'], (int)$a['user_id']);
        header('Cache-Control: no-store');
        page('พิจารณาทุน', function () use ($a, $p, $reviews, $u) {
            $mine = current(array_filter($reviews, fn($r) => (int)$r['reviewer_id'] === (int)$u['id'])) ?: ['score' => '', 'comment' => '']; ?>
          <p><a href="<?= url('reviews') ?>">← กลับ</a></p>
          <div class="card"><div class="row"><h1 class="grow"><?= e($a['title']) ?></h1><?= status_badge($a['status']) ?></div>
            <p><b>ผู้สมัคร:</b> <?= e($a['name_th']) ?></p><p><b>เหตุผล:</b> <?= nl2br(e($a['reason'])) ?></p></div>
          <?php render_family((int)$a['user_id']); ?>
          <div class="grid2">
            <form method="post" class="card form"><h2>ให้คะแนน</h2><?= csrf_field() ?>
              <label>คะแนน (0-100)<input type="number" name="score" min="0" max="100" required value="<?= e($mine['score']) ?>"></label>
              <label>ความเห็น<textarea name="comment" rows="3"><?= e($mine['comment']) ?></textarea></label>
              <div class="row"><button class="btn primary">บันทึกคะแนน</button></div></form>
            <div class="card"><h2>ความเห็นกรรมการ</h2>
              <?php if (!$reviews): ?><p class="muted">ยังไม่มี</p><?php endif;
              foreach ($reviews as $r): ?><p><b><?= (int)$r['score'] ?></b> คะแนน — <?= e($r['display_name']) ?><br><span class="muted"><?= e($r['comment']) ?></span></p><?php endforeach; ?>
              <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="decide">
                <button class="btn" name="status" value="approved" data-confirm="อนุมัติให้ทุน?">อนุมัติ</button>
                <button class="btn danger" name="status" value="rejected" data-confirm="ไม่อนุมัติ?">ไม่อนุมัติ</button></form>
            </div>
          </div>
          <?php render_portfolio($p, ['contact' => true, 'files' => true]);
        });
        return;
    }
    $titles = array_column(rows('SELECT id, title FROM scholarships ORDER BY id DESC'), 'title', 'id');
    $statuses = array_intersect_key(APP_STATUS, array_flip(['submitted', 'reviewing', 'approved', 'rejected']));
    $d = dt_load(['page' => 'reviews', 'select' => "a.id, a.status, a.created_at, s.title, p.name_th, p.level, p.major,
            COALESCE(f.father_income,0)+COALESCE(f.mother_income,0)+COALESCE(f.guardian_income,0) income,
            (SELECT ROUND(AVG(score),1) FROM scholarship_reviews r WHERE r.application_id=a.id) avg_score,
            (SELECT COUNT(*) FROM scholarship_reviews r WHERE r.application_id=a.id) n",
        'from' => 'scholarship_applications a JOIN scholarships s ON s.id=a.scholarship_id JOIN profiles p ON p.user_id=a.user_id LEFT JOIN families f ON f.user_id=a.user_id',
        'where' => ["a.status<>'withdrawn'"], 'order' => 's.id DESC, avg_score DESC, a.id', 'search' => ['p.name_th', 'p.major', 's.title'], 'placeholder' => 'ค้นหาผู้สมัคร สาขา หรือชื่อทุน', 'empty' => 'ยังไม่มีใบสมัคร',
        'filters' => ['scholarship' => ['ทุกทุน', $titles, 'a.scholarship_id=?'], 'status' => ['ทุกสถานะ', $statuses, 'a.status=?'],
            'mine' => ['ทั้งที่ให้คะแนนแล้วและยัง', ['no' => 'ฉันยังไม่ให้คะแนน', 'yes' => 'ฉันให้คะแนนแล้ว'], [
                'no' => 'NOT EXISTS(SELECT 1 FROM scholarship_reviews r WHERE r.application_id=a.id AND r.reviewer_id=' . (int)$u['id'] . ')',
                'yes' => 'EXISTS(SELECT 1 FROM scholarship_reviews r WHERE r.application_id=a.id AND r.reviewer_id=' . (int)$u['id'] . ')']]],
        'sort' => ['title' => 's.title', 'name' => 'p.name_th', 'income' => 'income', 'score' => 'avg_score', 'status' => 'a.status']]);
    page('ใบสมัครทุน', function () use ($d) {
        page_head('ใบสมัครทุนการศึกษา');
        dt_table($d, [['ทุน', 'title'], ['ผู้สมัคร', 'name'], ['สาขา'], ['รายได้ครอบครัว/เดือน', 'income', 'right'], ['คะแนนเฉลี่ย', 'score', 'right'], ['สถานะ', 'status'], ['']], function (array $a) { ?>
          <td><?= e($a['title']) ?></td><td><?= e($a['name_th']) ?></td><td><?= e($a['level'] . ' ' . $a['major']) ?></td>
          <td class="right"><?= number_format((int)$a['income']) ?></td><td class="right"><?= $a['n'] ? e($a['avg_score']) . ' (' . (int)$a['n'] . ')' : '-' ?></td>
          <td><?= status_badge($a['status']) ?></td><td class="right"><a class="btn small" href="<?= url('reviews', ['id' => $a['id']]) ?>">พิจารณา</a></td>
        <?php });
    });
}

function page_manage_scholarships(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (input('action') === 'toggle') {
            q('UPDATE scholarships SET is_open=1-is_open WHERE id=?', [(int)input('id')]);
        } elseif (input('title') !== '') {
            $int = fn(string $k) => ctype_digit(input($k)) && input($k) !== '' ? min((int)input($k), $k === 'seats' ? 60000 : 10000000) : null;
            $date = fn(string $k) => preg_match('/^\d{4}-\d\d-\d\d$/', input($k)) ? input($k) : null;
            insert('scholarships', ['title' => input('title', 250), 'sponsor' => input('sponsor', 200), 'amount' => $int('amount'), 'seats' => $int('seats'),
                'criteria' => input('criteria', 3000), 'open_date' => $date('open_date'), 'close_date' => $date('close_date')]);
            flash('เพิ่มทุนการศึกษาแล้ว');
        }
        redirect(list_url('manage_scholarships'));
    }
    $d = dt_load(['page' => 'manage_scholarships', 'select' => "s.*, (SELECT COUNT(*) FROM scholarship_applications a WHERE a.scholarship_id=s.id AND a.status<>'withdrawn') n", 'from' => 'scholarships s',
        'order' => 's.id DESC', 'search' => ['s.title', 's.sponsor', 's.criteria'], 'placeholder' => 'ค้นหาชื่อทุนหรือผู้ให้ทุน', 'empty' => 'ยังไม่มีทุน กด "เพิ่มทุน" เพื่อเริ่ม',
        'filters' => ['open' => ['ทุกสถานะ', ['1' => 'เปิด', '0' => 'ปิด'], 's.is_open=?']],
        'sort' => ['title' => 's.title', 'amount' => 's.amount', 'close' => 's.close_date', 'n' => 'n']]);
    page('ทุนการศึกษา', function () use ($d) {
        page_head('จัดการทุนการศึกษา', fn() => modal_button('m-create', 'เพิ่มทุน', 'plus', 'btn primary'));
        modal('m-create', 'เพิ่มทุน', function () { ?>
          <form method="post" class="form"><?= csrf_field() ?>
            <div class="grid2">
              <label>ชื่อทุน *<input name="title" required></label><label>ผู้ให้ทุน<input name="sponsor"></label>
              <label>จำนวนเงินต่อทุน<input type="number" name="amount" min="0"></label><label>จำนวนทุน<input type="number" name="seats" min="1"></label>
              <label>เปิดรับ<input type="date" name="open_date"></label><label>ปิดรับ<input type="date" name="close_date"></label>
              <label class="full">หลักเกณฑ์<textarea name="criteria" rows="3"></textarea></label>
            </div><div class="row end"><button class="btn primary">เพิ่มทุน</button></div>
          </form>
        <?php });
        dt_table($d, [['ชื่อทุน', 'title'], ['ทุนละ (บาท)', 'amount', 'right'], ['ใบสมัคร', 'n', 'right'], ['ปิดรับ', 'close'], ['สถานะ'], ['']], function (array $s) { ?>
          <td><b><?= e($s['title']) ?></b><?php if ($s['sponsor']): ?><br><small class="muted"><?= e($s['sponsor']) ?></small><?php endif; ?></td>
          <td class="right"><?= $s['amount'] ? number_format((int)$s['amount']) : '-' ?></td><td class="right"><a href="<?= url('reviews', ['scholarship' => $s['id']]) ?>"><?= (int)$s['n'] ?></a></td>
          <td class="nowrap"><?= e(thai_date($s['close_date'])) ?: '-' ?></td><td><span class="badge <?= $s['is_open'] ? 'ok' : '' ?>"><?= $s['is_open'] ? 'เปิด' : 'ปิด' ?></span></td>
          <td class="right"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn small"><?= $s['is_open'] ? 'ปิดรับ' : 'เปิดรับ' ?></button></form></td>
        <?php });
    });
}
