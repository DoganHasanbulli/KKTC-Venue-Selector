<?php
/**
 * ============================================================================
 *  views/layout.php  —  SİTENİN ORTAK İSKELETİ
 * ============================================================================
 *  Her genel sayfa (şu an ana sayfa) bu iskeletin içine yerleşir.
 *  Header, footer, tema düğmesi, favori/gün planı çekmeceleri ve script
 *  tanımları burada tek kez yazılır; sayfalar sadece kendi içeriklerini üretir.
 *
 *  Yeni tasarım kararları:
 *    • Marka işareti zar yerine pusula: "karar aracı" kimliği güçlenir.
 *    • Admin bağlantısı küçük bir kilit ikonuna indirildi; ziyaretçinin
 *      ana akışını bölmez, yine de erişilebilir kalır.
 *    • "Gün planı" çekmecesi, favorilerle aynı dili paylaşır.
 *
 *  Beklenen değişkenler:
 *    $content   → sayfa içeriği (view() fonksiyonu doldurur)
 *    $pageTitle → sekme başlığı (opsiyonel)
 * ============================================================================
 */

// --- Layout değişkenleri ---------------------------------------------------
// view() fonksiyonu sayfa verisini extract eder; burada eksik olanlar için
// güvenli varsayılanlar belirlenir.

// Sekme başlığı: sayfa vermezse uygulama adı kullanılır.
$title    = $pageTitle ?? config('app_name');
// Aktif menü anahtarı: nav bağlantısında is-active sınıfını belirler.
$nav      = $activeNav ?? '';
// Footer telif yılı: her istekte sunucu saatinden üretilir.
$year     = date('Y');
// Marka adı: config'ten okunur, yoksa "Nereye?" varsayılır.
$appName  = (string) config('app_name', 'Nereye?');
// Footer sloganı: boş olabilir, config'ten gelir.
$tagline  = (string) config('tagline', '');
?>
<!DOCTYPE html>
<!-- lang="tr": ekran okuyucu ve çeviri araçları için sayfa dili -->
<!-- data-theme="dark": varsayılan tema; aşağıdaki küçük script kayıtlı temayı uygular -->
<html lang="tr" data-theme="dark">
<head>
    <!-- Karakter seti ilk sırada olmalı: Türkçe karakterler bozulmasın -->
    <meta charset="utf-8">
    <!-- Mobilde genişlik cihaza uyar, kullanıcı yakınlaştırması engellenmez -->
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Sekme başlığı: $title daha önce e() ile kaçırılarak basılır -->
    <title><?= e($title) ?></title>
    <!-- Arama motoru ve paylaşım önizlemesi için sayfa özeti -->
    <meta name="description" content="Kuzey Kıbrıs’ta moduna, bütçene ve şehrine göre mekan seç; tek tuşla 2-3 duraklı gün planı oluştur.">
    <!-- Mobil tarayıcı çubuğunun rengi: koyu yeşil arka planla uyumlu -->
    <meta name="theme-color" content="#0a1412">
    <!-- CSRF jetonu: JS, POST isteklerinde bu değeri başlık olarak gönderir -->
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <!-- Favicon: harici dosya yerine gömülü SVG (zar emojisi) -->
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E%F0%9F%A7%AD%3C/text%3E%3C/svg%3E">

    <!-- Tema seçimini sayfa boyanmadan uygula (karanlık→aydınlık geçişinde titreme olmasın) -->
    <script>
        try {
            // Tarayıcıda saklanan tema anahtarı okunur; yalnızca "light" ise değiştirilir
            var savedTheme = localStorage.getItem('nereye-theme');
            if (savedTheme === 'light') document.documentElement.dataset.theme = 'light';
        } catch (e) {} // Gizli sekmede localStorage hata verirse varsayılan temayla devam et
    </script>

    <!-- Fraunces: editoryal başlıklar · DM Sans: okunaklı gövde metni -->
    <!-- preconnect: font sunucularına erken bağlantı, ilk boyamayı hızlandırır -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&display=swap" rel="stylesheet">

    <!-- Stil dosyaları asset() ile basılır: adrese son değişiklik zamanı eklenir,
         böylece dosya güncellenince tarayıcı önbelleği bayat kalmaz -->
    <link rel="stylesheet" href="<?= e(asset('assets/css/main.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/background.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/button.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/card.css')) ?>">
