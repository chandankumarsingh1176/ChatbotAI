<?php
declare(strict_types=1);

final class Util
{
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Absolute path (from the web root) of an application URL, honouring APP_BASE_PATH for sub-folder installs. */
    public static function url(string $path = ''): string
    {
        $base = rtrim((string) Env::get('APP_BASE_PATH', ''), '/');
        return $base . '/' . ltrim($path, '/');
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . (preg_match('~^https?://~i', $path) ? $path : self::url($path)));
        exit;
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' && Env::bool('TRUST_PROXY'));
    }

    /** Client IP. Proxy headers are honoured only when TRUST_PROXY=1 (set it behind Cloudflare / a load balancer). */
    public static function clientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (Env::bool('TRUST_PROXY')) {
            $header = (string) Env::get('TRUST_PROXY_HEADER', 'HTTP_X_FORWARDED_FOR');
            if (!empty($_SERVER[$header])) {
                $first = trim(explode(',', (string) $_SERVER[$header])[0]);
                if (filter_var($first, FILTER_VALIDATE_IP)) {
                    $ip = $first;
                }
            }
        }
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    public static function userAgent(): string
    {
        return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    }

    /** Lower-case, strip punctuation, collapse whitespace: the form used for every text comparison. */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = (string) preg_replace('/[^\p{L}\p{M}\p{N}\s]/u', '', $text); // \p{M} keeps vowel signs / virama of Indic scripts
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    public static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function slug(string $text): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $text), '-'));
        return $slug === '' ? 'business' : substr($slug, 0, 60);
    }

    /** @param array<string,mixed> $payload */
    public static function json(array $payload, int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function log(string $message, string $file = 'app.log'): void
    {
        $dir = defined('LOGS_DIR') ? LOGS_DIR : sys_get_temp_dir() . '/';
        @file_put_contents($dir . $file, date('c') . ' | ' . $message . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /** @return array<string,mixed>|null */
    public static function jsonDecode(?string $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }
        $data = json_decode($json, true);
        return is_array($data) ? $data : null;
    }

    public static function formatDate(?string $value, string $format = 'd M Y, H:i'): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $time = strtotime($value);
        return $time === false ? '—' : date($format, $time);
    }

    public static function truncate(string $text, int $max = 80): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
}
