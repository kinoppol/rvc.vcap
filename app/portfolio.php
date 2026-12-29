<?php
declare(strict_types=1);

const THEMES = [
    'aurora' => ['ออโรร่า', 'สดใส ทันสมัย ไล่เฉดสีม่วง-ฟ้า'],
    'official' => ['ทางการ', 'กรมท่า-ทอง เรียบร้อย เหมาะยื่นหน่วยงาน'],
    'minimal' => ['มินิมอล', 'ขาว-ดำ สะอาด ประหยัดหมึก'],
    'sunset' => ['ครีเอทีฟ', 'แถบข้างสีส้ม-ชมพู เด่นเรื่องทักษะ'],
];

function ensure_profile(int $userId, string $display = '', string $username = ''): array
{
    $p = row('SELECT * FROM profiles WHERE user_id=?', [$userId]);
    if ($p) return $p;
    insert('profiles', ['user_id' => $userId, 'name_th' => $display, 'student_code' => ctype_digit($username) ? mb_substr($username, 0, 20) : '',
        'share_token' => bin2hex(random_bytes(16))]);
    return row('SELECT * FROM profiles WHERE user_id=?', [$userId]);
}

function profile_completeness(array $p): array
{
    $checks = [
        ['อัปโหลดรูปถ่าย', url('profile'), $p['photo'] !== ''],
        ['ข้อมูลติดต่อ', url('profile'), $p['phone'] !== '' && $p['email'] !== ''],
        ['สาขาวิชาและระดับชั้น', url('profile'), $p['major'] !== '' && $p['level'] !== ''],
        ['แนะนำตัว', url('profile'), trim((string)$p['about']) !== ''],
    ];
    foreach (['educations', 'experiences', 'skills', 'languages', 'works', 'certificates'] as $k) {
        $checks[] = [sections()[$k]['label'], url('section', ['s' => $k]), (bool)val("SELECT 1 FROM `$k` WHERE user_id=? LIMIT 1", [$p['user_id']])];
    }
    $todo = [];
    foreach ($checks as [$label, $link, $ok]) if (!$ok) $todo[] = [$label, $link];
    return [(int)round((count($checks) - count($todo)) / count($checks) * 100), $todo];
}

function avatar_html(array $p, string $size = ''): string
{
    if ($p['photo'] !== '') {
        return '<img class="avatar ' . $size . '" alt="" src="' . e(url('file', ['f' => $p['photo'], 't' => $p['share_token']])) . '">';
    }
    return '<span class="avatar ' . $size . '">' . e(mb_substr($p['name_th'] ?: '?', 0, 1)) . '</span>';
}

/**
 * สิทธิ์ของผู้ชมที่มีต่อแฟ้มของนักศึกษา
 * @return array{view:bool,contact:bool,family:bool,files:bool}
 */
function portfolio_access(?array $viewer, array $p): array
{
    $none = ['view' => false, 'contact' => false, 'family' => false, 'files' => false];
    $all = ['view' => true, 'contact' => true, 'family' => true, 'files' => true];
    if (!$viewer) return $none;
    $uid = (int)$p['user_id'];
    if ($viewer['role'] === 'admin' || (int)$viewer['id'] === $uid) return $all;
    if (!val("SELECT 1 FROM users WHERE id=? AND status='active'", [$uid])) return $none;
    if ($viewer['role'] === 'company') {
        $applied = (bool)val("SELECT 1 FROM applications a JOIN openings o ON o.id=a.opening_id WHERE a.user_id=? AND o.company_id=? AND a.status<>'withdrawn' LIMIT 1", [$uid, $viewer['id']]);
        if (!$applied && !$p['open_to_companies']) return $none;
        return ['view' => true, 'contact' => $applied || (bool)$p['show_contact'], 'family' => false, 'files' => true];
    }
    if ($viewer['role'] === 'committee') {
        $applied = (bool)val("SELECT 1 FROM scholarship_applications WHERE user_id=? AND status<>'withdrawn' LIMIT 1", [$uid]);
        return $applied ? $all : $none;
    }
    return $none;
}

