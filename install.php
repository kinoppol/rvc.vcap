<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

$installed = is_file(ROOT_DIR . '/config.php');
$error = '';
$done = [];

function requirements(): array
{
    $r = [['PHP 8.2 ขึ้นไป', PHP_VERSION_ID >= 80200, PHP_VERSION, true]];
    foreach (['pdo_mysql' => true, 'mbstring' => true, 'openssl' => true, 'curl' => true, 'fileinfo' => true, 'json' => true, 'session' => true] as $ext => $req) {
        $r[] = ["ส่วนขยาย $ext", extension_loaded($ext), '', $req];
    }
    $r[] = ['proc_open (ใช้กับปุ่มอัปเดตระบบ)', function_exists('proc_open'), '', false];
    foreach (['.' => 'โฟลเดอร์ระบบ (สร้าง config.php)', 'storage/uploads' => 'storage/uploads', 'storage/logs' => 'storage/logs'] as $path => $label) {
        $full = ROOT_DIR . '/' . $path;
        if (!is_dir($full)) @mkdir($full, 0775, true);
        $probe = $full . '/.w' . bin2hex(random_bytes(4));
        $ok = @file_put_contents($probe, 'x') === 1 && @file_get_contents($probe) === 'x';
        @unlink($probe);
        $r[] = ["เขียน/อ่าน $label", $ok, '', true];
    }
    if (is_file(ROOT_DIR . '/config.php')) {
        $r[] = ['เขียนทับ config.php ได้', is_writable(ROOT_DIR . '/config.php'), '', false];
    }
    return $r;
}

$reqs = requirements();
$passed = !array_filter($reqs, fn($r) => $r[3] && !$r[1]);

