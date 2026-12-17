<?php
declare(strict_types=1);

final class Migrator
{
    public function __construct(private PDO $pdo, private string $dir = ROOT_DIR . '/migrations')
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(190) PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    /** @return array<string,?string> version => เวลาที่รัน (null = ยังไม่รัน) */
    public function status(): array
    {
        $done = $this->pdo->query('SELECT version, applied_at FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
        $out = [];
        foreach (glob($this->dir . '/*.sql') ?: [] as $f) {
            $v = basename($f, '.sql');
            $out[$v] = $done[$v] ?? null;
        }
        ksort($out);
        return $out;
    }

    public function pending(): array
    {
        return array_keys(array_filter($this->status(), fn($at) => $at === null));
    }

    /** @return string[] รายการที่รันสำเร็จ */
    public function run(): array
    {
        $ran = [];
        foreach ($this->pending() as $v) {
            foreach ($this->statements((string)file_get_contents("{$this->dir}/$v.sql")) as $i => $sql) {
                try {
                    $this->pdo->exec($sql);
                } catch (PDOException $ex) {
                    throw new RuntimeException("$v คำสั่งที่ " . ($i + 1) . ': ' . $ex->getMessage(), 0, $ex);
                }
            }
            $this->pdo->prepare('INSERT INTO schema_migrations(version) VALUES(?)')->execute([$v]);
            $ran[] = $v;
        }
        return $ran;
    }

    /** แยกคำสั่งด้วย ; ที่ท้ายบรรทัด */
    private function statements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        return array_values(array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', $sql))));
    }
}