/** ปุ่มและหน้าต่างแชร์ลิงก์สาธารณะ เรียกเฉพาะเมื่อผู้ชมเป็นเจ้าของหรือผู้ดูแล */
function share_button(array $p, string $class = 'btn'): void
{
    $id = 'm-share-' . (int)$p['user_id'];
    modal_button($id, 'แชร์', 'share', $class);
    modal($id, 'แชร์ e-Portfolio: ' . $p['name_th'], function () use ($p) {
        if (!$p['share_enabled']): ?>
          <div class="alert warn">เจ้าของแฟ้มยังไม่เปิดลิงก์สาธารณะ จึงยังส่งต่อไม่ได้ ให้เจ้าของแฟ้มเปิดที่เมนู <b>การเปิดเผยข้อมูล</b> › เปิดลิงก์ / QR-Code</div>
        <?php return; endif;
        $link = base_url() . url('view', ['t' => $p['share_token']]); ?>
      <div class="share-box"><div data-qr="<?= e($link) ?>" class="qr-box"></div>
        <div class="grow form"><label>ลิงก์ e-Portfolio<input readonly value="<?= e($link) ?>" data-select></label>
          <div class="row wrap"><button type="button" class="btn primary" data-copy="<?= e($link) ?>">คัดลอกลิงก์</button><a class="btn" target="_blank" rel="noopener" href="<?= e($link) ?>">เปิดลิงก์</a></div>
          <p class="muted">ผู้ที่มีลิงก์หรือสแกน QR ดูแฟ้มได้โดยไม่ต้องเข้าสู่ระบบ</p></div></div>
    <?php });
}

/** วิดีโอและลิงก์ที่แนบกับผลงาน วิดีโอโหลดจากเว็บต้นทางเมื่อกดเล่นเท่านั้น (ยกเว้นภาพปก) */
function work_links(array $i): void
{
    $links = array_filter(['video_link' => (string)($i['video_link'] ?? ''), 'file_link' => (string)($i['file_link'] ?? ''), 'link' => (string)$i['link']],
        fn($u) => (bool)preg_match('~^https?://~i', $u));
    $video = $links['video_link'] ?? $links['link'] ?? '';
    $embed = $video !== '' ? video_embed($video) : null;
    // ไฟล์ Drive ในช่องเว็บไซต์อาจไม่ใช่วิดีโอ จึงแสดงเป็นลิงก์ธรรมดา
    if ($embed && ($embed[1] !== '' || isset($links['video_link']))): ?>
      <a class="video no-print" data-video="<?= e($embed[0]) ?>" href="<?= e($video) ?>" target="_blank" rel="noopener noreferrer nofollow" aria-label="<?= e('เล่นวิดีโอ ' . $i['title']) ?>"><?php if ($embed[1] !== ''): ?><img src="<?= e($embed[1]) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?><span class="play" aria-hidden="true"></span></a>
    <?php endif;
    foreach ($links as $k => $u): ?>
      <p class="link"><?= icon(['video_link' => 'eye', 'file_link' => 'paperclip', 'link' => 'globe'][$k]) ?> <?= link_html($u, ['video_link' => 'ดูวิดีโอที่', 'file_link' => 'เปิดไฟล์ที่', 'link' => ''][$k]) ?><span class="print-url"><?= e($u) ?></span></p>
    <?php endforeach;
}

