<?php
declare(strict_types=1);

/* ผู้ช่วย AI: ใช้รูปแบบ API แบบ OpenAI-compatible กับทุกผู้ให้บริการ */
const AI_PRESETS = [
    'OpenRouter' => 'https://openrouter.ai/api/v1',
    'Google AI Studio' => 'https://generativelanguage.googleapis.com/v1beta/openai',
    'ThaiLLM' => 'http://thaillm.or.th/api/v1',
    'Ollama (ในเครื่อง)' => 'http://127.0.0.1:11434/v1',
    'LM Studio (ในเครื่อง)' => 'http://127.0.0.1:1234/v1',
];

function ai_public_providers(): array
{
    $out = [];
    foreach (rows('SELECT id,name,enabled_models FROM ai_providers WHERE enabled=1 ORDER BY id') as $p) {
        $models = json_decode((string)$p['enabled_models'], true) ?: [];
        if ($models) $out[] = ['id' => (int)$p['id'], 'name' => $p['name'], 'models' => array_values($models)];
    }
    return $out;
}

/** @return array{0:int,1:?array,2:string} [HTTP status, JSON, ข้อความผิดพลาด] */
function ai_http(array $provider, string $path, ?array $body = null, int $timeout = 90): array
{
    $ch = curl_init(rtrim($provider['base_url'], '/') . $path);
    $headers = ['Accept: application/json', 'X-Title: VCAP'];
    $key = decrypt_secret($provider['api_key_enc'] ?? '');
    if ($key !== '') $headers[] = 'Authorization: Bearer ' . $key;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false]);
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return [0, null, 'เชื่อมต่อไม่ได้: ' . $err];
    $json = json_decode((string)$raw, true);
    if ($status < 200 || $status >= 300) {
        $msg = $json['error']['message'] ?? $json[0]['error']['message'] ?? $json['message'] ?? mb_substr(strip_tags((string)$raw), 0, 200);
        return [$status, is_array($json) ? $json : null, "HTTP $status: " . (is_string($msg) ? $msg : json_encode($msg))];
    }
    if (!is_array($json)) return [$status, null, 'คำตอบไม่ใช่ JSON ตรวจสอบ Base URL'];
    return [$status, $json, ''];
}

function ai_fetch_models(array $provider): array
{
    [, $json, $err] = ai_http($provider, '/models', null, 30);
    if ($err !== '') throw new RuntimeException($err);
    $ids = [];
    foreach ($json['data'] ?? $json['models'] ?? [] as $m) {
        $id = is_string($m) ? $m : ($m['id'] ?? $m['name'] ?? '');
        if (is_string($id) && $id !== '') $ids[] = preg_replace('~^models/~', '', $id);
    }
    $ids = array_values(array_unique($ids));
    sort($ids);
    if (!$ids) throw new RuntimeException('เชื่อมต่อได้ แต่ไม่พบรายชื่อโมเดล');
    return $ids;
}

/* ---------- เครื่องมือของผู้ช่วย ตามสิทธิ์ของแต่ละบทบาท ---------- */

