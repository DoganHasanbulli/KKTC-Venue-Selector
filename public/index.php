<?php
// Katı tip modu: yanlış tipte değer sessizce dönüştürülmez, hata verir.
// Hataların erken ve görünür olması için bilinçli olarak açık.
declare(strict_types=1);

/**
 * ============================================================================
 *  public/index.php  —  ANA SAYFA (CONTROLLER)
 * ============================================================================
 *  Ziyaretçinin gördüğü sayfa. Görevi sadece veriyi hazırlayıp view'e
 *  vermek. HTML üretmez; onu views/home.php yapar.
 *
 *  Akış:
 *    1) bootstrap (ayarlar, oturum, veritabanı)
 *    2) Filtreleri URL'den oku ve doğrula
 *       (?city=Girne&category=kafe&mood=sakin&budget=2&open=1)
 *    3) Katalog verisini hazırla
 *    4) views/home.php dosyasını layout ile bas
 *
 *  NOT: Eski "vitrin" ve "nasıl çalışır" bölümleri kaldırıldı. Ana sayfa
 *  artık tek bir karar konsoluna odaklanır; sayfa daha sade ve hızlıdır.
 * ============================================================================
 */

// Uygulama altyapısı: config, oturum, PDO bağlantısı ve yardımcı
// fonksiyonlar (view, city_list, category_list, mood_list, config ...).
require_once __DIR__ . '/../app/bootstrap.php';
// Veri katmanı: katalog, filtreleme, rastgele seçim ve plan üretimi burada.
require_once __DIR__ . '/../app/PlaceService.php';

// Tek servis örneği: istek boyunca tüm sorgular bunun üzerinden yürür.
$service = new PlaceService();

// URL'den gelen filtreler: sadece config'de tanımlı değerleri kabul et.
// (Böylece ?city=<script> gibi zararlı girdiler hiç işleme alınmaz.)
// Dış girdi her zaman string'e zorlanır: $_GET elemanı dizi olsa bile
// servise dizi sızmaz, sorgu katmanı yalnızca metin görür.
$city = (string) ($_GET['city'] ?? '');
// Şehir listesi beyaz listedir; listede olmayan değer sorguya hiç girmez.
// strict=true → gevşek tip eşleşmesiyle ("0" == 0 gibi) yanlış eşleşme olmaz.
if (!in_array($city, city_list(), true)) {
    $city = '';
}

$category = (string) ($_GET['category'] ?? '');
// Kategoriler slug => etiket biçiminde anahtar/değer çiftidir; bu yüzden
// listede "değer" değil "anahtar" aranır.
if (!array_key_exists($category, category_list())) {
    $category = '';
}

$mood = (string) ($_GET['mood'] ?? '');
// Mood da beyaz liste: tanımsız bir ruh hali filtreyi daraltmaz, yok sayılır.
if (!array_key_exists($mood, mood_list())) {
    $mood = '';
}

// Bütçe 1-3 arasında bir kademedir; metin gelse bile sayıya zorlanır.
$budget = (int) ($_GET['budget'] ?? 0);
// Aralık dışı veya hiç verilmemişse 0 = "bütçe filtresi yok".
if ($budget < 1 || $budget > 3) {
    $budget = 0;
}

// "Şu an açık" bayrağı: 1/true/on/yes → true, diğer her değer → false.
$open = filter_var($_GET['open'] ?? false, FILTER_VALIDATE_BOOLEAN);

// "Yakınımdaki" durumu URL'den geri yüklenir. Koordinat yoksa filtre kapalı
// kalır; böylece paylaşılan/yanlış linkler uygulamayı kilitlemez.
$near = filter_var($_GET['near'] ?? false, FILTER_VALIDATE_BOOLEAN);
// is_numeric kontrolü: "35.34abc" gibi değerler (float) ile sessizce 35.34'e
// dönüşmesin; geçersizse null kalır ve aşağıda filtre tümüyle kapanır.
$lat  = is_numeric($_GET['lat'] ?? null) ? (float) $_GET['lat'] : null;
$lng  = is_numeric($_GET['lng'] ?? null) ? (float) $_GET['lng'] : null;

// Yarıçap: URL'de yoksa config'teki varsayılan (near.radius_km).
$radius = is_numeric($_GET['radius'] ?? null)
    ? (float) $_GET['radius']
    : (float) config('near.radius_km', 15);
// 1-50 km aralığına sıkıştır: 0 veya milyonlarca km'lik değerler anlamsız
// ve gereksiz maliyetli sorgu üretmesin.
$radius = max(1.0, min(50.0, $radius));

// Konum filtresi ancak dört koşul birlikte sağlanırsa açık kalır: bayrak açık,
// iki koordinat da sayı ve geçerli aralıkta (±90 enlem, ±180 boylam).
// Aksi halde filtre "yarı açık" bırakılmaz, tamamen kapatılır.
if (!$near || $lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
    $near = false;
    $lat  = null;
    $lng  = null;
}

// Doğrulanmış filtreler tek dizide toplanır: servise ve view'e aynı veri
// gider, iki tarafta farklı varsayım oluşmaz.
$filters = [
    'city'     => $city,
    'category' => $category,
    'mood'     => $mood,
    'budget'   => $budget,
    'open'     => $open,
    'near'     => $near,
    'lat'      => $lat,
    'lng'      => $lng,
    'radius'   => $radius,
];

// View'in ihtiyaç duyduğu katalog verisi (şehir/kategori/mood listeleri,
// mekan sayıları vb.) tek çağrıda hazırlanır.
$catalog = $service->catalog();

// Slot animasyonunun ilk karelerinde görünecek isimler (JS sonra günceller)
// 12: animasyon açılışında gösterilecek isim sayısı.
$reelInitial = $service->names($filters, 12);

// Home view'i, layout içinde basılır. array_merge: katalog verisinin üzerine
// sayfaya özel değişkenler eklenir (aynı anahtar varsa sayfa değeri kazanır).
view('home', array_merge($catalog, [
    // Tarayıcı sekmesi ve arama motoru sonucu için başlık.
    'pageTitle'         => 'Nereye? — Kuzey Kıbrıs’ta moduna göre keşif',
    // Layout'un hangi sayfayı bastığını ve menüde hangi bağlantının aktif
    // görüneceğini belirler.
    'page'              => 'home',
    'activeNav'         => 'explore',
    // "initial*" değerleri formun/arayüzün ilk halini doldurur; JS bunları
    // URL durumuyla senkron tutar, böylece sayfa yenilenince seçim kaybolmaz.
    'initialCity'       => $city,
    'initialCategory'   => $category,
    'initialMood'       => $mood,
    'initialBudget'     => $budget,
    'initialOpen'       => $open,
    'initialNear'       => $near,
    'initialLat'        => $lat,
    'initialLng'        => $lng,
    'initialRadius'     => $radius,
    // Servisin kullandığı doğrulanmış filtre dizisinin aynısı view'e verilir.
    'filters'           => $filters,
    // Animasyonun ilk karesinde kullanılacak isim havuzu.
    'reelInitial'       => $reelInitial,
]));