/** แสดงแฟ้มผลงาน $opt: contact, files, theme, qr (URL), admin */
function render_portfolio(array $p, array $opt): void
{
    $theme = isset(THEMES[$opt['theme'] ?? '']) ? $opt['theme'] : $p['theme'];
    $uid = (int)$p['user_id'];
    $data = [];
    foreach (array_keys(sections()) as $k) $data[$k] = section_items($k, $uid);

    $badge = fn(array $i) => $i['verified_at'] ? '<span class="verified" title="ตรวจสอบหลักฐานแล้ว ' . e(thai_date($i['verified_at'])) . '">✔ ตรวจสอบแล้ว</span>' : '';
    $tools = function (string $k, array $i) use ($opt, $uid) {
        $h = '';
        if (!empty($opt['files']) && $i['attachment']) $h .= ' <a class="evidence no-print" target="_blank" href="' . e(url('file', ['f' => $i['attachment']])) . '">' . icon('paperclip') . ' หลักฐาน</a>';
        if (!empty($opt['admin'])) {
            $h .= '<form method="post" action="' . e(url('verify')) . '" class="inline no-print">' . csrf_field()
                . '<input type="hidden" name="s" value="' . e($k) . '"><input type="hidden" name="id" value="' . (int)$i['id'] . '"><input type="hidden" name="uid" value="' . $uid . '">'
                . '<input type="hidden" name="on" value="' . ($i['verified_at'] ? '0' : '1') . '"><button class="btn tiny">' . ($i['verified_at'] ? 'ยกเลิกการรับรอง' : 'รับรองรายการ') . '</button></form>';
        }
        return $h;
    };
    $sub = fn(string ...$parts) => e(implode(' · ', array_filter($parts, fn($s) => $s !== '')));
    $range = fn($a, $b, $now = 'ปัจจุบัน') => $a || $b ? ($a ? thai_date($a) : '?') . ' – ' . ($b ? thai_date($b) : $now) : '';

    $timeline = function (string $k, callable $line) use ($data, $badge, $tools) {
        if (!$data[$k]) return;
        echo '<section class="pf-sec"><h2>' . e(sections()[$k]['label']) . '</h2><ul class="timeline">';
        foreach ($data[$k] as $i) {
            [$when, $title, $meta, $desc] = $line($i);
            echo '<li><div class="when">' . e($when) . '</div><div><h3>' . e($title) . ' ' . $badge($i) . '</h3><p class="meta">' . $meta . '</p>';
            if ($desc !== '') echo '<p>' . nl2br(e($desc)) . '</p>';
            echo $tools($k, $i) . '</div></li>';
        }
        echo '</ul></section>';
    };
    $level = fn(string $r) => (int)array_search($r, SKILL_RATINGS, true) + 1;
    ?>
<article class="portfolio theme-<?= e($theme) ?>">
  <header class="pf-head">
    <?= avatar_html($p, 'xl') ?>
    <div class="pf-id">
      <h1><?= e(trim($p['prefix'] . $p['name_th'])) ?></h1>
      <?php if ($p['name_en']): ?><p class="en"><?= e($p['name_en']) ?><?= $p['nickname'] ? ' (' . e($p['nickname']) . ')' : '' ?></p><?php endif; ?>
      <?php if ($p['headline']): ?><p class="headline"><?= e($p['headline']) ?></p><?php endif; ?>
      <p class="pf-tags">
        <?php foreach (array_filter([$p['level'] . ($p['year_level'] ? ' ปี ' . $p['year_level'] : ''), $p['major'], $p['college'], $p['study_status'], $p['seeking']]) as $t): ?><span><?= e($t) ?></span><?php endforeach; ?>
      </p>
      <?php if (!empty($opt['contact'])): ?><p class="pf-contact">
        <?php if ($p['phone']): ?><span><?= icon('phone') ?> <?= e($p['phone']) ?></span><?php endif; ?>
        <?php if ($p['email']): ?><span><?= icon('mail') ?> <?= e($p['email']) ?></span><?php endif; ?>
        <?php if ($p['line_id']): ?><span><?= icon('chat') ?> <?= e($p['line_id']) ?></span><?php endif; ?>
        <?php if ($p['show_address'] && $p['address']): ?><span><?= icon('pin') ?> <?= e($p['address']) ?></span><?php endif; ?>
      </p><?php endif; ?>
    </div>
    <?php if (!empty($opt['qr'])): ?><div class="pf-qr"><div data-qr="<?= e($opt['qr']) ?>"></div><small>สแกนเพื่อดู e-Portfolio</small></div><?php endif; ?>
  </header>

  <div class="pf-body">
    <div class="pf-main">
      <?php if (trim((string)$p['about']) !== ''): ?><section class="pf-sec"><h2>เกี่ยวกับฉัน</h2><p><?= nl2br(e($p['about'])) ?></p></section><?php endif; ?>
      <?php
      $timeline('educations', fn($i) => [$i['end_year'] ? 'จบ ' . $i['end_year'] : ($i['start_year'] ? $i['start_year'] . ' – ปัจจุบัน' : ''), $i['level'] . ' ' . $i['institution'], $sub($i['major'], $i['gpa'] ? 'GPA ' . $i['gpa'] : ''), '']);
      $timeline('experiences', fn($i) => [$range($i['start_date'], $i['end_date']), $i['position'], $sub($i['kind'], $i['organization']), (string)$i['description']]);
      $timeline('trainings', fn($i) => [thai_date($i['completed_date']), $i['title'], $sub($i['provider'], $i['hours'] ? $i['hours'] . ' ชั่วโมง' : ''), '']);
      $timeline('certificates', fn($i) => [thai_date($i['issued_date']), $i['title'], $sub($i['issuer'], $i['level'], $i['expires_date'] ? 'หมดอายุ ' . thai_date($i['expires_date']) : ''), '']);
      if ($data['works']): ?>
        <section class="pf-sec"><h2>ผลงาน</h2><div class="works">
          <?php foreach ($data['works'] as $i): ?>
            <div class="work"><h3><?= e($i['title']) ?> <?= $badge($i) ?></h3><p class="meta"><?= $sub($i['kind'], (string)$i['year']) ?></p>
              <?php if ($i['description']): ?><p><?= nl2br(e($i['description'])) ?></p><?php endif; ?>
              <?php work_links($i); ?>
              <?= $tools('works', $i) ?></div>
          <?php endforeach; ?>
        </div></section>
      <?php endif; ?>
    </div>
    <aside class="pf-side">
      <?php if ($data['skills']):
          $groups = [];
          foreach ($data['skills'] as $i) $groups[$i['category']][] = $i; ?>
        <section class="pf-sec"><h2>ทักษะ</h2>
          <?php foreach ($groups as $cat => $list): ?><h4><?= e($cat) ?></h4>
            <?php foreach ($list as $i): ?><div class="skill"><span><?= e($i['name']) ?> <?= $badge($i) ?></span><em><?= e($i['rating']) ?></em>
              <div class="meter"><i style="width:<?= $level($i['rating']) * 20 ?>%"></i></div><?= $tools('skills', $i) ?></div>
            <?php endforeach; endforeach; ?>
        </section>
      <?php endif; ?>
      <?php if ($data['languages']): ?>
        <section class="pf-sec"><h2>ภาษา</h2>
          <table class="lang"><tr><th></th><th>ฟัง</th><th>พูด</th><th>อ่าน</th><th>เขียน</th></tr>
            <?php foreach ($data['languages'] as $i): ?><tr><th><?= e($i['name']) ?></th><td><?= e($i['listening']) ?></td><td><?= e($i['speaking']) ?></td><td><?= e($i['reading']) ?></td><td><?= e($i['writing']) ?></td></tr><?php endforeach; ?>
          </table>
        </section>
      <?php endif; ?>
    </aside>
  </div>
  <footer class="pf-foot">ออกโดยระบบ VCAP อาชีวศึกษาจังหวัดร้อยเอ็ด · ข้อมูล ณ <?= e(thai_date(date('Y-m-d H:i:s'), true)) ?> น. · เครื่องหมาย ✔ คือรายการที่ผู้ดูแลตรวจหลักฐานแล้ว รายการอื่นเป็นข้อมูลที่เจ้าของแฟ้มกรอกเอง</footer>
</article>
<?php
}

