<?php
declare(strict_types=1);

/** Applies app/migrations/*.sql in order, once each. */
final class Migrator
{
    public static function pending(): array
    {
        self::ensureTable();
        $done = Db::pdo()->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob(APP_ROOT . '/migrations/*.sql') ?: [];
        sort($files);
        return array_values(array_filter($files, fn($f) => !in_array(basename($f), $done, true)));
    }

    /** @return string[] names of the migrations applied */
    public static function run(): array
    {
        $applied = [];
        foreach (self::pending() as $file) {
            $sql = file_get_contents($file);
            foreach (self::split($sql) as $statement) {
                Db::pdo()->exec($statement);
            }
            Db::run('INSERT INTO schema_migrations (version) VALUES (?)', [basename($file)]);
            $applied[] = basename($file);
        }
        return $applied;
    }

    private static function ensureTable(): void
    {
        Db::pdo()->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(190) PRIMARY KEY,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    private static function split(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        return array_values(array_filter(array_map('trim', explode(';', $sql))));
    }
}
