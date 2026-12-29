<?php
declare(strict_types=1);

/* ---------- ชิ้นส่วนหน้าจอที่ใช้ร่วมกัน: หัวหน้าเพจ ปุ่มเปิดฟอร์ม และตารางข้อมูล ---------- */

/** หัวเรื่องของหน้า พร้อมปุ่มด้านขวา */
function page_head(string $title, ?callable $actions = null): void
{ ?>
  <div class="page-head"><h1><?= e($title) ?></h1><?php if ($actions): ?><div class="row wrap"><?php $actions(); ?></div><?php endif; ?></div>
<?php }

/** ปุ่มที่เปิดฟอร์มใน modal() ที่มี id ตรงกัน */
function modal_button(string $id, string $label, string $icon = '', string $class = 'btn'): void
{
    echo '<button type="button" class="' . e($class) . '" data-open="' . e($id) . '">' . ($icon !== '' ? icon($icon) . ' ' : '') . e($label) . '</button>';
}

function modal(string $id, string $title, callable $body, bool $open = false): void
{ ?>
  <dialog class="modal" id="<?= e($id) ?>" aria-label="<?= e($title) ?>" <?= $open ? 'data-autoopen' : '' ?>>
    <div class="modal-head"><h2><?= e($title) ?></h2><button type="button" class="icon-btn" data-close aria-label="ปิด"><?= icon('close') ?></button></div>
    <div class="modal-body"><?php $body(); ?></div>
  </dialog>
<?php }

/** ปุ่มให้ผู้ดูแลสวมสิทธิ์ผู้ใช้ */
function impersonate_button(int $id, string $name, string $class = 'btn tiny'): void
{ ?>
  <form method="post" action="<?= url('impersonate') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="<?= e($class) ?>" data-confirm="<?= e("สวมสิทธิ์เป็น $name? ทุกการกระทำจะมีผลกับบัญชีนี้จริง") ?>">สวมสิทธิ์</button></form>
<?php }

/** URL ของหน้าเดิมพร้อมตัวกรองและเลขหน้าที่ใช้อยู่ ใช้ redirect หลังบันทึก */
function list_url(string $page): string
{
    return url($page, array_diff_key(array_filter($_GET, 'is_string'), ['p' => 1, 'edit' => 1]));
}

const DT_SIZES = [10, 25, 50, 100];

/**
 * โหลดข้อมูลหนึ่งหน้าตามตัวกรองใน $_GET (ค้นหา กรอง เรียง และแบ่งหน้าที่ฐานข้อมูล)
 * SQL ทุกส่วนใน $o ต้องมาจากโค้ดเท่านั้น ค่าจากผู้ใช้ส่งผ่าน ? เสมอ
 *   page, keep           route และพารามิเตอร์ที่ต้องคงไว้
 *   select, from, from_params, where, params, order
 *   search               คอลัมน์ที่ค้นหา หรือเงื่อนไขที่มี ? หนึ่งตัว
 *   filters              [ชื่อ => [ป้ายเมื่อไม่กรอง, [ค่า => ข้อความ], เงื่อนไขที่มี ? หรือ [ค่า => เงื่อนไข]]]
 *   sort                 [คีย์ => คอลัมน์]
 *   placeholder, empty, per
 */
function dt_load(array $o): array
{
    $get = static fn(string $k): string => is_string($_GET[$k] ?? null) ? mb_substr(trim($_GET[$k]), 0, 200) : '';
    $o += ['keep' => [], 'from_params' => [], 'where' => [], 'params' => [], 'search' => [], 'filters' => [], 'sort' => [], 'placeholder' => 'ค้นหา', 'empty' => 'ยังไม่มีรายการ', 'per' => 25];
    $where = $o['where'];
    $params = $o['params'];
    $state = [];
    $q = $o['search'] ? $get('q') : '';
    if ($q !== '') {
        $state['q'] = $q;
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $or = [];
        foreach ($o['search'] as $c) {
            $or[] = str_contains($c, '?') ? $c : "$c LIKE ?";
            $params[] = $like;
        }
        $where[] = '(' . implode(' OR ', $or) . ')';
    }
    foreach ($o['filters'] as $name => [, $options, $sql]) {
        $v = $get($name);
        if ($v === '' || !isset($options[$v])) continue;
        $state[$name] = $v;
        if (is_array($sql)) $where[] = $sql[$v];
        else {
            $where[] = $sql;
            $params[] = $v;
        }
    }
    $filtered = (bool)$state;
    $order = $o['order'];
    if (isset($o['sort'][$get('sort')])) {
        $state['sort'] = $get('sort');
        $state['dir'] = $get('dir') === 'desc' ? 'desc' : 'asc';
        $order = $o['sort'][$state['sort']] . ' ' . $state['dir'] . ', ' . $order;
    }
    $per = (int)$get('per');
    if (in_array($per, DT_SIZES, true) && $per !== $o['per']) $state['per'] = $per;
    else $per = $o['per'];

    $tail = " FROM {$o['from']}" . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
    $params = [...$o['from_params'], ...$params];
    $total = (int)val("SELECT COUNT(*)$tail", $params);
    $pages = max(1, (int)ceil($total / $per));
    $pg = min(max(1, (int)$get('pg')), $pages);
    $rows = $total ? rows("SELECT {$o['select']}$tail ORDER BY $order LIMIT $per OFFSET " . ($pg - 1) * $per, $params) : [];
    return $o + ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'pg' => $pg, 'size' => $per, 'state' => $state, 'filtered' => $filtered];
}

