<?php
declare(strict_types=1);

/* ---------- RVC-ONE: เข้าสู่ระบบ (SSO) และซิงค์รายชื่อผู้ใช้ ----------
 * ค่าทั้งหมดอยู่ที่นี่ที่เดียว แก้ทับได้ด้วย environment variable หรือ config.php (ชื่อคีย์เดียวกัน)
 * OA_CLIENT_SECRET ไม่มีค่าเริ่มต้น ห้ามใส่ในไฟล์นี้ ตั้งได้ที่เมนู "เชื่อมต่อ RVC-ONE" (เก็บแบบเข้ารหัสในตาราง settings) */
const OA_DEFAULTS = [
    'OA_AUTHORIZE_URL' => 'https://workspace.rvc.ac.th/oa/index.php',
    'OA_VERIFY_URL' => 'https://workspace.rvc.ac.th/oa/api/verify_token.php',
    'OA_USERS_URL' => 'https://workspace.rvc.ac.th/oa/api/users.php',
    'OA_REDIRECT_URI' => 'https://vcap.rvc.ac.th/web/auth/callback.php',
    'OA_CLIENT_ID' => 'cl_add75757cb',
    'OA_CLIENT_SECRET' => '',
    'OA_COLLEGE' => 'วิทยาลัยอาชีวศึกษาร้อยเอ็ด',
];
const OA_NO_PASSWORD = '!'; // ไม่ใช่ hash ที่ถูกต้อง password_verify จึงไม่ผ่านเสมอ
const OA_STATE_TTL = 1800;

