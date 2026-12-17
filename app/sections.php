<?php
declare(strict_types=1);

/* นิยามหมวดข้อมูลใน e-Portfolio ใช้ร่วมกันทั้งฟอร์ม หน้าแสดงผล การส่งออก และผู้ช่วย AI */
const SKILL_RATINGS = ['พอใช้', 'ปานกลาง', 'ดี', 'ดีมาก', 'ดีเยี่ยม'];

function sections(): array
{
    static $s = null;
    return $s ??= [
        'educations' => ['label' => 'ประวัติการศึกษา', 'icon' => 'graduation', 'order' => 'COALESCE(end_year,9999) DESC, id DESC', 'fields' => [
            'level' => ['ระดับการศึกษา', 'select', ['มัธยมศึกษาตอนต้น', 'มัธยมศึกษาตอนปลาย', 'ปวช.', 'ปวส.', 'ปริญญาตรี', 'อื่น ๆ'], true],
            'institution' => ['สถานศึกษา', 'text', null, true],
            'major' => ['สาขาวิชา / แผนการเรียน', 'text'],
            'start_year' => ['ปีที่เข้าศึกษา (พ.ศ.)', 'year'],
            'end_year' => ['ปีที่จบ (พ.ศ.)', 'year'],
            'gpa' => ['เกรดเฉลี่ย', 'gpa'],
        ]],
        'experiences' => ['label' => 'ประสบการณ์ฝึกงานและการทำงาน', 'icon' => 'briefcase', 'order' => 'COALESCE(end_date,\'9999-12-31\') DESC, start_date DESC', 'fields' => [
            'kind' => ['ประเภท', 'select', ['ฝึกงาน', 'ฝึกอาชีพ (ทวิภาคี)', 'ทำงานประจำ', 'ทำงานพาร์ตไทม์', 'จิตอาสา / กิจกรรม'], true],
            'position' => ['ตำแหน่ง / หน้าที่', 'text', null, true],
            'organization' => ['สถานประกอบการ / หน่วยงาน', 'text', null, true],
            'start_date' => ['วันเริ่ม', 'date'],
            'end_date' => ['วันสิ้นสุด (เว้นว่าง = ปัจจุบัน)', 'date'],
            'description' => ['ลักษณะงานที่ทำ', 'textarea'],
        ]],
        'trainings' => ['label' => 'ประวัติการฝึกอบรม', 'icon' => 'book', 'order' => 'completed_date DESC, id DESC', 'fields' => [
            'title' => ['หลักสูตร', 'text', null, true],
            'provider' => ['หน่วยงานที่จัด', 'text'],
            'hours' => ['จำนวนชั่วโมง', 'number'],
            'completed_date' => ['วันที่สำเร็จ', 'date'],
        ]],
        'certificates' => ['label' => 'คุณวุฒิวิชาชีพและเกียรติบัตร', 'icon' => 'certificate', 'order' => 'issued_date DESC, id DESC', 'fields' => [
            'title' => ['ชื่อคุณวุฒิ / ใบรับรอง / รางวัล', 'text', null, true],
            'issuer' => ['ออกโดย', 'text'],
            'level' => ['ระดับ / อันดับ', 'text'],
            'issued_date' => ['วันที่ได้รับ', 'date'],
            'expires_date' => ['วันหมดอายุ', 'date'],
        ]],
        'works' => ['label' => 'ผลงาน', 'icon' => 'code', 'order' => 'year DESC, id DESC', 'fields' => [
            'title' => ['ชื่อผลงาน', 'text', null, true],
            'kind' => ['ประเภท', 'select', ['โครงงาน / สิ่งประดิษฐ์', 'วิจัย', 'งานออกแบบ', 'ซอฟต์แวร์', 'การแข่งขันทักษะ', 'อื่น ๆ']],
            'year' => ['ปี (พ.ศ.)', 'year'],
            'description' => ['รายละเอียด', 'textarea'],
            'link' => ['ลิงก์ผลงาน (https://)', 'url'],
        ]],
        'skills' => ['label' => 'ทักษะ', 'icon' => 'zap', 'order' => 'category, id', 'fields' => [
            'category' => ['หมวดทักษะ', 'select', ['ทักษะตามสายอาชีพ', 'ทักษะเสริม', 'ทักษะดิจิทัล'], true],
            'name' => ['ชื่อทักษะ', 'text', null, true],
            'rating' => ['ระดับ', 'select', SKILL_RATINGS, true],
        ]],
        'languages' => ['label' => 'ทักษะด้านภาษา', 'icon' => 'globe', 'order' => 'id', 'fields' => [
            'name' => ['ภาษา', 'text', null, true],
            'listening' => ['ฟัง', 'select', SKILL_RATINGS],
            'speaking' => ['พูด', 'select', SKILL_RATINGS],
            'reading' => ['อ่าน', 'select', SKILL_RATINGS],
            'writing' => ['เขียน', 'select', SKILL_RATINGS],
        ]],
    ];
}

