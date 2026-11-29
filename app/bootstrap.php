<?php
// PHP 8 "strict_types": bu dosyadaki parametre/dönüş tipleri esnetilmeden denetlenir.
declare(strict_types=1);

/**
 * ============================================================================
 *  app/bootstrap.php  —  UYGULAMANIN AÇILIŞ DOSYASI
 * ============================================================================
 *  Her istek (public/index.php, public/admin/*.php, public/api/*.php) önce
 *  bu dosyayı çağırır. Burada sırayla şunlar yapılır:
 *
 *    1) Sabitler tanımlanır (BASE_PATH, BASE_URL)
 *    2) config.php yüklenir ve config() yardımcısı hazırlanır
 *    3) Oturum (session) güvenli ayarlarla başlatılır
 *    4) Veritabanı, CSRF ve Auth sınıfları yüklenir
 *    5) View'lerde kullanılan küçük yardımcı fonksiyonlar tanımlanır
 *
 *  Kısaca: "her sayfanın ihtiyaç duyduğu ortak zemin".
 * ============================================================================
 */

// Projenin kök klasörü (app klasörünün bir üstü). Tüm include yolları buna göre.
// dirname(__DIR__) → "app" klasörünün üst dizini; her istekte aynı değeri verir.
define('BASE_PATH', dirname(__DIR__));

// ---------------------------------------------------------------------------
// 1) AYARLAR
// ---------------------------------------------------------------------------

/**
 * config('anahtar', varsayılan) şeklinde ayar okur.
 * Nokta ile iç içe değer okunabilir: config('limits.image_mb')
 *
 * @param string|null $key     Okunacak ayar anahtarı; nokta ile iç içe yol ("a.b").
 *                             null verilirse tüm ayar dizisi döner.
 * @param mixed       $default Anahtar bulunamazsa döndürülecek yedek değer.
 * @return mixed               Ayar değeri, tüm ayarlar dizisi veya $default.
 */
function config(?string $key = null, mixed $default = null): mixed
{
    // Ayarlar her istekte yalnızca bir kez okunsun diye fonksiyon içi static
    // değişkende tutulur (basit bir önbellek / memoization).
    static $settings = null;

    if ($settings === null) {
        // config.php sadece "return [...]" yapar; dönen dizi doğrudan atanır.
        $settings = require BASE_PATH . '/app/config.php';
    }

    if ($key === null) {
        // Anahtar verilmediyse tüm ayar dizisi isteniyordur.
        return $settings;
    }

    // Arama, ayar dizisinin kökünden başlar.
    $value = $settings;
    // "limits.image_mb" → ["limits", "image_mb"]; her parçada bir seviye inilir.
    foreach (explode('.', $key) as $part) {
        // Yolun herhangi bir adımında değer dizi değilse ya da anahtar yoksa
        // arama başarısızdır; sessizce varsayılan değer döndürülür.
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }

    // Yolun sonunda bulunan gerçek değer.
    return $value;
}

// Tarihleri KKTC saatine göre göster (PHP'nin varsayılanı UTC'dir)
// Ayar metin olarak gelir; tip güvenliği için string'e çevrilir.
date_default_timezone_set((string) config('timezone', 'Europe/Nicosia'));

// Hata görünürlüğü: config'deki debug değerine bağlı
if (config('debug')) {
    // Geliştirme modu: tüm hata seviyeleri raporlanır ve ekranda gösterilir.
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    // Canlı mod: hatalar yine raporlanır (log için) ama ekrana basılmaz.
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
}

// ---------------------------------------------------------------------------
// 2) ADRES (BASE_URL) HESABI
// ---------------------------------------------------------------------------
// Uygulama ister http://localhost:8000/ kökünde, ister
// http://site.com/nereye/ alt klasöründe çalışsın; asset ve link yolları
// doğru üretilsin diye public klasörünü document root'a göre hesaplıyoruz.
$publicDir = realpath(BASE_PATH . '/public');
// realpath: yolu mutlak ve normalleştirilmiş hâle getirir; klasör yoksa false.
// DOCUMENT_ROOT bazı sunucularda/CLI'da tanımlı olmayabilir; o durumda false kalır.
$docRoot   = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
// Varsayılan: uygulama alan adının kökünde çalışıyor kabul edilir.
$baseUrl   = '';