/** ข้อผิดพลาดจาก RVC-ONE $error = รหัสจาก API หรือ network / bad_response */
final class OaException extends RuntimeException
{
    public function __construct(public readonly string $error, string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}

function oa_config(string $key): string
{
    $env = getenv($key);
    return $env !== false && $env !== '' ? $env : (string)config($key, OA_DEFAULTS[$key]);
}

/** secret จาก env/config.php มาก่อนค่าที่บันทึกผ่านหน้าเว็บ */
function oa_secret(): string { return oa_config('OA_CLIENT_SECRET') ?: decrypt_secret(setting('oa_client_secret_enc')); }

function oa_enabled(): bool { return oa_secret() !== ''; }

/** บังคับเข้าผ่าน RVC-ONE อย่างเดียว (ผู้ดูแลยังใช้รหัสผ่านได้) ถ้าไม่มี secret จะกลับไปใช้รหัสผ่านเอง กันถูกล็อกทั้งระบบ */
function sso_only(): bool { return setting('login_mode', 'both') === 'sso' && oa_enabled(); }

/** ตรวจ client_id + secret ด้วยโทเคนปลอม: ถ้า secret ถูก RVC-ONE จะปฏิเสธที่ตัวโทเคนแทน invalid_client */
function oa_check_secret(#[SensitiveParameter] string $secret): void
{
    [$status, $json] = oa_request(oa_config('OA_VERIFY_URL'), ['token_id' => '1_1', 'token_key' => str_repeat('0', 64)], true, 20, $secret);
    $error = is_string($json['error'] ?? null) ? $json['error'] : '';
    if ($error === 'invalid_client') throw new OaException('invalid_client', 'RVC-ONE ไม่รับ client secret นี้ หรือแอปถูกปิดใช้งาน', $status);
    if (($json['valid'] ?? null) !== false || !in_array($status, [400, 401], true)) throw new OaException('bad_response', "RVC-ONE ตอบกลับผิดรูปแบบ (HTTP $status)", $status);
}

/** เรียก API ฝั่ง server ด้วย HTTP Basic คืน [HTTP status, JSON] */
function oa_request(string $url, #[SensitiveParameter] array $params, bool $post, int $timeout, #[SensitiveParameter] ?string $secret = null): array
{
    $secret ??= oa_secret();
    if ($secret === '') throw new OaException('not_configured', 'ยังไม่ได้ตั้งค่า OA_CLIENT_SECRET');
    $local = in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1'], true);
    if (!$post && $params) $url .= '?' . http_build_query($params);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => $timeout, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => $local ? CURLPROTO_HTTP | CURLPROTO_HTTPS : CURLPROTO_HTTPS, // ไม่ส่ง secret ผ่าน http
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC, CURLOPT_USERPWD => oa_config('OA_CLIENT_ID') . ':' . $secret,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    if ($post) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) throw new OaException('network', 'เชื่อมต่อ RVC-ONE ไม่ได้: ' . $err);
    $json = json_decode((string)$raw, true);
    if (!is_array($json)) throw new OaException('bad_response', "RVC-ONE ตอบกลับผิดรูปแบบ (HTTP $status)", $status);
    return [$status, $json];
}

/* ---------- SSO ---------- */
function oa_authorize_url(): string
{
    $now = time();
    $states = array_filter($_SESSION['oa_states'] ?? [], fn($t) => $t > $now - OA_STATE_TTL);
    $state = bin2hex(random_bytes(32));
    $_SESSION['oa_states'] = array_slice($states, -4, null, true) + [$state => $now]; // เผื่อเปิดหลายแท็บ
    return oa_config('OA_AUTHORIZE_URL') . '?' . http_build_query([
        'client_id' => oa_config('OA_CLIENT_ID'), 'redirect_uri' => oa_config('OA_REDIRECT_URI'), 'state' => $state]);
}

/** state ว่างผ่านได้เฉพาะเมื่อไม่มี state ค้างอยู่ (เปิดจากหน้า Workspace โดยตรง) */
function oa_state_valid(string $state): bool
{
    $states = array_filter($_SESSION['oa_states'] ?? [], fn($t) => $t > time() - OA_STATE_TTL);
    return $state === '' ? !$states : isset($states[$state]);
}

/** ตรวจโทเคนกับ RVC-ONE คืนข้อมูลผู้ใช้ */
function oa_verify_token(#[SensitiveParameter] string $id, #[SensitiveParameter] string $key): array
{
    if (!preg_match('/^\d+_\d+$/D', $id) || !preg_match('/^[a-f0-9]{64}$/Di', $key)) throw new OaException('invalid_token', 'รูปแบบโทเคนไม่ถูกต้อง', 400);
    [$status, $json] = oa_request(oa_config('OA_VERIFY_URL'), ['token_id' => $id, 'token_key' => $key], true, 20);
    if ($status !== 200 || ($json['valid'] ?? null) !== true) {
        $error = $json['error'] ?? null;
        throw new OaException(is_string($error) ? $error : 'bad_response', 'RVC-ONE ไม่รับรองโทเคน', $status);
    }
    if (!is_array($json['user'] ?? null) || oa_id($json['user']) === 0) throw new OaException('bad_response', 'RVC-ONE ไม่ส่งข้อมูลผู้ใช้', $status);
    return $json['user'];
}

/* ---------- บันทึกผู้ใช้ ---------- */
function oa_id(array $o): int { return (int)filter_var($o['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295, 'default' => 0]]); }

function oa_text(array $o, string $key, int $max): string
{
    $v = $o[$key] ?? '';
    return is_scalar($v) ? mb_substr(trim((string)$v), 0, $max) : '';
}

/** เทียบชื่อโดยไม่สนคำนำหน้าและช่องว่าง */
function oa_name_key(string $name): string
{
    return (string)preg_replace('/^(นางสาว|นาย|นาง|น\.ส\.)|\s+/u', '', trim($name));
}

/** ระดับและชั้นปีจากกลุ่มเรียน (ถ้าได้สิทธิ์ timetable) หรือหลักที่ 3 ของรหัส 11 หลัก @return array{0:string,1:string,2:bool} [ระดับ, ชั้นปี, มาจากกลุ่มเรียน] */
function oa_student_level(array $o, string $code): array
{
    $group = $o['timetable']['class_group'] ?? null;
    foreach (is_array($group) ? ['grade', 'name', 'abbr'] : [] as $k) {
        if (preg_match('/(ปวช|ปวส)\.?\s*(\d)?/u', oa_text($group, $k, 200), $m)) return [$m[1] . '.', $m[2] ?? '', true];
    }
    return [preg_match('/^\d\d([23])\d{8}$/D', $code, $m) ? ['2' => 'ปวช.', '3' => 'ปวส.'][$m[1]] : '', '', false];
}

/**
 * เพิ่ม/อัปเดตผู้ใช้จากข้อมูล RVC-ONE โดยใช้ id เป็นคีย์ (รันซ้ำได้ผลเดิม)
 * ชื่อ แผนก รหัสนักศึกษา และตำแหน่ง ยึดตาม RVC-ONE ส่วนข้อมูลติดต่อและวันเกิดเติมเฉพาะช่องที่ยังว่าง
 * @return array{id:int,result:string,conflict:bool} result: created|linked|updated|suspended|unchanged|skipped
 */
function oa_upsert_user(array $o): array
{
    $none = ['id' => 0, 'result' => 'skipped', 'conflict' => false];
    $oaId = oa_id($o);
    $name = trim(oa_text($o, 'first_name', 75) . ' ' . oa_text($o, 'last_name', 74));
    if ($oaId === 0 || $name === '') return $none;

    $code = oa_text($o, 'student_code', 20);
    $type = oa_text($o, 'user_type', 20) ?: ($code !== '' ? 'student' : '');
    $dept = oa_text($o, 'department', 150);
    $remote = oa_text($o, 'status', 20);
    $phones = is_array($o['phones'] ?? null) ? array_values(array_filter($o['phones'], 'is_scalar')) : [];
    $phone = mb_substr((string)($phones[0] ?? ''), 0, 30);
    $email = oa_text($o, 'email', 150) ?: oa_text($o, 'google_email', 150);

    $result = 'updated';
    $conflict = false;
    $u = row('SELECT * FROM users WHERE oa_user_id=?', [$oaId]);
    if (!$u) {
        if (!in_array($type, ['student', 'staff'], true)) return $none;
        $login = $type === 'student' ? $code : oa_text($o, 'username', 60);
        $same = $login !== '' ? row('SELECT * FROM users WHERE username=?', [$login]) : null;
        // ผูกบัญชีเดิมเฉพาะนักศึกษาที่รหัสและชื่อตรงกัน (รหัสอาจซ้ำข้ามวิทยาลัย) บัญชีเจ้าหน้าที่เดิมไม่ผูกอัตโนมัติ
        if ($same && $type === 'student' && $same['role'] === 'student' && $same['oa_user_id'] === null
            && oa_name_key($same['display_name']) === oa_name_key($name)) {
            $link = ['oa_user_id' => $oaId];
            // คำขอสมัครที่ยังไม่อนุมัติ: ไม่รู้ว่าใครตั้งรหัสผ่านไว้ จึงยกเลิกรหัสนั้น
            if ($same['status'] === 'pending') $link += ['status' => 'active', 'password_hash' => OA_NO_PASSWORD, 'must_change_password' => 0];
            update('users', $link, 'id=?', [$same['id']]);
            $result = 'linked';
        } else {
            $conflict = (bool)$same;
            if ($same || !preg_match('/^[A-Za-z0-9_.\-]{3,60}$/D', $login)) $login = "rvc-$oaId";
            while (val('SELECT 1 FROM users WHERE username=?', [$login])) $login = "rvc-$oaId-" . bin2hex(random_bytes(3));
            insert('users', ['username' => $login, 'password_hash' => OA_NO_PASSWORD, 'role' => $type, 'status' => 'active', 'display_name' => $name, 'oa_user_id' => $oaId]);
            $result = 'created';
        }
        $u = row('SELECT * FROM users WHERE oa_user_id=?', [$oaId]);
    }
    $id = (int)$u['id'];

    $new = ['display_name' => $name];
    if ($u['email'] === '') $new['email'] = $email;
    if ($u['phone'] === '') $new['phone'] = $phone;
    if ($u['role'] !== 'student') {
        if ($dept !== '') $new['org_name'] = $dept;
        if (oa_text($o, 'position', 500) !== '') $new['org_detail'] = oa_text($o, 'position', 500);
    }
    $suspending = $remote === 'suspended' && $u['status'] !== 'disabled';
    if ($suspending) $new += ['status' => 'disabled', 'oa_prev_status' => $u['status']];
    elseif ($remote === 'active' && $u['oa_prev_status'] !== null) $new += ['status' => $u['oa_prev_status'], 'oa_prev_status' => null];
    $changed = oa_save_diff('users', $u, $new, 'id', $id);

    if ($u['role'] === 'student') {
        $p = ensure_profile($id, $name, $code);
        $pn = ['name_th' => $name];
        if ($code !== '') $pn['student_code'] = $code;
        if ($dept !== '') $pn['department'] = $dept;
        [$level, $year, $fromGroup] = oa_student_level($o, $code);
        if ($level !== '' && ($fromGroup || $p['level'] === '' || ($code !== '' && $p['student_code'] !== $code))) $pn['level'] = $level;
        if ($year !== '') $pn['year_level'] = $year;
        $major = is_array($o['timetable']['class_group'] ?? null) ? oa_text($o['timetable']['class_group'], 'major', 150) : '';
        if ($p['major'] === '' && $major !== '') $pn['major'] = $major;
        if ($p['phone'] === '') $pn['phone'] = $phone;
        if ($p['email'] === '') $pn['email'] = $email;
        if ($p['college'] === '') $pn['college'] = oa_config('OA_COLLEGE');
        $bd = oa_text($o, 'birthdate', 10);
        if ($p['birthdate'] === null && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $bd, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) $pn['birthdate'] = $bd;
        $changed = oa_save_diff('profiles', $p, $pn, 'user_id', $id) || $changed;
    }
    q('UPDATE users SET oa_synced_at=NOW() WHERE id=?', [$id]);
    if ($suspending) $result = 'suspended';
    elseif ($result === 'updated' && !$changed) $result = 'unchanged';
    return ['id' => $id, 'result' => $result, 'conflict' => $conflict];
}

function oa_save_diff(string $table, array $old, array $new, string $key, int $id): bool
{
    $diff = array_filter($new, fn($v, $k) => $old[$k] !== $v, ARRAY_FILTER_USE_BOTH);
    if ($diff) update($table, $diff, "`$key`=?", [$id]);
    return (bool)$diff;
}

/* ---------- ซิงค์รายชื่อ ---------- */
const OA_RESULTS = ['created' => 'เพิ่ม', 'linked' => 'ผูกบัญชีเดิม', 'updated' => 'อัปเดต', 'suspended' => 'ระงับ', 'unchanged' => 'ไม่เปลี่ยน', 'skipped' => 'ข้าม', 'conflict' => 'ชื่อผู้ใช้ซ้ำกับบัญชีอื่น'];

function oa_sync_summary(array $stats): string
{
    return implode(', ', array_map(fn($k, $l) => "$l " . (int)($stats[$k] ?? 0), array_keys(OA_RESULTS), OA_RESULTS));
}

function oa_log(string $msg): void
{
    @file_put_contents(STORAGE_DIR . '/logs/oa-sync.log', date('Y-m-d H:i:s') . " $msg\n", FILE_APPEND | LOCK_EX);
}

/** ดึงหนึ่งหน้า ลองใหม่ไม่เกิน 3 ครั้งเฉพาะปัญหาชั่วคราว */
function oa_fetch_page(array $params, int $timeout): array
{
    for ($try = 1; ; $try++) {
        try {
            [$status, $json] = oa_request(oa_config('OA_USERS_URL'), $params, false, $timeout);
            if ($status === 200 && ($json['ok'] ?? null) === true && is_array($json['users'] ?? null)) return $json;
            $error = is_string($json['error'] ?? null) ? $json['error'] : 'bad_response';
            $message = is_string($json['message'] ?? null) ? mb_substr($json['message'], 0, 300) : '';
            throw new OaException($error, trim("RVC-ONE ตอบ HTTP $status $error $message"), $status);
        } catch (OaException $ex) {
            $temporary = $ex->error === 'network' || $ex->status === 429 || $ex->status >= 500;
            if (!$temporary || $try >= 3) throw $ex;
            oa_log("ลองใหม่ครั้งที่ $try: " . $ex->getMessage());
            sleep($try * 3);
        }
    }
}

/** ซิงค์หนึ่งรอบ ขยับ since เมื่อครบทุกหน้าเท่านั้น @return array<string,int> จำนวนตามผลลัพธ์ */
function oa_sync(bool $full = false): array
{
    $lock = 'oa_sync_' . md5((string)config('DB_NAME'));
    if ((int)val('SELECT GET_LOCK(?,0)', [$lock]) !== 1) throw new OaException('busy', 'มีการซิงค์อื่นกำลังทำงานอยู่');
    $since = $full ? '' : setting('oa_sync_since');
    $mode = $since === '' ? 'full' : 'incremental';
    try {
        try {
            [$stats, $serverTime] = oa_sync_round($since);
        } catch (OaException $ex) {
            if ($ex->error !== 'bad_cursor') throw $ex;
            oa_log('bad_cursor เริ่มรอบใหม่จากหน้าแรก');
            [$stats, $serverTime] = oa_sync_round($since);
        }
        set_setting('oa_sync_since', $serverTime);
        $summary = "$mode: " . oa_sync_summary($stats);
        oa_sync_finish(true, $summary, array_sum($stats) > $stats['unchanged']);
        return $stats;
    } catch (Throwable $ex) {
        oa_sync_finish(false, "$mode ล้มเหลว: " . ($ex instanceof OaException ? $ex->getMessage() : 'ข้อผิดพลาดภายใน ดู storage/logs/php.log'), true);
        throw $ex;
    } finally {
        q('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}

function oa_sync_finish(bool $ok, string $summary, bool $audit): void
{
    oa_log($summary);
    set_setting('oa_sync_last', (string)json_encode(['at' => date('Y-m-d H:i:s'), 'ok' => $ok, 'summary' => $summary], JSON_UNESCAPED_UNICODE));
    if ($audit) audit('oa_sync', $summary);
}

/** @return array{0:array<string,int>,1:string} */
function oa_sync_round(string $since): array
{
    $stats = array_fill_keys(array_keys(OA_RESULTS), 0);
    $serverTime = '';
    $cursor = '';
    $seen = [];
    do {
        // ไม่ส่ง type = ทุกประเภทที่แอปได้รับอนุญาต; หน้าแรกอาจรอ RMS หลายนาที
        $params = ['limit' => 500] + ($cursor !== '' ? ['cursor' => $cursor] : ($since !== '' ? ['since' => $since] : []));
        $page = oa_fetch_page($params, $cursor === '' ? 330 : 90);
        if ($serverTime === '') {
            $serverTime = is_string($page['server_time'] ?? null) ? $page['server_time'] : '';
            if (strtotime($serverTime) === false) throw new OaException('bad_response', 'RVC-ONE ไม่ส่ง server_time');
        }
        db()->beginTransaction();
        try {
            foreach ($page['users'] as $o) {
                $r = is_array($o) ? oa_upsert_user($o) : ['result' => 'skipped', 'conflict' => false];
                $stats[$r['result']]++;
                if ($r['conflict']) $stats['conflict']++;
                if ($r['result'] === 'skipped' || $r['conflict']) oa_log(($r['conflict'] ? 'ชื่อผู้ใช้ซ้ำ สร้างบัญชีแยก' : 'ข้าม ข้อมูลไม่ครบ') . ' oa id=' . (is_array($o) ? oa_id($o) : 0));
            }
            db()->commit();
        } catch (Throwable $ex) {
            db()->rollBack();
            throw $ex;
        }
        $more = ($page['has_more'] ?? false) === true;
        if ($more) {
            $cursor = is_scalar($page['next_cursor'] ?? null) ? (string)$page['next_cursor'] : '';
            if ($cursor === '' || isset($seen[$cursor])) throw new OaException('bad_response', 'next_cursor จาก RVC-ONE ไม่ถูกต้อง');
            $seen[$cursor] = true;
        }
    } while ($more);
    return [$stats, $serverTime];
}
