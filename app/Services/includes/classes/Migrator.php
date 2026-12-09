<?php
declare(strict_types=1);

/**
 * Applies database/migrations/NNN_name.sql files in order and records them in schema_migrations.
 *
 * Existing installation (tables present, no schema_migrations yet): 001_baseline is recorded as applied without
 * running it, then 002+ upgrade the live database in place - this is the "migrate the existing database" path.
 * Fresh installation: everything runs from 001.
 */
final class Migrator
{
    /** MySQL/MariaDB error numbers that mean "this change is already there" and may be skipped on a re-run. */
    private const SKIPPABLE = [1050, 1060, 1061, 1068, 1091, 1826];

    public static function dir(): string
    {
        return APP_ROOT . '/database/migrations';
    }

    public static function ensureTable(): void
    {
        Db::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS `schema_migrations` (
               `version` varchar(100) NOT NULL,
               `checksum` char(64) NOT NULL,
               `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
               PRIMARY KEY (`version`)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /** @return array<int,string> versions (file names without .sql) sorted */
    public static function available(): array
    {
        $versions = [];
        foreach (glob(self::dir() . '/*.sql') ?: [] as $file) {
            $versions[] = basename($file, '.sql');
        }
        sort($versions);
        return $versions;
    }

    /** @return array<string,string> version => applied_at */
    public static function applied(): array
    {
        self::ensureTable();
        $out = [];
        foreach (Db::all('SELECT `version`, `applied_at` FROM `schema_migrations` ORDER BY `version`') as $row) {
            $out[(string) $row['version']] = (string) $row['applied_at'];
        }
        return $out;
    }

    /** @return array<int,string> */
    public static function pending(): array
    {
        $applied = self::applied();
        return array_values(array_filter(self::available(), static fn (string $v): bool => !isset($applied[$v])));
    }

    /**
     * Runs every pending migration.
     * @return array<int,string> log lines
     */
    public static function run(): array
    {
        self::ensureTable();
        $log = [];
        $applied = self::applied();

        if ($applied === [] && Db::tableExists('faq') && in_array('001_baseline', self::available(), true)) {
            self::record('001_baseline', self::checksum('001_baseline'));
            $log[] = 'Existing database detected: 001_baseline recorded as applied (not executed).';
        }

        foreach (self::pending() as $version) {
            $sql = (string) file_get_contents(self::dir() . '/' . $version . '.sql');
            $count = 0;
            foreach (self::splitStatements($sql) as $statement) {
                try {
                    Db::pdo()->exec($statement);
                    $count++;
                } catch (PDOException $e) {
                    $errno = (int) ($e->errorInfo[1] ?? 0);
                    if (in_array($errno, self::SKIPPABLE, true)) {
                        $log[] = "  skipped (already present, error $errno): " . Util::truncate(preg_replace('/\s+/', ' ', $statement) ?? '', 90);
                        continue;
                    }
                    throw new RuntimeException(
                        "Migration $version failed: " . $e->getMessage() . ' -- in statement: ' . Util::truncate(preg_replace('/\s+/', ' ', $statement) ?? '', 160),
                        0,
                        $e
                    );
                }
            }
            self::record($version, self::checksum($version));
            $log[] = "Applied $version ($count statements).";
        }

        if ($log === []) {
            $log[] = 'Database is up to date.';
        }
        return $log;
    }

    private static function record(string $version, string $checksum): void
    {
        Db::exec('INSERT IGNORE INTO `schema_migrations` (`version`, `checksum`) VALUES (?, ?)', [$version, $checksum]);
    }

    private static function checksum(string $version): string
    {
        return hash_file('sha256', self::dir() . '/' . $version . '.sql') ?: str_repeat('0', 64);
    }

    /**
     * Splits SQL text into single statements on ';' while respecting quotes, backticks and comments.
     * @return array<int,string>
     */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $len = strlen($sql);
        $quote = null;

        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            if ($quote !== null) {
                $buffer .= $c;
                if ($c === '\\' && $quote !== '`' && $next !== '') {
                    $buffer .= $next;
                    $i++;
                } elseif ($c === $quote) {
                    if ($next === $quote) {
                        $buffer .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
                $buffer .= $c;
            } elseif ($c === '#' || ($c === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2])))) {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                $buffer .= "\n";
            } elseif ($c === '/' && $next === '*' && ($i + 2 >= $len || $sql[$i + 2] !== '!')) {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $len : $end + 1;
            } elseif ($c === ';') {
                if (trim($buffer) !== '') {
                    $statements[] = trim($buffer);
                }
                $buffer = '';
            } else {
                $buffer .= $c;
            }
        }
        if (trim($buffer) !== '') {
            $statements[] = trim($buffer);
        }
        return $statements;
    }
}
