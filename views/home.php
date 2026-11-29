<?php
/**
 * ============================================================================
 *  views/home.php  —  ANA SAYFA İÇERİĞİ
 * ============================================================================
 *  Yeni yapı bilinçli olarak kısa:
 *    1) Hero      → tek cümlelik vaat + "günün rotası" posteri
 *    2) Konsol    → mod, şehir, tür, bütçe, "şimdi açık" + zar + sonuç
 *    3) Neden biz → tek satırlık üç fark (pazarlama duvarı değil)
 *
 *  Kaldırılanlar: "üç adımda karar", algoritma kartı, vitrin ve admin CTA.
 *  Amaç: kullanıcıyı karar vermekten alıkoyan her fazlalığı silmek.
 *
 *  Beklenen veriler public/index.php'den gelir:
 *    $cities, $categories, $moods, $total, $openNow, $cityCount,
 *    $categoryCount, $moodCount, $stats, $reelInitial, $initialCity,
 *    $initialCategory, $initialMood, $initialBudget, $initialOpen,
 *    $initialNear, $initialLat, $initialLng, $initialRadius
 * ============================================================================
 */

// --- View'e gelen değerlerin güvenli varsayılanları -------------------------
// Aşağıdaki satırlar yalnızca eksik veri durumunda devreye girer; böylece
// layout ve JS aynı anahtarları her zaman bulur.

// Slot tamburunun ilk karede göstereceği mekan isimleri (controller gönderir).
$reelInitial    = $reelInitial ?? [];
// Bütçe seviyesi: 0 = "fark etmez", 1-3 = Uygun / Orta / Premium.
$initialBudget  = (int) ($initialBudget ?? 0);
// "Şimdi açık" filtresi: URL'den bool gelir, boşsa kapalı kabul edilir.
$initialOpen    = !empty($initialOpen);
// "Yakınımdaki" filtresi: yalnızca geçerli koordinat varsa açıktır.
$initialNear    = !empty($initialNear);
// Konum koordinatları: filtre kapalıyken null, açıkken float değer.
$initialLat     = $initialLat ?? null;
$initialLng     = $initialLng ?? null;
// Yarıçap (km): URL'de yoksa config'teki varsayılan (near.radius_km).
$initialRadius  = (float) ($initialRadius ?? config('near.radius_km', 15));
?>

<!-- ============================ 1) HERO ============================ -->
<!-- Açılış bölümü: solda tek cümlelik vaat, sağda ürün akışını anlatan
     dekoratif poster. Amaç, kaydırmadan "ne işe yarar" sorusunu yanıtlamak. -->
