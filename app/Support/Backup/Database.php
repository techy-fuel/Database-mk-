<?php

namespace App\Support\Backup;

use Generator;
use Illuminate\Support\Facades\DB;
use PDO;

/** Copies the database without mysqldump, which shared hosting may not allow PHP to start. Works on MySQL and MariaDB. */
final class Database
{
    /** Only the structure of these is kept: a restored copy must not contain open sign-ins. */
    private const WITHOUT_ROWS = ['sessions', 'cache', 'cache_locks'];

    private const STATEMENT = 500_000;

    /** @return list<string> */
    public static function tables(): array
    {
        return DB::connection()->getPdo()->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
    }

    /** One SQL statement at a time, all from the same moment. @return Generator<array{string, string}> */
    public static function dump(): Generator
    {
        $pdo = DB::connection()->getPdo();
        $zone = $pdo->query('SELECT @@SESSION.time_zone')->fetchColumn();
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        try {
            foreach (self::tables() as $table) {
                yield ['Q', $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1]];
                if (! in_array($table, self::WITHOUT_ROWS)) {
                    yield from self::rows($pdo, $table);
                }
            }
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            $pdo->exec('COMMIT');
            $pdo->exec('SET time_zone = '.$pdo->quote($zone));
        }
    }

    /** @return Generator<array{string, string}> */
    private static function rows(PDO $pdo, string $table): Generator
    {
        // Calculated columns are filled by the database itself.
        $columns = array_column(array_filter($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC), fn ($c) => ! str_contains(strtoupper($c['Extra']), ' GENERATED')), 'Field');
        $names = '`'.implode('`, `', $columns).'`';
        $start = "INSERT INTO `$table` ($names) VALUES ";
        $sql = '';
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $rows = $pdo->query("SELECT $names FROM `$table`");
        while ($row = $rows->fetch(PDO::FETCH_NUM)) {
            $values = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) ? (string) $v : $pdo->quote((string) $v)), $row)).')';
            if ($sql !== '' && strlen($sql) + strlen($values) > self::STATEMENT) {
                yield ['Q', $sql];
                $sql = '';
            }
            $sql .= ($sql === '' ? $start : ',').$values;
        }
        $rows->closeCursor();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        if ($sql !== '') {
            yield ['Q', $sql];
        }
    }

    /** @param callable(callable(string): void): void $work */
    public static function load(callable $work): void
    {
        $pdo = DB::connection()->getPdo();
        $before = $pdo->query('SELECT @@SESSION.sql_mode, @@SESSION.time_zone')->fetch(PDO::FETCH_NUM);
        $pdo->exec("SET time_zone = '+00:00', sql_mode = 'NO_AUTO_VALUE_ON_ZERO', foreign_key_checks = 0, unique_checks = 0");
        $work(fn (string $sql) => $pdo->exec($sql));
        $pdo->exec('SET foreign_key_checks = 1, unique_checks = 1, sql_mode = '.$pdo->quote($before[0]).', time_zone = '.$pdo->quote($before[1]));
        // Without fresh statistics the first pages may take minutes instead of milliseconds.
        foreach (self::tables() as $table) {
            $pdo->query("ANALYZE TABLE `$table`")->fetchAll();
        }
    }
}
