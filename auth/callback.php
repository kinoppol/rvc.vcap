<?php
declare(strict_types=1);

// redirect_uri ที่ลงทะเบียนกับ RVC-ONE ห้ามย้ายหรือเปลี่ยนชื่อไฟล์
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_DIR . '/routes.php';
require APP_DIR . '/pages/auth.php';

function sso_fail(int $code, string $msg): never
{
    http_response_code($code);
    render_layout('เข้าสู่ระบบไม่สำเร็จ', '<div class="card empty"><h1>เข้าสู่ระบบไม่สำเร็จ</h1><p>' . e($msg) . '</p>'
        . '<div class="row center"><a class="btn primary" href="auth/login.php">ลองใหม่ผ่าน RVC-ONE</a><a class="btn" href="' . url('login') . '">กลับหน้าเข้าสู่ระบบ</a></div></div>', ['base' => '../']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (($_GET['error'] ?? '') === 'access_denied') flash('คุณยกเลิกการเข้าสู่ระบบผ่าน RVC-ONE', 'warn');
    redirect('../' . url('login'));
}

try {
    if (!oa_state_valid(input('state', 200))) sso_fail(400, 'คำขอเข้าสู่ระบบหมดอายุหรือไม่ตรงกับเบราว์เซอร์นี้ กรุณาลองใหม่');
    unset($_SESSION['oa_states'][input('state', 200)]);
    $remote = oa_verify_token(input('token_id', 100), input('token_key', 100));

    db()->beginTransaction();
    $saved = oa_upsert_user($remote);
    db()->commit();
    if (!$saved['id']) sso_fail(403, 'ยังไม่มีบัญชีของคุณใน VCAP กรุณาแจ้งผู้ดูแลให้ซิงค์รายชื่อผู้ใช้');
    $u = row('SELECT * FROM users WHERE id=?', [$saved['id']]);
    if ($u['status'] !== 'active') sso_fail(403, $u['status'] === 'pending' ? 'บัญชีนี้รอผู้ดูแลอนุมัติ' : 'บัญชีนี้ถูกระงับการใช้งาน');
    start_user_session($u, true);
    redirect('../' . url());
} catch (OaException $ex) {
    error_log("SSO: {$ex->error} (HTTP {$ex->status})"); // ไม่บันทึกโทเคน
    $down = in_array($ex->error, ['network', 'bad_response', 'invalid_client', 'not_configured'], true) || $ex->status >= 500;
    sso_fail(401, $down ? 'ตรวจสอบกับ RVC-ONE ไม่ได้ในขณะนี้ กรุณาลองใหม่ภายหลัง' : 'สิทธิ์เข้าสู่ระบบหมดอายุหรือไม่ถูกต้อง กรุณาลองใหม่');
} catch (Throwable $ex) {
    if (db()->inTransaction()) db()->rollBack();
    error_log(get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . basename($ex->getFile()) . ':' . $ex->getLine());
    sso_fail(500, 'ระบบขัดข้อง กรุณาลองใหม่ หรือแจ้งผู้ดูแลระบบ');
}
