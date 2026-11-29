<?php
/**
 * ============================================================================
 *  views/admin/places-list.php  —  MEKAN LİSTESİ
 * ============================================================================
 *  • Arama / filtre / sıralama araç çubuğu
 *  • Fotoğraflı tablo
 *  • Sayfa yenilemeden çalışan durum anahtarları (switch)
 *  • Onay isteyen silme formu
 *  • Sayfalama
 * ============================================================================
 */

$filters = $filters ?? [];
$places  = $places ?? [];
$page    = (int) ($page ?? 1);
$pages   = (int) ($pages ?? 1);
$total   = (int) ($total ?? 0);
$allTotal = (int) ($allTotal ?? 0);

// Filtreleri koruyan sayfa linki üretici
$baseQuery = [];
foreach (['q', 'city', 'category', 'status', 'order'] as $key) {
    $value = $filters[$key] ?? '';
    if ($value !== '' && $value !== null) {
        $baseQuery[$key] = $value;
    }
}
$pageUrl = static function (int $number) use ($baseQuery): string {
    return url('admin/places.php') . '?' . http_build_query(array_merge($baseQuery, ['page' => $number]));
};

$hasFilter = ($filters['q'] ?? '') !== ''
    || ($filters['city'] ?? '') !== ''
    || ($filters['category'] ?? '') !== ''
    || ($filters['status'] ?? '') !== '';

$windowStart = max(1, $page - 2);
$windowEnd   = min($pages, $page + 2);
?>

<div class="admin-page-head admin-page-head--compact">
    <div>
        <span class="eyebrow"><?= icon('pin') ?> Koleksiyon</span>
        <h2>Mekanlar</h2>
        <p><?= e((string) $total) ?> / <?= e((string) $allTotal) ?> kayıt gösteriliyor.</p>
    </div>
    <div class="admin-page-head__actions">
        <a class="btn btn--primary" href="<?= e(url('admin/place-form.php')) ?>">
            <?= icon('plus') ?> Yeni mekan
        </a>
    </div>
</div>

