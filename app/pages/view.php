<?php
declare(strict_types=1);

/** หน้าสาธารณะจาก QR-Code */
function page_view(): void
{
    $t = (string)($_GET['t'] ?? '');
    $p = preg_match('/^[a-f0-9]{32}$/', $t)
        ? row("SELECT p.* FROM profiles p JOIN users u ON u.id=p.user_id WHERE p.share_token=? AND p.share_enabled=1 AND u.status='active'", [$t]) : null;
    if (!$p) abort(404, 'ไม่พบแฟ้มผลงาน หรือเจ้าของปิดการเผยแพร่แล้ว');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    $key = 'seen_' . $p['user_id'];
    if (empty($_SESSION[$key]) && (current_user()['id'] ?? 0) != $p['user_id']) {
        audit('view_portfolio', 'ผ่านลิงก์/QR', (int)$p['user_id']);
        $_SESSION[$key] = true;
    }
    page($p['name_th'], function () use ($p) {
        echo '<div class="toolbar no-print"><button class="btn" data-print>' . icon('printer') . ' พิมพ์</button></div>';
        render_portfolio($p, ['contact' => (bool)$p['show_contact'], 'files' => false]);
    });
}

/** ผู้ใช้ที่เข้าสู่ระบบดูแฟ้มตามสิทธิ์ */
function page_portfolio(): void
{
    $u = current_user();
    $id = (int)($_GET['id'] ?? $u['id']);
    $p = row('SELECT * FROM profiles WHERE user_id=?', [$id]);
    $a = $p ? portfolio_access($u, $p) : null;
    if (!$a || !$a['view']) abort(403, 'ไม่มีสิทธิ์ดูแฟ้มนี้ หรือเจ้าของยังไม่เปิดเผย');
    if ((int)$u['id'] !== $id) audit('view_portfolio', ROLES[$u['role']] . ' ' . ($u['org_name'] ?: $u['display_name']), $id);
    header('Cache-Control: no-store');
    $canShare = $u['role'] === 'admin' || (int)$u['id'] === $id;
    $preview = $canShare && isset($_GET['preview']);
    page($p['name_th'], function () use ($p, $a, $u, $id, $canShare, $preview) { ?>
      <div class="toolbar no-print">
        <?php if ($preview): ?><a class="btn" href="<?= url('portfolio', ['id' => $id]) ?>">← กลับ</a>
        <?php elseif ($canShare): ?><a class="btn primary" href="<?= url('portfolio', ['id' => $id, 'preview' => 1]) ?>"><?= icon('eye') ?> ดู e-Portfolio</a><?php endif; ?>
        <?php if ($canShare) share_button($p); ?>
        <button class="btn" data-print><?= icon('printer') ?> พิมพ์</button>
        <?php if ($preview): ?><span class="muted">แสดงเหมือนที่ผู้ได้รับลิงก์เห็น</span><?php endif; ?>
      </div>
      <?php if ($preview) {
            render_portfolio($p, ['contact' => (bool)$p['show_contact'], 'files' => false, 'qr' => $p['share_enabled'] ? base_url() . url('view', ['t' => $p['share_token']]) : '']);
            return;
        }
        render_portfolio($p, ['contact' => $a['contact'], 'files' => $a['files'], 'admin' => $u['role'] === 'admin']);
        if ($a['family'] && (int)$u['id'] !== (int)$p['user_id']) {
            echo '<div class="no-print">';
            render_family((int)$p['user_id']);
            echo '</div>';
        }
    });
}

/** ส่งไฟล์อัปโหลดตามสิทธิ์ */
function page_file(): void
{
    $f = (string)($_GET['f'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $f, $m)) abort(404);
    $u = current_user();
    $allowed = false;
    $p = row('SELECT * FROM profiles WHERE photo=?', [$f]);
    if ($p) {
        $allowed = ($p['share_enabled'] && hash_equals($p['share_token'], (string)($_GET['t'] ?? ''))) || portfolio_access($u, $p)['view'];
    } elseif ($u) {
        foreach (array_keys(sections()) as $k) {
            $uid = val("SELECT user_id FROM `$k` WHERE attachment=?", [$f]);
            if ($uid) {
                $owner = row('SELECT * FROM profiles WHERE user_id=?', [$uid]);
                $allowed = $owner && portfolio_access($u, $owner)['files'];
                break;
            }
        }
    }
    $path = STORAGE_DIR . '/uploads/' . $f;
    if (!$allowed || !is_file($path)) abort(404);
    header('Content-Type: ' . array_search($m[1], UPLOAD_TYPES, true));
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: inline; filename="' . $f . '"');
    header('Cache-Control: private, max-age=600');
    readfile($path);
    exit;
}
