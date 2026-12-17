<?php
declare(strict_types=1);

/* ปุ่มอัปเดตระบบจาก git: fetch + reset --hard ไม่รับข้อความคำสั่งจากผู้ใช้ */
final class SelfUpdate
{
    private string $root = ROOT_DIR;

    private static function run(array $argv, int $timeout, string $cwd, array $env = []): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'upd');
        $proc = @proc_open($argv, [0 => ['pipe', 'r'], 1 => ['file', $tmp, 'w'], 2 => ['redirect', 1]],
            $pipes, $cwd, array_merge(getenv(), $env));
        if (!is_resource($proc)) {
            @unlink($tmp);
            return ['code' => -1, 'out' => 'start failed', 'timeout' => false];
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + $timeout;
        $exit = -1;
        $timedOut = false;
        while (true) {
            $st = proc_get_status($proc);
            if (!$st['running']) { $exit = (int)$st['exitcode']; break; }
            if (microtime(true) > $deadline) { $timedOut = true; proc_terminate($proc); break; }
            usleep(50000);
        }
        proc_close($proc);
        $out = (string)file_get_contents($tmp);
        @unlink($tmp);
        return ['code' => $timedOut ? -1 : $exit, 'out' => trim($out), 'timeout' => $timedOut];
    }

    private function git(array $args, int $timeout = 30): array
    {
        return self::run(
            [(string)config('GIT_BIN', 'git'), '-c', 'safe.directory=' . str_replace('\\', '/', $this->root), '-c', 'core.quotepath=off', ...$args],
            $timeout, $this->root,
            ['GIT_TERMINAL_PROMPT' => '0', 'HOME' => getenv('HOME') ?: STORAGE_DIR . '/logs', 'LC_ALL' => 'C']
        );
    }

    /** เหตุผลที่ใช้ปุ่มไม่ได้ หรือ null ถ้าพร้อม */
    public function unavailable(): ?string
    {
        if (config('SELF_UPDATE', true) === false) return 'ปิดฟีเจอร์ไว้ใน config.php (SELF_UPDATE => false)';
        if (!is_dir($this->root . '/.git')) return 'ระบบไม่ได้ติดตั้งด้วย git clone (ไม่พบโฟลเดอร์ .git)';
        if (!function_exists('proc_open')) return 'proc_open ถูกปิดใน php.ini (disable_functions)';
        if ($this->git(['--version'], 10)['code'] !== 0) return 'ไม่พบคำสั่ง git ใน PATH ของเว็บเซิร์ฟเวอร์ (ตั้ง GIT_BIN ใน config.php ได้ เช่น C:/Program Files/Git/cmd/git.exe)';
        return null;
    }

    /** ตรวจเจ้าของไฟล์ (เฉพาะ Linux/macOS) */
    public function permissionProblem(): ?string
    {
        if (!function_exists('posix_geteuid')) return null;
        $uid = posix_geteuid();
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            fn($f) => !in_array($f->getFilename(), ['uploads', 'logs', 'node_modules'], true)
        ), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $f) {
            if (@fileowner($f->getPathname()) !== $uid) {
                $user = posix_getpwuid($uid)['name'] ?? 'www-data';
                return "บัญชีเว็บ ($user) ไม่ได้เป็นเจ้าของ " . substr($f->getPathname(), strlen($this->root) + 1)
                    . " — รัน: sudo chown -R $user:$user " . escapeshellarg($this->root);
            }
        }
        return null;
    }

    private function upstream(): string
    {
        $r = $this->git(['rev-parse', '--abbrev-ref', '--symbolic-full-name', '@{u}']);
        return $r['code'] === 0 && preg_match('~^[\w./-]+$~', $r['out']) ? $r['out'] : 'origin/main';
    }

    /** ข้อมูลรุ่นปัจจุบัน ไม่ใช้เครือข่าย */
    public function status(): array
    {
        $head = $this->git(['log', '-1', '--format=%h  %s  (%cd)', '--date=format:%d/%m/%Y %H:%M']);
        $branch = $this->git(['symbolic-ref', '--short', 'HEAD']);
        $dirty = $this->git(['status', '--porcelain', '--untracked-files=no']);
        return [
            'head' => $head['code'] === 0 ? $head['out'] : 'ยังไม่มี commit',
            'branch' => $branch['out'],
            'upstream' => $this->upstream(),
            'dirty' => $dirty['code'] === 0 && $dirty['out'] !== '' ? explode("\n", $dirty['out']) : [],
        ];
    }

    private function fetch(): array
    {
        for ($i = 0; ; $i++) {
            $r = $this->git(['fetch', '--prune', 'origin'], 90);
            if ($r['code'] === 0 || $i >= 2 || !str_contains($r['out'], 'Could not resolve host')) return $r;
            sleep(2);
        }
    }

    private function explain(array $r): string
    {
        $o = $r['out'];
        if ($r['timeout']) return 'หมดเวลารอ git ตรวจสอบเครือข่ายขาออก';
        if (str_contains($o, 'Could not resolve host')) return 'แปลงชื่อเซิร์ฟเวอร์ remote ไม่ได้ (DNS)';
        if (str_contains($o, 'could not read Username') || str_contains($o, 'Permission denied (publickey)') || str_contains($o, 'Repository not found')) {
            return 'ไม่มีสิทธิ์อ่าน repo — ถ้าเป็น repo ส่วนตัว ให้ตั้ง deploy key หรือ token แบบอ่านอย่างเดียว';
        }
        if (str_contains($o, 'Permission denied') || str_contains($o, 'index.lock')) return 'สิทธิ์ไฟล์ไม่พอ หรือมี git อีกโปรเซสทำงานอยู่ (.git/index.lock)';
        return 'git ทำงานไม่สำเร็จ';
    }

    /** @return array{ok:bool,message:string,output:string} */
    public function check(): array
    {
        if ($p = $this->unavailable() ?? $this->permissionProblem()) return ['ok' => false, 'message' => $p, 'output' => ''];
        $f = $this->fetch();
        if ($f['code'] !== 0) return ['ok' => false, 'message' => $this->explain($f), 'output' => $f['out']];
        $up = $this->upstream();
        if ($this->git(['rev-parse', '--verify', '-q', $up])['code'] !== 0) {
            return ['ok' => false, 'message' => "ยังไม่มี branch $up บน remote (ต้อง push โค้ดขึ้น repo ก่อน)", 'output' => $f['out']];
        }
        $hasHead = $this->git(['rev-parse', '--verify', '-q', 'HEAD'])['code'] === 0;
        $log = $this->git(['log', '--format=%h  %s', '-n', '50', $hasHead ? "HEAD..$up" : $up]);
        $msg = $log['out'] === '' ? 'ระบบเป็นรุ่นล่าสุดแล้ว' : 'มีรุ่นใหม่ ' . count(explode("\n", $log['out'])) . ' รายการ';
        return ['ok' => true, 'message' => $msg, 'output' => $log['out']];
    }

    /** @return array{ok:bool,message:string,output:string} */
    public function update(): array
    {
        $check = $this->check();
        if (!$check['ok']) return $check;
        $r = $this->git(['reset', '--hard', $this->upstream()], 90);
        if ($r['code'] !== 0) return ['ok' => false, 'message' => $this->explain($r), 'output' => $r['out']];
        if (function_exists('opcache_reset')) @opcache_reset();
        clearstatcache();
        return ['ok' => true, 'message' => 'อัปเดตโค้ดสำเร็จ', 'output' => $r['out']];
    }
}
