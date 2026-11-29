<?php
/**
 * ============================================================================
 *  views/admin/place-form.php  —  MEKAN EKLE / DÜZENLE FORMU
 * ============================================================================
 *  Bölümler:
 *    1) Temel bilgiler (ad, kategori, şehir, açıklama, adres)
 *    2) Fiyat ve konum (fiyat seviyesi, koordinat, harita linki)
 *    3) Mod ve saatler (mod etiketleri, açılış/kapanış)
 *    4) İletişim (Instagram, telefon)
 *    5) Fotoğraf (yükleme / dış URL / kaldırma)
 *    6) Yan panel (yayın durumu, emoji, kaydet, istatistik)
 *
 *  Hatalı gönderimde $errors dolu gelir; değerler kaybolmaz.
 * ============================================================================
 */

$isEdit      = ($mode ?? 'create') === 'edit';
$errors      = $errors ?? [];
$imageMb     = (int) config('limits.image_mb', 5);
$imageSide   = (int) config('limits.image_side', 1600);
$imagePreview = place_image_url($place);

// Dış URL alanı: kayıtlı görsel http(s) ise onu göster
$imageUrlValue = (string) ($place['image_url'] ?? '');
if ($imageUrlValue === '' && !empty($place['image']) && preg_match('#^https?://#i', (string) $place['image'])) {
    $imageUrlValue = (string) $place['image'];
}

$emojiOptions = ['☕', '🍸', '🍽️', '🥘', '🍕', '🍔', '🥗', '🍰', '🎷', '🌊', '🌅', '🏛️', '🌿', '🔥', '🐟', '🍊', '🥖', '📍', '💎', '⭐'];
$priceOptions = [1 => 'Uygun', 2 => 'Orta', 3 => 'Premium'];

// Kayıtlı modları diziye çevir; formda checkbox olarak işaretlemek için.
$placeMoods = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) ($place['moods'] ?? ''))
)));
?>

<?php if ($errors !== []): ?>
    <div class="admin-alert admin-alert--error" role="alert">
        <?= icon('alert') ?>
        <span><strong><?= e((string) count($errors)) ?> alan</strong> kontrol edilmeli. İşaretli yerleri düzeltip tekrar kaydet.</span>
    </div>
<?php endif; ?>

