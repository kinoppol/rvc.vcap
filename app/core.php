<?php
declare(strict_types=1);

function config(string $key, mixed $default = null): mixed
{
    static $cfg = null;
    if ($cfg === null) {
        $file = ROOT_DIR . '/config.php';
        $cfg = is_file($file) ? (array)require $file : [];
    }
    return $cfg[$key] ?? $default;
}

function make_pdo(string $host, int $port, string $user, string $pass, ?string $db = null): PDO
{
    $dsn = "mysql:host=$host;port=$port;charset=utf8mb4" . ($db !== null ? ";dbname=$db" : '');
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= make_pdo((string)config('DB_HOST', '127.0.0.1'), (int)config('DB_PORT', 3306),
        (string)config('DB_USER'), (string)config('DB_PASS'), (string)config('DB_NAME'));
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function row(string $sql, array $params = []): ?array { return q($sql, $params)->fetch() ?: null; }
function rows(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function val(string $sql, array $params = []): mixed { $v = q($sql, $params)->fetchColumn(); return $v === false ? null : $v; }

/** ชื่อคอลัมน์มาจากโค้ดเท่านั้น ห้ามส่ง key จากผู้ใช้เข้ามาตรง ๆ */
function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    q("INSERT INTO `$table` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")", array_values($data));
    return (int)db()->lastInsertId();
}
function update(string $table, array $data, string $where, array $params = []): void
{
    $set = implode(',', array_map(fn($c) => "`$c`=?", array_keys($data)));
    q("UPDATE `$table` SET $set WHERE $where", [...array_values($data), ...$params]);
}

function setting(string $key, string $default = ''): string
{
    $v = val('SELECT value FROM settings WHERE name=?', [$key]);
    return $v === null ? $default : (string)$v;
}
function set_setting(string $key, string $value): void
{
    q('INSERT INTO settings(name,value) VALUES(?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$key, $value]);
}

function e(mixed $s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function url(string $page = 'home', array $params = []): string
{
    return 'index.php?' . http_build_query(['p' => $page] + $params);
}

function base_url(): string
{
    $set = (string)config('BASE_URL', '');
    try {
        $set = setting('base_url', $set);
    } catch (Throwable) {
    }
    if ($set !== '') {
        return rtrim($set, '/') . '/';
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/';
}

function redirect(string $to): never { header('Location: ' . $to); exit; }

function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = [$type, $msg]; }

function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void
{
    $t = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        abort(419, 'แบบฟอร์มหมดอายุ กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง');
    }
}

function abort(int $code, string $msg = ''): never
{
    http_response_code($code);
    $msg = $msg ?: ([403 => 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้', 404 => 'ไม่พบหน้าที่ต้องการ'][$code] ?? 'เกิดข้อผิดพลาด');
    if (function_exists('render_layout')) {
        render_layout((string)$code, '<div class="card empty"><h1>' . $code . '</h1><p>' . e($msg) . '</p><a class="btn" href="' . url() . '">กลับหน้าแรก</a></div>');
    } else {
        echo e($msg);
    }
    exit;
}

function input(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

/* ---------- การเข้ารหัสข้อมูลลับ (API key, เลขประชาชน) ---------- */
function encrypt_secret(string $plain): string
{
    if ($plain === '') return '';
    $key = hash('sha256', (string)config('APP_KEY'), true);
    $iv = random_bytes(12);
    $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}
function decrypt_secret(?string $enc): string
{
    if (!$enc) return '';
    $bin = base64_decode($enc, true);
    if ($bin === false || strlen($bin) < 29) return '';
    $key = hash('sha256', (string)config('APP_KEY'), true);
    $p = openssl_decrypt(substr($bin, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
    return $p === false ? '' : $p;
}

/* ---------- ผู้ใช้ ---------- */
const ROLES = ['student' => 'นักเรียน/นักศึกษา', 'company' => 'สถานประกอบการ', 'committee' => 'กรรมการทุนการศึกษา', 'staff' => 'ครูและบุคลากร', 'admin' => 'ผู้ดูแลระบบ'];

function current_user(bool $refresh = false): ?array
{
    static $user = false;
    if ($refresh || $user === false) {
        $id = (int)($_SESSION['uid'] ?? 0);
        $user = $id ? row("SELECT * FROM users WHERE id=? AND status='active'", [$id]) : null;
        if (isset($_SESSION['impersonator'])) {
            if (!impersonator(true)) {
                // ผู้ดูแลตัวจริงถูกระงับหรือถูกถอดสิทธิ์ระหว่างสวมสิทธิ์
                $user = null;
                unset($_SESSION['impersonator']);
            } elseif (!$user || $user['role'] === 'admin') {
                restore_admin_session(); // บัญชีที่สวมอยู่ถูกระงับหรือกลายเป็นผู้ดูแล
                $user = row("SELECT * FROM users WHERE id=? AND status='active'", [$_SESSION['uid']]);
                impersonator(true);
            }
        }
        if ($id && !$user) unset($_SESSION['uid']);
    }
    return $user;
}

/** ผู้ดูแลตัวจริงขณะสวมสิทธิ์ผู้อื่น หรือ null ถ้าไม่ได้สวมสิทธิ์ */
function impersonator(bool $refresh = false): ?array
{
    static $admin = false;
    if ($refresh || $admin === false) {
        $id = (int)($_SESSION['impersonator'] ?? 0);
        $admin = $id ? row("SELECT * FROM users WHERE id=? AND status='active' AND role='admin'", [$id]) : null;
    }
    return $admin;
}

/** คืน session ให้ผู้ดูแลตัวจริง ข้อมูลอื่นที่เกิดระหว่างสวมสิทธิ์ถูกทิ้งทั้งหมด */
function restore_admin_session(): void
{
    $_SESSION = ['uid' => (int)$_SESSION['impersonator']] + (!empty($_SESSION['impersonator_sso']) ? ['sso' => true] : []);
}

function require_role(string ...$roles): array
{
    $u = current_user();
    if (!$u) {
        flash('กรุณาเข้าสู่ระบบก่อน', 'warn');
        redirect(url('login'));
    }
    if ($roles && !in_array($u['role'], $roles, true)) abort(403);
    return $u;
}

function audit(string $action, string $detail = '', ?int $target = null): void
{
    $user = current_user();
    if ($admin = impersonator()) $detail = "[สวมสิทธิ์โดย {$admin['display_name']} #{$admin['id']}] $detail";
    insert('audit_logs', [
        'user_id' => $user['id'] ?? null,
        'action' => $action,
        'target_user_id' => $target,
        'detail' => mb_substr($detail, 0, 4000),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);
}

/* ---------- ไฟล์อัปโหลด ---------- */
const UPLOAD_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

/** คืนชื่อไฟล์ใน storage/uploads หรือ null ถ้าไม่ได้เลือกไฟล์ */
function store_upload(string $field, bool $imageOnly = false): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('อัปโหลดไม่สำเร็จ (ไฟล์ต้องไม่เกิน 5 MB)');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset(UPLOAD_TYPES[$mime]) || ($imageOnly && !str_starts_with($mime, 'image/'))) {
        throw new RuntimeException($imageOnly ? 'รองรับเฉพาะรูป JPG, PNG, WEBP' : 'รองรับเฉพาะ JPG, PNG, WEBP, PDF');
    }
    $name = bin2hex(random_bytes(16)) . '.' . UPLOAD_TYPES[$mime];
    if (!move_uploaded_file($f['tmp_name'], STORAGE_DIR . '/uploads/' . $name)) {
        throw new RuntimeException('บันทึกไฟล์ไม่ได้ ตรวจสิทธิ์เขียนของ storage/uploads');
    }
    return $name;
}

function delete_upload(?string $name): void
{
    if ($name && preg_match('/^[a-f0-9]{32}\.[a-z]{3,4}$/', $name)) {
        @unlink(STORAGE_DIR . '/uploads/' . $name);
    }
}

function thai_date(?string $d, bool $time = false): string
{
    if (!$d || str_starts_with($d, '0000')) return '';
    $ts = strtotime($d);
    $m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    return (int)date('j', $ts) . ' ' . $m[(int)date('n', $ts)] . ' ' . ((int)date('Y', $ts) + 543) . ($time ? date(' H:i', $ts) : '');
}

/* ---------- ไอคอนเส้น (SVG) ใช้แทนอีโมจิในส่วนหน้าจอระบบ ---------- */
function icon(string $name, string $cls = ''): string
{
    static $p = [
        'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-5.5 6.5-5.5s6.5 2 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8"/><path d="M18 14.8c2 .6 3.5 2.3 3.5 5.2"/>',
        'folder' => '<path d="M3 6.5A1.5 1.5 0 0 1 4.5 5H9l2 2.5h8.5A1.5 1.5 0 0 1 21 9v9.5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5z"/>',
        'family' => '<path d="M3 10.5 12 3l9 7.5V21H3z"/><path d="M12 17.5s-3.5-2-3.5-4.2a1.8 1.8 0 0 1 3.5-.6 1.8 1.8 0 0 1 3.5.6c0 2.2-3.5 4.2-3.5 4.2z"/>',
        'printer' => '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="1.5"/><path d="M6 14h12v7H6z"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/><path d="M3 13h18"/>',
        'award' => '<circle cx="12" cy="9" r="6"/><path d="m8.5 14-1.5 7 5-3 5 3-1.5-7"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h3l8 5V5L7 10H4a1 1 0 0 0-1 1z"/><path d="M19 9a4 4 0 0 1 0 6"/>',
        'inbox' => '<path d="M3 13h5l1.5 3h5L16 13h5"/><path d="M5 5h14l2 8v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-6z"/>',
        'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1"/><path d="m9 13 2 2 4-4"/>',
        'export' => '<path d="M12 15V3"/><path d="m7 8 5-5 5 5"/><path d="M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/>',
        'sparkles' => '<path d="M12 3l1.8 4.7 4.7 1.8-4.7 1.8L12 16l-1.8-4.7-4.7-1.8 4.7-1.8z"/><path d="M19 15l.8 2.2 2.2.8-2.2.8L19 21l-.8-2.2-2.2-.8 2.2-.8z"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9 7 7M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1 7 17M17 7l2.1-2.1"/>',
        'database' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
        'refresh' => '<path d="M20 11a8 8 0 0 0-14.9-3.5L3 10"/><path d="M3 4v6h6"/><path d="M4 13a8 8 0 0 0 14.9 3.5L21 14"/><path d="M21 20v-6h-6"/>',
        'log' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M8 13h8M8 17h6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        'building' => '<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M9 7h2M13 7h2M9 11h2M13 11h2M9 15h2M13 15h2"/><path d="M10 21v-3h4v3"/>',
        'graduation' => '<path d="m2 9 10-5 10 5-10 5z"/><path d="M6 11v5c0 1.5 3 3 6 3s6-1.5 6-3v-5"/><path d="M22 9v6"/>',
        'book' => '<path d="M4 4h6a3 3 0 0 1 3 3v14a2 2 0 0 0-2-2H4z"/><path d="M20 4h-6a3 3 0 0 0-3 3"/><path d="M20 4v15h-7"/>',
        'code' => '<path d="m8 8-5 4 5 4"/><path d="m16 8 5 4-5 4"/><path d="m14 4-4 16"/>',
        'zap' => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18z"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9"/><path d="m17 6 3 3"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'certificate' => '<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M7 8h10M7 11h6"/><circle cx="16" cy="17" r="3"/><path d="m14.5 19.5-.5 2.5 2-1 2 1-.5-2.5"/>',
        'shield' => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
        'phone' => '<path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A17 17 0 0 1 3 5a2 2 0 0 1 2-2z"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'chat' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
        'pin' => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'paperclip' => '<path d="m21 11-8.5 8.5a5 5 0 0 1-7-7L14 4a3.3 3.3 0 0 1 4.7 4.7L10.2 17a1.7 1.7 0 0 1-2.4-2.4L15.5 7"/>',
        'share' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 10.6 6.8-4M8.6 13.4l6.8 4"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'chevron' => '<path d="m9 6 6 6-6 6"/>',
    ];
    return '<svg class="ic ' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? $p['folder']) . '</svg>';
}