<!-- Filtre araç çubuğu -->
<form class="admin-toolbar" method="get" action="<?= e(url('admin/places.php')) ?>">
    <div class="admin-toolbar__search">
        <?= icon('search') ?>
        <input type="search" name="q" value="<?= e($filters['q'] ?? '') ?>" placeholder="Mekan, açıklama veya adres ara…" aria-label="Ara">
    </div>

    <select name="city" aria-label="Şehir">
        <option value="">Tüm şehirler</option>
        <?php foreach (city_list() as $city): ?>
            <option value="<?= e($city) ?>" <?= ($filters['city'] ?? '') === $city ? 'selected' : '' ?>><?= e($city) ?></option>
        <?php endforeach; ?>
    </select>

    <select name="category" aria-label="Kategori">
        <option value="">Tüm kategoriler</option>
        <?php foreach (category_list() as $slug => $meta): ?>
            <option value="<?= e($slug) ?>" <?= ($filters['category'] ?? '') === $slug ? 'selected' : '' ?>>
                <?= e($meta['emoji']) ?> <?= e($meta['label']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <select name="status" aria-label="Durum">
        <option value="">Tüm durumlar</option>
        <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Yayında</option>
        <option value="inactive" <?= ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Gizli</option>
    </select>

    <select name="order" aria-label="Sıralama">
        <option value="newest" <?= ($filters['order'] ?? '') === 'newest' ? 'selected' : '' ?>>En yeni</option>
        <option value="oldest" <?= ($filters['order'] ?? '') === 'oldest' ? 'selected' : '' ?>>En eski</option>
        <option value="name" <?= ($filters['order'] ?? '') === 'name' ? 'selected' : '' ?>>İsme göre</option>
        <option value="shown" <?= ($filters['order'] ?? '') === 'shown' ? 'selected' : '' ?>>En çok önerilen</option>
        <option value="city" <?= ($filters['order'] ?? '') === 'city' ? 'selected' : '' ?>>Şehre göre</option>
    </select>

    <button class="btn btn--dark" type="submit"><?= icon('filter') ?> Filtrele</button>
    <?php if ($hasFilter): ?>
        <a class="btn btn--ghost" href="<?= e(url('admin/places.php')) ?>"><?= icon('x') ?> Temizle</a>
    <?php endif; ?>
</form>

<?php if ($places === []): ?>
    <div class="admin-empty">
        <?= icon($allTotal === 0 ? 'database' : 'search') ?>
        <h3><?= $allTotal === 0 ? 'Henüz mekan yok' : 'Sonuç bulunamadı' ?></h3>
        <p>
            <?= $allTotal === 0
                ? 'İlk kafeni, barını veya restoranını ekleyerek başla.'
                : 'Filtreleri değiştirmeyi veya aramayı temizlemeyi dene.' ?>
        </p>
        <?php if ($allTotal === 0): ?>
            <a class="btn btn--primary" href="<?= e(url('admin/place-form.php')) ?>"><?= icon('plus') ?> Mekan ekle</a>
        <?php else: ?>
            <a class="btn btn--ghost" href="<?= e(url('admin/places.php')) ?>">Filtreleri temizle</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Mekan</th>
                    <th>Şehir</th>
                    <th>Kategori</th>
                    <th>Fiyat</th>
                    <th>Aktif</th>
                    <th>Öne çıkan</th>
                    <th>İstatistik</th>
                    <th class="is-right">İşlem</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($places as $place):
                    $cat      = category_meta((string) $place['category']);
                    $img      = place_image_url($place);
                    $isActive = (int) $place['is_active'] === 1;
                    $desc     = mb_strlen((string) $place['description']) > 64
                        ? mb_substr((string) $place['description'], 0, 64) . '…'
                        : (string) $place['description'];
                ?>
                    <tr>
                        <td>
                            <div class="admin-place-cell">
                                <span class="admin-thumb" style="--cat: <?= e($cat['color']) ?>">
                                    <span class="admin-thumb__emoji"><?= e($place['emoji'] ?: $cat['emoji']) ?></span>
                                    <?php if ($img): ?>
                                        <img src="<?= e($img) ?>" alt="" loading="lazy" onerror="this.remove()">
                                    <?php endif; ?>
                                </span>
                                <span class="admin-place-cell__body">
                                    <a href="<?= e(url('admin/place-form.php?id=' . (int) $place['id'])) ?>"><?= e($place['name']) ?></a>
                                    <span><?= e($desc) ?></span>
                                </span>
                            </div>
                        </td>
                        <td><span class="admin-city"><?= icon('pin') ?> <?= e($place['city']) ?></span></td>
                        <td>
                            <span class="pill" style="--pill-color: <?= e($cat['color']) ?>">
                                <?= e($cat['emoji']) ?> <?= e($cat['label']) ?>
                            </span>
                        </td>
                        <td><span class="admin-price"><?= e(price_label((int) $place['price_level'])) ?></span></td>
                        <td>
                            <label class="switch" title="Yayın durumunu değiştir">
                                <input type="checkbox"
                                       data-toggle
                                       data-id="<?= (int) $place['id'] ?>"
                                       data-flag="is_active"
                                       data-name="<?= e($place['name']) ?>"
                                       <?= $isActive ? 'checked' : '' ?>
                                       aria-label="<?= e($place['name']) ?> yayında olsun">
                                <span class="switch__track"></span>
                            </label>
                        </td>
                        <td>
                            <label class="switch switch--violet" title="Öne çıkar">
                                <input type="checkbox"
                                       data-toggle
                                       data-id="<?= (int) $place['id'] ?>"
                                       data-flag="is_featured"
                                       data-name="<?= e($place['name']) ?>"
                                       <?= (int) $place['is_featured'] === 1 ? 'checked' : '' ?>
                                       aria-label="<?= e($place['name']) ?> öne çıkarılsın">
                                <span class="switch__track"></span>
                            </label>
                        </td>
                        <td>
                            <div class="admin-mini-stats">
                                <span title="Gösterim"><?= icon('eye') ?> <?= e((string) $place['shown_count']) ?></span>
                                <span title="Gidiyorum"><?= icon('users') ?> <?= e((string) $place['go_count']) ?></span>
                            </div>
                        </td>
                        <td class="is-right">
                            <div class="row-actions">
                                <a class="icon-btn" href="<?= e(url('admin/place-form.php?id=' . (int) $place['id'])) ?>"
                                   title="Düzenle" aria-label="<?= e($place['name']) ?> düzenle">
                                    <?= icon('pencil') ?>
                                </a>
                                <form class="inline-form" method="post" action="<?= e(url('admin/place-delete.php')) ?>"
                                      data-confirm="“<?= e($place['name']) ?>” kalıcı olarak silinsin mi? Bu işlem geri alınamaz.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $place['id'] ?>">
                                    <button class="icon-btn icon-btn--danger" type="submit" title="Sil"
                                            aria-label="<?= e($place['name']) ?> sil">
                                        <?= icon('trash') ?>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="admin-pagination" aria-label="Sayfalar">
            <?php if ($page > 1): ?>
                <a class="page-btn" href="<?= e($pageUrl($page - 1)) ?>" aria-label="Önceki sayfa"><?= icon('chevron-left') ?></a>
            <?php else: ?>
                <span class="page-btn is-disabled"><?= icon('chevron-left') ?></span>
            <?php endif; ?>

            <?php if ($windowStart > 1): ?>
                <a class="page-btn" href="<?= e($pageUrl(1)) ?>">1</a>
                <?php if ($windowStart > 2): ?><span class="page-dots">…</span><?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $windowStart; $i <= $windowEnd; $i++): ?>
                <?php if ($i === $page): ?>
                    <span class="page-btn is-active" aria-current="page"><?= e((string) $i) ?></span>
                <?php else: ?>
                    <a class="page-btn" href="<?= e($pageUrl($i)) ?>"><?= e((string) $i) ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($windowEnd < $pages): ?>
                <?php if ($windowEnd < $pages - 1): ?><span class="page-dots">…</span><?php endif; ?>
                <a class="page-btn" href="<?= e($pageUrl($pages)) ?>"><?= e((string) $pages) ?></a>
            <?php endif; ?>

            <?php if ($page < $pages): ?>
                <a class="page-btn" href="<?= e($pageUrl($page + 1)) ?>" aria-label="Sonraki sayfa"><?= icon('chevron-right') ?></a>
            <?php else: ?>
                <span class="page-btn is-disabled"><?= icon('chevron-right') ?></span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
