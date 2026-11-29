<?php
/**
 * ============================================================================
 *  views/admin/login.php  —  GİRİŞ EKRANI
 * ============================================================================
 *  Public layout'tan bağımsız, tam sayfa bir tasarım.
 *  Beklenen: $error, $username, $showDemo
 * ============================================================================
 */

$appName = (string) config('app_name', 'Nereye?');
?>
<!DOCTYPE html>
<html lang="tr" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Giriş · <?= e($appName) ?> Yönetim</title>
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('assets/css/main.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/background.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/button.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/admin.css')) ?>">
</head>
<body class="login-body" data-base="<?= e(BASE_URL) ?>">

<?php require BASE_PATH . '/views/partials/icons.php'; ?>

<div class="bg" aria-hidden="true">
    <div class="bg__blob bg__blob--1"></div>
    <div class="bg__blob bg__blob--2"></div>
    <div class="bg__blob bg__blob--3"></div>
    <div class="bg__grid"></div>
    <div class="bg__noise"></div>
</div>

<main class="login-page">
    <div class="container login-shell">

        <!-- Sol: marka ve tanıtım -->
        <section class="login-brand">
            <a class="brand" href="<?= e(url('')) ?>">
                <span class="brand__mark"><?= icon('dice') ?></span>
                <span class="brand__text">nereye<span class="brand__dot">?</span></span>
            </a>

            <div class="login-brand__body">
                <span class="eyebrow"><?= icon('lock') ?> Yönetim paneli</span>
                <h1>Mekanlarını <span class="text-gradient">yönet.</span></h1>
                <p>
                    Kuzey Kıbrıs’ın rastgele keşif rehberini büyüt. Mekan ekle, fotoğraf yükle,
                    konum ve sosyal medya bilgilerini güncelle.
                </p>

                <ul class="login-features">
                    <li><?= icon('check') ?> Sınırsız mekan, fotoğraf ve konum</li>
                    <li><?= icon('check') ?> Şehir & kategori filtreleri</li>
                    <li><?= icon('check') ?> Gösterim ve “Gidiyorum” istatistikleri</li>
                    <li><?= icon('check') ?> Anında yayın, kurulum gerektirmez</li>
                </ul>
            </div>

            <div class="login-brand__foot">
                <span>PHP <?= e(PHP_VERSION) ?></span>
                <span>SQLite · PDO</span>
                <span>Vanilla JS</span>
            </div>
        </section>

        <!-- Sağ: giriş formu -->
        <section class="login-panel">
            <div class="login-card">
                <header class="login-card__head">
                    <span class="login-card__icon"><?= icon('lock') ?></span>
                    <h2>Tekrar hoş geldin</h2>
                    <p>Panele devam etmek için giriş yap.</p>
                </header>

                <?php if (!empty($error)): ?>
                    <div class="admin-alert admin-alert--error" role="alert">
                        <?= icon('alert') ?>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form class="login-form" method="post" action="<?= e(url('admin/login.php')) ?>">
                    <?= csrf_field() ?>

                    <div class="field">
                        <label for="username">Kullanıcı adı</label>
                        <div class="input-wrap">
                            <span class="input-wrap__icon"><?= icon('user') ?></span>
                            <input type="text" id="username" name="username" autocomplete="username"
                                   value="<?= e($username ?? '') ?>" placeholder="admin" required autofocus>
                        </div>
                    </div>

                    <div class="field">
                        <label for="password">Şifre</label>
                        <div class="input-wrap">
                            <span class="input-wrap__icon"><?= icon('lock') ?></span>
                            <input type="password" id="password" name="password" autocomplete="current-password"
                                   placeholder="••••••••" required>
                            <button class="input-wrap__button" type="button" data-toggle-password="password"
                                    aria-label="Şifreyi göster">
                                <?= icon('eye') ?>
                            </button>
                        </div>
                    </div>

                    <button class="btn btn--primary btn--lg btn--block" type="submit">
                        <?= icon('arrow-right') ?> Giriş yap
                    </button>
                </form>

                <?php if (!empty($showDemo)): ?>
                    <div class="login-demo">
                        <?= icon('info') ?>
                        <div>
                            <strong>İlk kurulum hesabı</strong>
                            <span><code>admin</code> / <code>admin123</code> — girişten sonra profil sayfasından şifreni değiştir.</span>
                        </div>
                    </div>
                <?php endif; ?>

                <a class="login-back" href="<?= e(url('')) ?>">
                    <?= icon('arrow-left') ?> Siteye dön
                </a>
            </div>
        </section>
    </div>
</main>

<script src="<?= e(asset('assets/js/admin.js')) ?>" defer></script>
</body>
</html>