<form class="admin-form" method="post" action="<?= e(url('admin/place-save.php')) ?>"
      enctype="multipart/form-data" autocomplete="off" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $place['id'] ?>">

    <div class="form-layout">
        <div class="form-main">

            <!-- 1) TEMEL BİLGİLER -->
            <section class="panel form-section">
                <header class="panel__head">
                    <div>
                        <h3><?= icon('info') ?> Temel bilgiler</h3>
                        <p>Kartın üstünde görünecek isim ve açıklama.</p>
                    </div>
                </header>

                <div class="form-grid">
                    <div class="field field--wide <?= isset($errors['name']) ? 'has-error' : '' ?>">
                        <label for="name">Mekan adı <span class="req">*</span></label>
                        <input type="text" id="name" name="name" maxlength="120" required
                               value="<?= e($place['name']) ?>" placeholder="Örn. Liman Kahvesi">
                        <?php if (isset($errors['name'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['name']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="field <?= isset($errors['category']) ? 'has-error' : '' ?>">
                        <label for="category">Kategori <span class="req">*</span></label>
                        <select id="category" name="category" required>
                            <option value="">Seç…</option>
                            <?php foreach (category_list() as $slug => $meta): ?>
                                <option value="<?= e($slug) ?>" <?= $place['category'] === $slug ? 'selected' : '' ?>>
                                    <?= e($meta['emoji']) ?> <?= e($meta['label']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['category'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['category']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="field <?= isset($errors['city']) ? 'has-error' : '' ?>">
                        <label for="city">Şehir <span class="req">*</span></label>
                        <select id="city" name="city" required>
                            <option value="">Seç…</option>
                            <?php foreach (city_list() as $city): ?>
                                <option value="<?= e($city) ?>" <?= $place['city'] === $city ? 'selected' : '' ?>>
                                    <?= e($city) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['city'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['city']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="field field--full <?= isset($errors['description']) ? 'has-error' : '' ?>">
                        <label for="description">Açıklama <span class="req">*</span></label>
                        <textarea id="description" name="description" rows="4" maxlength="800" required
                                  placeholder="Neden buraya gitmeli? Atmosferi, imza lezzeti, manzarası…"
                                  data-counter data-counter-target="descriptionCount"><?= e($place['description']) ?></textarea>
                        <div class="field__foot">
                            <?php if (isset($errors['description'])): ?>
                                <p class="field__error"><?= icon('alert') ?> <?= e($errors['description']) ?></p>
                            <?php else: ?>
                                <p class="field__hint">En az 10, en fazla 800 karakter. Samimi bir dil kullan.</p>
                            <?php endif; ?>
                            <span class="field__counter" id="descriptionCount"><?= e((string) mb_strlen((string) $place['description'])) ?> / 800</span>
                        </div>
                    </div>

                    <div class="field field--full <?= isset($errors['address']) ? 'has-error' : '' ?>">
                        <label for="address">Adres</label>
                        <input type="text" id="address" name="address" maxlength="200"
                               value="<?= e($place['address'] ?? '') ?>" placeholder="Örn. Kyrenia Antik Liman, Girne">
                        <?php if (isset($errors['address'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['address']) ?></p>
                        <?php else: ?>
                            <p class="field__hint">Kartta ve harita aramasında kullanılır.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- 2) FİYAT & KONUM -->
            <section class="panel form-section">
                <header class="panel__head">
                    <div>
                        <h3><?= icon('map') ?> Fiyat ve konum</h3>
                        <p>Harita linki boşsa koordinatlar kullanılır.</p>
                    </div>
                </header>

                <div class="form-grid">
                    <div class="field field--full <?= isset($errors['price_level']) ? 'has-error' : '' ?>">
                        <label>Fiyat seviyesi</label>
                        <div class="segmented">
                            <?php foreach ($priceOptions as $level => $label): ?>
                                <label class="segmented__item">
                                    <input type="radio" name="price_level" value="<?= $level ?>"
                                        <?= (int) $place['price_level'] === $level ? 'checked' : '' ?>>
                                    <span>
                                        <strong><?= e(price_label($level)) ?></strong>
                                        <em><?= e($label) ?></em>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?php if (isset($errors['price_level'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['price_level']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="field <?= isset($errors['lat']) ? 'has-error' : '' ?>">
                        <label for="lat">Enlem (lat)</label>
                        <input type="text" id="lat" name="lat" inputmode="decimal"
                               value="<?= e((string) ($place['lat'] ?? '')) ?>" placeholder="35.3414">
                        <?php if (isset($errors['lat'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['lat']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="field <?= isset($errors['lng']) ? 'has-error' : '' ?>">
                        <label for="lng">Boylam (lng)</label>
                        <input type="text" id="lng" name="lng" inputmode="decimal"
                               value="<?= e((string) ($place['lng'] ?? '')) ?>" placeholder="33.3199">
                        <?php if (isset($errors['lng'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['lng']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="field field--full <?= isset($errors['map_url']) ? 'has-error' : '' ?>">
                        <label for="map_url">Google Maps linki</label>
                        <input type="url" id="map_url" name="map_url"
                               value="<?= e($place['map_url'] ?? '') ?>" placeholder="https://maps.app.goo.gl/…">
                        <div class="field__foot">
                            <?php if (isset($errors['map_url'])): ?>
                                <p class="field__error"><?= icon('alert') ?> <?= e($errors['map_url']) ?></p>
                            <?php else: ?>
                                <p class="field__hint">
                                    <?= icon('info') ?> Boş bırakırsan koordinatlardan otomatik üretilir.
                                </p>
                            <?php endif; ?>
                            <a class="field__link" href="https://www.google.com/maps" target="_blank" rel="noopener">
                                Maps’ten link al <?= icon('external') ?>
                            </a>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 3) MOD & ÇALIŞMA SAATLERİ -->
            <section class="panel form-section">
                <header class="panel__head">
                    <div>
                        <h3><?= icon('sparkles') ?> Mod ve saatler</h3>
                        <p>Kullanıcılar “bugün nasıl bir gün?” sorusuna göre mekan arıyor.</p>
                    </div>
                </header>

                <div class="form-grid">
                    <div class="field field--full <?= isset($errors['moods']) ? 'has-error' : '' ?>">
                        <label>Mod etiketleri <span class="req">*</span></label>
                        <div class="mood-picker">
                            <?php foreach (mood_list() as $moodSlug => $moodMeta): ?>
                                <label class="mood-pick" style="--mood-color: <?= e($moodMeta['color']) ?>">
                                    <input type="checkbox" name="moods[]" value="<?= e($moodSlug) ?>"
                                        <?= in_array($moodSlug, $placeMoods, true) ? 'checked' : '' ?>>
                                    <span>
                                        <em><?= e($moodMeta['emoji']) ?></em>
                                        <strong><?= e($moodMeta['label']) ?></strong>
                                        <small><?= e($moodMeta['desc'] ?? '') ?></small>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?php if (isset($errors['moods'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['moods']) ?></p>
                        <?php else: ?>
                            <p class="field__hint">En az bir tane seç. Birden fazla seçebilirsin.</p>
                        <?php endif; ?>
                    </div>

                    <div class="field <?= isset($errors['opens_at']) ? 'has-error' : '' ?>">
                        <label for="opens_at">Açılış saati</label>
                        <input type="time" id="opens_at" name="opens_at"
                               value="<?= e(substr((string) ($place['opens_at'] ?? ''), 0, 5)) ?>">
                        <?php if (isset($errors['opens_at'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['opens_at']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="field <?= isset($errors['closes_at']) ? 'has-error' : '' ?>">
                        <label for="closes_at">Kapanış saati</label>
                        <input type="time" id="closes_at" name="closes_at"
                               value="<?= e(substr((string) ($place['closes_at'] ?? ''), 0, 5)) ?>">
                        <?php if (isset($errors['closes_at'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['closes_at']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="field field--full">
                        <p class="field__hint">
                            <?= icon('info') ?>
                            Saatleri boş bırakırsan “şimdi açık” filtresinde görünmez.
                            Kapanış açılıştan küçükse gece yarısını aştığı kabul edilir (18:00 → 02:00).
                        </p>
                    </div>
                </div>
            </section>

            <!-- 4) İLETİŞİM -->
            <section class="panel form-section">
                <header class="panel__head">
                    <div>
                        <h3><?= icon('instagram') ?> İletişim & sosyal</h3>
                        <p>Opsiyonel. Kart üzerinde aksiyon olarak görünür.</p>
                    </div>
                </header>

                <div class="form-grid">
                    <div class="field <?= isset($errors['instagram']) ? 'has-error' : '' ?>">
                        <label for="instagram">Instagram</label>
                        <div class="input-wrap">
                            <span class="input-wrap__icon">@</span>
                            <input type="text" id="instagram" name="instagram" maxlength="60"
                                   value="<?= e($place['instagram'] ?? '') ?>" placeholder="mekanadi">
                        </div>
                        <?php if (isset($errors['instagram'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['instagram']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="field <?= isset($errors['phone']) ? 'has-error' : '' ?>">
                        <label for="phone">Telefon</label>
                        <input type="text" id="phone" name="phone" maxlength="30"
                               value="<?= e($place['phone'] ?? '') ?>" placeholder="+90 533 000 00 00">
                        <?php if (isset($errors['phone'])): ?>
                            <p class="field__error"><?= icon('alert') ?> <?= e($errors['phone']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- 5) FOTOĞRAF -->
            <section class="panel form-section">
                <header class="panel__head">
                    <div>
                        <h3><?= icon('image') ?> Fotoğraf</h3>
                        <p>Yükleme yaparsan dış URL yok sayılır.</p>
                    </div>
                </header>

                <label class="dropzone <?= isset($errors['image_file']) ? 'has-error' : '' ?>" id="dropzone" for="imageFile">
                    <input type="file" id="imageFile" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif" hidden
                           data-max-mb="<?= e((string) $imageMb) ?>">

                    <span class="dropzone__preview" id="dropPreview" style="--cat: var(--accent)">
                        <img id="dropImage" alt=""
                             <?= $imagePreview ? 'src="' . e($imagePreview) . '"' : 'hidden' ?>
                             onerror="this.hidden=true;">
                        <span id="dropEmoji" <?= $imagePreview ? 'hidden' : '' ?>><?= e($place['emoji'] ?: '📍') ?></span>
                    </span>

                    <span class="dropzone__copy">
                        <strong><?= icon('upload') ?> Fotoğraf yükle veya sürükle</strong>
                        <span>JPG, PNG, WEBP veya GIF · en fazla <?= e((string) $imageMb) ?> MB</span>
                        <span class="dropzone__browse">Dosya seç</span>
                    </span>
                    <span class="dropzone__filename" id="dropFilename"></span>
                </label>

                <?php if (isset($errors['image_file'])): ?>
                    <p class="field__error"><?= icon('alert') ?> <?= e($errors['image_file']) ?></p>
                <?php endif; ?>

                <p class="field__hint">
                    <?= icon('info') ?> Yüklenen fotoğraflar otomatik olarak en fazla <?= e((string) $imageSide) ?>px’e küçültülür.
                </p>

                <div class="field <?= isset($errors['image_url']) ? 'has-error' : '' ?>" style="margin-top: 18px;">
                    <label for="image_url">veya dış fotoğraf adresi</label>
                    <input type="url" id="image_url" name="image_url"
                           value="<?= e($imageUrlValue) ?>" placeholder="https://images.unsplash.com/…">
                    <?php if (isset($errors['image_url'])): ?>
                        <p class="field__error"><?= icon('alert') ?> <?= e($errors['image_url']) ?></p>
                    <?php endif; ?>
                </div>

                <?php if (!empty($place['image'])): ?>
                    <label class="checkline">
                        <input type="checkbox" name="remove_image" value="1">
                        <span>Mevcut fotoğrafı kaldır</span>
                    </label>
                <?php endif; ?>
            </section>
        </div>

        <!-- YAN PANEL -->
        <aside class="form-side">
            <section class="panel form-section">
                <header class="panel__head">
                    <div>
                        <h3><?= icon('sliders') ?> Yayın durumu</h3>
                        <p>Site davranışını buradan kontrol et.</p>
                    </div>
                </header>

                <div class="toggle-list">
                    <label class="toggle-row">
                        <span class="toggle-row__copy">
                            <strong>Yayında</strong>
                            <em>Kapatırsan rastgele seçimde çıkmaz.</em>
                        </span>
                        <span class="switch">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" <?= (int) $place['is_active'] === 1 ? 'checked' : '' ?>>
                            <span class="switch__track"></span>
                        </span>
                    </label>

                    <label class="toggle-row">
                        <span class="toggle-row__copy">
                            <strong>Öne çıkan</strong>
                            <em>1.75× daha fazla çıkma şansı.</em>
                        </span>
                        <span class="switch switch--violet">
                            <input type="hidden" name="is_featured" value="0">
                            <input type="checkbox" name="is_featured" value="1" <?= (int) $place['is_featured'] === 1 ? 'checked' : '' ?>>
                            <span class="switch__track"></span>
                        </span>
                    </label>

                    <label class="toggle-row">
                        <span class="toggle-row__copy">
                            <strong>Gizli hazine</strong>
                            <em>0.7× şans, kartta özel rozet.</em>
                        </span>
                        <span class="switch switch--gem">
                            <input type="hidden" name="is_hidden_gem" value="0">
                            <input type="checkbox" name="is_hidden_gem" value="1" <?= (int) $place['is_hidden_gem'] === 1 ? 'checked' : '' ?>>
                            <span class="switch__track"></span>
                        </span>
                    </label>
                </div>

                <div class="field" style="margin-top: 18px;">
                    <label for="emoji">Kart emojisi</label>
                    <input type="text" id="emoji" name="emoji" maxlength="8"
                           value="<?= e($place['emoji'] ?: '📍') ?>" placeholder="📍">
                    <div class="emoji-grid">
                        <?php foreach ($emojiOptions as $emoji): ?>
                            <button class="emoji-btn" type="button" data-emoji="<?= e($emoji) ?>"
                                    aria-label="<?= e($emoji) ?> seç"><?= e($emoji) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <p class="field__hint">Fotoğraf yoksa bu emoji gösterilir.</p>
                </div>
            </section>

            <section class="panel form-actions">
                <button class="btn btn--primary btn--block" type="submit">
                    <?= icon('check') ?> <?= $isEdit ? 'Değişiklikleri kaydet' : 'Mekanı ekle' ?>
                </button>
                <a class="btn btn--ghost btn--block" href="<?= e(url('admin/places.php')) ?>">
                    <?= icon('x') ?> Vazgeç
                </a>

                <?php if ($isEdit): ?>
                    <a class="btn btn--ghost btn--block" href="<?= e(url('')) ?>" target="_blank" rel="noopener">
                        <?= icon('external') ?> Siteyi aç
                    </a>
                <?php endif; ?>
            </section>

            <?php if ($isEdit): ?>
                <section class="panel form-section">
                    <header class="panel__head">
                        <div><h3><?= icon('chart') ?> İstatistik</h3></div>
                    </header>
                    <div class="side-stats">
                        <div><strong><?= e((string) $place['shown_count']) ?></strong><span>gösterim</span></div>
                        <div><strong><?= e((string) $place['go_count']) ?></strong><span>gidiyorum</span></div>
                    </div>
                    <p class="field__hint" style="margin-top: 12px;">
                        Eklendi: <?= e(nice_date($place['created_at'] ?? null)) ?><br>
                        Güncellendi: <?= e(nice_date($place['updated_at'] ?? null)) ?>
                    </p>
                </section>
            <?php endif; ?>

            <section class="panel form-section panel--tips">
                <header class="panel__head">
                    <div><h3><?= icon('sparkles') ?> İpuçları</h3></div>
                </header>
                <ul class="tips-list">
                    <li><?= icon('check') ?> Kısa ve samimi açıklamalar daha çok tıklanır.</li>
                    <li><?= icon('check') ?> Fotoğraf yatay (16:10) en iyi görünür.</li>
                    <li><?= icon('check') ?> Koordinatı doldurursan yol tarifi tek tıkla açılır.</li>
                    <li><?= icon('check') ?> Instagram’ı @ olmadan yaz.</li>
                </ul>
            </section>
        </aside>
    </div>
</form>

<?php if ($isEdit): ?>
    <section class="panel danger-zone">
        <div class="danger-zone__copy">
            <h3><?= icon('alert') ?> Tehlikeli bölge</h3>
            <p>Bu mekanı silmek istatistiklerini ve yüklediğin fotoğrafı da siler. Bu işlem geri alınamaz.</p>
        </div>
        <form method="post" action="<?= e(url('admin/place-delete.php')) ?>"
              data-confirm="“<?= e($place['name']) ?>” kalıcı olarak silinsin mi?">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $place['id'] ?>">
            <button class="btn btn--danger" type="submit"><?= icon('trash') ?> Mekanı sil</button>
        </form>
    </section>
<?php endif; ?>