// public klasörü, document root'un içinde/altında mı? (harf duyarsız karşılaştırma,
// Windows yollarındaki büyük/küçük harf farkı sorun çıkarmasın diye)
if ($publicDir && $docRoot && str_starts_with(strtolower($publicDir), strtolower($docRoot))) {
    // Örn: C:\xampp\htdocs\nereye\public  -  C:\xampp\htdocs  =>  /nereye
    // Document root'tan sonra kalan göreli yolu kesip alıyoruz.
    $baseUrl = substr($publicDir, strlen($docRoot));
    // Windows'taki "\" işaretlerini "/" yap, baş/son eğik çizgileri kırp, başa "/" ekle.
    $baseUrl = '/' . trim(str_replace('\\', '/', $baseUrl), '/');
    // public klasörü doğrudan document root ise ortada alt klasör yoktur.
    if ($baseUrl === '/') {
        $baseUrl = '';
    }
}
define('BASE_URL', $baseUrl);

// ---------------------------------------------------------------------------
// 3) OTURUM (SESSION)
// ---------------------------------------------------------------------------
// Daha önce başlatılmadıysa başlat; "session already started" uyarısını önler.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,          // tarayıcı kapanınca silinsin
        'path'     => (BASE_URL === '' ? '/' : BASE_URL . '/'),  // çerez alt klasörde de geçerli olsun
        'httponly' => true,       // JavaScript cookie'yi okuyamasın (XSS koruması)
        'samesite' => 'Lax',      // başka sitelerden form gönderimini kısıtla (CSRF koruması)
        // HTTPS varsa çerez yalnızca güvenli bağlantıda gönderilir; "off" değeri de yok sayılır.
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    // Çerez ayarları uygulandıktan sonra oturumu fiilen başlat (session ID üretilir).
    session_start();
}

// ---------------------------------------------------------------------------
// 4) SINIFLAR
// ---------------------------------------------------------------------------
// Sıra önemli: Csrf ve Auth, Database sınıfına ihtiyaç duyabilir.
require_once BASE_PATH . '/app/Database.php';   // PDO/SQLite bağlantısı
require_once BASE_PATH . '/app/Admin/Csrf.php'; // form token üretimi/doğrulaması
require_once BASE_PATH . '/app/Admin/Auth.php'; // admin oturum kontrolü

// ---------------------------------------------------------------------------
// 5) YARDIMCI FONKSİYONLAR
// ---------------------------------------------------------------------------

/**
 * HTML'e basılacak HER değer bu fonksiyondan geçmeli.
 * XSS (zararlı script enjeksiyonu) saldırılarını engeller.
 *
 * @param mixed $value Ham değer (null olabilir).
 * @return string      HTML'de güvenle kullanılabilecek kaçırılmış metin.
 */
