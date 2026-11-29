<?php
/**
 * ============================================================================
 *  views/admin/dashboard.php  —  YÖNETİM PANELİ ANA SAYFASI
 * ============================================================================
 *  StatsService'ten gelen verilerle:
 *    • 6 özet kart
 *    • kategori ve şehir dağılımı
 *    • en çok önerilenler / son güncellenenler
 *    • yayın sağlığı ve hızlı işlemler
 * ============================================================================
 */

$totals     = $stats['totals'];
$cities     = $stats['cities'];
$categories = $stats['categories'];
$topPlaces  = $stats['topPlaces'];
$recent     = $stats['recent'];
$poolHealth = (int) $stats['poolHealth'];

$maxCity = 1;
foreach ($cities as $city) {
    $maxCity = max($maxCity, (int) $city['count']);
}

$username = (string) ($current['username'] ?? 'admin');
$passive  = max(0, (int) $totals['total'] - (int) $totals['active']);
?>

<!-- Karşılama -->
<div class="admin-page-head">
    <div>
        <span class="eyebrow"><?= icon('sparkles') ?> Genel bakış</span>
        <h2>Hoş geldin, <?= e($username) ?> 👋</h2>
        <p>Mekanlarını güncel tut, algoritma gerisini halleder. Şu an <strong><?= e((string) $totals['active']) ?></strong> mekan yayında.</p>
    </div>
    <div class="admin-page-head__actions">
        <a class="btn btn--ghost" href="<?= e(url('')) ?>" target="_blank" rel="noopener">
            <?= icon('external') ?> Siteyi gör
        </a>
        <a class="btn btn--primary" href="<?= e(url('admin/place-form.php')) ?>">
            <?= icon('plus') ?> Yeni mekan
        </a>
    </div>
</div>

<!-- Özet kartları -->
<div class="stat-grid">
    <article class="stat-card">
        <span class="stat-card__icon"><?= icon('database') ?></span>
        <strong class="stat-card__value"><?= e((string) $totals['total']) ?></strong>
        <span class="stat-card__label">Toplam mekan</span>
        <span class="stat-card__hint"><?= e((string) $totals['active']) ?> aktif · <?= e((string) $passive) ?> pasif</span>
    </article>

    <article class="stat-card stat-card--mint">
        <span class="stat-card__icon"><?= icon('eye') ?></span>
        <strong class="stat-card__value"><?= e((string) $totals['active']) ?></strong>
        <span class="stat-card__label">Yayındaki mekan</span>
        <span class="stat-card__hint">havuzun %<?= e((string) $poolHealth) ?>’i</span>
    </article>

    <article class="stat-card stat-card--violet">
        <span class="stat-card__icon"><?= icon('chart') ?></span>
        <strong class="stat-card__value"><?= e((string) $totals['shown']) ?></strong>
        <span class="stat-card__label">Toplam gösterim</span>
        <span class="stat-card__hint">rastgele seçim sayısı</span>
    </article>

    <article class="stat-card stat-card--rose">
        <span class="stat-card__icon"><?= icon('users') ?></span>
        <strong class="stat-card__value"><?= e((string) $totals['going']) ?></strong>
        <span class="stat-card__label">Gidiyorum</span>
        <span class="stat-card__hint">ziyaretçi niyeti</span>
    </article>

    <article class="stat-card">
        <span class="stat-card__icon"><?= icon('gem') ?></span>
        <strong class="stat-card__value"><?= e((string) $totals['hidden_gem']) ?></strong>
        <span class="stat-card__label">Gizli hazine</span>
        <span class="stat-card__hint">0.7× şansla çıkar</span>
    </article>

    <article class="stat-card stat-card--amber">
        <span class="stat-card__icon"><?= icon('star') ?></span>
        <strong class="stat-card__value"><?= e((string) $totals['featured']) ?></strong>
        <span class="stat-card__label">Öne çıkan</span>
        <span class="stat-card__hint">1.75× şansla çıkar</span>
    </article>
</div>

