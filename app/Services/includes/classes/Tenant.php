<?php
declare(strict_types=1);

/** A tenant is one business sharing the database. Everything a business owns carries its tenants.id. */
final class Tenant
{
    public const STATUS_DISABLED = 0;
    public const STATUS_ACTIVE = 1;

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM `tenants` WHERE `id` = ? AND `deleted_at` IS NULL', [$id]);
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(): array
    {
        return Db::all('SELECT * FROM `tenants` WHERE `deleted_at` IS NULL ORDER BY `name`');
    }

    /** @return array<string,mixed>|null Active tenants only. */
    public static function byKey(string $key): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $key)) {
            return null;
        }
        return Db::one('SELECT * FROM `tenants` WHERE `public_key` = ? AND `status` = 1 AND `deleted_at` IS NULL', [$key]);
    }

    /** @return array<string,mixed>|null */
    public static function byDomain(string $host): ?array
    {
        $host = self::normalizeDomain($host);
        if ($host === '') {
            return null;
        }
        return Db::one(
            'SELECT t.* FROM `tenants` t JOIN `tenant_domains` d ON d.`tenant_id` = t.`id` WHERE d.`domain` = ? AND t.`status` = 1 AND t.`deleted_at` IS NULL',
            [$host]
        );
    }

    /**
     * Which business is the widget talking to?  1) explicit embed key  2) page domain  3) platform default tenant
     * (the last one keeps pre-existing widgets that were embedded without a key working).
     * @return array<string,mixed>|null
     */
    public static function resolveForWidget(?string $key): ?array
    {
        if ($key !== null && $key !== '') {
            return self::byKey($key);
        }
        foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $header) {
            if (!empty($_SERVER[$header])) {
                $host = (string) parse_url((string) $_SERVER[$header], PHP_URL_HOST);
                $tenant = self::byDomain($host);
                if ($tenant !== null) {
                    return $tenant;
                }
            }
        }
        $default = (int) Settings::platform('default_tenant_id', '1');
        $tenant = self::find($default);
        return ($tenant !== null && (int) $tenant['status'] === self::STATUS_ACTIVE) ? $tenant : null;
    }

    public static function normalizeDomain(string $value): string
    {
        $value = strtolower(trim($value));
        if (str_contains($value, '://')) {
            $value = (string) parse_url($value, PHP_URL_HOST);
        }
        $value = preg_replace('~[/:?#].*$~', '', $value) ?? '';
        return preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $value) ? $value : '';
    }

    /** @return array<int,string> */
    public static function domains(int $tenantId): array
    {
        return array_column(Db::all('SELECT `domain` FROM `tenant_domains` WHERE `tenant_id` = ? ORDER BY `domain`', [$tenantId]), 'domain');
    }

    /** @param array<int,string> $domains Replaces the allow-list. Returns the domains that were rejected. */
    public static function setDomains(int $tenantId, array $domains): array
    {
        $clean = [];
        $rejected = [];
        foreach ($domains as $raw) {
            $raw = trim($raw);
            if ($raw === '') {
                continue;
            }
            $domain = self::normalizeDomain($raw);
            if ($domain === '') {
                $rejected[] = $raw;
            } else {
                $clean[$domain] = true;
            }
        }
        Db::exec('DELETE FROM `tenant_domains` WHERE `tenant_id` = ?', [$tenantId]);
        foreach (array_keys($clean) as $domain) {
            try {
                Db::exec('INSERT INTO `tenant_domains` (`tenant_id`, `domain`) VALUES (?, ?)', [$tenantId, $domain]);
            } catch (PDOException) {
                $rejected[] = $domain . ' (already used by another business)';
            }
        }
        return $rejected;
    }

    /** Is a browser Origin allowed to talk to this tenant? An empty allow-list means "any origin". */
    public static function originAllowed(int $tenantId, string $origin): bool
    {
        $domains = self::domains($tenantId);
        if ($domains === []) {
            return true;
        }
        $host = (string) parse_url($origin, PHP_URL_HOST);
        $own = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $own = (string) preg_replace('/:\d+$/', '', $own);
        return $host === $own || in_array(strtolower($host), $domains, true);
    }

    public static function newKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function rotateKey(int $tenantId): string
    {
        $key = self::newKey();
        Db::exec('UPDATE `tenants` SET `public_key` = ? WHERE `id` = ?', [$key, $tenantId]);
        return $key;
    }

    /** Creates a business with working starter content (welcome message, three buttons, fallback and error texts). */
    public static function create(string $name, ?string $slug = null): int
    {
        $base = Util::slug($slug !== null && $slug !== '' ? $slug : $name);
        $slug = $base;
        for ($i = 2; Db::val('SELECT COUNT(*) FROM `tenants` WHERE `slug` = ?', [$slug]); $i++) {
            $slug = substr($base, 0, 55) . '-' . $i;
        }
        $id = Db::insert(
            'INSERT INTO `tenants` (`slug`, `name`, `public_key`, `status`) VALUES (?, ?, ?, 1)',
            [$slug, $name, self::newKey()]
        );
        Settings::setMany($id, [
            'site_name'    => $name,
            'widget_title' => $name . ' Assistant',
            'timezone'     => (string) Env::get('APP_TIMEZONE', 'UTC'),
        ]);
        self::seedStarter($id);
        return $id;
    }

    private static function seedStarter(int $tenantId): void
    {
        $add = static function (string $q, string $a, array $o = []) use ($tenantId): int {
            return Db::insert(
                'INSERT INTO `faq` (`tenant_id`, `user_question`, `bot_response`, `system_key`, `kind`, `parent_id`, `is_suggestion`, `is_welcome`, `sort_order`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$tenantId, $q, $a, $o['key'] ?? null, $o['kind'] ?? 1, $o['parent'] ?? null, $o['sug'] ?? 0, $o['welcome'] ?? 0, $o['sort'] ?? 0]
            );
        };
        $welcome = $add('__welcome__', 'Hi {{name|there}}! Welcome to {{site_name}}. What would you like to know?', ['key' => 'welcome', 'kind' => 2, 'welcome' => 1]);
        $add('Opening hours', 'We are {{office_status}}. Our hours are {{office_hours}}.', ['parent' => $welcome, 'sug' => 1, 'sort' => 1]);
        $add('Contact us', 'You can reach us at {{support_email|our website}}.', ['parent' => $welcome, 'sug' => 1, 'sort' => 2]);
        $add('Talk to a human', 'Sure! Leave your details with us and our team will get back to you shortly.', ['parent' => $welcome, 'sug' => 1, 'sort' => 3]);
        $add('__system__', "Sorry, I don't have that information yet. Please try one of the options below.", ['key' => 'fallback', 'kind' => 3]);
        $add('__system__', 'Something went wrong. Please try again.', ['key' => 'error_general', 'kind' => 3]);
    }
}
