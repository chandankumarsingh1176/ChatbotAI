<?php

declare(strict_types=1);

/**
 * Minimal .env reader. Values live in a private array (no putenv(), which many shared hosts disable).
 * Lookup order for the file: <app>/../.bot-ai.env (outside the web root, preferred) then <app>/.env.
 */
final class Env
{
    /** @var array<string,string> */
    private static array $vars = [];

    public static function load(string $appRoot): void
    {
        foreach ([dirname($appRoot) . '/.bot-ai.env', $appRoot . '/.env'] as $file) {
            if (is_file($file) && is_readable($file)) {
                self::parse($file);
                return;
            }
        }
    }

    private static function parse(string $file): void
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            $len = strlen($value);
            if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
                $value = substr($value, 1, -1);
            }
            if ($key !== '') {
                self::$vars[$key] = $value;
            }
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$vars)) {
            return self::$vars[$key];
        }

        // Laravel के env() फ़ंक्शन से वैल्यू लें
        if (function_exists('env')) {
            $laravelValue = env($key);
            if ($laravelValue !== null) {
                return (string) $laravelValue;
            }
        }

        $value = getenv($key);
        return $value === false ? $default : (string) $value;
    }


    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key);
        if ($value === null || $value === '') {
            return $default;
        }
        return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
    }
}