</head>
<!-- body üzerindeki data öznitelikleri, JS'in sunucu durumunu okumasını sağlar -->
<body
    class="site-body"
    data-base="<?= e(BASE_URL) ?>"
    data-page="<?= e($page ?? 'home') ?>"
    data-initial-city="<?= e($initialCity ?? '') ?>"
    data-initial-category="<?= e($initialCategory ?? '') ?>"
    data-initial-mood="<?= e($initialMood ?? '') ?>"
    data-initial-budget="<?= e((string) ($initialBudget ?? 0)) ?>"
    data-initial-open="<?= !empty($initialOpen) ? '1' : '0' ?>"
    data-total="<?= e((string) ($total ?? 0)) ?>"
>
<!-- data-base: API adreslerinin kökü · data-page: hangi sayfadayız
     data-initial-*: URL'den gelen filtreler, JS ilk durumu bunlarla kurar
     data-total: toplam aday sayısı, istemci tarafı hesaplarda kullanılır -->

<?php require BASE_PATH . '/views/partials/icons.php'; ?>
<!-- Yukarıdaki partial, SVG ikon sprite'ını basar; icon() fonksiyonu
     <use href="#i-ad"> ile bu tanımları kullanır. Tek kez yüklenir. -->

<!-- Dekoratif arka plan katmanı (fare ile hiçbir etkileşimi yok) -->
<div class="bg" aria-hidden="true">
    <!-- Kontur çizgileri, güneş diski, ızgara ve grain dokusu: hepsi sadece CSS -->
    <div class="bg__contour"></div>
    <div class="bg__sun"></div>
    <div class="bg__grid"></div>
    <div class="bg__noise"></div>
</div>

<!-- Klavye kullanıcısı için ilk odak hedefi: doğrudan ana içeriğe atlar.
     Normalde gizli, odaklanınca görünür olur. -->
<a class="skip-link" href="#main">İçeriğe geç</a>

<header class="site-header">
    <div class="container site-header__inner">
        <!-- Marka bağlantısı: aria-label, ikon + metin birleşimini tek anlamlı ada çevirir -->
        <a class="brand" href="<?= e(url('')) ?>" aria-label="<?= e($appName) ?> ana sayfa">
            <span class="brand__mark"><?= icon('compass') ?></span>
            <span class="brand__text">nereye<span class="brand__dot">?</span></span>
        </a>

        <!-- Ana menü: aria-label gezinme bölgesini adlandırır -->
        <nav class="site-nav" aria-label="Ana menü">
            <!-- is-active, $nav değerine göre sunucuda belirlenir (SEO ve ilk boyama) -->
            <a class="site-nav__link <?= $nav === 'explore' ? 'is-active' : '' ?>" href="#kesfet">Keşfet</a>
            <!-- Gün planı bir sayfa değil, JS çekmecesi olduğu için düğme -->
            <button class="site-nav__link" type="button" data-open-plan>Gün planı</button>
        </nav>

        <!-- Sağ üst eylemler: plan, favoriler, tema, admin -->
        <div class="site-header__actions">
            <!-- Plan düğmesi; sayaç rozeti plan boşken hidden kalır -->
            <button class="icon-btn" id="planOpen" type="button" aria-label="Gün planım" title="Gün planım" data-open-plan>
                <?= icon('route') ?>
                <span class="fav-count plan-count" id="planCount" hidden>0</span>
            </button>
            <!-- Favori düğmesi; rozet adedi JS ile güncellenir -->
            <button class="icon-btn" id="favOpen" type="button" aria-label="Favorilerim" title="Favorilerim">
                <?= icon('heart') ?>
                <span class="fav-count" id="favCount" hidden>0</span>
            </button>
            <!-- Tema anahtarı: iki ikon da DOM'da durur, CSS aktif olanı gösterir -->
            <button class="icon-btn" id="themeToggle" type="button" aria-label="Tema değiştir" title="Tema değiştir">
                <span class="theme-icon theme-icon--moon"><?= icon('moon') ?></span>
                <span class="theme-icon theme-icon--sun"><?= icon('sun') ?></span>
            </button>
            <!-- Admin girişi: ziyaretçi akışını bölmemek için yalnızca kilit ikonu -->
            <a class="icon-btn admin-link" href="<?= e(url('admin/login.php')) ?>" aria-label="Admin girişi" title="Admin girişi">
                <?= icon('lock') ?>
            </a>
        </div>
    </div>
