<?php

declare(strict_types=1);

/** Shared admin page frame: sidebar, top bar, flash messages, scripts. */
final class Layout
{
    /** @return array<int,array{0:string,1:string,2:string,3:int}> key, label, icon, minimum role (0 = platform admin only) */
    private static function menu(): array
    {
        return [
            ['dashboard',   'Dashboard',          'house',                Auth::ROLE_AGENT],
            ['sessions',    'Chat Sessions',      'comments',             Auth::ROLE_AGENT],
            ['visitors',    'Leads & Visitors',   'earth-americas',       Auth::ROLE_AGENT],
            ['faqs',        'FAQs & Flow',        'circle-question',      Auth::ROLE_AGENT],
            ['knowledge',   'Business Knowledge', 'book',                 Auth::ROLE_ADMIN],
            ['media',       'Media Content',      'photo-film',           Auth::ROLE_ADMIN],
            ['suggestions', 'Button Analytics',   'lightbulb',            Auth::ROLE_AGENT],
            ['datasources', 'Live Data',          'database',             Auth::ROLE_ADMIN],
            ['users',       'Team',               'users',                Auth::ROLE_ADMIN],
            ['settings',    'Settings',           'gear',                 Auth::ROLE_ADMIN],
            ['activity',    'Activity Log',       'clock-rotate-left',    Auth::ROLE_ADMIN],
            ['account',     'My Account',         'key',                  Auth::ROLE_AGENT],
            ['tenants',     'Businesses',         'building',             0],
            ['system',      'System & Updates',   'screwdriver-wrench',   0],
        ];
    }