<!-- Dağılımlar -->
<div class="admin-grid admin-grid--2">
    <section class="panel">
        <header class="panel__head">
            <div>
                <h3><?= icon('layers') ?> Kategori dağılımı</h3>
                <p>Hangi tür mekanlara yatırım yaptın?</p>
            </div>
            <span class="panel__badge"><?= e((string) $totals['categories']) ?> kategori</span>
        </header>

        <div class="bar-list">
            <?php foreach ($categories as $cat): ?>
                <div class="bar-row">
                    <span class="bar-row__emoji"><?= e($cat['emoji']) ?></span>
                    <div class="bar-row__body">
                        <div class="bar-row__top">
                            <strong><?= e($cat['label']) ?></strong>
                            <span><?= e((string) $cat['count']) ?> mekan</span>
                        </div>
                        <div class="bar-row__track">
                            <span style="width: <?= e((string) $cat['percent']) ?>%; --bar-color: <?= e($cat['color']) ?>"></span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <a class="panel__foot-link" href="<?= e(url('admin/places.php')) ?>">
            Tüm mekanları yönet <?= icon('arrow-right') ?>
        </a>
    </section>

    <section class="panel">
        <header class="panel__head">
            <div>
                <h3><?= icon('pin') ?> Şehir dağılımı</h3>
                <p>Adanın neresinde ne kadar mekan var?</p>
            </div>
            <span class="panel__badge"><?= e((string) $totals['cities']) ?> şehir</span>
        </header>

        <div class="bar-list">
            <?php foreach ($cities as $city):
                $pct = (int) round((int) $city['count'] / $maxCity * 100);
            ?>
                <div class="bar-row bar-row--city">
                    <span class="bar-row__dot"></span>
                    <div class="bar-row__body">
                        <div class="bar-row__top">
                            <strong><?= e($city['name']) ?></strong>
                            <span><?= e((string) $city['count']) ?> mekan</span>
                        </div>
                        <div class="bar-row__track">
                            <span style="width: <?= e((string) $pct) ?>%"></span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <a class="panel__foot-link" href="<?= e(url('admin/place-form.php')) ?>">
            Yeni mekan ekle <?= icon('plus') ?>
        </a>
    </section>
</div>

<!-- Listeler -->
<div class="admin-grid admin-grid--2">
    <section class="panel">
        <header class="panel__head">
            <div>
                <h3><?= icon('chart') ?> En çok önerilenler</h3>
                <p>Algoritmanın en sık seçtiği mekanlar.</p>
            </div>
            <a class="panel__link" href="<?= e(url('admin/places.php?order=shown')) ?>">Tümü <?= icon('arrow-right') ?></a>
        </header>

        <?php if ($topPlaces === []): ?>
            <div class="admin-empty admin-empty--small">
                <?= icon('database') ?>
                <p>Henüz gösterim verisi yok. Siteyi açıp birkaç kez zar at.</p>
            </div>
        <?php else: ?>
            <ul class="admin-list">
                <?php foreach ($topPlaces as $place):
                    $cat = category_meta((string) $place['category']);
                    $img = place_image_url($place);
                ?>
                    <li>
                        <a class="admin-list__item" href="<?= e(url('admin/place-form.php?id=' . (int) $place['id'])) ?>">
                            <span class="admin-thumb" style="--cat: <?= e($cat['color']) ?>">
                                <span class="admin-thumb__emoji"><?= e($place['emoji'] ?: $cat['emoji']) ?></span>
                                <?php if ($img): ?>
                                    <img src="<?= e($img) ?>" alt="" loading="lazy" onerror="this.remove()">
                                <?php endif; ?>
                            </span>
                            <span class="admin-list__body">
                                <strong><?= e($place['name']) ?></strong>
                                <span><?= e($place['city']) ?> · <?= e($cat['label']) ?></span>
                            </span>
                            <span class="admin-list__stat">
                                <strong><?= e((string) $place['shown_count']) ?></strong>
                                <span>gösterim</span>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="panel">
        <header class="panel__head">
            <div>
                <h3><?= icon('clock') ?> Son güncellenenler</h3>
                <p>En son dokunduğun kayıtlar.</p>
            </div>
            <a class="panel__link" href="<?= e(url('admin/places.php')) ?>">Tümü <?= icon('arrow-right') ?></a>
        </header>

        <?php if ($recent === []): ?>
            <div class="admin-empty admin-empty--small">
                <?= icon('plus') ?>
                <p>Henüz mekan eklenmemiş. İlk mekanı ekleyerek başla.</p>
                <a class="btn btn--primary btn--small" href="<?= e(url('admin/place-form.php')) ?>">Mekan ekle</a>
            </div>
        <?php else: ?>
            <ul class="admin-list">
                <?php foreach ($recent as $place):
                    $cat = category_meta((string) $place['category']);
                    $img = place_image_url($place);
                    $isActive = (int) $place['is_active'] === 1;
                ?>
                    <li>
                        <a class="admin-list__item" href="<?= e(url('admin/place-form.php?id=' . (int) $place['id'])) ?>">
                            <span class="admin-thumb" style="--cat: <?= e($cat['color']) ?>">
                                <span class="admin-thumb__emoji"><?= e($place['emoji'] ?: $cat['emoji']) ?></span>
                                <?php if ($img): ?>
                                    <img src="<?= e($img) ?>" alt="" loading="lazy" onerror="this.remove()">
                                <?php endif; ?>
                            </span>
                            <span class="admin-list__body">
                                <strong><?= e($place['name']) ?></strong>
                                <span><?= e(nice_date($place['updated_at'])) ?></span>
                            </span>
                            <span class="status-dot <?= $isActive ? 'is-active' : 'is-passive' ?>">
                                <?= $isActive ? 'Yayında' : 'Gizli' ?>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<!-- Yayın sağlığı + hızlı işlemler -->
