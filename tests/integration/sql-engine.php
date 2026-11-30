<?php

declare(strict_types=1);

// Test-only adapter: evaluates the generated SQL on SQLite after translating
// MySQL's DDL/upsert/string syntax. Named locks are simulated separately.
final class SqlEngine
{
    public PDO $pdo;
    public bool $busy = false;
    public bool $held = false;
    public bool $failAcquire = false;
    public int $acquires = 0;
    public int $releases = 0;
    public bool $failDue = false;

    public function __construct()
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function execute(string $sql): bool
    {
        $this->pdo->exec($this->translate($sql));
        return true;
    }

    /** @return array|false */
    public function fetchAll(string $sql)
    {
        if (false !== strpos($sql, 'GET_LOCK(')) {
            $this->acquires++;
            if ($this->failAcquire) { return [['acquired' => null]]; }
            if ($this->busy) { return [['acquired' => '0']]; }
            $this->held = true;
            return [['acquired' => '1']];
        }
        if (false !== strpos($sql, 'RELEASE_LOCK(')) {
            $this->releases++;
            $held = $this->held;
            $this->held = false;
            return [['released' => $held ? '1' : '0']];
        }
        if ($this->failDue && false !== strpos($sql, 'WHERE next_poll_at')) { return false; }
        return $this->pdo->query($this->translate($sql))->fetchAll(PDO::FETCH_ASSOC);
    }

    private function translate(string $sql): string
    {
        $sql = preg_replace_callback("~'(?:[^'\\\\]|\\\\.)*'~s", static function (array $match): string {
            $value = strtr(substr($match[0], 1, -1), [
                '\\\\' => '\\', "\\'" => "'", '\\"' => '"', '\\0' => "\0",
                '\\n' => "\n", '\\r' => "\r", '\\Z' => "\x1a",
            ]);
            return "'" . str_replace("'", "''", $value) . "'";
        }, $sql);

        if (0 === strpos($sql, 'CREATE')) {
            $sql = str_replace(' UNSIGNED', '', $sql);
            $sql = preg_replace('/,\s*KEY due_peppol_status \(next_poll_at\)/', '', $sql);
            $sql = str_replace(' ENGINE=InnoDB', '', $sql);
        }
        $sql = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT DO UPDATE SET', $sql);
        return preg_replace('/VALUES\(([a-z_]+)\)/', 'excluded.$1', $sql);
    }
}

function pSQL(string $value, bool $html = false): string
{
    return addslashes($value);
}
