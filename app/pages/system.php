<?php
declare(strict_types=1);

require_once APP_DIR . '/SelfUpdate.php';

function page_migrations(): void
{
    $m = new Migrator(db());
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        set_time_limit(300);
        try {
            $ran = $m->run();
            audit('migrate', implode(', ', $ran));
            flash($ran ? 'ปรับโครงสร้างแล้ว: ' . implode(', ', $ran) : 'ไม่มีรายการค้าง');
        } catch (Throwable $ex) {
            flash('Migration ล้มเหลว — ' . $ex->getMessage(), 'bad');
        }
        redirect(url('migrations'));
    }
    $status = $m->status();
    page('Migrations', function () use ($status) {
        $pending = count(array_filter($status, fn($a) => $a === null)); ?>
      <h1>Migrations — โครงสร้างฐานข้อมูล</h1>
      <div class="card">
        <table class="table"><tr><th>รุ่น</th><th>สถานะ</th></tr>
          <?php foreach ($status as $v => $at): ?><tr><td><code><?= e($v) ?></code></td><td><?= $at ? '<span class="badge ok">รันแล้ว</span> <small class="muted">' . e(thai_date($at, true)) . '</small>' : '<span class="badge warn">รอรัน</span>' ?></td></tr><?php endforeach; ?>
        </table>
        <form method="post" data-busy="กำลังปรับโครงสร้างฐานข้อมูล"><?= csrf_field() ?>
          <button class="btn primary" <?= $pending ? '' : 'disabled' ?> data-confirm="แนะนำให้สำรองฐานข้อมูลก่อน ดำเนินการ migration?">รัน <?= $pending ?> รายการที่ค้าง</button></form>
        <p class="muted">เพิ่มการเปลี่ยนโครงสร้างใหม่โดยสร้างไฟล์ <code>migrations/002_ชื่อ.sql</code> ห้ามแก้ไฟล์ที่รันแล้ว</p>
      </div>
    <?php });
}

function page_update(): void
{
    $su = new SelfUpdate();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        set_time_limit(300);
        $action = input('action') === 'run' ? 'run' : 'check';
        session_write_close(); // ไม่ให้แท็บอื่นค้างระหว่างรอ git
        $result = $action === 'run' ? $su->update() : $su->check();
        if ($action === 'run' && $result['ok']) {
            try {
                $ran = (new Migrator(db()))->run();
                if ($ran) $result['message'] .= ' และรัน migration: ' . implode(', ', $ran);
            } catch (Throwable $ex) {
                $result = ['ok' => false, 'message' => 'อัปเดตโค้ดแล้ว แต่ migration ล้มเหลว: ' . $ex->getMessage(), 'output' => $result['output']];
            }
        }
        session_start();
        if ($action === 'run') audit('self_update', ($result['ok'] ? 'OK ' : 'FAIL ') . $result['message'] . "\n" . $result['output']);
        $_SESSION['update_result'] = $result;
        redirect(url('update'));
    }
    $result = $_SESSION['update_result'] ?? null;
    unset($_SESSION['update_result']);
    $blocked = $su->unavailable();
    $status = $blocked ? null : $su->status();
    $perm = $blocked ? null : $su->permissionProblem();
    $history = rows("SELECT a.created_at, a.detail, u.username FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id WHERE action='self_update' ORDER BY a.id DESC LIMIT 10");
    page('อัปเดตระบบ', function () use ($result, $blocked, $status, $perm, $history) { ?>
      <h1>ระบบ › อัปเดตระบบ</h1>
      <?php if ($result): ?><div class="alert <?= $result['ok'] ? 'ok' : 'bad' ?>"><?= e($result['message']) ?>
        <?php if ($result['output'] !== ''): ?><details open><summary>ผลจาก git</summary><pre><?= e($result['output']) ?></pre></details><?php endif; ?></div><?php endif; ?>
      <?php if ($blocked): ?>
        <div class="card"><div class="alert warn"><?= e($blocked) ?></div><p>อัปเดตด้วยมือ:</p><pre>git pull
php -r "echo 'แล้วเปิดเมนู Migrations';"</pre></div>
      <?php else: ?>
        <div class="card">
          <dl class="dl"><dt>รุ่นปัจจุบัน</dt><dd><?= e($status['head']) ?></dd><dt>Branch</dt><dd><?= e($status['branch']) ?> → <?= e($status['upstream']) ?></dd></dl>
          <?php if ($perm): ?><div class="alert bad"><?= e($perm) ?></div><?php endif; ?>
          <?php if ($status['dirty']): ?><div class="alert warn">ไฟล์ที่แก้บนเซิร์ฟเวอร์ต่อไปนี้จะถูกทับ<pre><?= e(implode("\n", $status['dirty'])) ?></pre></div><?php endif; ?>
          <div class="row">
            <form method="post" data-busy="กำลังตรวจหาอัปเดต" data-busy-steps="เชื่อมต่อ remote|git fetch|เปรียบเทียบรุ่น"><?= csrf_field() ?><input type="hidden" name="action" value="check"><button class="btn">ตรวจอัปเดต</button></form>
            <form method="post" data-busy="กำลังอัปเดตระบบ" data-busy-steps="git fetch|git reset --hard|ล้างแคช OPcache|migration|บันทึกประวัติ"><?= csrf_field() ?><input type="hidden" name="action" value="run">
              <button class="btn primary" data-confirm="ไฟล์ที่แก้บนเซิร์ฟเวอร์จะถูกทับและย้อนคืนไม่ได้ ยืนยันอัปเดต?">อัปเดตตอนนี้</button></form>
          </div>
        </div>
      <?php endif; ?>
      <div class="card"><h2>ประวัติการอัปเดต</h2>
        <?php if (!$history): ?><p class="muted">ยังไม่มี</p><?php endif;
        foreach ($history as $h): ?><details><summary><?= e(thai_date($h['created_at'], true)) ?> — <?= e($h['username']) ?></summary><pre><?= e($h['detail']) ?></pre></details><?php endforeach; ?></div>
    <?php });
}