<div class="admin-grid admin-grid--2">
    <section class="panel panel--health">
        <header class="panel__head">
            <div>
                <h3><?= icon('eye') ?> Yayın sağlığı</h3>
                <p>Havuzun ne kadarı ziyaretçilere açık?</p>
            </div>
        </header>

        <div class="health">
            <div class="health__ring" style="--value: <?= e((string) $poolHealth) ?>">
                <span><?= e((string) $poolHealth) ?>%</span>
            </div>
            <div class="health__copy">
                <strong><?= e((string) $totals['active']) ?> / <?= e((string) $totals['total']) ?> mekan yayında</strong>
                <p>
                    <?= $passive > 0
                        ? e((string) $passive) . ' mekan gizli durumda ve rastgele seçimde çıkmıyor.'
                        : 'Tüm mekanlar yayında. Havuz tam kapasite çalışıyor.' ?>
                </p>
                <a class="btn btn--ghost btn--small" href="<?= e(url('admin/places.php?status=inactive')) ?>">
                    Gizli mekanları gör <?= icon('arrow-right') ?>
                </a>
            </div>
        </div>
    </section>

    <section class="panel">
        <header class="panel__head">
            <div>
                <h3><?= icon('sparkles') ?> Hızlı işlemler</h3>
                <p>En sık ihtiyaç duyulan kısayollar.</p>
            </div>
        </header>

        <div class="quick-grid">
            <a class="quick-card" href="<?= e(url('admin/place-form.php')) ?>">
                <span class="quick-card__icon"><?= icon('plus') ?></span>
                <strong>Mekan ekle</strong>
                <span>Yeni bir kafe, bar veya restoran</span>
            </a>
            <a class="quick-card" href="<?= e(url('admin/places.php')) ?>">
                <span class="quick-card__icon"><?= icon('pin') ?></span>
                <strong>Mekanları yönet</strong>
                <span>Ara, filtrele, düzenle</span>
            </a>
            <a class="quick-card" href="<?= e(url('admin/profile.php')) ?>">
                <span class="quick-card__icon"><?= icon('lock') ?></span>
                <strong>Şifre değiştir</strong>
                <span>Hesap güvenliğini güncelle</span>
            </a>
            <a class="quick-card" href="<?= e(url('')) ?>" target="_blank" rel="noopener">
                <span class="quick-card__icon"><?= icon('external') ?></span>
                <strong>Siteyi aç</strong>
                <span>Değişiklikleri canlı gör</span>
            </a>
        </div>
    </section>
</div>
