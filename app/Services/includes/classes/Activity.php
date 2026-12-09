<?php
declare(strict_types=1);

/** Audit trail for staff actions (table user_activity_log; ids match the rows of activity_types). */
final class Activity
{
    public const LOGIN = 1;
    public const LOGOUT = 2;
    public const MESSAGE_SENT = 3;
    public const FAQ_VIEWED = 4;
    public const PASSWORD_RESET = 5;
    public const REGISTER_USER = 6;
    public const LOGIN_FAILED = 7;
    public const SETTINGS_UPDATE = 8;
    public const FAQ_CHANGE = 9;
    public const USER_CHANGE = 10;
    public const TENANT_CHANGE = 11;
    public const DATASOURCE_CHANGE = 12;
    public const MIGRATION_RUN = 13;
    public const PASSWORD_CHANGE = 14;

    private const WARNING = [self::LOGIN_FAILED, self::PASSWORD_RESET, self::PASSWORD_CHANGE];

    public static function log(int $action, ?int $userId, ?int $tenantId, ?string $details = null): void
    {
        if ($userId === null) {
            return; // user_activity_log.user_id is NOT NULL; anonymous failures are tracked in login_attempts
        }
        try {
            Db::exec(
                'INSERT INTO `user_activity_log` (`tenant_id`, `user_id`, `action`, `ip_address`, `user_agent`, `details`) VALUES (?, ?, ?, ?, ?, ?)',
                [$tenantId, $userId, $action, Util::clientIp(), Util::userAgent(), $details === null ? null : mb_substr($details, 0, 255)]
            );
        } catch (Throwable $e) {
            Util::log('activity log failed: ' . $e->getMessage());
        }
    }

    /** @return array<int,string> id => human label */
    public static function labels(): array
    {
        $labels = [];
        foreach (Db::all('SELECT `id`, `name` FROM `activity_types` ORDER BY `id`') as $row) {
            $labels[(int) $row['id']] = ucfirst(str_replace('_', ' ', (string) $row['name']));
        }
        return $labels;
    }

    public static function severity(int $action): string
    {
        return in_array($action, self::WARNING, true) ? 'Warning' : 'Info';
    }
}
