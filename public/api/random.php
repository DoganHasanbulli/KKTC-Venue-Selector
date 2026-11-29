<?php
// Katı tip modu: hatalı tipte değer sessizce dönüşmez, hata verir.
declare(strict_types=1);

/**
 * ============================================================================
 *  public/api/random.php  —  RASTGELE MEKAN API'Sİ
 * ============================================================================
 *  Frontend (JS) bu adresi çağırır.
 *
 *  GET  ?city=Girne&category=kafe&mood=sakin&budget=2&open=1&exclude=3,7,12
 *       ?near=1&lat=35.34&lng=33.32&radius=15  → yalnızca yakındaki mekanlar
 *       → { ok, place, names, pool, reset }
 *  GET  ?action=count&city=Girne...      → { ok, pool }
 *  GET  ?action=plan&mood=romantik&start=19:30 → { ok, plan: {stops, route_href, share_url} }
 *  GET  ?action=plan&ids=3,7,12&start=19:30    → paylaşılan planı yeniden yükler
 *
 *  POST (JSON veya form)
 *       { action: "go", id: 5 }   → "Gidiyorum" sayacını artırır
 *
 *  Tüm cevaplar JSON'dur. Hatalar da JSON döner; arayüz asla kırılmaz.
 * ============================================================================
 */

// bootstrap: config, oturum, PDO ve yardımcılar (json_out, Csrf, place_minutes...).
require_once __DIR__ . '/../../app/bootstrap.php';
// Servis katmanı: pick / plan / planByIds / go / names / countCandidates.
require_once __DIR__ . '/../../app/PlaceService.php';

// Tüm cevaplar JSON'dur; tarayıcı içerik türünü tahmin etmeye çalışmasın.
header('Content-Type: application/json; charset=utf-8');
// Rastgele seçim ve sayaç cevapları önbelleğe alınmamalı: aksi halde
// kullanıcı hep aynı mekanı görür veya sayaç bayat kalır.
header('Cache-Control: no-store, max-age=0');
// MIME sniffing kapalı: JSON yanıtı HTML gibi yorumlanamaz.
header('X-Content-Type-Options: nosniff');

// Tek servis örneği: istek boyunca tüm işlemler bunun üzerinden yürür.
$service = new PlaceService();
// İstek yöntemi; başlık yoksa GET kabul edilir.
$method  = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ---------------------------------------------------------------------------
// POST: "Gidiyorum" tıklaması
// ---------------------------------------------------------------------------
if ($method === 'POST') {
    // Token: fetch isteklerinde X-CSRF-Token başlığı ile gelir
    // Neden: oturum çerezi tarayıcıda otomatik gönderildiği için, başka
    // siteden tetiklenen isteği yalnızca bu token ayırt eder.
    if (!Csrf::check()) {
        // 419: oturum/CSRF süresi doldu — arayüz "sayfayı yenile" diyebilsin.
        json_out(['ok' => false, 'error' => 'Oturum doğrulaması başarısız. Sayfayı yenile.'], 419);
    }

    // İçerik JSON mu, normal form mu?
    // Varsayılan: application/x-www-form-urlencoded gövdesi ($_POST).
    $payload = $_POST;
    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    if (str_contains($contentType, 'application/json')) {
        // Ham gövde tek sefer okunur; JSON isteklerinde $_POST boş kalır.
        $raw = file_get_contents('php://input');
        $decoded = json_decode((string) $raw, true);
        // Sadece dizi kabul edilir. Bozuk JSON'da $payload boş kalır ve
        // aşağıdaki "action" kontrolü isteği 422 ile reddeder.
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    }

    // Basit hız sınırı: aynı oturumdan dakikada en fazla 30 tıklama
    $now  = time();
    // Son 60 saniyeye ait, tam sayı olan zaman damgaları tutulur;
    // eski/bayat kayıtlar burada temizlenir.
    $hits = array_values(array_filter(
        (array) ($_SESSION['_go_hits'] ?? []),
        static fn ($ts) => is_int($ts) && $ts > $now - 60
    ));
    if (count($hits) >= 30) {
        // 429: sınır aşıldı; istemci bekleyip tekrar denemeli.
        json_out(['ok' => false, 'error' => 'Çok hızlı tıklıyorsun, biraz bekle.'], 429);
    }
    $hits[] = $now;
    // Sayaç sunucu tarafındaki oturumda tutulur; istemci değiştiremez.
    $_SESSION['_go_hits'] = $hits;

    // Yalnızca bilinen tek işlem kabul edilir; gövdedeki fazladan alanlar
    // yok sayılır (kitle atama / beklenmeyen işlem riski yok).
    if (($payload['action'] ?? '') !== 'go') {
        json_out(['ok' => false, 'error' => 'Bilinmeyen işlem.'], 422);
    }

    // id sayıya zorlanır; "5abc" → 5, 0 veya negatif → geçersiz.
    $id = (int) ($payload['id'] ?? 0);
    if ($id <= 0) {
        json_out(['ok' => false, 'error' => 'Geçersiz mekan.'], 422);
    }

    // Servis, yayında olmayan/silinmiş mekan için null döner. 404 ayrımı
    // sayesinde yayında olmayan kayıtların varlığı da sızdırılmaz.
    $result = $service->go($id);
    if ($result === null) {
        json_out(['ok' => false, 'error' => 'Mekan bulunamadı veya yayında değil.'], 404);
    }

    // Cevapta yalnızca yeni sayaç döner; mekanın diğer alanları gereksiz.
    json_out(['ok' => true, 'go_count' => $result['go_count']]);
}