/** name => [คำอธิบาย, พารามิเตอร์, ต้องยืนยันก่อนทำ, บทบาทที่ใช้ได้] */
function ai_tool_defs(): array
{
    $str = fn(string $d = '') => ['type' => 'string', 'description' => $d];
    $int = fn(string $d = '') => ['type' => 'integer', 'description' => $d];
    $section = ['type' => 'string', 'enum' => array_keys(sections())];
    $fieldsHelp = [];
    foreach (sections() as $k => $s) {
        $fs = [];
        foreach ($s['fields'] as $n => $f) $fs[] = $n . (!empty($f[3]) ? '*' : '') . ($f[1] === 'select' ? '[' . implode('|', $f[2]) . ']' : ($f[1] === 'date' ? '(YYYY-MM-DD ค.ศ.)' : ($f[1] === 'year' ? '(พ.ศ.)' : '')));
        $fieldsHelp[] = "$k({$s['label']}): " . implode(', ', $fs);
    }
    $data = ['type' => 'object', 'description' => 'ฟิลด์ตามหมวด (* จำเป็น) ' . implode('; ', $fieldsHelp)];

    return [
        'get_my_portfolio' => ['อ่านแฟ้มผลงานของฉันทุกหมวด พร้อม id ของแต่ละรายการ', [], false, ['student']],
        'add_item' => ['เพิ่มรายการในแฟ้มผลงาน', ['section' => $section, 'data' => $data], true, ['student']],
        'update_item' => ['แก้ไขรายการในแฟ้มผลงาน ส่งเฉพาะฟิลด์ที่เปลี่ยน', ['section' => $section, 'id' => $int(), 'data' => $data], true, ['student']],
        'delete_item' => ['ลบรายการในแฟ้มผลงาน', ['section' => $section, 'id' => $int()], true, ['student']],
        'update_intro' => ['แก้คำแนะนำตัว', ['headline' => $str('ประโยคสั้น'), 'about' => $str('เกี่ยวกับฉัน')], true, ['student']],
        'list_openings' => ['ดูประกาศรับสมัครงาน/ฝึกงาน', [], false, ['student']],
        'apply_opening' => ['สมัครตามประกาศด้วยแฟ้มผลงาน (สถานประกอบการจะเห็นแฟ้มและข้อมูลติดต่อ)', ['opening_id' => $int(), 'message' => $str()], true, ['student']],
        'list_scholarships' => ['ดูทุนการศึกษาและสถานะใบสมัครของฉัน (การสมัครทุนต้องทำที่เมนูทุนการศึกษาเอง)', [], false, ['student']],

        'search_students' => ['ค้นหานักศึกษาที่เปิดให้ค้นหา', ['keyword' => $str('ชื่อ สาขา หรือทักษะ'), 'level' => $str('ปวช. ปวส. หรือ ปริญญาตรี')], false, ['company', 'admin']],
        'get_student_portfolio' => ['อ่านแฟ้มผลงานของนักศึกษา (ไม่มีข้อมูลติดต่อและครอบครัว)', ['user_id' => $int()], false, ['company', 'committee', 'admin']],
        'list_applicants' => ['ดูผู้สมัครของประกาศของฉัน', [], false, ['company']],
        'create_opening' => ['ลงประกาศรับสมัคร', ['title' => $str(), 'kind' => ['type' => 'string', 'enum' => ['ฝึกงาน', 'ฝึกอาชีพ (ทวิภาคี)', 'งานประจำ', 'งานพาร์ตไทม์']], 'detail' => $str(), 'location' => $str(), 'seats' => $int()], true, ['company']],
        'set_application_status' => ['เปลี่ยนสถานะใบสมัคร', ['application_id' => $int(), 'status' => ['type' => 'string', 'enum' => ['reviewing', 'interview', 'accepted', 'rejected']]], true, ['company']],

        'list_scholarship_applications' => ['ดูใบสมัครทุนและคะแนนเฉลี่ย', [], false, ['committee', 'admin']],
        'score_application' => ['บันทึกคะแนนใบสมัครทุนของฉัน 0-100', ['application_id' => $int(), 'score' => $int(), 'comment' => $str()], true, ['committee', 'admin']],

        'get_system_stats' => ['สถิติจำนวนผู้ใช้และข้อมูลในระบบ', [], false, ['admin']],
        'list_pending_users' => ['บัญชีที่รออนุมัติ', [], false, ['admin']],
        'set_user_status' => ['อนุมัติ/เปิดใช้ (active) หรือระงับ (disabled) บัญชี', ['user_id' => $int(), 'status' => ['type' => 'string', 'enum' => ['active', 'disabled']]], true, ['admin']],
    ];
}

function ai_tools_for(string $role): array
{
    $out = [];
    foreach (ai_tool_defs() as $name => [$desc, $props, , $roles]) {
        if (!in_array($role, $roles, true)) continue;
        $required = array_values(array_diff(array_keys($props), ['message', 'comment', 'detail', 'location', 'seats', 'keyword', 'level', 'headline', 'about']));
        $out[] = ['type' => 'function', 'function' => ['name' => $name, 'description' => $desc,
            'parameters' => ['type' => 'object', 'properties' => (object)$props, 'required' => $required]]];
    }
    return $out;
}

