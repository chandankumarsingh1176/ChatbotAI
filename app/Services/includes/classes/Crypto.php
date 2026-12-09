<?php
declare(strict_types=1);

/** AES-256-GCM helper for secrets stored in the database (API keys, data-source credentials). */
final class Crypto
{
    private static function key(): string
    {
        $appKey = (string) Env::get('APP_KEY', '');
        if (strlen($appKey) < 16) {
            throw new RuntimeException('APP_KEY is missing or too short (min. 16 characters). Set it in .env before storing secrets.');
        }
        return hash('sha256', $appKey, true);
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed.');
        }
        return 'v1:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $blob): ?string
    {
        if (!str_starts_with($blob, 'v1:')) {
            return null;
        }
        $raw = base64_decode(substr($blob, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }

    /** One-way hash of an IP so visitors can be counted without comparing raw addresses. */
    public static function hashIp(string $ip): string
    {
        return hash_hmac('sha256', $ip, (string) Env::get('APP_KEY', 'bot-ai'));
    }
}