// ---------------------------------------------------------------------------
// GET: yeni rastgele mekan
// ---------------------------------------------------------------------------
// POST yukarıda json_out ile sonlandığı için buraya PUT/DELETE gibi
// yöntemler düşer; onlar da 405 ile reddedilir.
if ($method !== 'GET') {
    json_out(['ok' => false, 'error' => 'Desteklenmeyen istek türü.'], 405);
}

// ---------------------------------------------------------------------------
// GET: ortak filtreleri doğrula
// ---------------------------------------------------------------------------
// Varsayılan işlem "pick" (rastgele mekan seçimi).
$action = trim((string) ($_GET['action'] ?? 'pick'));

$city = trim((string) ($_GET['city'] ?? ''));
// Şehir beyaz listesi; listede olmayan değer sorguya hiç girmez.
// strict=true → gevşek tip eşleşmesi ("0" == 0) ile yanlış eşleşme olmaz.
if (!in_array($city, city_list(), true)) {
    $city = '';
}

$category = trim((string) ($_GET['category'] ?? ''));
// Kategoriler slug => etiket çiftidir; bu yüzden anahtar kontrolü yapılır.
if (!array_key_exists($category, category_list())) {
    $category = '';
}

$mood = trim((string) ($_GET['mood'] ?? ''));
// Tanımsız mood yok sayılır; filtre daraltılmaz.
if (!array_key_exists($mood, mood_list())) {
    $mood = '';
}

// Bütçe 1-3 kademesi; metin gelirse sayıya zorlanır.
$budget = (int) ($_GET['budget'] ?? 0);
// Aralık dışı/verilmemiş → 0 = filtre yok.
if ($budget < 1 || $budget > 3) {
    $budget = 0;
}

// "Şu an açık" bayrağı: 1/true/on/yes → true, diğerleri → false.
$open = filter_var($_GET['open'] ?? false, FILTER_VALIDATE_BOOLEAN);

// "Yakınımdaki": tarayıcıdan gelen koordinat + yarıçap.
// Koordinat yoksa veya aralık dışıysa filtre kapalı kalır; sunucu asla
// "konumun varmış gibi" davranıp yanlış mekan seçmez.
$near = filter_var($_GET['near'] ?? false, FILTER_VALIDATE_BOOLEAN);
// is_numeric: "35.34abc" gibi değerler sessizce 35.34'e dönüşmesin.
$lat  = is_numeric($_GET['lat'] ?? null) ? (float) $_GET['lat'] : null;
$lng  = is_numeric($_GET['lng'] ?? null) ? (float) $_GET['lng'] : null;

// Yarıçap: verilmemişse config'teki varsayılan (near.radius_km).
$radius = is_numeric($_GET['radius'] ?? null)
    ? (float) $_GET['radius']
    : (float) config('near.radius_km', 15);
// 1-50 km aralığına sıkıştır: aşırı değerler anlamsız/maliyetli sorgu üretmesin.
$radius = max(1.0, min(50.0, $radius));

// Dört koşul birlikte sağlanmıyorsa konum filtresi tamamen kapatılır:
// bayrak açık + iki koordinat sayı + geçerli aralık (±90 enlem, ±180 boylam).
if (!$near || $lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
    $near = false;
    $lat  = null;
    $lng  = null;
}

// Plan başlangıç saati (isteğe bağlı): ?start=19:30
// Geçersiz veya boşsa servis "şimdi"yi kullanır.
// place_minutes(): "HH:MM" → gün içi dakika, geçersizse null. Saat biçimi
// burada tek noktadan doğrulanır, servise ham metin verilmez.
$start = trim((string) ($_GET['start'] ?? ''));
if (place_minutes($start) === null) {
    $start = '';
}

