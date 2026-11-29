<?php
/**
 * ============================================================================
 *  views/admin/layout.php  —  ADMİN PANELİ İSKELETİ
 * ============================================================================
 *  Sol sabit menü + üst bar + içerik alanı.
 *  Her admin sayfası bu layout içine yerleşir (admin_view() sağlar).
 *
 *  Beklenen: $content (sayfa), $title, $active
 * ============================================================================
 */

$pageTitle  = $title ?? 'Panel';
$subtitle   = $subtitle ?? '';
$navActive  = $active ?? '';
$current    = $admin ?? Auth::user();
$username   = (string) ($current['username'] ?? 'admin');
$initial    = mb_strtoupper(mb_substr($username, 0, 1));
$appName    = (string) config('app_name', 'Nereye?');
?>
<!DOCTYPE html>
<html lang="tr" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · <?= e($appName) ?> Yönetim</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E%F0%9F%8E%B2%3C/text%3E%3C/svg%3E">
    <script>
        try {
            var savedTheme = localStorage.getItem('nereye-theme');
            if (savedTheme === 'light') document.documentElement.dataset.theme = 'light';
        } catch (e) {}
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('assets/css/main.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/button.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/admin.css')) ?>">
</head>
<body class="admin-body" data-base="<?= e(BASE_URL) ?>">

<?php require BASE_PATH . '/views/partials/icons.php'; ?>

<div class="admin-shell" id="adminShell">
    <?php require BASE_PATH . '/views/admin/partials/sidebar.php'; ?>

    <div class="admin-main">
        <header class="admin-topbar">
            <button class="icon-btn admin-menu-btn" id="sidebarToggle" type="button" aria-label="Menüyü aç">
                <?= icon('menu') ?>
            </button>

            <div class="admin-topbar__title">
                <h1><?= e($pageTitle) ?></h1>
                <?php if ($subtitle !== ''): ?><p><?= e($subtitle) ?></p><?php endif; ?>
            </div>

            <div class="admin-topbar__actions">
                <a class="btn btn--ghost btn--small admin-topbar__site" href="<?= e(url('')) ?>" target="_blank" rel="noopener">
                    <?= icon('external') ?> <span>Siteyi gör</span>
                </a>

                <button class="icon-btn" id="adminThemeToggle" type="button" aria-label="Tema değiştir" title="Tema değiştir">
                    <span class="theme-icon theme-icon--moon"><?= icon('moon') ?></span>
                    <span class="theme-icon theme-icon--sun"><?= icon('sun') ?></span>
                </button>

                <div class="admin-user">
                    <span class="admin-user__avatar"><?= e($initial) ?></span>
                    <div class="admin-user__meta">
                        <strong><?= e($username) ?></strong>
                        <span>Yönetici</span>
                    </div>
                    <a class="icon-btn admin-user__logout" href="<?= e(url('admin/logout.php')) ?>" title="Çıkış yap" aria-label="Çıkış yap">
                        <?= icon('logout') ?>
                    </a>
                </div>
            </div>
        </header>

        <div class="admin-content">
            <?php foreach (flashes() as $flash): ?>
                <div class="admin-alert admin-alert--<?= e($flash['type']) ?>" role="alert">
                    <?= icon($flash['type'] === 'success' ? 'check' : 'alert') ?>
                    <span><?= e($flash['message']) ?></span>
                    <button class="admin-alert__close" type="button" data-dismiss aria-label="Kapat"><?= icon('x') ?></button>
                </div>
            <?php endforeach; ?>

            <?= $content ?>
        </div>

        <footer class="admin-footer">
            <span>© <?= e(date('Y')) ?> <?= e($appName) ?> · Yönetim paneli</span>
            <span>PHP <?= e(PHP_VERSION) ?> · SQLite</span>
        </footer>
    </div>
</div>

<div class="admin-sidebar-overlay" id="sidebarOverlay"></div>
<div class="toast-stack" id="toasts" aria-live="polite"></div>

<script src="<?= e(asset('assets/js/admin.js')) ?>" defer></script>
</body>
</html>