function e(mixed $value): string
{
    // null → boş string; diğer tipler (int, float, bool) string'e çevrilir.
    // ENT_QUOTES: tek/çift tırnak kaçırılır. ENT_SUBSTITUTE: geçersiz UTF-8
    // baytları hata vermek yerine değişim karakterine dönüşür.
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Site içi adres üretir: url('admin/places.php') => /admin/places.php */
function url(string $path = ''): string
{
    // Baştaki "/" kırpılır; aksi hâlde BASE_URL ile birleşince "//" oluşur.
    return BASE_URL . '/' . ltrim($path, '/');
}

/**
 * CSS/JS gibi statik dosyalar için adres üretir.
 * Dosyanın değişme tarihini sona ekler (cache busting):
 * dosya değişince tarayıcı eski sürümü göstermez.
 *
 * @param string $path public klasörüne göre göreli dosya yolu.
 * @return string      Sürüm parametresi eklenmiş adres.
 */
function asset(string $path): string
{
    // Dosyanın diskteki gerçek yolu (public klasörü altında).
    $absolute = BASE_PATH . '/public/' . ltrim($path, '/');
    // Dosya varsa son değişiklik zamanı sürüm numarası olur; yoksa null.
    $version  = is_file($absolute) ? filemtime($absolute) : null;
    // Sürüm varsa "?v=1700000000" eklenir, yoksa adres olduğu gibi döner.
    return url($path) . ($version ? '?v=' . $version : '');
}

/** Bir adrese yönlendirip kodu durdurur. */
function redirect(string $path): never
{
    // 302 yönlendirme başlığı; adres her zaman site içi üretilir.
    header('Location: ' . url($path));
    // exit olmadan alt satırlar çalışmaya devam ederdi; "never" dönüş tipi
    // fonksiyonun her zaman burada bittiğini garanti eder.
    exit;
}

/** JSON cevabı basıp çıkar (API dosyaları için). */
function json_out(array $payload, int $status = 200): never
{
    // HTTP durum kodunu ayarla (örn. 400, 401, 404, 422).
    http_response_code($status);
    // Tarayıcıya/istemciye cevabın JSON ve UTF-8 olduğunu bildir.
    header('Content-Type: application/json; charset=utf-8');
    // Türkçe karakterler ve "/" kaçış dizisine çevrilmesin diye bayraklar açık.
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // Cevap yazıldıktan sonra istek burada sonlanır.
    exit;
}

/**
 * Bir view dosyasını, ortak layout ile birlikte ekrana basar.
 * view('home', ['foo' => 'bar']) → views/home.php + views/layout.php
 *
 * @param string $name views/ altındaki dosya adı (uzantısız).
 * @param array  $data View içinde değişken olarak kullanılacak veriler.
 */
function view(string $name, array $data = []): void
{
    // Güvenlik: kullanıcıdan gelen adla dizin dışına çıkılmasın diye sabit önek.
    $viewPath = BASE_PATH . '/views/' . $name . '.php';
    // Dosya yoksa sessizce boş sayfa yerine anlaşılır bir hata fırlat.
    if (!is_file($viewPath)) {
        throw new RuntimeException('View bulunamadı: ' . $name);
    }

    // Veriyi değişkenlere çevir ($data['total'] → $total)
    // EXTR_SKIP: view içinde zaten tanımlı bir değişken (örn. $viewPath) ezilmez.
    extract($data, EXTR_SKIP);

    // Önce sayfanın içeriğini hafızada topla, sonra layout içine yerleştir
    // Çıktı tamponu açılır; view'in bastığı HTML metin olarak yakalanır.
    ob_start();
    require $viewPath;
    $content = ob_get_clean();

    // Layout, $content değişkenini kullanarak sayfayı tamamlar.
    require BASE_PATH . '/views/layout.php';
}

/** Sayfa sonu bildirim mesajı ekler (bir sonraki sayfa yüklemesinde gösterilir). */
function flash(string $type, string $message): void
{
    // Aynı istekte birden fazla mesaj birikebilsin diye diziye eklenir.
    // type: success / error / info gibi görsel tür bilgisi.
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/** Birikmiş bildirimleri döndürür ve listeden temizler. */
function flashes(): array
{
    // Oturumda mesaj yoksa boş dizi kabul edilir.
    $list = $_SESSION['_flash'] ?? [];
    // Mesajlar bir kez gösterilsin diye oturumdan silinir.
    unset($_SESSION['_flash']);
    return $list;
}

/** CSRF gizli input alanı üretir (admin formlarında kullanılır). */
function csrf_field(): string
{
    // Token üretimi ve HTML biçimi Csrf sınıfına aittir; burada sadece kısayol.
    return Csrf::field();
}

/** Kategorinin tasarım bilgisini döndürür (etiket, emoji, renk). */
function category_meta(string $slug): array
{
    // Tüm kategori tanımları config'ten gelir (tek kaynak).
    $all = config('categories', []);
    // Bilinmeyen/eski slug için arayüz bozulmasın diye güvenli varsayılan döner.
    return $all[$slug] ?? [
        'label' => ucfirst($slug),  // slug'ı ilk harfi büyük hâliyle göster
        'emoji' => '📍',
        'color' => '#7dd3fc',
        'desc'  => '',
    ];
}

/** Tüm şehir isimleri (düz dizi). */
function city_list(): array
{
    // config'teki liste düz bir dizi; olmayan değer boş diziye düşer.
    return (array) config('cities', []);
}

/** Tüm kategoriler: ['kafe' => [...], 'bar' => [...], ...] */
function category_list(): array
{
    // Anahtar = slug, değer = label/emoji/color/desc bilgisi.
    return (array) config('categories', []);
}

/** Fiyat seviyesini ₺ işaretlerine çevirir: 2 → ₺₺ */
function price_label(int $level): string
{
    // Beklenen aralık 1–3; dışarıdan gelen değer kırpılarak sınırlandırılır.
    $level = max(1, min(3, $level));
    // Seviye kadar ₺ karakteri tekrarlanır.
    return str_repeat('₺', $level);
}

/**
 * Kişi başı tahmini harcama (TL).
 *
 * Neden tahmin? "Bütçe" filtresi yalnızca ₺/₺₺/₺₺₺ diyor; kullanıcı yola
 * çıkmadan "cebimde ne kadar olmalı?" sorusuna somut cevap ister. Tutarlar
 * config('spend') matrisinden gelir (kategori × fiyat seviyesi) ve kesin
 * hesap değil, dürüst bir aralık fikridir.
 *
 * Kategori tanınmıyorsa veya fiyat seviyesi geçersizse null döner; arayüz
 * bu durumda tutar göstermez (yanlış rakam yazmaktansa hiç yazmamak).
 *
 * @param array $place Mekan kaydı (category, price_level alanları okunur).
 * @return int|null     Tahmini TL tutarı veya bilinmiyorsa null.
 */
function place_spend(array $place): ?int
{
    // Kategori slug'ı ve fiyat seviyesi güvenli tiplere çevrilir.
    $category = (string) ($place['category'] ?? '');
    $level    = (int) ($place['price_level'] ?? 0);
    // Kategori × seviye matrisi config'ten okunur.
    $matrix   = (array) config('spend', []);

    // Kategori matriste yoksa tahmin üretilemez.
    if (!isset($matrix[$category]) || !is_array($matrix[$category])) {
        return null;
    }

    // İlgili kategori satırından fiyat seviyesine karşılık gelen tutar.
    $amount = $matrix[$category][$level] ?? null;

    // Sayısal değilse (veya yoksa) null; sayı ise tam sayıya çevrilerek döner.
    return is_numeric($amount) ? (int) $amount : null;
}

/** Tüm modlar: ['sakin' => [...], 'romantik' => [...], ...] */
function mood_list(): array
{
    // Mod tanımları da config'ten gelir; eksikse boş dizi.
    return (array) config('moods', []);
}

/**
 * Bir modun tasarım bilgisini döndürür.
 * Bilinmeyen bir değer gelirse (silinmiş/eski veri) güvenli bir varsayılan
 * döndürür; böylece arayüz asla boş kutu göstermez.
 */
function mood_meta(string $slug): array
{
    // Tüm mod tanımları (slug → label/emoji/color/desc/plan).
    $all = mood_list();
    // Bilinmeyen slug için nötr bir görünüm üretilir.
    return $all[$slug] ?? [
        'label' => ucfirst($slug),
        'emoji' => '✦',
        'color' => '#4f9d8a',
        'desc'  => '',
    ];
}

/**
 * Veritabanındaki "sakin,romantik" metnini etiketli diziye çevirir.
 * Örnek çıktı: [['slug'=>'sakin','label'=>'Sakin','emoji'=>'🌿'], ...]
 */
function place_moods(array $place): array
{
    // Çıktı geçici olarak slug anahtarlı bir haritada toplanır (tekrarları elemek için).
    $out = [];
    // Alan boşsa explode tek elemanlı [""] döndürür; aşağıda elenir.
    foreach (explode(',', (string) ($place['moods'] ?? '')) as $slug) {
        // Boşlukları temizle: " sakin " → "sakin".
        $slug = trim($slug);
        // Boş parçalar ve aynı slug'ın tekrarı atlanır.
        if ($slug === '' || isset($out[$slug])) {
            continue;
        }
        // Görünen etiket/emoji/renk bilgisi config'ten alınır.
        $meta = mood_meta($slug);
        $out[$slug] = [
            'slug'  => $slug,
            'label' => $meta['label'],
            'emoji' => $meta['emoji'],
            'color' => $meta['color'],
        ];
    }
    // Harita yerine sıralı (0'dan başlayan) dizi döndürülür.
    return array_values($out);
}

/**
 * Mekanın açık/kapalı durumunu ayrıntılı döndürür.
 *
 * Neden ayrı bir fonksiyon? Arayüz yalnızca "açık mı?" sorusuna değil,
 * "kapanmak üzere mi?", "kaç dakika sonra açılıyor?" sorularına da cevap
 * veriyor. Bu küçük zeka, uygulamayı basit bir rastgele liste olmaktan
 * çıkarır; kullanıcıyı kapalı kapıya göndermez.
 *
 * Dönen dizi:
 *   open   → true / false / null (saat bilinmiyorsa)
 *   state  → open | closing | closed | unknown
 *   label  → insan diliyle kısa durum
 *   detail → "35 dk sonra kapanıyor" gibi ek bilgi (gerekiyorsa)
 *
 * Kapanış açılıştan küçükse gece yarısını aştığı kabul edilir (18:00–02:00).
 * Açılış = kapanış ise mekan 24 saat açık sayılır.
 *
 * @param array                  $place Mekan kaydı (opens_at, closes_at alanları).
 * @param DateTimeImmutable|null $now   Test/önizleme için sabit "şimdi"; null ise gerçek saat.
 * @return array{open: bool|null, state: string, label: string, detail: string}
 */
function place_open_info(array $place, ?DateTimeImmutable $now = null): array
{
    // Saatler "HH:MM" metni olarak okunur; baş/son boşluklar temizlenir.
    $opens  = trim((string) ($place['opens_at'] ?? ''));
    $closes = trim((string) ($place['closes_at'] ?? ''));

    // Her iki saat de 00:00–23:59 aralığında geçerli mi? (regex ile doğrulama)
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $opens)
        || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $closes)) {
        // Eksik/bozuk saatte tahmin yürütülmez: "bilinmiyor" durumu döner.
        return [
            'open'   => null,
            'state'  => 'unknown',
            'label'  => 'Saat bilgisi yok',
            'detail' => '',
        ];
    }

    // Dışarıdan saat verilmediyse sunucunun (config'te ayarlı) şimdiki zamanı.
    $now    = $now ?? new DateTimeImmutable('now');
    // Karşılaştırmaları kolaylaştırmak için her şey "gün içi dakika"ya çevrilir.
    $minute = ((int) $now->format('H')) * 60 + (int) $now->format('i');
    $open   = ((int) substr($opens, 0, 2)) * 60 + (int) substr($opens, 3, 2);
    $close  = ((int) substr($closes, 0, 2)) * 60 + (int) substr($closes, 3, 2);

    // 24 saat açık
    // Açılış ve kapanış aynıysa gün içinde hiç kapanmıyor demektir.
    if ($open === $close) {
        return [
            'open'   => true,
            'state'  => 'open',
            'label'  => 'Şimdi açık',
            'detail' => '24 saat açık',
        ];
    }

    // Normal gün (açılış < kapanış) ile gece yarısını aşan gün (açılış > kapanış)
    // için iki ayrı aralık kontrolü gerekir.
    $isOpen = $open < $close
        ? ($minute >= $open && $minute < $close)   // örn. 09:00–23:00
        : ($minute >= $open || $minute < $close);  // örn. 18:00–02:00

    if (!$isOpen) {
        // Açılışa kalan dakika; negatifse bir sonraki güne (24 saat) taşınır.
        $untilOpen = $open - $minute;
        if ($untilOpen <= 0) {
            $untilOpen += 1440;
        }

        return [
            'open'   => false,
            'state'  => 'closed',
            'label'  => 'Şu an kapalı',
            // 3 saatten fazla kaldıysa ayrıntı gösterilmez; kalabalık yapmasın.
            'detail' => $untilOpen <= 180 ? $untilOpen . ' dk sonra açılıyor' : '',
        ];
    }

    // Açık: kapanışa kalan dakika (negatifse ertesi güne taşınır).
    $untilClose = $close - $minute;
    if ($untilClose <= 0) {
        $untilClose += 1440;
    }

    // Son 45 dakika: kullanıcı yola çıkmadan bunu bilmeli.
    if ($untilClose <= 45) {
        return [
            'open'   => true,
            'state'  => 'closing',
            'label'  => 'Kapanmak üzere',
            'detail' => $untilClose . ' dk sonra kapanıyor',
        ];
    }

    // Normal açık durum; 3 saatten az kaldıysa "daha ne kadar açık" bilgisi eklenir.
    return [
        'open'   => true,
        'state'  => 'open',
        'label'  => 'Şimdi açık',
        'detail' => $untilClose < 180 ? $untilClose . ' dk daha açık' : '',
    ];
}

