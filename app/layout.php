<?php
declare(strict_types=1);

/** เมนูแบ่งหมวดตามบทบาท: [หัวข้อหมวด => [route => [ชื่อ, ไอคอน]]] */
function nav_items(?array $u): array
{
    if (!$u) return [];
    $home = ['home' => ['ภาพรวม', 'home']];
    return match ($u['role']) {
        'student' => [
            'หน้าหลัก' => $home,
            'แฟ้มผลงาน' => ['profile' => ['ข้อมูลส่วนตัว', 'user'], 'section' => ['ผลงานและประวัติ', 'folder'], 'family' => ['ข้อมูลครอบครัว', 'family']],
            'การนำเสนอ' => ['print' => ['ดูและพิมพ์ Portfolio', 'printer'], 'share' => ['การเปิดเผยข้อมูล', 'lock']],
            'โอกาส' => ['jobs' => ['สมัครงาน / ฝึกงาน', 'briefcase'], 'scholarships' => ['ทุนการศึกษา', 'award']],
        ],
        'company' => [
            'หน้าหลัก' => $home,
            'สรรหาบุคลากร' => ['students' => ['ค้นหานักศึกษา', 'search'], 'openings' => ['ประกาศรับสมัคร', 'megaphone'], 'applicants' => ['ผู้สมัคร', 'inbox']],
        ],
        'committee' => [
            'หน้าหลัก' => $home,
            'ทุนการศึกษา' => ['reviews' => ['พิจารณาใบสมัคร', 'clipboard'], 'manage_scholarships' => ['รายการทุน', 'award']],
        ],
        'staff' => ['หน้าหลัก' => $home],
        'admin' => [
            'หน้าหลัก' => $home,
            'ข้อมูลและผู้ใช้' => ['users' => ['ผู้ใช้งาน', 'users'], 'students' => ['แฟ้มนักศึกษา', 'folder'], 'export' => ['ส่งออก V-COP', 'export']],
            'ทุนการศึกษา' => ['reviews' => ['พิจารณาใบสมัคร', 'clipboard'], 'manage_scholarships' => ['รายการทุน', 'award']],
            'ระบบ' => ['ai_settings' => ['ผู้ช่วย AI', 'sparkles'], 'settings' => ['ตั้งค่า', 'settings'], 'oa_settings' => ['เชื่อมต่อ RVC-ONE', 'key'], 'migrations' => ['Migrations', 'database'],
                'update' => ['อัปเดตระบบ', 'refresh'], 'audit' => ['บันทึกการใช้งาน', 'log']],
        ],
    };
}

function render_layout(string $title, string $content, array $opt = []): void
{
    $u = null;
    $imp = null;
    $ai = [];
    $pending = 0;
    $canRegister = true;
    try {
        $u = current_user();
        $imp = $u ? impersonator() : null;
        if (!$u) $canRegister = !sso_only();
        if ($u) {
            $ai = ai_public_providers();
            if ($u['role'] === 'admin') $pending = count((new Migrator(db()))->pending());
        }
    } catch (Throwable) {
    }
    $active = (string)($_GET['p'] ?? 'home');
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    $v = static fn(string $f) => $f . '?v=' . @filemtime(ROOT_DIR . '/' . $f);
    ?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<?php if (isset($opt['base'])): ?><base href="<?= e($opt['base']) ?>"><?php endif; ?>
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> · VCAP</title>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@300;400;500;600;700&family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e($v('assets/css/app.css')) ?>">
</head>
<body class="<?= $u ? 'authed' : 'guest' ?>">
<?php if ($u):
    $initial = mb_substr($u['display_name'] ?: $u['username'], 0, 1); ?>
  <aside class="side" id="side">
    <a class="brand" href="<?= url() ?>"><span class="logo">VCAP</span><span class="brand-text"><b>e-Portfolio อาชีวศึกษา</b><small>จังหวัดร้อยเอ็ด</small></span></a>
    <nav>
      <?php foreach (nav_items($u) as $group => $items): ?>
        <div class="nav-group"><?= e($group) ?></div>
        <?php foreach ($items as $p => [$label, $ic]): ?>
          <a href="<?= url($p) ?>" class="<?= $active === $p ? 'on' : '' ?>"><?= icon($ic) ?><span><?= e($label) ?></span><?= $p === 'migrations' && $pending ? '<b class="dot">' . $pending . '</b>' : '' ?></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot"><span class="avatar sm"><?= e($initial) ?></span><span class="grow"><b><?= e($u['display_name']) ?></b><small><?= e(ROLES[$u['role']]) ?></small></span></div>
  </aside>
  <div class="side-backdrop" data-menu></div>
  <div class="main">
    <header class="topbar">
      <button type="button" class="icon-btn menu-btn" data-menu aria-label="เปิดเมนู"><?= icon('menu') ?></button>
      <div class="crumb"><span><?= e(ROLES[$u['role']]) ?></span><?= icon('chevron') ?><b><?= e($title) ?></b></div>
      <div class="top-actions">
        <?php if (!$imp): ?><a class="btn ghost small" href="<?= url('password') ?>"><?= icon('key') ?><span>เปลี่ยนรหัสผ่าน</span></a><?php endif; ?>
        <form method="post" action="<?= url('logout') ?>"><?= csrf_field() ?><button class="btn ghost small"><?= icon('logout') ?><span>ออกจากระบบ</span></button></form>
      </div>
    </header>
    <?php if ($imp): ?>
      <div class="imp-bar no-print" role="status"><span>กำลังสวมสิทธิ์เป็น <b><?= e($u['display_name']) ?></b> (<?= e(ROLES[$u['role']]) ?>) โดย <?= e($imp['display_name'] ?: $imp['username']) ?></span>
        <form method="post" action="<?= url('unimpersonate') ?>"><?= csrf_field() ?><button class="btn small">คืนสิทธิ์ Admin</button></form></div>
    <?php endif; ?>
    <main class="content">
      <?php foreach ($flashes as [$type, $msg]): ?><div class="alert <?= e($type) ?>"><?= e($msg) ?></div><?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
<?php else: ?>
  <header class="topbar guest-bar">
    <a class="brand" href="<?= url() ?>"><span class="logo">VCAP</span><span class="brand-text"><b>e-Portfolio อาชีวศึกษา</b><small>จังหวัดร้อยเอ็ด</small></span></a>
    <div class="top-actions">
      <a class="btn small" href="<?= url('login') ?>">เข้าสู่ระบบ</a>
      <?php if ($canRegister): ?><a class="btn small primary" href="<?= url('register') ?>">สมัครใช้งาน</a><?php endif; ?>
    </div>
  </header>
  <main class="container">
    <?php foreach ($flashes as [$type, $msg]): ?><div class="alert <?= e($type) ?>"><?= e($msg) ?></div><?php endforeach; ?>
    <?= $content ?>
  </main>
<?php endif; ?>
<script src="assets/js/qrcode.js"></script>
<script src="<?= e($v('assets/js/app.js')) ?>"></script>
<?php if ($u && $ai): ?>
  <script type="application/json" id="ai-config"><?= json_encode($ai, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <script src="<?= e($v('assets/js/assistant.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
<?php
}

/** เก็บ output ของ view แล้วครอบด้วย layout */
function page(string $title, callable $view): void
{
    ob_start();
    $view();
    render_layout($title, (string)ob_get_clean());
}
