<?php
declare(strict_types=1);

require APP_DIR . '/layout.php';
require APP_DIR . '/ai.php';
require APP_DIR . '/portfolio.php';

function dispatch(string $p): void
{
    $any = array_keys(ROLES);
    // route => [ไฟล์ใน pages, ฟังก์ชัน, บทบาทที่อนุญาต (null = ไม่ต้องเข้าสู่ระบบ)]
    $routes = [
        'home' => ['auth', 'page_home', null], 'login' => ['auth', 'page_login', null], 'register' => ['auth', 'page_register', null],
        'impersonate' => ['auth', 'page_impersonate', ['admin']], 'unimpersonate' => ['auth', 'page_unimpersonate', $any],
        'logout' => ['auth', 'page_logout', null], 'password' => ['auth', 'page_password', $any],
        'view' => ['view', 'page_view', null], 'file' => ['view', 'page_file', null], 'portfolio' => ['view', 'page_portfolio', $any],
        'profile' => ['student', 'page_profile', ['student']], 'section' => ['student', 'page_section', ['student']],
        'family' => ['student', 'page_family', ['student']], 'share' => ['student', 'page_share', ['student']],
        'print' => ['student', 'page_print', ['student']], 'jobs' => ['student', 'page_jobs', ['student']],
        'scholarships' => ['student', 'page_scholarships', ['student']],
        'students' => ['company', 'page_students', ['company', 'admin']], 'openings' => ['company', 'page_openings', ['company']],
        'applicants' => ['company', 'page_applicants', ['company']],
        'reviews' => ['committee', 'page_reviews', ['committee', 'admin']],
        'manage_scholarships' => ['committee', 'page_manage_scholarships', ['committee', 'admin']],
        'users' => ['admin', 'page_users', ['admin']], 'settings' => ['admin', 'page_settings', ['admin']],
        'oa_settings' => ['oa', 'page_oa_settings', ['admin']],
        'export' => ['admin', 'page_export', ['admin']], 'audit' => ['admin', 'page_audit', ['admin']],
        'verify' => ['admin', 'page_verify', ['admin']],
        'migrations' => ['system', 'page_migrations', ['admin']], 'update' => ['system', 'page_update', ['admin']],
        'ai_settings' => ['ai', 'page_ai_settings', ['admin']],
        'ai_chat' => ['ai', 'page_ai_chat', $any], 'ai_confirm' => ['ai', 'page_ai_confirm', $any],
    ];
    try {
        if (!isset($routes[$p])) abort(404);
        [$file, $fn, $roles] = $routes[$p];
        if ($roles !== null) require_role(...$roles);
        if (!in_array($p, ['password', 'logout', 'view', 'file'], true) && empty($_SESSION['sso']) && !impersonator() && (current_user()['must_change_password'] ?? 0)) {
            flash('กรุณาเปลี่ยนรหัสผ่านเริ่มต้นก่อนใช้งาน', 'warn');
            redirect(url('password'));
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$_POST && ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && !str_starts_with($p, 'ai_')) abort(413, 'ข้อมูลหรือไฟล์ที่ส่งมีขนาดใหญ่เกินไป');
            csrf_check();
            // ทุกการส่งข้อมูลระหว่างสวมสิทธิ์ต้องย้อนหาผู้ดูแลที่ทำได้
            if (impersonator() && !in_array($p, ['unimpersonate', 'logout'], true)) audit('impersonate_action', trim($p . ' ' . input('action', 40)));
        }
        require APP_DIR . "/pages/$file.php";
        $fn();
    } catch (Throwable $ex) {
        error_log((string)$ex);
        if (str_starts_with($p, 'ai_') && $p !== 'ai_settings') {
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'เกิดข้อผิดพลาดภายในระบบ'], JSON_UNESCAPED_UNICODE);
            return;
        }
        while (ob_get_level()) ob_end_clean();
        $needsMigration = $ex instanceof PDOException && in_array($ex->getCode(), ['42S02', '42S22'], true);
        abort(500, $needsMigration ? 'โครงสร้างฐานข้อมูลยังไม่เป็นรุ่นล่าสุด ให้ผู้ดูแลเปิดเมนู Migrations' : 'ระบบขัดข้อง กรุณาลองใหม่ (ดูรายละเอียดที่ storage/logs/php.log)');
    }
}