/**
 * Mekan şu anda açık mı? (Eski çağrılar için kısa yol.)
 * - Saat bilgisi yoksa null döner; arayüz yanlış bilgi vermez.
 *
 * @param array                  $place Mekan kaydı.
 * @param DateTimeImmutable|null $now   Sabit "şimdi" (test için), null ise gerçek saat.
 * @return bool|null                    Açık/kapalı veya bilinmiyorsa null.
 */
function place_is_open(array $place, ?DateTimeImmutable $now = null): ?bool
{
    // Ayrıntılı bilgi hesaplanır, yalnızca "açık mı" alanı geri verilir.
    $info = place_open_info($place, $now);
    return $info['open'];
}

/**
 * "HH:MM" metnini gün içi dakikaya çevirir (09:30 → 570).
 * Geçersiz veya boşsa null döner.
 *
 * @param string|null $time "HH:MM" biçiminde saat metni.
 * @return int|null         00:00'dan itibaren dakika veya null.
 */
function place_minutes(?string $time): ?int
{
    // null → ""; sonra baş/son boşluklar temizlenir.
    $time = trim((string) $time);
    // Biçim tutmuyorsa hesaplama yapılmaz.
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
        return null;
    }
    // Saat kısmı × 60 + dakika kısmı.
    return ((int) substr($time, 0, 2)) * 60 + (int) substr($time, 3, 2);
}

