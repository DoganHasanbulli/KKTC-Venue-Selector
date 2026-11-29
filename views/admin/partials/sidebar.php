<?php
/**
 * ============================================================================
 *  views/admin/partials/sidebar.php  —  SOL MENÜ
 * ============================================================================
 *  $navActive değeri layout'tan gelir; hangi bağlantının vurgulanacağını
 *  belirler (dashboard / places / profile).
 * ============================================================================
 */
$navActive = $navActive ?? '';
$appName   = (string) config('app_name', 'Nereye?');
$pending   = (new PlaceRepository())->count(['active' => 1]);
?>
<aside class="admin-sidebar" id="adminSidebar" aria-label="Yönetim menüsü">
    <div class="admin-sidebar__head">
        <a class="brand admin-brand" href="<?= e(url('admin/index.php')) ?>">
            <span class="brand__mark"><?= icon('dice') ?></span>
            <span class="brand__text">nereye<span class="brand__dot">?</span></span>
        </a>
        <span class="admin-brand__badge">Yönetim</span>
    </div>

    <nav class="admin-nav">
        <span class="admin-nav__label">Genel</span>

        <a class="admin-nav__link <?= $navActive === 'dashboard' ? 'is-active' : '' ?>"
           href="<?= e(url('admin/index.php')) ?>">
            <?= icon('grid') ?>
            <span>Panel</span>
        </a>

        <a class="admin-nav__link <?= $navActive === 'places' ? 'is-active' : '' ?>"
           href="<?= e(url('admin/places.php')) ?>">
            <?= icon('pin') ?>
            <span>Mekanlar</span>
            <em class="admin-nav__count"><?= e((string) $pending) ?></em>
        </a>

        <a class="admin-nav__link" href="<?= e(url('admin/place-form.php')) ?>">
            <?= icon('plus') ?>
            <span>Yeni mekan</span>
        </a>

        <span class="admin-nav__label">Hesap</span>

        <a class="admin-nav__link <?= $navActive === 'profile' ? 'is-active' : '' ?>"
           href="<?= e(url('admin/profile.php')) ?>">
            <?= icon('user') ?>
            <span>Profil & şifre</span>
        </a>

        <a class="admin-nav__link" href="<?= e(url('')) ?>" target="_blank" rel="noopener">
            <?= icon('external') ?>
            <span>Siteyi aç</span>
        </a>
    </nav>

    <div class="admin-sidebar__card">
        <span class="admin-sidebar__card-icon"><?= icon('sparkles') ?></span>
        <strong>Rastgele algoritma</strong>
        <p>Az önerilen mekanlar daha sık çıkar. Fotoğraf ve konum ekledikçe kartlar daha iyi görünür.</p>
        <a href="<?= e(url('')) ?>#nasil" target="_blank" rel="noopener">
            Nasıl çalışır <?= icon('arrow-right') ?>
        </a>
    </div>

    <div class="admin-sidebar__foot">
        <span><?= e($appName) ?> · v1.0</span>
        <a href="<?= e(url('admin/logout.php')) ?>"><?= icon('logout') ?> Çıkış</a>
    </div>
</aside>