<section class="hero">
    <!-- .container: içeriği ortalayan, genişliği sınırlayan ortak sarmalayıcı -->
    <div class="container hero__inner">
        <!-- Sol sütun: başlık, açıklama, sayaçlar ve ana eylem düğmeleri -->
        <div class="hero__copy">
            <!-- Üst etiket: canlı nokta (CSS animasyonu) + konumlandırma cümlesi -->
            <span class="eyebrow">
                <span class="pulse-dot"></span>
                Kuzey Kıbrıs · karar aracı
            </span>

            <!-- Ana başlık: <br> ile iki satıra bölünür, "nereye" italik vurgulanır -->
            <h1 class="hero__title">
                Bugün<br>
                <em>nereye</em> gidiyoruz?
            </h1>

            <!-- Değer önerisi: kategori listesi değil, ruh hali + gerçek mekan -->
            <p class="hero__lead">
                Kategori listesine değil, bugünkü ruh haline göre seç. Modunu söyle,
                zarı at; açık olan, bütçene uyan gerçek bir mekan çıksın.
            </p>

            <!-- Sunucudan gelen sayaçlar ($total, $cityCount, $moodCount).
                 e() ile kaçırılır; sayılar PHP'de hesaplanıp hazır metin iner. -->
            <div class="hero__meta">
                <span><strong><?= e((string) $total) ?></strong> mekan</span>
                <span><strong><?= e((string) $cityCount) ?></strong> şehir</span>
                <span><strong><?= e((string) $moodCount) ?></strong> mod</span>
                <!-- Gerçek saatten hesaplanan sayı: kaç mekan şu anda açık -->
                <span class="hero__meta-open"><strong><?= e((string) ($openNow ?? 0)) ?></strong> şimdi açık</span>
            </div>

            <!-- İki ana eylem: sayfa içi bağlantı + JS ile açılan çekmece -->
            <div class="hero__cta">
                <!-- #kesfet, aşağıdaki karar konsoluna kaydırır (bölüm kimliği) -->
                <a class="btn btn--primary btn--lg" href="#kesfet">
                    <?= icon('compass') ?> Karar masasına geç
                </a>
                <!-- data-open-plan: main.js bu düğmeyi dinleyip gün planı çekmecesini açar -->
                <button class="btn btn--ghost btn--lg" type="button" data-open-plan>
                    <?= icon('route') ?> Gün planı
                </button>
            </div>
        </div>

        <!-- Dekoratif "günün rotası" posteri: ürünün ne yaptığını tek bakışta anlatır -->
        <!-- aria-hidden: tamamen süs olduğu için ekran okuyucular atlar -->
        <div class="hero__poster" aria-hidden="true">
            <div class="poster">
                <!-- Poster başlığı: solda başlık, sağda seri numarası (süsleme) -->
                <div class="poster__head">
                    <span>GÜNÜN ROTASI</span>
                    <span>NO. 01</span>
                </div>

                <!-- Üç durak, uygulamadaki gerçek akışı özetler: mod, zar, rota -->
                <div class="poster__route">
                    <!-- 01: kullanıcının ruh halini seçtiği adım -->
                    <div class="poster__stop">
                        <span class="poster__dot">01</span>
                        <div><strong>Modunu seç</strong><em>Sakin · Romantik · Canlı</em></div>
                    </div>
                    <!-- 02: ağırlıklı rastgele seçim (zar) adımı -->
                    <div class="poster__stop">
                        <span class="poster__dot">02</span>
                        <div><strong>Zarı at</strong><em>Adil dağıtım, sürprizli sonuç</em></div>
                    </div>
                    <!-- 03: seçilenlerden gün planı kurma adımı -->
                    <div class="poster__stop">
                        <span class="poster__dot">03</span>
                        <div><strong>Rotayı kur</strong><em>2-3 durak, tek link</em></div>
                    </div>
                </div>

                <!-- Alt bilgi: marka imzası ve pusula ikonu -->
                <div class="poster__foot">
                    <span class="poster__brand">nereye?</span>
                    <span class="poster__compass"><?= icon('compass') ?></span>
                </div>
            </div>

            <!-- Posterin dışındaki iki süs öğesi: damga yazısı ve güneş diski -->
            <span class="poster__stamp">İYİ SEÇİM</span>
            <span class="poster__sun"></span>
        </div>
    </div>
</section>

<!-- ========================= 2) KARAR KONSOLU ========================= -->
<!-- id="kesfet", hero ve menüdeki #kesfet bağlantılarının hedefidir.
     Tüm filtreler ve şans makinesi bu bölümün içinde yaşar. -->
