<?php
/**
 * Database backup & restore without mysqldump (not available on most shared hosts).
 *
 * The dump is portable between hosts:
 *  - views are written WITHOUT a DEFINER and with SQL SECURITY INVOKER, so a
 *    restore on another server/user never fails with "definer does not exist";
 *  - generated columns (bill stage, totals, pending amounts) are skipped in
 *    INSERTs because the database recalculates them.
 * Files: storage/backups/tcf-erp_YYYYmmdd_His.sql.gz (plain .sql if zlib is missing)
 */
declare(strict_types=1);

class Backup
{
    public static function dir(): string { return dirname(__DIR__, 2) . '/storage/backups'; }

    public static function create(PDO $pdo, string $label = 'manual'): string
    {
        @set_time_limit(300);
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) throw new RuntimeException('Cannot create storage/backups.');
        $gz = function_exists('gzopen');
        $name = 'tcf-erp_' . date('Ymd_His') . '_' . preg_replace('/[^a-z0-9]/', '', strtolower($label)) . '.sql' . ($gz ? '.gz' : '');
        $path = $dir . '/' . $name;
        $fh = $gz ? gzopen($path, 'wb6') : fopen($path, 'wb');
        if (!$fh) throw new RuntimeException('Cannot write the backup file.');
        $w = function (string $s) use ($fh, $gz) { $gz ? gzwrite($fh, $s) : fwrite($fh, $s); };

        $db = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        $w("-- TCF Cost & Accounts Control — database backup\n-- Database: $db  Created: " . date('Y-m-d H:i:s') . "  Label: $label\n");
        $w("-- Restore: Settings → Backups → Restore, or phpMyAdmin → Import this file into an EMPTY database.\n");
        $w("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

        $objs = $pdo->query("SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_ASSOC);
        $tables = array_column(array_filter($objs, fn($o) => $o['TABLE_TYPE'] === 'BASE TABLE'), 'TABLE_NAME');
        $views = array_column(array_filter($objs, fn($o) => $o['TABLE_TYPE'] === 'VIEW'), 'TABLE_NAME');

        foreach ($views as $v) $w("DROP VIEW IF EXISTS `$v`;\n");
        foreach ($tables as $t) {
            $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
            $w("\nDROP TABLE IF EXISTS `$t`;\n" . $create . ";\n");
            $cols = $pdo->query("SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t) . " ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
            $real = array_column(array_filter($cols, fn($c) => stripos((string)$c['EXTRA'], 'GENERATED') === false && !in_array(strtoupper((string)$c['EXTRA']), ['PERSISTENT', 'VIRTUAL', 'STORED'], true)), 'COLUMN_NAME');
            if (!$real) continue;
            $colList = '`' . implode('`,`', $real) . '`';
            $st = $pdo->query("SELECT $colList FROM `$t`", PDO::FETCH_NUM);
            $batch = [];
            while ($r = $st->fetch()) {
                $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
                if (count($batch) >= 200) { $w("INSERT INTO `$t` ($colList) VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; }
            }
            if ($batch) $w("INSERT INTO `$t` ($colList) VALUES\n" . implode(",\n", $batch) . ";\n");
        }
        // views in dependency order, portable (no DEFINER)
        $defs = [];
        foreach ($views as $v) {
            $sql = $pdo->query("SHOW CREATE VIEW `$v`")->fetch(PDO::FETCH_NUM)[1];
            $sql = preg_replace('/\sDEFINER=(`[^`]*`(@`[^`]*`)?|\S+)/i', '', $sql);
            $sql = preg_replace('/\sSQL SECURITY (DEFINER|INVOKER)/i', '', $sql);
            $sql = preg_replace('/^CREATE\s+(ALGORITHM=\w+\s+)?VIEW/i', 'CREATE $1SQL SECURITY INVOKER VIEW', $sql);
            $defs[$v] = $sql;
        }
        $done = [];
        while (count($done) < count($defs)) {
            $progress = false;
            foreach ($defs as $v => $sql) {
                if (isset($done[$v])) continue;
                $deps = array_filter(array_keys($defs), fn($o) => $o !== $v && !isset($done[$o]) && stripos($sql, "`$o`") !== false);
                if ($deps) continue;
                $w("\n" . $sql . ";\n");
                $done[$v] = true; $progress = true;
            }
            if (!$progress) { foreach ($defs as $v => $sql) if (!isset($done[$v])) { $w("\n$sql;\n"); $done[$v] = true; } }
        }
        $w("\nSET FOREIGN_KEY_CHECKS = 1;\n-- end of backup\n");
        $gz ? gzclose($fh) : fclose($fh);
        @chmod($path, 0640);
        return $name;
    }

    /** [['name','size','time'], ...] newest first */
    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/tcf-erp_*.sql*') ?: [] as $f) $out[] = ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)];
        usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
        return $out;
    }

    /** Keep only the newest $keep automatic backups (manual ones are kept). */
    public static function prune(int $keep): int
    {
        $auto = array_values(array_filter(self::list(), fn($b) => strpos($b['name'], '_auto.') !== false));
        $n = 0;
        foreach (array_slice($auto, max(1, $keep)) as $b) { if (@unlink(self::dir() . '/' . $b['name'])) $n++; }
        return $n;
    }

    public static function path(string $name): ?string
    {
        if (!preg_match('/^tcf-erp_[0-9_]+_[a-z0-9]+\.sql(\.gz)?$/', $name)) return null;
        $p = self::dir() . '/' . $name;
        return is_file($p) ? $p : null;
    }

    /** Restore a backup file into the current database (a safety backup is taken first by the caller). */
    public static function restore(PDO $pdo, string $path): int
    {
        @set_time_limit(600);
        $gz = substr($path, -3) === '.gz';
        $fh = $gz ? gzopen($path, 'rb') : fopen($path, 'rb');
        if (!$fh) throw new RuntimeException('Cannot open the backup file.');
        $buf = ''; $n = 0;
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        while (!($gz ? gzeof($fh) : feof($fh))) {
            $line = $gz ? gzgets($fh) : fgets($fh);
            if ($line === false) break;
            if ($buf === '' && (strncmp(ltrim($line), '--', 2) === 0 || trim($line) === '')) continue;
            $buf .= $line;
            if (substr(rtrim($line), -1) === ';') {
                $pdo->exec($buf);
                $buf = ''; $n++;
            }
        }
        if (trim($buf) !== '') { $pdo->exec($buf); $n++; }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $gz ? gzclose($fh) : fclose($fh);
        return $n;
    }
}