function dt_url(array $d, array $over = []): string
{
    return url($d['page'], array_filter($over + $d['state'] + $d['keep'], fn($v) => $v !== null));
}

/**
 * แสดงตัวกรอง ตาราง และเลขหน้า
 * @param array $cols [[หัวคอลัมน์, คีย์เรียงหรือ '', class], ...]
 * @param callable $row รับหนึ่งแถว พิมพ์ <td> ให้ครบทุกคอลัมน์
 */
function dt_table(array $d, array $cols, callable $row): void
{
    $s = $d['state']; ?>
  <div class="card dt" data-dt>
    <?php if ($d['search'] || $d['filters']): ?>
      <form class="dt-tools" role="search"><input type="hidden" name="p" value="<?= e($d['page']) ?>">
        <?php foreach ($d['keep'] + array_intersect_key($s, ['sort' => 1, 'dir' => 1, 'per' => 1]) as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
        <?php if ($d['search']): ?><input type="search" name="q" value="<?= e($s['q'] ?? '') ?>" placeholder="<?= e($d['placeholder']) ?>" aria-label="<?= e($d['placeholder']) ?>"><?php endif; ?>
        <?php foreach ($d['filters'] as $name => [$all, $options]): ?>
          <select name="<?= e($name) ?>" aria-label="<?= e($all) ?>"><option value=""><?= e($all) ?></option><?php foreach ($options as $v => $l): ?><option value="<?= e($v) ?>" <?= ($s[$name] ?? null) === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <?php endforeach; ?>
        <button class="btn">กรอง</button><a class="btn ghost" href="<?= e(url($d['page'], $d['keep'])) ?>">ล้าง</a>
      </form>
    <?php endif; ?>
    <div data-dt-results aria-live="polite">
      <div class="scroll"><table class="table"><thead><tr>
        <?php foreach ($cols as $c):
            [$label, $key, $cls] = $c + [1 => '', 2 => ''];
            $on = $key !== '' && ($s['sort'] ?? '') === $key;
            $asc = $on && $s['dir'] === 'asc'; ?>
          <th class="<?= e($cls) ?>" <?= $on ? 'aria-sort="' . ($asc ? 'ascending' : 'descending') . '"' : '' ?>><?php if ($key !== ''): ?><a class="dt-sort <?= $on ? 'on' : '' ?>" href="<?= e(dt_url($d, ['sort' => $key, 'dir' => $asc ? 'desc' : 'asc'])) ?>"><?= e($label) ?> <span aria-hidden="true"><?= $on ? ($asc ? '▲' : '▼') : '↕' ?></span></a><?php else: echo e($label); endif; ?></th>
        <?php endforeach; ?></tr></thead><tbody>
        <?php foreach ($d['rows'] as $r): ?><tr><?php $row($r); ?></tr><?php endforeach; ?>
        <?php if (!$d['rows']): ?><tr><td colspan="<?= count($cols) ?>" class="center muted dt-empty"><?= e($d['filtered'] ? 'ไม่พบรายการที่ตรงกับตัวกรอง' : $d['empty']) ?></td></tr><?php endif; ?>
      </tbody></table></div>
      <?php if ($d['total']) dt_footer($d); ?>
    </div>
  </div>
<?php }

function dt_footer(array $d): void
{
    $from = ($d['pg'] - 1) * $d['size'] + 1;
    $link = function (int $n, string $label, bool $disabled = false, string $aria = '') use ($d) {
        $on = !$disabled && $aria === '' && $n === $d['pg'];
        if ($disabled) echo '<span class="btn small off" aria-hidden="true">' . $label . '</span>';
        else echo '<a class="btn small ' . ($on ? 'primary' : '') . '" ' . ($on ? 'aria-current="page"' : '') . ($aria ? ' aria-label="' . $aria . '"' : '') . ' href="' . e(dt_url($d, ['pg' => $n])) . '">' . $label . '</a>';
    }; ?>
  <div class="dt-foot">
    <span class="muted">แสดง <?= number_format($from) ?>–<?= number_format(min($from + $d['size'] - 1, $d['total'])) ?> จาก <?= number_format($d['total']) ?> รายการ</span>
    <label class="dt-size">หน้าละ <select data-dt-size><?php foreach (DT_SIZES as $n): ?><option value="<?= e(dt_url($d, ['per' => $n])) ?>" <?= $n === $d['size'] ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
    <?php if ($d['pages'] > 1): ?><nav class="dt-pages" aria-label="เลขหน้า"><?php
        $link($d['pg'] - 1, '‹', $d['pg'] === 1, 'หน้าก่อน');
        $last = 0;
        for ($n = 1; $n <= $d['pages']; $n++) {
            if ($n !== 1 && $n !== $d['pages'] && abs($n - $d['pg']) > 1) continue;
            if ($n - $last > 1) echo '<span class="muted">…</span>';
            $link($n, (string)$n);
            $last = $n;
        }
        $link($d['pg'] + 1, '›', $d['pg'] === $d['pages'], 'หน้าถัดไป'); ?></nav><?php endif; ?>
  </div>
<?php }