/** ข้อความอธิบายให้ผู้ใช้ตรวจก่อนกดยืนยัน */
function ai_describe(string $name, array $a): string
{
    $desc = ai_tool_defs()[$name][0];
    if (isset($a['section'], sections()[$a['section']])) {
        $desc .= ' หมวด ' . sections()[$a['section']]['label'];
        if (isset($a['id'])) {
            $i = row("SELECT * FROM `{$a['section']}` WHERE id=? AND user_id=?", [(int)$a['id'], current_user()['id']]);
            $desc .= ' : ' . ($i['title'] ?? $i['position'] ?? $i['institution'] ?? $i['name'] ?? '#' . (int)$a['id']);
        }
    }
    $labels = isset($a['section']) ? (sections()[$a['section']]['fields'] ?? []) : [];
    $lines = [];
    foreach (($a['data'] ?? []) + array_diff_key($a, ['data' => 1, 'section' => 1, 'id' => 1]) as $k => $v) {
        $v = is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE);
        if ($k === 'user_id') $v .= ' (' . (val('SELECT display_name FROM users WHERE id=?', [(int)$v]) ?? 'ไม่พบ') . ')';
        if ($k === 'opening_id') $v .= ' (' . (val('SELECT title FROM openings WHERE id=?', [(int)$v]) ?? 'ไม่พบ') . ')';
        if ($k === 'application_id') {
            $t = current_user()['role'] === 'company' ? 'applications' : 'scholarship_applications';
            $v .= ' (' . (val("SELECT p.name_th FROM $t a JOIN profiles p ON p.user_id=a.user_id WHERE a.id=?", [(int)$v]) ?? 'ไม่พบ') . ')';
        }
        $lines[] = ($labels[$k][0] ?? $k) . ': ' . $v;
    }
    return $desc . ($lines ? "\n" . implode("\n", $lines) : '');
}