/** ตรวจและแปลงค่าตามชนิดช่อง คืน [data, errors] */
function section_validate(string $key, array $in, bool $partial = false): array
{
    $data = [];
    $errors = [];
    foreach (sections()[$key]['fields'] as $name => $f) {
        [$label, $type] = $f;
        $required = $f[3] ?? false;
        if ($partial && !array_key_exists($name, $in)) continue;
        $v = isset($in[$name]) && is_scalar($in[$name]) ? trim((string)$in[$name]) : '';
        if ($v === '') {
            if ($required) $errors[] = "กรุณากรอก$label";
            $data[$name] = in_array($type, ['date', 'year', 'number', 'gpa', 'textarea'], true) ? null : '';
            continue;
        }
        $ok = match ($type) {
            'date' => (bool)preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]),
            'year' => ctype_digit($v) && $v >= 2480 && $v <= 2700,
            'number' => ctype_digit($v) && $v <= 60000,
            'gpa' => is_numeric($v) && $v >= 0 && $v <= 4,
            'select' => in_array($v, $f[2], true),
            'url' => (bool)preg_match('~^https?://[^\s]+$~i', $v),
            default => true,
        };
        if (!$ok) $errors[] = "ค่าของ$label ไม่ถูกต้อง";
        else $data[$name] = mb_substr($v, 0, $type === 'textarea' ? 4000 : ($type === 'url' ? 500 : ($type === 'select' ? 60 : 200)));
    }
    return [$data, $errors];
}

function section_items(string $key, int $userId): array
{
    return rows("SELECT * FROM `$key` WHERE user_id=? ORDER BY " . sections()[$key]['order'], [$userId]);
}

/** เพิ่ม/แก้รายการของผู้ใช้ การแก้ไขทำให้สถานะ "ตรวจสอบแล้ว" ถูกยกเลิก */
function section_save(string $key, int $userId, array $data, int $id = 0): int
{
    if ($id) {
        if (!val("SELECT id FROM `$key` WHERE id=? AND user_id=?", [$id, $userId])) throw new RuntimeException('ไม่พบรายการ');
        update($key, $data + ['verified_at' => null, 'verified_by' => null], 'id=? AND user_id=?', [$id, $userId]);
        return $id;
    }
    if ((int)val("SELECT COUNT(*) FROM `$key` WHERE user_id=?", [$userId]) >= 100) throw new RuntimeException('เพิ่มได้ไม่เกิน 100 รายการต่อหมวด');
    return insert($key, ['user_id' => $userId] + $data);
}

function section_delete(string $key, int $userId, int $id): void
{
    $item = row("SELECT attachment FROM `$key` WHERE id=? AND user_id=?", [$id, $userId]);
    if (!$item) throw new RuntimeException('ไม่พบรายการ');
    delete_upload($item['attachment']);
    q("DELETE FROM `$key` WHERE id=? AND user_id=?", [$id, $userId]);
}