/**
 * Mekanın kapanış dakikası. Gece yarısını aşan saatler (18:00–02:00)
 * 1440 eklenerek ertesi güne taşınır. 24 saat açık veya saat bilgisi
 * yoksa null döner; bu durumda plan motoru "sınırsız" kabul eder.
 *
 * @param array $place Mekan kaydı (opens_at, closes_at).
 * @return int|null     Kapanış dakikası (ertesi güne taşınmış olabilir) veya null.
 */
function place_close_minute(array $place): ?int
{
    // İki saat de dakikaya çevrilir; biri geçersizse sonuç null olur.
    $open  = place_minutes($place['opens_at'] ?? '');
    $close = place_minutes($place['closes_at'] ?? '');

    // Eksik saat veya 24 saat açık durumu → sınır yok.
    if ($open === null || $close === null || $open === $close) {
        return null;
    }

    // Kapanış açılıştan küçük/eşitse gece yarısını aşmıştır: +1 gün.
    return $close <= $open ? $close + 1440 : $close;
}

/**
 * Verilen varış saatinde mekan en az $need dakika daha açık kalıyor mu?
 *
 * Gün planı bu fonksiyonu kullanır: kullanıcıyı "yolda kapanan" bir
 * mekana göndermek yerine, varış anında hâlâ açık olan adayları seçer.
 * Saat bilgisi olmayan mekanlar için iyimser davranır (true).
 *
 * @param array $place   Mekan kaydı.
 * @param int   $arrival Varış saati, gün içi dakika (örn. 19:30 → 1170).
 * @param int   $need    Mekanda geçirilmesi beklenen en az süre (dakika).
 * @return bool          Varışta yeterince açık kalıyorsa true.
 */