// ติดตั้งซ้ำ: ต้องยืนยันว่าเป็นผู้ดูแล (เข้าสู่ระบบเป็น admin หรือรู้รหัสฐานข้อมูลเดิม และ APP_KEY)
$unlocked = !$installed || !empty($_SESSION['install_unlocked']);
if ($installed && !$unlocked) {
    try {
        $u = current_user();
        $unlocked = $u && $u['role'] === 'admin';
    } catch (Throwable) {
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (input('step') === 'unlock') {
            usleep(800000);
            if (!hash_equals((string)config('APP_KEY'), input('app_key', 128))) throw new RuntimeException('APP_KEY ไม่ถูกต้อง');
            $_SESSION['install_unlocked'] = true;
            redirect('install.php');
        }
        if (!$unlocked) throw new RuntimeException('ยังไม่ได้ยืนยันสิทธิ์ติดตั้งซ้ำ');
        if (!$passed) throw new RuntimeException('เซิร์ฟเวอร์ยังไม่ผ่านข้อกำหนดที่จำเป็น');

        $host = input('db_host') ?: '127.0.0.1';
        $port = (int)(input('db_port') ?: 3306);
        $name = input('db_name', 64);
        $user = input('db_user', 80);
        $pass = (string)($_POST['db_pass'] ?? '');
        if ($pass === '' && $installed && $user === config('DB_USER')) $pass = (string)config('DB_PASS');
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) throw new RuntimeException('ชื่อฐานข้อมูลใช้ได้เฉพาะ A-Z, 0-9 และ _');
        if (!preg_match('/^[A-Za-z0-9_.\-]+$/', $host)) throw new RuntimeException('ชื่อโฮสต์ไม่ถูกต้อง');

        $admin = input('admin_user', 60);
        $apass = (string)($_POST['admin_pass'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.\-]{3,60}$/', $admin)) throw new RuntimeException('ชื่อผู้ใช้ admin ต้องเป็น A-Z, 0-9 อย่างน้อย 3 ตัว');
        if (strlen($apass) < 8) throw new RuntimeException('รหัสผ่าน admin ต้องยาวอย่างน้อย 8 ตัวอักษร');
        if ($apass !== (string)($_POST['admin_pass2'] ?? '')) throw new RuntimeException('รหัสผ่าน admin ทั้งสองช่องไม่ตรงกัน');

        $pdo = make_pdo($host, $port, $user, $pass);
        $version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
        if (!str_contains($version, 'MariaDB') || version_compare($version, '10.0', '<')) {
            throw new RuntimeException("ต้องใช้ MariaDB 10 ขึ้นไป (พบ $version)");
        }
        try {
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (PDOException) {
            // บัญชีอาจไม่มีสิทธิ์สร้างฐานข้อมูล แต่ฐานข้อมูลมีอยู่แล้ว
        }
        $pdo->exec("USE `$name`");

        if (input('mode') === 'fresh') {
            if (input('confirm_reset') !== 'RESET') throw new RuntimeException('พิมพ์ RESET เพื่อยืนยันการล้างข้อมูลทั้งหมด');
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $mine = ['schema_migrations', 'users', 'settings', 'profiles', 'educations', 'experiences', 'trainings', 'certificates', 'works', 'skills', 'languages',
                'families', 'scholarships', 'scholarship_applications', 'scholarship_reviews', 'openings', 'applications', 'ai_providers', 'audit_logs', 'login_attempts'];
            foreach ($mine as $t) $pdo->exec("DROP TABLE IF EXISTS `$t`");
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            foreach (glob(STORAGE_DIR . '/uploads/*.*') ?: [] as $f) {
                if (preg_match('/^[a-f0-9]{32}\./', basename($f))) @unlink($f);
            }
        }

        $ran = (new Migrator($pdo))->run();
        $done[] = $ran ? 'ปรับโครงสร้างฐานข้อมูล: ' . implode(', ', $ran) : 'โครงสร้างฐานข้อมูลเป็นรุ่นล่าสุดแล้ว';

        $hash = password_hash($apass, PASSWORD_DEFAULT);
        $st = $pdo->prepare("INSERT INTO users(username,password_hash,role,status,display_name) VALUES(?,?,'admin','active','ผู้ดูแลระบบ')
            ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash), role='admin', status='active'");
        $st->execute([$admin, $hash]);
        $done[] = "ตั้งค่าบัญชีผู้ดูแล \"$admin\" แล้ว";

        $cfg = [
            'DB_HOST' => $host, 'DB_PORT' => $port, 'DB_NAME' => $name, 'DB_USER' => $user, 'DB_PASS' => $pass,
            'APP_KEY' => ($installed && config('APP_KEY')) ? config('APP_KEY') : bin2hex(random_bytes(32)),
            'SELF_UPDATE' => (bool)config('SELF_UPDATE', true),
            'GIT_BIN' => (string)config('GIT_BIN', 'git'),
        ];
        foreach (array_keys(OA_DEFAULTS) as $k) {
            if (config($k) !== null) $cfg[$k] = config($k); // คงค่าเชื่อมต่อ RVC-ONE เดิม
        }
        if (file_put_contents(ROOT_DIR . '/config.php', "<?php\n// สร้างโดย install.php — ห้ามเผยแพร่ไฟล์นี้\nreturn " . var_export($cfg, true) . ";\n", LOCK_EX) === false) {
            throw new RuntimeException('เขียน config.php ไม่ได้');
        }
        if (function_exists('opcache_invalidate')) @opcache_invalidate(ROOT_DIR . '/config.php', true);
        $done[] = 'บันทึก config.php แล้ว';
        unset($_SESSION['install_unlocked'], $_SESSION['uid']);
        session_regenerate_id(true);
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
}

$old = fn(string $k, string $d = '') => e($_POST[$k] ?? $d);
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ติดตั้ง VCAP</title>
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<main class="container narrow">
  <div class="card">
    <h1><span class="logo">VCAP</span> ตัวติดตั้ง</h1>
    <p class="muted">Vocational Career Portfolio<?= $installed ? ' · ติดตั้งไว้แล้ว (ติดตั้งซ้ำได้ ข้อมูลเดิมไม่หาย เว้นแต่เลือกล้างข้อมูล)' : '' ?></p>

    <?php if ($done && !$error): ?>
      <div class="alert ok"><b>ติดตั้งสำเร็จ</b><ul><?php foreach ($done as $d) echo '<li>' . e($d) . '</li>'; ?></ul></div>
      <a class="btn primary" href="index.php?p=login">เข้าสู่ระบบ</a>
    <?php else: ?>
      <h2>1. ตรวจความพร้อมของเซิร์ฟเวอร์</h2>
      <table class="table">
        <?php foreach ($reqs as [$label, $ok, $info, $req]): ?>
          <tr><td><?= e($label) ?> <span class="muted"><?= e($info) ?></span></td>
              <td class="right"><span class="badge <?= $ok ? 'ok' : ($req ? 'bad' : 'warn') ?>"><?= $ok ? 'ผ่าน' : ($req ? 'ไม่ผ่าน' : 'ไม่บังคับ') ?></span></td></tr>
        <?php endforeach; ?>
      </table>
      <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

      <?php if (!$unlocked): ?>
        <h2>2. ยืนยันสิทธิ์ติดตั้งซ้ำ</h2>
        <p>เข้าสู่ระบบด้วยบัญชี admin ก่อน หรือกรอกค่า <code>APP_KEY</code> จากไฟล์ <code>config.php</code></p>
        <form method="post" class="form">
          <?= csrf_field() ?><input type="hidden" name="step" value="unlock">
          <label>APP_KEY<input type="password" name="app_key" required></label>
          <div class="row"><button class="btn primary">ยืนยัน</button><a class="btn" href="index.php?p=login">เข้าสู่ระบบ admin</a></div>
        </form>
      <?php elseif ($passed): ?>
        <form method="post" class="form" autocomplete="off">
          <?= csrf_field() ?>
          <h2>2. ฐานข้อมูล MariaDB</h2>
          <div class="grid2">
            <label>โฮสต์<input name="db_host" value="<?= $old('db_host', (string)config('DB_HOST', '127.0.0.1')) ?>" required></label>
            <label>พอร์ต<input name="db_port" type="number" value="<?= $old('db_port', (string)config('DB_PORT', 3306)) ?>" required></label>
            <label>ชื่อฐานข้อมูล<input name="db_name" value="<?= $old('db_name', (string)config('DB_NAME', 'vcap')) ?>" required></label>
            <label>ผู้ใช้<input name="db_user" value="<?= $old('db_user', (string)config('DB_USER', 'root')) ?>" required></label>
          </div>
          <label>รหัสผ่านฐานข้อมูล<input name="db_pass" type="password" autocomplete="new-password" placeholder="<?= $installed ? 'เว้นว่าง = ใช้ค่าเดิม' : 'XAMPP ค่าเริ่มต้นคือเว้นว่าง' ?>"></label>
          <?php if ($installed): ?>
            <label>รูปแบบการติดตั้งซ้ำ
              <select name="mode"><option value="keep">เก็บข้อมูลเดิม (ปรับโครงสร้างและตั้งรหัส admin ใหม่)</option><option value="fresh">ล้างข้อมูลทั้งหมดแล้วติดตั้งใหม่</option></select></label>
            <label>ถ้าเลือกล้างข้อมูล พิมพ์ RESET<input name="confirm_reset"></label>
          <?php endif; ?>
          <h2>3. บัญชีผู้ดูแลระบบ</h2>
          <label>ชื่อผู้ใช้<input name="admin_user" value="<?= $old('admin_user', 'admin') ?>" required minlength="3"></label>
          <div class="grid2">
            <label>รหัสผ่าน (8 ตัวขึ้นไป)<input name="admin_pass" type="password" required minlength="8" autocomplete="new-password"></label>
            <label>ยืนยันรหัสผ่าน<input name="admin_pass2" type="password" required minlength="8" autocomplete="new-password"></label>
          </div>
          <button class="btn primary"><?= $installed ? 'ติดตั้งซ้ำ' : 'ติดตั้งระบบ' ?></button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</main>
</body>
</html>
