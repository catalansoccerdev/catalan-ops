<?php
declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;
    private static ?PDO $legacy = null;

    public static function connect(array $c): PDO
    {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['name']);
        return new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public static function pdo(): PDO
    {
        return self::$pdo ??= self::connect(config('db'));
    }

    public static function legacy(): ?PDO
    {
        if (!config('legacy_db.name')) {
            return null;
        }
        return self::$legacy ??= self::connect(config('legacy_db'));
    }

    /** Run a query and return the statement. */
    public static function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $table,
            implode(',', array_map(fn($c) => "`$c`", $cols)),
            implode(',', array_fill(0, count($cols), '?'))
        );
        self::run($sql, array_values($data));
        $id = (int) self::pdo()->lastInsertId();
        // Once Ops issues CS numbers, a family gets one when a child joins a class (see controllers/csref.php).
        if ($table === 'enrolments' && function_exists('cs_after_enrolment_insert')) {
            cs_after_enrolment_insert($data);
        }
        if ($table === 'families' && empty($data['created_by']) && class_exists('Auth') && Auth::id()) {
            try { self::run('UPDATE families SET created_by = ? WHERE id = ?', [Auth::id(), $id]); } catch (Throwable) {}
        }
        if ($table === 'families' && function_exists('cs_after_family_insert')) {
            cs_after_family_insert($id, $data);
        }
        return $id;
    }
}