/** ทำงานจริง ตรวจสิทธิ์ซ้ำทุกครั้ง */
function ai_run_tool(string $name, array $a, array $u): array
{
    $def = ai_tool_defs()[$name] ?? null;
    if (!$def || !in_array($u['role'], $def[3], true)) return ['error' => 'ไม่มีสิทธิ์ใช้คำสั่งนี้'];
    require_once APP_DIR . '/pages/company.php';
    require_once APP_DIR . '/pages/committee.php';
    require_once APP_DIR . '/pages/admin.php';
    $uid = (int)$u['id'];
    $s = fn(string $k, int $max = 3000) => isset($a[$k]) && is_scalar($a[$k]) ? mb_substr(trim((string)$a[$k]), 0, $max) : '';
    $i = fn(string $k) => (int)($a[$k] ?? 0);
    $portfolio = function (int $id) {
        $p = row('SELECT user_id,name_th,level,major,college,gpa,study_status,seeking,headline,about FROM profiles WHERE user_id=?', [$id]);
        foreach (array_keys(sections()) as $k) {
            $p[$k] = array_map(fn($r) => array_diff_key($r, array_flip(['user_id', 'attachment', 'verified_by', 'created_at'])), section_items($k, $id));
        }
        return $p;
    };
    try {
        switch ($name) {
            case 'get_my_portfolio':
                ensure_profile($uid, $u['display_name'], $u['username']);
                return $portfolio($uid);
            case 'add_item':
            case 'update_item':
                $k = $s('section', 30);
                if (!isset(sections()[$k])) return ['error' => 'ไม่รู้จักหมวด'];
                [$data, $errors] = section_validate($k, is_array($a['data'] ?? null) ? $a['data'] : [], $name === 'update_item');
                if ($errors || !$data) return ['error' => implode(', ', $errors) ?: 'ไม่มีข้อมูลที่จะบันทึก'];
                if ($name === 'update_item' && $i('id') < 1) return ['error' => 'ต้องระบุ id'];
                return ['ok' => true, 'id' => section_save($k, $uid, $data, $name === 'update_item' ? $i('id') : 0)];
            case 'delete_item':
                if (!isset(sections()[$s('section', 30)])) return ['error' => 'ไม่รู้จักหมวด'];
                section_delete($s('section', 30), $uid, $i('id'));
                return ['ok' => true];
            case 'update_intro':
                ensure_profile($uid, $u['display_name'], $u['username']);
                $d = array_filter(['headline' => $s('headline', 200), 'about' => $s('about')], fn($v) => $v !== '');
                if ($d) update('profiles', $d, 'user_id=?', [$uid]);
                return ['ok' => (bool)$d];
            case 'list_openings':
                return ['openings' => rows('SELECT o.id,o.title,o.kind,o.detail,o.location,o.close_date,u.org_name, a.status my_status FROM openings o JOIN users u ON u.id=o.company_id
                    LEFT JOIN applications a ON a.opening_id=o.id AND a.user_id=? WHERE o.is_open=1 AND (o.close_date IS NULL OR o.close_date>=CURDATE()) ORDER BY o.id DESC LIMIT 30', [$uid])];
            case 'apply_opening':
                apply_opening($uid, $i('opening_id'), $s('message', 2000));
                return ['ok' => true];
            case 'list_scholarships':
                return ['scholarships' => rows('SELECT s.id,s.title,s.sponsor,s.amount,s.criteria,s.close_date,s.is_open,a.status my_status FROM scholarships s
                    LEFT JOIN scholarship_applications a ON a.scholarship_id=s.id AND a.user_id=? ORDER BY s.id DESC LIMIT 30', [$uid])];
            case 'search_students':
                return ['students' => array_map(fn($p) => array_intersect_key($p, array_flip(['user_id', 'name_th', 'level', 'major', 'college', 'headline', 'seeking'])),
                    array_slice(search_students($s('keyword', 60), '', $s('level', 20), $u['role'] === 'admin'), 0, 25))];
            case 'get_student_portfolio':
                $p = row('SELECT * FROM profiles WHERE user_id=?', [$i('user_id')]);
                if (!$p || !portfolio_access($u, $p)['view']) return ['error' => 'ไม่มีสิทธิ์ดูแฟ้มนี้'];
                audit('view_portfolio', ROLES[$u['role']] . ' (ผ่านผู้ช่วย AI)', $i('user_id'));
                return $portfolio($i('user_id'));
            case 'list_applicants':
                return ['applications' => rows("SELECT a.id application_id,a.user_id,a.status,a.message,o.title,p.name_th,p.level,p.major FROM applications a
                    JOIN openings o ON o.id=a.opening_id JOIN profiles p ON p.user_id=a.user_id WHERE o.company_id=? AND a.status<>'withdrawn' ORDER BY a.id DESC LIMIT 50", [$uid])];
            case 'create_opening':
                if ($s('title') === '' || !in_array($s('kind'), OPENING_KINDS, true)) return ['error' => 'ต้องมีชื่อตำแหน่งและประเภทที่ถูกต้อง'];
                return ['ok' => true, 'id' => insert('openings', ['company_id' => $uid, 'kind' => $s('kind'), 'title' => $s('title', 250), 'detail' => $s('detail'),
                    'location' => $s('location', 250), 'seats' => $i('seats') > 0 ? min($i('seats'), 1000) : null])];
            case 'set_application_status':
                return ['ok' => set_application_status($uid, $i('application_id'), $s('status', 20))];
            case 'list_scholarship_applications':
                return ['applications' => rows("SELECT a.id application_id,a.user_id,a.status,a.reason,s.title,p.name_th,p.level,p.major,
                    (SELECT ROUND(AVG(score),1) FROM scholarship_reviews r WHERE r.application_id=a.id) avg_score FROM scholarship_applications a
                    JOIN scholarships s ON s.id=a.scholarship_id JOIN profiles p ON p.user_id=a.user_id WHERE a.status<>'withdrawn' ORDER BY a.id DESC LIMIT 50")];
            case 'score_application':
                save_review($i('application_id'), $uid, $i('score'), $s('comment', 1000));
                return ['ok' => true];
            case 'get_system_stats':
                return ['users' => rows('SELECT role,status,COUNT(*) n FROM users GROUP BY role,status'),
                    'openings' => (int)val('SELECT COUNT(*) FROM openings'), 'scholarship_applications' => (int)val('SELECT COUNT(*) FROM scholarship_applications')];
            case 'list_pending_users':
                return ['users' => rows("SELECT id user_id,username,display_name,role,org_name,created_at FROM users WHERE status='pending' ORDER BY id LIMIT 50")];
            case 'set_user_status':
                return set_user_status($i('user_id'), $s('status', 10)) ? ['ok' => true] : ['error' => 'เปลี่ยนสถานะไม่ได้'];
        }
    } catch (PDOException $ex) {
        error_log((string)$ex);
        return ['error' => 'บันทึกข้อมูลไม่สำเร็จ'];
    } catch (RuntimeException $ex) {
        return ['error' => $ex->getMessage()];
    }
    return ['error' => 'ไม่รู้จักคำสั่ง'];
}