</header>

<!-- Ana içerik: skip-link'in hedefi olan id="main" burada.
     $content, view() tarafından tamponlanan sayfa HTML'idir. -->
<main id="main" class="site-main">
    <?= $content ?>
</main>

<footer class="site-footer">
    <div class="container">
        <div class="site-footer__top">
            <!-- Sol: marka + slogan. $tagline config'ten gelir, boş olabilir -->
            <div class="site-footer__brand">
                <a class="brand brand--footer" href="<?= e(url('')) ?>">
                    <span class="brand__mark"><?= icon('compass') ?></span>
                    <span class="brand__text">nereye<span class="brand__dot">?</span></span>
                </a>
                <p><?= e($tagline) ?><br>Moduna göre seçen, açık olanı bilen şehir rehberi.</p>
            </div>
            <!-- Orta sütun: sayfa içi ve çekmece kısayolları -->
            <div class="site-footer__col">
                <h4>Keşfet</h4>
                <a href="#kesfet">Karar konsolu</a>
                <button type="button" data-open-plan>Gün planım</button>
                <button type="button" data-open-favorites>Favorilerim</button>
            </div>
            <!-- Sağ sütun: yönetim girişi ve kısa açıklama -->
            <div class="site-footer__col">
                <h4>Yönetim</h4>
                <a href="<?= e(url('admin/login.php')) ?>">Admin girişi</a>
                <span class="site-footer__muted">Mekan ekle, fotoğraf yükle, saati güncelle.</span>
            </div>
        </div>
        <!-- Alt satır: telif ve veri saklama notu -->
        <div class="site-footer__bottom">
            <span>© <?= e((string) $year) ?> <?= e($appName) ?> · Kuzey Kıbrıs</span>
            <!-- Kullanıcıya verinin sunucuda tutulmadığı açıkça söylenir -->
            <span>Favoriler ve planlar yalnızca bu tarayıcıda saklanır.</span>
        </div>
    </div>
</footer>

<!-- ===================== FAVORİLER ÇEKMECESİ ===================== -->
<!-- Çekmece kapalıyken aria-hidden="true": içeriği ekran okuyucudan gizler.
     Açma/kapatma işini main.js yapar. -->
<div class="drawer" id="favDrawer" aria-hidden="true">
    <!-- Yarı saydam örtü: tıklanınca çekmeceyi kapatır (data-close-fav) -->
    <div class="drawer__overlay" data-close-fav></div>
    <!-- Panel bir modal diyalogdur: role="dialog", aria-modal="true",
         başlığı aria-labelledby ile aşağıdaki h2'ye bağlanır -->
    <aside class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="favTitle">
        <header class="drawer__head">
            <div>
                <span class="eyebrow"><?= icon('heart') ?> Kaydedilenler</span>
                <h2 id="favTitle">Favorilerim</h2>
            </div>
            <!-- Kapat düğmesi: aria-label ikonun anlamını verir -->
            <button class="icon-btn" type="button" data-close-fav aria-label="Kapat"><?= icon('x') ?></button>
        </header>
        <!-- Liste boş başlar; main.js kayıtlı favorileri buraya basar -->
        <div class="drawer__body" id="favList"></div>
        <!-- Veri saklama politikası kısa bir notla hatırlatılır -->
        <p class="drawer__note"><?= icon('info') ?> Favoriler yalnızca bu tarayıcıda saklanır.</p>
    </aside>
</div>

