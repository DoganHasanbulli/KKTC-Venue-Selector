<?php
/**
 * ============================================================================
 *  views/admin/profile.php  —  PROFİL & ŞİFRE
 * ============================================================================
 *  Hesap bilgileri (salt okunur) + şifre değiştirme formu.
 * ============================================================================
 */

$errors = $errors ?? [];
$initial = mb_strtoupper(mb_substr((string) $admin['username'], 0, 1));
?>

<div class="admin-page-head admin-page-head--compact">
    <div>
        <span class="eyebrow"><?= icon('user') ?> Hesap</span>
        <h2>Profil & güvenlik</h2>
        <p>Giriş bilgilerini ve şifreni buradan yönet.</p>
    </div>
</div>

<div class="admin-grid admin-grid--2">
    <section class="panel">
        <header class="panel__head">
            <div>
                <h3><?= icon('user') ?> Hesap bilgileri</h3>
                <p>Bu panelde tek yönetici hesabı kullanılıyor.</p>
            </div>
        </header>

        <div class="account-card">
            <span class="account-avatar"><?= e($initial) ?></span>
            <div class="account-card__body">
                <strong><?= e($admin['username']) ?></strong>
                <span>Yönetici · Yayın yetkisi tam</span>
            </div>
            <span class="status-dot is-active">Aktif</span>
        </div>

        <div class="info-rows">
            <div class="info-row">
                <span><?= icon('clock') ?> Hesap oluşturma</span>
                <strong><?= e(nice_date($admin['created_at'] ?? null)) ?></strong>
            </div>
            <div class="info-row">
                <span><?= icon('database') ?> Veritabanı</span>
                <strong>SQLite · storage/app.db</strong>
            </div>
            <div class="info-row">
                <span><?= icon('lock') ?> Oturum</span>
                <strong>Güvenli çerez · SameSite=Lax</strong>
            </div>
        </div>
    </section>

    <section class="panel">
        <header class="panel__head">
            <div>
                <h3><?= icon('lock') ?> Şifre değiştir</h3>
                <p>En az 6 karakter, tahmin edilmesi zor bir şifre seç.</p>
            </div>
        </header>

        <form class="admin-form" method="post" action="<?= e(url('admin/profile.php')) ?>" autocomplete="off">
            <?= csrf_field() ?>

            <div class="field <?= isset($errors['current_password']) ? 'has-error' : '' ?>">
                <label for="current_password">Mevcut şifre</label>
                <div class="input-wrap">
                    <span class="input-wrap__icon"><?= icon('lock') ?></span>
                    <input type="password" id="current_password" name="current_password"
                           autocomplete="current-password" required placeholder="••••••••">
                    <button class="input-wrap__button" type="button" data-toggle-password="current_password"
                            aria-label="Şifreyi göster"><?= icon('eye') ?></button>
                </div>
                <?php if (isset($errors['current_password'])): ?>
                    <p class="field__error"><?= icon('alert') ?> <?= e($errors['current_password']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field <?= isset($errors['new_password']) ? 'has-error' : '' ?>">
                <label for="new_password">Yeni şifre</label>
                <div class="input-wrap">
                    <span class="input-wrap__icon"><?= icon('lock') ?></span>
                    <input type="password" id="new_password" name="new_password"
                           autocomplete="new-password" required minlength="6" placeholder="En az 6 karakter">
                    <button class="input-wrap__button" type="button" data-toggle-password="new_password"
                            aria-label="Şifreyi göster"><?= icon('eye') ?></button>
                </div>
                <?php if (isset($errors['new_password'])): ?>
                    <p class="field__error"><?= icon('alert') ?> <?= e($errors['new_password']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field <?= isset($errors['new_password_confirm']) ? 'has-error' : '' ?>">
                <label for="new_password_confirm">Yeni şifre (tekrar)</label>
                <div class="input-wrap">
                    <span class="input-wrap__icon"><?= icon('check') ?></span>
                    <input type="password" id="new_password_confirm" name="new_password_confirm"
                           autocomplete="new-password" required minlength="6" placeholder="Aynı şifreyi tekrar yaz">
                    <button class="input-wrap__button" type="button" data-toggle-password="new_password_confirm"
                            aria-label="Şifreyi göster"><?= icon('eye') ?></button>
                </div>
                <?php if (isset($errors['new_password_confirm'])): ?>
                    <p class="field__error"><?= icon('alert') ?> <?= e($errors['new_password_confirm']) ?></p>
                <?php endif; ?>
            </div>

            <button class="btn btn--primary btn--block" type="submit">
                <?= icon('check') ?> Şifreyi güncelle
            </button>
        </form>
    </section>
</div>

<div class="admin-grid admin-grid--2">
    <section class="panel panel--tips">
        <header class="panel__head">
            <div><h3><?= icon('sparkles') ?> Güvenlik ipuçları</h3></div>
        </header>
        <ul class="tips-list">
            <li><?= icon('check') ?> Varsayılan <code>admin123</code> şifresini mutlaka değiştir.</li>
            <li><?= icon('check') ?> Şifreni başka sitelerle aynı kullanma.</li>
            <li><?= icon('check') ?> 10 dakikada 5 hatalı denemeden sonra giriş kilitlenir.</li>
            <li><?= icon('check') ?> Üretim ortamında <code>config.php</code> içinde <code>debug</code> değerini kapat.</li>
        </ul>
    </section>

    <section class="panel">
        <header class="panel__head">
            <div>
                <h3><?= icon('info') ?> Sık sorulan</h3>
                <p>Hesap ve veri yönetimi.</p>
            </div>
        </header>
        <div class="info-rows">
            <div class="info-row">
                <span>Yeni admin ekleme</span>
                <strong>php database/create_admin.php</strong>
            </div>
            <div class="info-row">
                <span>Veritabanını sıfırlama</span>
                <strong>php database/migrate.php --fresh</strong>
            </div>
            <div class="info-row">
                <span>Yedekleme</span>
                <strong>storage/app.db dosyasını kopyala</strong>
            </div>
        </div>
    </section>
</div>