    /** @param array<string,mixed> $opts keys: charts(bool) */
    public static function header(string $title, string $active, string $description = '', array $opts = []): void
    {
        $user = Auth::user() ?? [];
        $tenant = Auth::tenantId() > 0 ? Tenant::find(Auth::tenantId()) : null;
        $brandName = $tenant['name'] ?? (Settings::platform('platform_name', 'Chatbot Platform'));
        $initials = strtoupper(mb_substr((string) preg_replace('/[^\p{L}\p{N}]/u', '', (string) $brandName), 0, 2));
        $isPlatform = Auth::isPlatformAdmin();
?>
        <!DOCTYPE html>
        <html lang="en">

        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex, nofollow">
            <title><?= Util::e($title) ?> - <?= Util::e((string) $brandName) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
            <link rel="stylesheet" href="<?= Util::e(Util::url('assets/css/admin.css')) ?>">
        </head>

        <body class="admin-layout">
            <aside class="app-sidebar" id="appSidebar" aria-label="Primary navigation">
                <div class="brand">
                    <div class="logo" aria-hidden="true"><?= Util::e($initials) ?></div>
                    <div>
                        <div class="title"><?= Util::e(Util::truncate((string) $brandName, 22)) ?></div>
                        <div class="subtitle">Chatbot admin</div>
                    </div>
                </div>
                <nav class="sidebar-nav">
                    <?php foreach (self::menu() as [$key, $label, $icon, $minRole]) {
                        if ($minRole === 0 ? !$isPlatform : !($isPlatform || (int) ($user['role'] ?? 0) >= $minRole)) {
                            continue;
                        } ?>
                        <a class="nav-link <?= $active === $key ? 'active' : '' ?>" href="<?= Util::e(Util::url('admin/' . $key)) ?>">
                            <i class="fa-solid fa-<?= Util::e($icon) ?>"></i> <?= Util::e($label) ?>
                        </a>
                    <?php } ?>
                    <a class="nav-link" href="<?= Util::e(Util::url('admin/logout')) ?>"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
                </nav>
            </aside>

            <main class="main-content" role="main">
                <header class="top-bar">
                    <div class="top-left">
                        <button class="btn btn-ghost d-lg-none" id="sidebarToggle" type="button" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
                        <h1><?= Util::e($title) ?></h1>
                        <?php if ($description !== '') { ?><p><?= Util::e($description) ?></p><?php } ?>
                    </div>
                    <div class="top-actions">
                        <?php if ($isPlatform) { ?>
                            <form method="post" action="<?= Util::e(Util::url('admin/tenants')) ?>" class="d-flex gap-1">
                                <?= Auth::csrfField() ?>
                                <input type="hidden" name="action" value="switch">
                                <select name="tenant_id" class="form-select form-select-sm" aria-label="Business" onchange="this.form.submit()">
                                    <?php if ($tenant === null) { ?><option value="">Select a business…</option><?php } ?>
                                    <?php foreach (Tenant::all() as $t) { ?>
                                        <option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === Auth::tenantId() ? 'selected' : '' ?>><?= Util::e((string) $t['name']) ?></option>
                                    <?php } ?>
                                </select>
                            </form>
                        <?php } ?>
                        <button class="btn btn-ghost" id="themeToggle" type="button" aria-label="Toggle dark mode"><i class="fa-solid fa-moon" id="themeIcon"></i></button>
                        <span class="user-chip"><i class="fa-regular fa-user"></i> <?= Util::e((string) ($user['name'] ?? '')) ?></span>
                    </div>
                </header>
                <?php foreach (Auth::takeFlash() as $flash) { ?>
                    <div class="alert alert-<?= Util::e($flash['type']) ?> alert-dismissible fade show" role="alert">
                        <?= Util::e($flash['text']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php } ?>
                <?php
                if (!empty($opts['charts'])) {
                    echo '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>' . "\n";
                }
            }

            public static function footer(): void
            {
                ?>
            </main>
            <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
            <script src="<?= Util::e(Util::url('assets/js/admin.js')) ?>"></script>
        </body>

        </html>
    <?php
            }

            /** Stat card used on several pages. */
            public static function stat(string $label, string|int $value, string $icon): string
            {
                return '<div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-' . Util::e($icon) . ' fa-lg"></i></div>'
                    . '<div class="stat-body"><small>' . Util::e($label) . '</small><div class="value">' . Util::e((string) $value) . '</div></div></div></div>';
            }

            /** Pagination links for ?page=N lists. */
            public static function pager(int $page, int $pages, string $baseQuery = ''): string
            {
                if ($pages <= 1) {
                    return '';
                }
                $html = '<nav aria-label="Pages"><ul class="pagination pagination-sm mb-0">';
                $link = static fn(int $p, string $text, bool $active = false, bool $disabled = false): string =>
                '<li class="page-item' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '') . '"><a class="page-link" href="?'
                    . Util::e(trim($baseQuery . '&page=' . $p, '&')) . '">' . $text . '</a></li>';
                $html .= $link(max(1, $page - 1), '&laquo;', false, $page <= 1);
                for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++) {
                    $html .= $link($p, (string) $p, $p === $page);
                }
                $html .= $link(min($pages, $page + 1), '&raquo;', false, $page >= $pages);
                return $html . '</ul></nav>';
            }

            /** Frame for pages shown before login (login, setup). */
            public static function authHeader(string $title): void
            {
                try {
                    $name = Settings::platform('platform_name', 'Chatbot Platform');
                } catch (Throwable) {
                    $name = 'Chatbot Platform'; // database not reachable / not installed yet
                }
    ?>
        <!DOCTYPE html>
        <html lang="en">

        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex, nofollow">
            <title><?= Util::e($title) ?> - <?= Util::e($name) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link rel="stylesheet" href="<?= Util::e(Util::url('assets/css/admin.css')) ?>">
        </head>

        <body class="admin-layout">
            <div class="auth-wrap">
                <div class="auth-card">
                <?php
            }

            public static function authFooter(): void
            {
                ?>
                </div>
            </div>
            <script src="<?= Util::e(Util::url('assets/js/admin.js')) ?>"></script>
        </body>

        </html>
<?php
            }
        }
