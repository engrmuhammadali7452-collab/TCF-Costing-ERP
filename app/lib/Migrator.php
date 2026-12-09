<?php
/**
 * Database migrations.
 * Every file in database/migrations/NNN_name.sql is applied once, in order,
 * and recorded in `schema_migrations`. Used by the installer, by the
 * "Database updates" button in Settings, and after uploading a new version.
 *
 * MySQL commits DDL immediately, so a failed file cannot be rolled back.
 * To make re-running safe, "already exists" errors are treated as done.
 */
declare(strict_types=1);

class Migrator
{
    /** MySQL/MariaDB error numbers meaning "this change is already there". */
    const ALREADY_DONE = [1050 /* table exists */, 1060 /* duplicate column */, 1061 /* duplicate key */, 1062 /* duplicate entry */, 1826 /* duplicate FK */];

    public static function dir(): string { return dirname(__DIR__, 2) . '/database/migrations'; }

    /** [version => path] sorted */
    public static function files(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/*.sql') ?: [] as $f) {
            if (preg_match('/^(\d{3,})_[a-z0-9_]+\.sql$/i', basename($f), $m)) $out[$m[1]] = $f;
        }
        ksort($out, SORT_STRING);
        return $out;
    }

    public static function ensureTable(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(20) PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function applied(PDO $pdo): array
    {
        self::ensureTable($pdo);
        return array_column($pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_ASSOC), 'version');
    }

    public static function pending(PDO $pdo): array
    {
        $done = array_flip(self::applied($pdo));
        return array_diff_key(self::files(), $done);
    }

    /** Split a .sql file into statements (comments removed; ; at end of line ends a statement). */
    public static function statements(string $sql): array
    {
        $sql = str_replace("\r\n", "\n", $sql);
        $sql = preg_replace('/^\s*--[^\n]*$/m', '', $sql);          // whole-line comments
        $sql = preg_replace('/\s--\s[^\n]*$/m', '', $sql);           // trailing comments ( -- text)
        return array_values(array_filter(array_map('trim', preg_split('/;\s*\n|;\s*$/', $sql)), fn($s) => $s !== ''));
    }

    /**
     * Apply all pending migrations. Returns a log: [[version, name, status, message], ...]
     * Throws on the first real error (after logging it).
     */
    public static function run(PDO $pdo): array
    {
        $log = [];
        foreach (self::pending($pdo) as $ver => $file) {
            $name = basename($file, '.sql');
            $n = 0;
            foreach (self::statements((string)file_get_contents($file)) as $st) {
                try {
                    $pdo->exec($st);
                    $n++;
                } catch (PDOException $e) {
                    $code = (int)($e->errorInfo[1] ?? 0);
                    if (in_array($code, self::ALREADY_DONE, true)) continue;
                    $log[] = [$ver, $name, 'failed', $e->getMessage() . ' — in: ' . substr(preg_replace('/\s+/', ' ', $st), 0, 160)];
                    throw new RuntimeException("Migration $name failed: " . $e->getMessage());
                }
            }
            $pdo->prepare('INSERT INTO schema_migrations (version, name) VALUES (?, ?)')->execute([$ver, $name]);
            $log[] = [$ver, $name, 'applied', "$n statements"];
        }
        return $log;
    }

    public static function currentVersion(PDO $pdo): string
    {
        $a = self::applied($pdo);
        sort($a, SORT_STRING);
        return $a ? end($a) : '000';
    }
}