<!-- ===================== GÜN PLANI ÇEKMECESİ ===================== -->
<!-- Favorilerle aynı çekmece dilini kullanır; ayrı kimlik ve kapatma kancaları var -->
<div class="drawer drawer--plan" id="planDrawer" aria-hidden="true">
    <div class="drawer__overlay" data-close-plan></div>
    <aside class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="planTitle">
        <header class="drawer__head">
            <div>
                <span class="eyebrow"><?= icon('route') ?> Gün rotası</span>
                <h2 id="planTitle">Gün planın</h2>
            </div>
            <button class="icon-btn" type="button" data-close-plan aria-label="Kapat"><?= icon('x') ?></button>
        </header>

        <div class="drawer__body" id="planBody">
            <!-- Planın editoryal başlığı ve toplam mesafe/süre özeti -->
            <!-- Plan yokken gizli; plan kurulunca JS görünür yapar -->
            <div class="plan-summary" id="planSummary" hidden>
                <h3 id="planSummaryTitle">Günün rotası</h3>
                <p id="planSummaryMeta"></p>
                <!-- Uyarı notu: yalnızca gerektiğinde (örn. bir durak kapalı) gösterilir -->
                <p class="plan-summary__note" id="planSummaryNote" hidden></p>
                <!-- Başlangıç saati seçimi: <label for> ile select'e bağlanır,
                     aria-label ise ekran okuyucuya ek bağlam verir -->
                <div class="plan-start">
                    <label for="planStart">Başlangıç</label>
                    <select id="planStart" aria-label="Plan başlangıç saati"></select>
                </div>
            </div>

            <!-- Boş durum: plan oluşturma eylemini buradan da başlatır -->
            <div class="plan-empty" id="planEmpty">
                <div class="plan-empty__compass"><?= icon('compass') ?></div>
                <h3>Henüz plan yok</h3>
                <p>Modunu seç, “Gün planı oluştur”a bas. Saatinde açık mekanlardan 2-3 durak hazırlayalım.</p>
                <button class="btn btn--primary" type="button" id="planEmptyCreate">
                    <?= icon('route') ?> Plan oluştur
                </button>
            </div>
            <!-- Durak listesi sıralıdır (1, 2, 3...); JS doldurana kadar gizli -->
            <ol class="plan-route" id="planList" hidden></ol>
        </div>

        <!-- Alt eylem çubuğu: plan kurulunca açılır, boşken gizli -->
        <footer class="plan-actions" id="planActions" hidden>
            <!-- Haritada aç: tüm durakları tek harita bağlantısında toplar -->
            <a class="btn btn--primary" id="planMaps" href="#" target="_blank" rel="noopener">
                <?= icon('map') ?> Haritada aç
            </a>
            <!-- Takvime ekle: .ics dosyasını indirir (download özniteliği) -->
            <a class="btn btn--ghost" id="planIcs" href="#" download>
                <?= icon('calendar') ?> Takvime ekle
            </a>
            <button class="btn btn--ghost" type="button" id="planShare">
                <?= icon('share') ?> Paylaş
            </button>
            <!-- Yenile: aynı filtrelerle yeni bir plan üretir -->
            <button class="btn btn--ghost" type="button" id="planRegen">
                <?= icon('refresh') ?> Yenile
            </button>
            <p class="plan-actions__note">
                <!-- Paylaşılan linkin sınırı dürüstçe belirtilir -->
                <span><?= icon('info') ?> Plan linki 3 durağa kadar taşınır.</span>
                <button class="plan-actions__clear" type="button" id="planClear">Temizle</button>
            </p>
        </footer>
    </aside>
</div>

<!-- Bildirimler (toast) burada birikir -->
<!-- aria-live="polite": yeni bildirimler okunur ama mevcut konuşmayı kesmez.
     aria-atomic="false": yalnızca eklenen toast duyurulur, tüm liste tekrar okunmaz -->
<div class="toast-stack" id="toasts" aria-live="polite" aria-atomic="false"></div>

<!-- Scriptler defer ile yüklenir: HTML ayrıştırmasını bloklamaz, sıra korunur.
     Bağımlılık sırası: api (istek katmanı) → reel (tambur) → card (sonuç kartı)
     → main (sayfa akışı). -->
<script src="<?= e(asset('assets/js/api.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/reel.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/card.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/main.js')) ?>" defer></script>
</body>
</html>
