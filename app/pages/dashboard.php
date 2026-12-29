<?php
declare(strict_types=1);

function stat_card(string $label, int|string $value, string $link, string $icon): void
{ ?>
  <a class="card stat" href="<?= e($link) ?>"><span class="stat-ico"><?= icon($icon) ?></span><span class="stat-body"><b><?= e(is_int($value) ? number_format($value) : $value) ?></b><small><?= e($label) ?></small></span></a>
<?php }

function page_dashboard(array $u): void
{
    page('หน้าหลัก', function () use ($u) {
        if ($u['role'] === 'student') {
            $p = ensure_profile((int)$u['id'], $u['display_name'], $u['username']);
            [$percent, $todo] = profile_completeness($p); ?>
          <section class="welcome">
            <?= avatar_html($p, 'lg') ?>
            <div>
              <h1>สวัสดี <?= e($p['nickname'] ?: $p['name_th']) ?></h1>
              <p>ความสมบูรณ์ของแฟ้มผลงาน <b><?= $percent ?>%</b></p>
              <div class="progress"><i style="width:<?= $percent ?>%"></i></div>
            </div>
          </section>
          <?php if ($todo): ?><div class="card"><h2>ทำต่อให้ครบ</h2><div class="chips">
            <?php foreach ($todo as [$label, $link]): ?><a class="chip" href="<?= e($link) ?>">+ <?= e($label) ?></a><?php endforeach; ?></div></div><?php endif; ?>
          <div class="grid4">
            <?php foreach (sections() as $k => $s) stat_card($s['label'], (int)val("SELECT COUNT(*) FROM `$k` WHERE user_id=?", [$u['id']]), url('section', ['s' => $k]), $s['icon']); ?>
            <?php stat_card('ครั้งที่มีผู้เข้าชม', (int)val("SELECT COUNT(*) FROM audit_logs WHERE action='view_portfolio' AND target_user_id=?", [$u['id']]), url('share'), 'eye'); ?>
          </div>
        <?php } elseif ($u['role'] === 'company') { ?>
          <h1><?= e($u['org_name'] ?: $u['display_name']) ?></h1>
          <div class="grid3">
            <?php stat_card('นักศึกษาที่เปิดรับการติดต่อ', (int)val("SELECT COUNT(*) FROM profiles p JOIN users u ON u.id=p.user_id WHERE p.open_to_companies=1 AND u.status='active'"), url('students'), 'search');
            stat_card('ประกาศที่เปิดรับ', (int)val('SELECT COUNT(*) FROM openings WHERE company_id=? AND is_open=1', [$u['id']]), url('openings'), 'megaphone');
            stat_card('ผู้สมัครรอพิจารณา', (int)val("SELECT COUNT(*) FROM applications a JOIN openings o ON o.id=a.opening_id WHERE o.company_id=? AND a.status='submitted'", [$u['id']]), url('applicants'), 'inbox'); ?>
          </div>
        <?php } elseif ($u['role'] === 'committee') { ?>
          <h1>กรรมการพิจารณาทุนการศึกษา</h1>
          <div class="grid3">
            <?php stat_card('ใบสมัครทั้งหมด', (int)val("SELECT COUNT(*) FROM scholarship_applications WHERE status<>'withdrawn'"), url('reviews'), 'clipboard');
            stat_card('ที่คุณยังไม่ให้คะแนน', (int)val("SELECT COUNT(*) FROM scholarship_applications a LEFT JOIN scholarship_reviews r ON r.application_id=a.id AND r.reviewer_id=? WHERE r.id IS NULL AND a.status IN ('submitted','reviewing')", [$u['id']]), url('reviews'), 'clock');
            stat_card('ทุนที่เปิดรับ', (int)val('SELECT COUNT(*) FROM scholarships WHERE is_open=1'), url('manage_scholarships'), 'award'); ?>
          </div>
        <?php } elseif ($u['role'] === 'staff') { ?>
          <h1>สวัสดี <?= e($u['display_name']) ?></h1>
          <div class="card"><p>บัญชีครูและบุคลากรของคุณพร้อมใช้งานแล้ว หากต้องพิจารณาทุนการศึกษาหรือดูแลระบบ กรุณาแจ้งผู้ดูแลให้กำหนดสิทธิ์</p></div>
        <?php } else { ?>
          <div class="page-head"><div><h1>ภาพรวมระบบ</h1><p class="muted">ข้อมูล ณ <?= e(thai_date(date('Y-m-d H:i:s'), true)) ?> น.</p></div></div>
          <h2 class="sec-title">ผู้ใช้งานตามบทบาท</h2>
          <div class="grid4">
            <?php foreach (ROLES as $k => $l) stat_card($l, (int)val('SELECT COUNT(*) FROM users WHERE role=?', [$k]), url('users', ['role' => $k]), ['student' => 'graduation', 'company' => 'building', 'committee' => 'award', 'staff' => 'users', 'admin' => 'shield'][$k]);
            ?>
          </div><h2 class="sec-title">งานที่ต้องดำเนินการ</h2><div class="grid4">
            <?php stat_card('บัญชีรออนุมัติ', (int)val("SELECT COUNT(*) FROM users WHERE status='pending'"), url('users', ['status' => 'pending']), 'clock');
            stat_card('รายการรอตรวจสอบหลักฐาน', pending_verify_count(), url('students'), 'check');
            stat_card('ใบสมัครทุน', (int)val('SELECT COUNT(*) FROM scholarship_applications'), url('reviews'), 'award');
            stat_card('Migration ค้าง', count((new Migrator(db()))->pending()), url('migrations'), 'database'); ?>
          </div>
        <?php }
    });
}

function pending_verify_count(): int
{
    $n = 0;
    foreach (array_keys(sections()) as $k) $n += (int)val("SELECT COUNT(*) FROM `$k` WHERE attachment<>'' AND verified_at IS NULL");
    return $n;
}