function place_fits_at(array $place, int $arrival, int $need = 30): bool
{
    // Kapanış dakikası (gece yarısını aşanlar 1440 eklenmiş hâlde).
    $close = place_close_minute($place);
    // Kapanış bilinmiyorsa (24 saat açık / saat yok) adayı eleme.
    if ($close === null) {
        return true;
    }

    // Açılış dakikası; yoksa yine iyimser davranıp true dönülür.
    $open = place_minutes($place['opens_at'] ?? '');
    if ($open === null) {
        return true;
    }

    // Varış, açılıştan önceyse ertesi güne taşı (ör. 01:00 varış, 18:00 açılış).
    // Döngü en fazla bir kez döner çünkü gün 1440 dakikadır.
    while ($arrival < $open) {
        $arrival += 1440;
    }

    // Varış + gereken süre, kapanıştan önce bitiyor mu?
    return $arrival + $need <= $close;
}

/** Dakikayı "18:40" biçiminde yazar; ertesi güne taşanları da normalize eder. */
function place_clock(int $minutes): string
{
    // Negatif değerlerde de doğru sonuç veren modulo (0–1439 aralığına indirger).
    $minutes = (($minutes % 1440) + 1440) % 1440;
    // Saat ve dakika iki haneli olacak şekilde biçimlendirilir.
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

/** "09:00 – 23:00" biçiminde çalışma saati etiketi; bilinmiyorsa boş. */
function place_hours_label(array $place): string
{
    // Saat metinleri okunur; geçerlilikleri aşağıda regex ile kontrol edilir.
    $opens  = trim((string) ($place['opens_at'] ?? ''));
    $closes = trim((string) ($place['closes_at'] ?? ''));

    // İki saatten biri bile geçersizse etiket üretilmez.
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $opens)
        || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $closes)) {
        return '';
    }

    // İlk 5 karakter "HH:MM"dir; araya uzun tire (en dash) konur.
    return substr($opens, 0, 5) . ' – ' . substr($closes, 0, 5);
}