function render_family(int $uid): void
{
    $f = row('SELECT * FROM families WHERE user_id=?', [$uid]);
    echo '<section class="card"><h2>ข้อมูลสภาพครอบครัว <span class="badge warn">ข้อมูลลับ</span></h2>';
    if (!$f) {
        echo '<p class="muted">ยังไม่ได้กรอก</p></section>';
        return;
    }
    echo '<dl class="dl">';
    foreach (family_fields() as $k => [$label, $type]) {
        if ($f[$k] === null || $f[$k] === '') continue;
        echo '<dt>' . e($label) . '</dt><dd>' . nl2br(e($type === 'money' ? number_format((int)$f[$k]) . ' บาท' : $f[$k])) . '</dd>';
    }
    $total = (int)$f['father_income'] + (int)$f['mother_income'] + (int)$f['guardian_income'];
    echo '<dt><b>รายได้รวมที่แจ้งต่อเดือน</b></dt><dd><b>' . number_format($total) . ' บาท</b></dd></dl></section>';
}

function family_fields(): array
{
    return [
        'parents_status' => ['สถานภาพบิดามารดา', 'select', ['อยู่ด้วยกัน', 'แยกกันอยู่', 'หย่าร้าง', 'บิดาเสียชีวิต', 'มารดาเสียชีวิต', 'บิดามารดาเสียชีวิต']],
        'live_with' => ['ปัจจุบันอาศัยอยู่กับ', 'select', ['บิดามารดา', 'บิดา', 'มารดา', 'ผู้ปกครอง / ญาติ', 'หอพัก / อยู่เอง', 'อื่น ๆ']],
        'father_name' => ['ชื่อบิดา', 'text'], 'father_job' => ['อาชีพบิดา', 'text'], 'father_income' => ['รายได้บิดาต่อเดือน', 'money'],
        'mother_name' => ['ชื่อมารดา', 'text'], 'mother_job' => ['อาชีพมารดา', 'text'], 'mother_income' => ['รายได้มารดาต่อเดือน', 'money'],
        'guardian_name' => ['ชื่อผู้ปกครอง (ถ้าไม่ใช่บิดามารดา)', 'text'], 'guardian_relation' => ['ความสัมพันธ์', 'text'], 'guardian_job' => ['อาชีพผู้ปกครอง', 'text'],
        'guardian_income' => ['รายได้ผู้ปกครองต่อเดือน', 'money'], 'guardian_phone' => ['โทรศัพท์ผู้ปกครอง', 'text'],
        'siblings' => ['จำนวนพี่น้อง (รวมตนเอง)', 'count'], 'siblings_studying' => ['พี่น้องที่กำลังเรียน', 'count'],
        'housing' => ['ที่อยู่อาศัย', 'select', ['บ้านของตนเอง', 'บ้านเช่า', 'อาศัยบ้านผู้อื่น', 'หอพัก']],
        'daily_allowance' => ['เงินมาโรงเรียนต่อวัน', 'money'], 'debt_note' => ['ภาระหนี้สินของครอบครัว', 'text'],
        'part_time' => ['งานพิเศษเพื่อหารายได้', 'text'], 'hardship' => ['ความจำเป็นหรือความเดือดร้อน', 'textarea'],
    ];
}