// Doğrulanmış filtreler tek dizide: servise ve cevaba aynı veri gider.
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

// ---------------------------------------------------------------------------
// GET action=count: filtreye uyan aday sayısı
// ---------------------------------------------------------------------------
if ($action === 'count') {
    json_out([
        'ok'      => true,
        // Yalnızca sayı hesaplanır; arayüz "3 mekan kaldı" gibi bilgi gösterir.
        'pool'    => $service->countCandidates($filters),
        // Cevaba filtreler de eklenir: istemci hangi sorgunun sonucu olduğunu bilir.
        'filters' => $filters,
    ]);
}

// ---------------------------------------------------------------------------
// GET action=plan: yeni gün planı veya paylaşılan planı yükle
//   ?action=plan                         → filtreye göre yeni plan
//   ?action=plan&ids=3,7,12              → paylaşılan planı yeniden kur
// ---------------------------------------------------------------------------
if ($action === 'plan') {
    $ids = [];
    // "ids=3,7,12" → [3, 7, 12]. id hem anahtar hem değer yapılır; böylece
    // aynı id iki kez gelse bile tek kez işlenir.
    foreach (explode(',', (string) ($_GET['ids'] ?? '')) as $part) {
        // Boşluklar kırpılır, sayıya zorlanır; metin çöpü 0'a düşer.
        $id = (int) trim($part);
        if ($id > 0) {
            $ids[$id] = $id;
        }
        // Planda en fazla 3 durak var; fazlası hiç işlenmez (maliyet sınırı).
        if (count($ids) >= 3) {
            break;
        }
    }

    // ids verilmişse paylaşılan plan yeniden kurulur (durak sırası korunur),
    // verilmemişse filtreye göre yeni plan üretilir.
    $plan = $ids !== []
        ? $service->planByIds(array_values($ids), $start, $filters)
        : $service->plan($filters, (int) config('limits.plan_stops', 3), $start);

    // Plan kurulamadıysa hata değil "boş sonuç" döner: arayüz mesajı gösterip
    // filtre değiştirmeyi önerir, uygulama kırılmaz.
    if ($plan === null || $plan['stops'] === []) {
        json_out([
            'ok'      => true,
            'plan'    => null,
            'message' => 'Bu filtrede plan kuracak kadar mekan yok. Filtreleri gevşetmeyi dene.',
        ]);
    }

    // Başarılı plan + kullanılan filtreler birlikte döner.
    json_out(['ok' => true, 'plan' => $plan, 'filters' => $filters]);
}

// ---------------------------------------------------------------------------
// GET (varsayılan): yeni rastgele mekan
// ---------------------------------------------------------------------------
// "exclude=3,7,12" → [3, 7, 12]
$excluded = [];
// Daha önce gösterilen mekanlar dışlanır; bunlar da anahtarla tekilleştirilir.
foreach (explode(',', (string) ($_GET['exclude'] ?? '')) as $part) {
    $id = (int) trim($part);
    if ($id > 0) {
        $excluded[$id] = $id; // aynı id iki kez gelirse tekilleştirir
    }
}
// Son N tanesi tutulur (en yeni dışlananlar). Böylece URL uzasa da sorguya
// giden IN listesi sınırlı kalır; devasa liste ile kaynak tüketilemez.
$excluded = array_slice(array_values($excluded), -1 * (int) config('limits.exclude_max', 30));

// Seçim: doğrulanmış filtreler + dışlanan id'ler servise verilir.
$result = $service->pick($filters, $excluded);

if ($result['place'] === null) {
    // Aday kalmadı: ok=true döner ki istemci bunu ağ hatası gibi ele almasın.
    // pool=0 ve reset bilgisi arayüzün havuzu sıfırlamasına yardım eder.
    json_out([
        'ok'      => true,
        'place'   => null,
        'names'   => [],
        'pool'    => 0,
        'reset'   => false,
        'message' => 'Bu filtrede henüz mekan yok. Filtreleri değiştir ya da admin panelinden mekan ekle.',
        'filters' => $filters,
    ]);
}

// Slot animasyonu için isim havuzu
// Sayı config'teki limits.reel_names ile sınırlıdır (varsayılan 24).
$names = $service->names($filters, (int) config('limits.reel_names', 24));

// Nihai cevap: seçilen mekan, animasyon isimleri, kalan aday sayısı,
// havuzun sıfırlanıp sıfırlanmadığı ve kullanılan filtreler.
json_out([
    'ok'      => true,
    'place'   => $result['place'],
    'names'   => $names,
    'pool'    => $result['pool'],
    'reset'   => $result['reset'],
    'filters' => $filters,
]);