/** Açık/kapalı durumunu insan diliyle söyler. */
function place_open_label(?bool $open): string
{
    // null = saat bilgisi yok; true/false = açık/kapalı.
    if ($open === null) {
        return 'Saat bilgisi yok';
    }
    // Kısa ternary: açıksa "Şimdi açık", değilse "Şu an kapalı".
    return $open ? 'Şimdi açık' : 'Şu an kapalı';
}

/**
 * Menkanın fotoğraf adresini döndürür.
 * - Boşsa null (arayüzde renkli placeholder gösterilir)
 * - http(s) ile başlıyorsa dış bağlantıdır, olduğu gibi kullanılır
 * - Aksi halde public/uploads içindeki dosyadır
 *
 * @param array|null $place Mekan kaydı; null da olabilir.
 * @return string|null      Kullanılabilir görsel adresi veya null.
 */
function place_image_url(?array $place): ?string
{
    // Kayıt yoksa alan da yoktur; boş metin kabul edilir.
    $image = trim((string) ($place['image'] ?? ''));
    // Görsel tanımlı değilse arayüz placeholder gösterir.
    if ($image === '') {
        return null;
    }
    // Dış URL (http/https) ise olduğu gibi bırakılır.
    if (preg_match('#^https?://#i', $image)) {
        return $image;
    }
    // Zaten "uploads/" ile başlıyorsa tekrar eklenmez; doğrudan site adresine bağlanır.
    if (str_starts_with($image, 'uploads/')) {
        return url($image);
    }
    // Çıplak dosya adı verilmişse uploads klasörü varsayılır.
    return url('uploads/' . $image);
}

/**
 * Mekanın harita linkini üretir.
 * Öncelik: adminin girdiği map_url → koordinat → isim + şehir araması.
 */
function map_link(array $place): string
{
    // Admin özel bir harita adresi girdiyse o kullanılır.
    $custom = trim((string) ($place['map_url'] ?? ''));
    if ($custom !== '') {
        return $custom;
    }

    // Koordinatlar; null veya boş metin "yok" sayılır.
    $lat = $place['lat'] ?? null;
    $lng = $place['lng'] ?? null;
    // İkisi de doluysa doğrudan koordinat araması yapılır ("lat,lng").
    if ($lat !== null && $lng !== null && $lat !== '' && $lng !== '') {
        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($lat . ',' . $lng);
    }

    // Son çare: "isim şehir" metniyle arama; şehir yoksa Kuzey Kıbrıs varsayılır.
    // rawurlencode boşlukları %20 yapar ve özel karakterleri güvenli hâle getirir.
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(
        trim(($place['name'] ?? '') . ' ' . ($place['city'] ?? 'Kuzey Kıbrıs'))
    );
}

/**
 * SVG ikon üretir. İkon tanımları views/partials/icons.php içindedir.
 * Kullanım: <?= icon('shuffle') ?>  veya  <?= icon('pin', 'icon--sm') ?>
 *
 * @param string $name  "i-<name>" sembolünün adı (örn. "pin").
 * @param string $class Ek CSS sınıfları.
 * @return string       Hazır <svg> HTML'i.
 */
function icon(string $name, string $class = ''): string
{
    // Temel "icon" sınıfına, verilmişse ek sınıflar boşlukla eklenir.
    $cls = 'icon' . ($class !== '' ? ' ' . $class : '');
    // <use href="#i-name"> ile sayfadaki SVG sembolüne referans verilir.
    // e(): sınıf ve isim değerleri HTML'e gömülmeden önce kaçırılır.
    return '<svg class="' . e($cls) . '" aria-hidden="true" focusable="false"><use href="#i-' . e($name) . '"></use></svg>';
}

/** "3 dk önce", "12.11.2026" gibi okunabilir tarih üretir. */
function nice_date(?string $date): string
{
    // Boş/null tarih için tire gösterilir.
    if (!$date) {
        return '—';
    }
    // Metni Unix zaman damgasına çevir; başarısızsa false döner.
    $ts = strtotime($date);
    // Ayrıştırılamayan tarih de tire olarak gösterilir (0 damgası da yanlıştır).
    if (!$ts) {
        return '—';
    }
    // Türkçe okunur biçim: gün.ay.yıl saat:dakika.
    return date('d.m.Y H:i', $ts);
}
