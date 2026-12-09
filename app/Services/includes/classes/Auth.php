<?php
declare(strict_types=1);

/**
 * Admin-panel authentication, authorisation and tenant context.
 * Roles are the values already stored in users.role: 1 = agent, 2 = admin. users.is_platform_admin = 1 marks the
 * operator of the whole platform, who may also act inside any business (see switchTenant()).
 */
final class Auth
{
    public const ROLE_AGENT = 1;
    public const ROLE_ADMIN = 2;

    private const MAX_FAILS_PER_EMAIL = 5;
    private const MAX_FAILS_PER_IP = 20;
    private const REMEMBER_DAYS = 30;
    private const REMEMBER_COOKIE = 'botai_rm';

    /** @var array<string,mixed>|null */
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('botai_admin');
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => Util::url('/'),
            'secure'   => Util::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    // ------------------------------------------------------------------ current user

    /** @return array<string,mixed>|null */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::start();
        self::$loaded = true;

        if (empty($_SESSION['uid'])) {
            self::tryRememberMe();
        }
        if (!empty($_SESSION['uid'])) {
            $user = Db::one(
                'SELECT `id`, `tenant_id`, `name`, `email`, `role`, `status`, `is_platform_admin`
                 FROM `users` WHERE `id` = ? AND `deleted_at` IS NULL',
                [(int) $_SESSION['uid']]
            );
            if ($user !== null && (int) $user['status'] === 1) {
                self::$user = $user;
            } else {
                $_SESSION = [];
            }
        }
        return self::$user;
    }

    public static function id(): int
    {
        return (int) (self::user()['id'] ?? 0);
    }

    public static function isPlatformAdmin(): bool
    {
        return (int) (self::user()['is_platform_admin'] ?? 0) === 1;
    }

    public static function isAdmin(): bool
    {
        $user = self::user();
        return $user !== null && ((int) $user['role'] >= self::ROLE_ADMIN || self::isPlatformAdmin());
    }

    /** Business the panel is currently working on. 0 = a platform admin who has not picked one yet. */
    public static function tenantId(): int
    {
        $user = self::user();
        if ($user === null) {
            return 0;
        }
        if (self::isPlatformAdmin() && !empty($_SESSION['acting_tenant'])) {
            return (int) $_SESSION['acting_tenant'];
        }
        return (int) ($user['tenant_id'] ?? 0);
    }

    public static function switchTenant(int $tenantId): bool
    {
        if (!self::isPlatformAdmin() || Tenant::find($tenantId) === null) {
            return false;
        }
        $_SESSION['acting_tenant'] = $tenantId;
        return true;
    }

    // ------------------------------------------------------------------ guards

    public static function require(int $minRole = self::ROLE_AGENT): void
    {
        $user = self::user();
        if ($user === null) {
            Util::redirect('admin/login');
        }
        if ((int) $user['role'] < $minRole && !self::isPlatformAdmin()) {
            http_response_code(403);
            require dirname(__DIR__, 2) . '/403.php';
            exit;
        }
    }

    public static function requirePlatformAdmin(): void
    {
        self::require(self::ROLE_ADMIN);
        if (!self::isPlatformAdmin()) {
            http_response_code(403);
            require dirname(__DIR__, 2) . '/403.php';
            exit;
        }
    }

    /** Like require(), and also guarantees a business is selected; returns its id. */
    public static function requireTenant(int $minRole = self::ROLE_AGENT): int
    {
        self::require($minRole);
        $tenantId = self::tenantId();
        if ($tenantId === 0) {
            Util::redirect('admin/tenants');
        }
        $tenant = Tenant::find($tenantId);
        if ($tenant === null) {
            unset($_SESSION['acting_tenant']);
            Util::redirect('admin/tenants');
        }
        return $tenantId;
    }

    // ------------------------------------------------------------------ login / logout

    /** @return array{ok:bool,error:?string} */
    public static function login(string $email, string $password, bool $remember): array
    {
        self::start();
        $email = strtolower(trim($email));
        $ip = Util::clientIp();

        $failsIp = (int) Db::val('SELECT COUNT(*) FROM `login_attempts` WHERE `ip_address` = ? AND `created_at` > (NOW() - INTERVAL 15 MINUTE)', [$ip]);
        $failsEmail = (int) Db::val('SELECT COUNT(*) FROM `login_attempts` WHERE `email` = ? AND `created_at` > (NOW() - INTERVAL 15 MINUTE)', [$email]);
        if ($failsIp >= self::MAX_FAILS_PER_IP || $failsEmail >= self::MAX_FAILS_PER_EMAIL) {
            return ['ok' => false, 'error' => 'Too many failed attempts. Please wait 15 minutes and try again.'];
        }

        $user = Db::one('SELECT * FROM `users` WHERE `email` = ? AND `deleted_at` IS NULL', [$email]);
        // Always run one password_verify() so response time does not reveal whether the e-mail exists.
        $hash = $user['password'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
        $valid = password_verify($password, (string) $hash) && $user !== null;

        if (!$valid) {
            Db::exec('INSERT INTO `login_attempts` (`ip_address`, `email`) VALUES (?, ?)', [$ip, $email]);
            if ($user !== null) {
                Activity::log(Activity::LOGIN_FAILED, (int) $user['id'], isset($user['tenant_id']) ? (int) $user['tenant_id'] : null, 'Wrong password');
            }
            return ['ok' => false, 'error' => 'Invalid e-mail or password.'];
        }
        if ((int) $user['status'] !== 1) {
            return ['ok' => false, 'error' => 'This account is disabled. Contact your administrator.'];
        }
        if (!(int) $user['is_platform_admin']) {
            $tenant = $user['tenant_id'] !== null ? Tenant::find((int) $user['tenant_id']) : null;
            if ($tenant === null || (int) $tenant['status'] !== Tenant::STATUS_ACTIVE) {
                return ['ok' => false, 'error' => 'Your business account is disabled. Contact the platform administrator.'];
            }
        }

        Db::exec('DELETE FROM `login_attempts` WHERE `email` = ?', [$email]);
        if (password_needs_rehash((string) $user['password'], PASSWORD_DEFAULT)) {
            Db::exec('UPDATE `users` SET `password` = ? WHERE `id` = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
        }

        session_regenerate_id(true);
        $_SESSION = ['uid' => (int) $user['id']];
        self::$loaded = false;
        self::$user = null;

        if ($remember) {
            self::issueRememberToken((int) $user['id']);
        }
        Activity::log(Activity::LOGIN, (int) $user['id'], isset($user['tenant_id']) ? (int) $user['tenant_id'] : null);
        return ['ok' => true, 'error' => null];
    }

    public static function logout(): void
    {
        self::start();
        $user = self::user();
        if (!empty($_COOKIE[self::REMEMBER_COOKIE])) {
            Db::exec('UPDATE `remember_tokens` SET `deleted_at` = NOW() WHERE `token` = ?', [hash('sha256', (string) $_COOKIE[self::REMEMBER_COOKIE])]);
        }
        if ($user !== null) {
            Activity::log(Activity::LOGOUT, (int) $user['id'], isset($user['tenant_id']) ? (int) $user['tenant_id'] : null);
        }
        setcookie(self::REMEMBER_COOKIE, '', self::cookieOptions(time() - 3600));
        $_SESSION = [];
        session_destroy();
        self::$user = null;
        self::$loaded = false;
    }

    /** @return array<string,mixed> */
    private static function cookieOptions(int $expires): array
    {
        return ['expires' => $expires, 'path' => Util::url('/'), 'secure' => Util::isHttps(), 'httponly' => true, 'samesite' => 'Lax'];
    }

    private static function issueRememberToken(int $userId): void
    {
        $token = bin2hex(random_bytes(32));
        $expires = time() + 86400 * self::REMEMBER_DAYS;
        // Only a hash of the token is stored: a leaked table cannot be replayed as a cookie.
        Db::exec(
            'INSERT INTO `remember_tokens` (`user_id`, `token`, `expires_at`) VALUES (?, ?, ?)',
            [$userId, hash('sha256', $token), date('Y-m-d H:i:s', $expires)]
        );
        setcookie(self::REMEMBER_COOKIE, $token, self::cookieOptions($expires));
    }

    private static function tryRememberMe(): void
    {
        $token = (string) ($_COOKIE[self::REMEMBER_COOKIE] ?? '');
        if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return;
        }
        $row = Db::one(
            'SELECT `user_id` FROM `remember_tokens` WHERE `token` = ? AND `expires_at` > NOW() AND `deleted_at` IS NULL',
            [hash('sha256', $token)]
        );
        if ($row !== null) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int) $row['user_id'];
        }
    }

    // ------------------------------------------------------------------ passwords

    /** @return array<int,string> Problems found; empty = acceptable. */
    public static function passwordProblems(string $password): array
    {
        $problems = [];
        if (strlen($password) < 8) {
            $problems[] = 'at least 8 characters';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $problems[] = 'an uppercase letter';
        }
        if (!preg_match('/[a-z]/', $password)) {
            $problems[] = 'a lowercase letter';
        }
        if (!preg_match('/\d/', $password)) {
            $problems[] = 'a number';
        }
        if (!preg_match('/[\W_]/', $password)) {
            $problems[] = 'a special character';
        }
        return $problems;
    }

    public static function randomPassword(): string
    {
        $pick = static fn (string $set): string => $set[random_int(0, strlen($set) - 1)];
        $chars = [$pick('ABCDEFGHJKLMNPQRSTUVWXYZ'), $pick('abcdefghijkmnpqrstuvwxyz'), $pick('23456789'), $pick('!@#$%^&*?')];
        $all = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%^&*?';
        while (count($chars) < 14) {
            $chars[] = $pick($all);
        }
        shuffle($chars);
        return implode('', $chars);
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    // ------------------------------------------------------------------ CSRF

    public static function csrfToken(): string
    {
        self::start();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_csrf" value="' . Util::e(self::csrfToken()) . '">';
    }

    /** Call at the top of every POST handler. */
    public static function verifyCsrf(): void
    {
        self::start();
        $sent = (string) ($_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        if ($sent === '' || empty($_SESSION['csrf']) || !hash_equals((string) $_SESSION['csrf'], $sent)) {
            http_response_code(419);
            exit('Your session expired. Go back, reload the page and try again.');
        }
    }

    // ------------------------------------------------------------------ flash messages

    public static function flash(string $type, string $message): void
    {
        self::start();
        $_SESSION['flash'][] = ['type' => $type, 'text' => $message];
    }

    /** @return array<int,array{type:string,text:string}> */
    public static function takeFlash(): array
    {
        self::start();
        $messages = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $messages;
    }
}
