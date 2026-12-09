<?php
declare(strict_types=1);

/**
 * Per-business settings (tenant_settings) and platform settings (site_settings).
 * Keys ending in "_enc" hold secrets encrypted with Crypto and are never returned by all().
 */
final class Settings
{
    /** Defaults for every key the application reads. Anything not listed here is not a setting. */
    public const DEFAULTS = [
        'site_name'              => 'My Business',
        'support_email'          => '',
        'widget_title'           => '',
        'widget_greeting'        => 'Hello! How can I help you today?',
        'brand_color'            => '#2b63b7',
        'lead_form'              => '',
        'timezone'               => 'UTC',
        'office_hours_start'     => '09:00',
        'office_hours_end'       => '18:00',
        'bot_safe_mode'          => '0',
        'enable_faq_suggestions' => '1',
        'menu_on_leaf'           => '1',
        'faq_match_threshold'    => '60',
        'max_message_length'     => '500',
        'rate_limit_per_minute'  => '30',
        'geo_lookup'             => '0',
        'ai_provider'            => 'auto',
        'ai_openai_model'        => 'gpt-4o-mini',
        'ai_gemini_model'        => 'gemini-2.0-flash',
        'ai_system_prompt'       => '',
        'ai_use_platform_keys'   => '1',
    ];

    /** @var array<int,array<string,string>> */
    private static array $cache = [];

    /** @return array<string,string> */
    public static function all(int $tenantId): array
    {
        if (!isset(self::$cache[$tenantId])) {
            $rows = Db::all('SELECT `name`, `value` FROM `tenant_settings` WHERE `tenant_id` = ?', [$tenantId]);
            $values = self::DEFAULTS;
            foreach ($rows as $row) {
                if (str_ends_with((string) $row['name'], '_enc')) {
                    continue;
                }
                $values[(string) $row['name']] = (string) ($row['value'] ?? '');
            }
            self::$cache[$tenantId] = $values;
        }
        return self::$cache[$tenantId];
    }

    public static function get(int $tenantId, string $key, ?string $default = null): string
    {
        $all = self::all($tenantId);
        return $all[$key] ?? ($default ?? '');
    }

    public static function flag(int $tenantId, string $key): bool
    {
        return self::get($tenantId, $key) === '1';
    }

    public static function set(int $tenantId, string $key, string $value): void
    {
        Db::exec(
            'INSERT INTO `tenant_settings` (`tenant_id`, `name`, `value`) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            [$tenantId, $key, $value]
        );
        unset(self::$cache[$tenantId]);
    }

    /** @param array<string,string> $values */
    public static function setMany(int $tenantId, array $values): void
    {
        foreach ($values as $key => $value) {
            self::set($tenantId, $key, $value);
        }
    }

    public static function setSecret(int $tenantId, string $key, string $plain): void
    {
        self::set($tenantId, $key . '_enc', $plain === '' ? '' : Crypto::encrypt($plain));
    }

    public static function secret(int $tenantId, string $key): ?string
    {
        $blob = Db::val('SELECT `value` FROM `tenant_settings` WHERE `tenant_id` = ? AND `name` = ?', [$tenantId, $key . '_enc']);
        if (!is_string($blob) || $blob === '') {
            return null;
        }
        return Crypto::decrypt($blob);
    }

    public static function hasSecret(int $tenantId, string $key): bool
    {
        $blob = Db::val('SELECT `value` FROM `tenant_settings` WHERE `tenant_id` = ? AND `name` = ?', [$tenantId, $key . '_enc']);
        return is_string($blob) && $blob !== '';
    }

    public static function platform(string $key, string $default = ''): string
    {
        $value = Db::val('SELECT `value` FROM `site_settings` WHERE `name` = ?', [$key]);
        return $value === null ? $default : (string) $value;
    }

    public static function setPlatform(string $key, string $value): void
    {
        Db::exec(
            'INSERT INTO `site_settings` (`name`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            [$key, $value]
        );
    }
}