<section class="explorer" id="kesfet">
    <div class="container">
        <div class="console">

            <!-- Konsol başlığı: soru + kısa yönerge + iki canlı rozet -->
            <header class="console__head">
                <div>
                    <!-- icon() her zaman aria-hidden üretir; metin okunur kalır -->
                    <span class="eyebrow"><?= icon('compass') ?> Karar konsolu</span>
                    <h2>Bugün nasıl bir gün olsun?</h2>
                    <p>Önce modunu seç. İstersen şehir, tür ve bütçeyle daralt.</p>
                </div>

                <!-- İki canlı rozet: aday sayısı ve gerçek saatten gelen
                     "şimdi açık" sayısı. İkisi de sunucuda hesaplanır. -->
                <div class="console__pills">
                    <!-- id="poolPill": JS filtre değişince aday sayısını buraya yazar -->
                    <span class="pool-pill" id="poolPill"><?= e((string) $total) ?> aday</span>
                    <span class="live-pill" title="Tüm adada şu anda açık olan mekan sayısı">
                        <!-- Nokta sadece görsel durum göstergesi, metin zaten sayıyı söyler -->
                        <span class="live-pill__dot" aria-hidden="true"></span>
                        Adada <?= e((string) ($openNow ?? 0)) ?> açık
                    </span>
                </div>
            </header>

            <!-- Mod seçimi: uygulamanın asıl farkı. Tekrar tıklayınca seçim kalkar. -->
            <!-- role="group" + aria-label, düğme grubunu ekran okuyucuda adlandırır -->
            <div class="mood-grid" id="moodChips" role="group" aria-label="Mod filtresi">
                <?php foreach ($moods as $mood): ?>
                    <!-- Her mod bir düğme: seçiliyse is-active sınıfı ve aria-pressed=true.
                         style niteliğindeki CSS değişkeni rengi besler; emoji, etiket
                         ve açıklama sunucudan e() ile kaçırılarak gelir. -->
                    <button class="mood-btn <?= $initialMood === $mood['slug'] ? 'is-active' : '' ?>"
                            type="button"
                            data-mood="<?= e($mood['slug']) ?>"
                            aria-pressed="<?= $initialMood === $mood['slug'] ? 'true' : 'false' ?>"
                            style="--mood: <?= e($mood['color']) ?>">
                        <span class="mood-btn__emoji"><?= e($mood['emoji']) ?></span>
                        <span class="mood-btn__label"><?= e($mood['label']) ?></span>
                        <span class="mood-btn__desc"><?= e($mood['desc']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <!-- İkincil filtreler: tek satırda, gereksiz açıklama yok -->
            <!-- Üç blok: şehir, tür, bütçe + iki aç/kapa düğmesi -->
            <div class="filter-bar">
                <!-- Şehir bloğu -->
                <div class="filter-block">
                    <span class="filter-block__label"><?= icon('pin') ?> Şehir</span>
                    <!-- Yatay kaydırma sınıfı: dar ekranda çip şeridi kaydırılabilir olur -->
                    <div class="chips chips--scroll" id="cityChips" role="group" aria-label="Şehir filtresi">
                        <!-- Boş değerli "Tüm ada" çipi filtreyi sıfırlar -->
                        <button class="chip <?= $initialCity === '' ? 'is-active' : '' ?>"
                                type="button" data-city="" aria-pressed="<?= $initialCity === '' ? 'true' : 'false' ?>">
                            Tüm ada
                        </button>
                        <?php foreach ($cities as $city): ?>
                            <!-- data-city: JS'in okuduğu filtre değeri (şehir adı).
                                 count === 0 ise bu şehirde mekan yok; düğme disabled olur. -->
                            <button class="chip <?= $initialCity === $city['name'] ? 'is-active' : '' ?>"
                                    type="button"
                                    data-city="<?= e($city['name']) ?>"
                                    aria-pressed="<?= $initialCity === $city['name'] ? 'true' : 'false' ?>"
                                    <?= $city['count'] === 0 ? 'disabled' : '' ?>>
                                <?= e($city['name']) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Tür (kategori) bloğu -->
                <div class="filter-block">
                    <span class="filter-block__label"><?= icon('sparkles') ?> Tür</span>
                    <div class="chips" id="categoryChips" role="group" aria-label="Kategori filtresi">
                        <!-- "Hepsi" = kategori filtresi yok -->
                        <button class="chip <?= $initialCategory === '' ? 'is-active' : '' ?>"
                                type="button" data-category="" aria-pressed="<?= $initialCategory === '' ? 'true' : 'false' ?>">
                            Hepsi
                        </button>
                        <?php foreach ($categories as $cat): ?>
                            <!-- Kategori çipi ve renk değişkeni: türe özel renk vurgusu.
                                 Emoji ve etiket doğrudan config'ten gelir. -->
                            <button class="chip chip--cat <?= $initialCategory === $cat['slug'] ? 'is-active' : '' ?>"
                                    type="button"
                                    data-category="<?= e($cat['slug']) ?>"
                                    aria-pressed="<?= $initialCategory === $cat['slug'] ? 'true' : 'false' ?>"
                                    style="--chip-color: <?= e($cat['color']) ?>"
                                    <?= $cat['count'] === 0 ? 'disabled' : '' ?>>
                                <span class="chip__emoji"><?= e($cat['emoji']) ?></span>
                                <?= e($cat['label']) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Bütçe + iki aç/kapa düğmesi aynı satırda -->
                <div class="filter-block filter-block--inline">
                    <span class="filter-block__label"><?= icon('chart') ?> Bütçe</span>
                    <div class="chips" id="budgetChips" role="group" aria-label="Bütçe filtresi">
                        <!-- 0 = bütçe kısıtı yok -->
                        <button class="chip <?= $initialBudget === 0 ? 'is-active' : '' ?>"
                                type="button" data-budget="0" aria-pressed="<?= $initialBudget === 0 ? 'true' : 'false' ?>">
                            Fark etmez
                        </button>
                        <!-- 1-3 arası seviyeler sabit: price_label() ₺ işaretlerini,
                             yanındaki <em> ise okunur adı (Uygun/Orta/Premium) yazar. -->
                        <?php foreach ([1 => 'Uygun', 2 => 'Orta', 3 => 'Premium'] as $level => $label): ?>
                            <button class="chip <?= $initialBudget === $level ? 'is-active' : '' ?>"
                                    type="button" data-budget="<?= $level ?>"
                                    aria-pressed="<?= $initialBudget === $level ? 'true' : 'false' ?>">
                                <?= e(price_label($level)) ?> <em><?= e($label) ?></em>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <!-- "Şimdi açık" anahtarı: kapalı/açık durumu aria-pressed ile bildirilir,
                         nokta (dot) sadece görsel durum işaretidir. -->
                    <button class="open-toggle <?= $initialOpen ? 'is-active' : '' ?>" id="openToggle"
                            type="button" aria-pressed="<?= $initialOpen ? 'true' : 'false' ?>">
                        <span class="open-toggle__dot"></span>
                        Şimdi açık
                    </button>

                    <!-- Konum izni verilirse yalnızca yakındaki mekanlar gelir.
                         İzin reddedilirse filtre açılmaz; sessizce tüm adaya
                         dönmek kullanıcıyı yanıltırdı. -->
                    <!-- data-radius: JS sorguya eklenecek km değeri.
                         title, fareyle üzerine gelince yarıçapı açıklar.
                         Düğme metni (nearToggleText) JS tarafından güncellenir. -->
                    <button class="open-toggle near-toggle <?= $initialNear ? 'is-active' : '' ?>"
                            id="nearToggle" type="button"
                            aria-pressed="<?= $initialNear ? 'true' : 'false' ?>"
                            data-radius="<?= e((string) $initialRadius) ?>"
                            title="Konumunu kullanarak <?= e((string) (int) $initialRadius) ?> km içindeki mekanları göster">
                        <?= icon('locate') ?>
                        <span id="nearToggleText">Yakınımdaki</span>
                    </button>
                </div>
            </div>

            <!-- Oyun alanı: solda şans makinesi, sağda sonuç sahnesi -->
            <div class="play-grid">

                <!-- ------------------- SOL: ŞANS MAKİNESİ ------------------- -->
                <!-- Zar atma, gün planı ve durum mesajları bu sütunda toplanır -->
                <div class="machine">
                    <div class="machine__head">
                        <div>
                            <!-- Kicker: küçük üst başlık, ikon dekoratif -->
                            <span class="machine__kicker"><?= icon('dice') ?> Şans makinesi</span>
                            <h3>Zarı at, gerisini bırak</h3>
                        </div>
                    </div>

                    <!-- Slot penceresi: isimler 3B tambur gibi döner.
                         Dekoratif olduğu için ekran okuyuculardan gizlenir;
                         seçim sonucu canlı bölgede (pickStatus) duyurulur. -->
                    <div class="reel-window">
                        <!-- Işık ve gölge katmanları: sadece CSS efekti -->
                        <div class="reel-window__glow" aria-hidden="true"></div>
                        <!-- aria-hidden: dönen isimler sürekli değiştiği için okunmaz -->
                        <div class="reel" id="reel" aria-hidden="true">
                            <div class="reel__track" id="reelTrack">
                                <!-- Sunucu isim göndermediyse yükleme metni gösterilir;
                                     aksi halde her isim bir tambur öğesi olur.
                                     JS animasyon sırasında bu listeyi yeniden doldurur. -->
                                <?php if ($reelInitial === []): ?>
                                    <div class="reel__item">Mekanlar yükleniyor…</div>
                                <?php else: ?>
                                    <?php foreach ($reelInitial as $reelName): ?>
                                        <div class="reel__item"><?= e($reelName) ?></div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <!-- Üst/alt solma maskeleri: tamburun kenarlarda kaybolmasını sağlar -->
                        <div class="reel-window__fade reel-window__fade--top" aria-hidden="true"></div>
                        <div class="reel-window__fade reel-window__fade--bottom" aria-hidden="true"></div>
                        <!-- Yan ışık huzmeleri -->
                        <span class="reel-window__beam reel-window__beam--left" aria-hidden="true"></span>
                        <span class="reel-window__beam reel-window__beam--right" aria-hidden="true"></span>
                        <!-- Seçim hattının iki ucundaki küçük oklar:
                             kazananın oturacağı bandı işaret eder. -->
                        <span class="reel-window__pointer reel-window__pointer--left" aria-hidden="true"></span>
                        <span class="reel-window__pointer reel-window__pointer--right" aria-hidden="true"></span>
                        <!-- Sonuç anında kısa süre parlayan film efekti -->
                        <span class="reel-window__flash" aria-hidden="true"></span>
                    </div>

                    <!-- Ana zar düğmesi: orb ikonu + etiket + klavye kısayolu ipucu.
                         Kısayolun kendisi main.js içinde dinlenir. -->
                    <button class="pick-btn" id="pickBtn" type="button">
                        <span class="pick-btn__orb"><?= icon('dice') ?></span>
                        <!-- id="pickLabel": JS animasyon sırasında metni değiştirir -->
                        <span class="pick-btn__label" id="pickLabel">Rastgele Seç</span>
                        <kbd>boşluk</kbd>
                    </button>

                    <!-- Gün planı kısayolu: 2-3 duraklı plan üretimini başlatır -->
                    <button class="plan-cta" id="planCreate" type="button">
                        <span class="plan-cta__icon"><?= icon('route') ?></span>
                        <span class="plan-cta__copy">
                            <strong>Gün planı oluştur</strong>
                            <em>2-3 durak · varış saatli · takvime ekle</em>
                        </span>
                        <!-- Küçük ok ikonu yönü gösterir, metin zaten eylemi anlatır -->
                        <?= icon('arrow-right', 'icon--sm') ?>
                    </button>

                    <!-- Algoritmanın dürüst açıklaması: az gösterilenler daha çok çıkar -->
                    <p class="machine__foot">
                        <?= icon('sparkles') ?>
                        Az önerilen mekanların çıkma şansı daha yüksek.
                    </p>
                    <!-- Canlı bölge: seçim sonucu buraya yazılır, ekran okuyucu anında duyurur.
                         role="status" + aria-live="polite" görsel sonucu erişilebilir kılar. -->
                    <p class="machine__status" id="pickStatus" role="status" aria-live="polite"></p>

                    <!-- JavaScript kapalıysa kullanıcıyı sessiz bırakma: kısa uyarı -->
                    <noscript>
                        <p class="machine__status is-error">Rastgele seçim için JavaScript gerekiyor.</p>
                    </noscript>
                </div>

                <!-- ------------------- SAĞ: SONUÇ ------------------- -->
                <!-- Sahne: başta boş durum görünür, JS sonucu buraya yazar -->
                <div class="stage" id="stage">

                    <!-- Boş durum: ilk seçimden önce kullanıcıya ne yapacağını anlatır.
                         JS ilk sonuçta bu bloğu gizler. -->
                    <div class="empty-state" id="emptyState">
                        <span class="empty-state__tag">Şans makinesi hazır</span>
                        <div class="empty-state__orb"><?= icon('compass') ?></div>
                        <h3>Karar senin</h3>
                        <p>Modunu seç, “Rastgele Seç”e bas. Gerisini şansa bırak.</p>
                        <!-- Klavye kısayolu ipucu; <kbd> tuş adını semantik olarak işaretler -->
                        <span class="empty-state__hint">
                            İpucu: <kbd>boşluk</kbd> tuşu da zarı atar
                        </span>
                    </div>

                    <!-- Sonuç kartı: ilk seçime kadar hidden.
                         aria-labelledby="resultName", kartın erişilebilir adını
                         aşağıdaki <h2 id="resultName"> üzerinden alır. -->
                    <article class="result" id="result" hidden aria-labelledby="resultName">
                        <!-- Görsel alan: fotoğraf gelene kadar emoji yer tutucu gösterilir -->
                        <div class="result__media" id="resultMedia">
                            <div class="result__placeholder" id="resultPlaceholder">
                                <span id="resultEmoji">🎲</span>
                            </div>
                            <!-- Sonuç görseli: gizliyken de yüklenebilmesi için lazy DEĞİL.
                                 Yükleme bitince card.js görseli gösterir. -->
                            <!-- alt="" çünkü görsel dekoratif; mekan adı zaten kart başlığında -->
                            <img id="resultImage" alt="" loading="eager" hidden>
                            <!-- Karartma katmanı: üstündeki rozetlerin okunmasını sağlar -->
                            <div class="result__shade"></div>

                            <!-- Kategori ve "gizli hazine" rozetleri -->
                            <div class="result__badges">
                                <span class="badge badge--cat" id="resultCategory">
                                    <span id="resultCategoryEmoji">☕</span>
                                    <span id="resultCategoryLabel">Kafe</span>
                                </span>
                                <!-- Gizli hazine rozeti yalnızca işaretli mekanlarda açılır -->
                                <span class="badge badge--gem" id="resultGem" hidden>
                                    <?= icon('gem') ?> Gizli hazine
                                </span>
                            </div>

                            <!-- Fiyat seviyesi rozeti: card.js ₺/₺₺/₺₺₺ olarak doldurur -->
                            <span class="badge badge--price" id="resultPrice">₺₺</span>

                            <!-- Damga tamamen süs; ekran okuyucudan gizlenir -->
                            <span class="result__stamp" aria-hidden="true">ONAY</span>

                            <!-- Favori düğmesi: aria-pressed durumu, aria-label ve title
                                 aynı eylemi hem okuyucuya hem fare kullanıcısına anlatır -->
                            <button class="icon-btn result__fav" id="favBtn" type="button"
                                    aria-pressed="false" aria-label="Favorilere ekle" title="Favorilere ekle">
                                <?= icon('heart') ?>
                            </button>
                        </div>

                        <!-- Kart gövdesi: şehir/açıklık satırı, ad, açıklama, etiketler -->
                        <div class="result__body">
                            <div class="result__topline">
                                <!-- Şehir bilgisi: pin ikonu dekoratif, metin JS ile gelir -->
                                <span class="result__city"><?= icon('pin') ?><span id="resultCity">Girne</span></span>
                                <!-- Açık/kapalı durumu; veri yoksa gizli kalır -->
                                <span class="result__open" id="resultOpen" hidden>
                                    <span class="open-toggle__dot"></span>
                                    <span id="resultOpenText"></span>
                                </span>
                                <!-- Bu mekanın kaç kez gösterildiği (adalet bilgisi) -->
                                <span class="result__shown" id="resultShown"></span>
                            </div>

                            <!-- Kart başlığı: article'ın aria-labelledby hedefi -->
                            <h2 class="result__name" id="resultName">Mekan adı</h2>
                            <p class="result__desc" id="resultDesc"></p>

                            <!-- Mekanın uyduğu mod etiketleri buraya eklenir -->
                            <div class="result__moods" id="resultMoods"></div>

                            <!-- "Neden bu?" şeffaflık satırı: sunucu filtreye göre doldurur -->
                            <!-- Başlangıçta gizli; en az bir gerekçe varsa açılır -->
                            <div class="result__why" id="resultWhy" hidden>
                                <span class="result__why-label">Neden bu?</span>
                                <span class="result__why-list" id="resultWhyList"></span>
                            </div>

                            <!-- Meta listesi: her satır ilgili veri varsa görünür olur.
                                 İkonlar dekoratif; asıl metin span içinde JS ile yazılır. -->
                            <ul class="result__meta">
                                <li class="result__distance" id="resultDistance" hidden><?= icon('locate') ?><span id="resultDistanceText"></span></li>
                                <li class="result__spend" id="resultSpend" hidden><?= icon('wallet') ?><span id="resultSpendText"></span></li>
                                <li id="resultHours" hidden><?= icon('clock') ?><span id="resultHoursText"></span></li>
                                <li id="resultAddress" hidden><?= icon('map') ?><span id="resultAddressText"></span></li>
                                <li id="resultPhone" hidden><?= icon('phone') ?><span id="resultPhoneText"></span></li>
                            </ul>

                            <!-- Eylem satırı: yol tarifi, katılım, Instagram, paylaşım -->
                            <div class="result__actions">
                                <!-- target="_blank" + rel="noopener": yeni sekme güvenli açılır -->
                                <a class="btn btn--primary" id="resultMap" href="#" target="_blank" rel="noopener">
                                    <?= icon('map') ?> Yol tarifi
                                </a>
                                <!-- "Gidiyorum" sayacı: sayaç değeri sunucuya değil,
                                     tarayıcıya yazılır -->
                                <button class="btn btn--going" id="goingBtn" type="button">
                                    <?= icon('users') ?> Gidiyorum
                                    <span class="count" id="goingCount">0</span>
                                </button>
                                <!-- Instagram bağlantısı yoksa gizli kalır -->
                                <a class="btn btn--ghost" id="resultInstagram" href="#" target="_blank" rel="noopener" hidden>
                                    <?= icon('instagram') ?> Instagram
                                </a>
                                <button class="btn btn--ghost" id="shareBtn" type="button">
                                    <?= icon('share') ?> Paylaş
                                </button>
                            </div>
                        </div>
                    </article>

                    <!-- Son seçimler: yalnızca bu oturumda gerçekten seçilen
                         mekanlardan oluşur. Tıklanınca kart yeniden açılır;
                         sunucuya yeni istek gitmez, sayaç artmaz. -->
                    <!-- Kayıt yoksa bölüm gizli kalır; aria-label listeyi adlandırır -->
                    <section class="recent" id="recent" hidden aria-label="Son seçimler">
                        <span class="recent__label"><?= icon('clock') ?> Son seçimler</span>
                        <div class="recent__list" id="recentList"></div>
                    </section>

                </div>
            </div>
        </div>
    </div>
</section>

<!-- ========================== 3) NEDEN BİZ ========================== -->
<!-- Kapanış şeridi: dört kısa fark. Pazarlama duvarı değil, tek satırlık kanıtlar. -->
<section class="why-strip">
    <div class="container why-strip__inner">
        <p class="why-strip__lead">Neden nereye?</p>
        <ul class="why-strip__list">
            <!-- Her madde: dekoratif ikon + kalın başlık + tek cümle açıklama -->
            <li><?= icon('sparkles') ?><span><strong>Moda göre seçer</strong>Kategori değil, ruh hali.</span></li>
            <li><?= icon('clock') ?><span><strong>Açık olanı bilir</strong>Kapalı kapıya gitme.</span></li>
            <li><?= icon('locate') ?><span><strong>Yakınındakini bilir</strong>15 km içinde, yola çıkmadan.</span></li>
            <li><?= icon('route') ?><span><strong>Gün planı kurar</strong>Varış saatli 2-3 durak.</span></li>
        </ul>
    </div>
</section>
