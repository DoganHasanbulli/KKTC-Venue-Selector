<?php
// Katı tip modu: yanlış tipte argüman sessizce dönüştürülmez.
declare(strict_types=1);

/**
 * ============================================================================
 *  public/api/plan-ics.php  —  GÜN PLANINI TAKVİME EKLE (.ics)
 * ============================================================================
 *  Neden bu dosya var?
 *  Kullanıcı gün planını yalnızca ekranda görsün değil, telefonunun
 *  takvimine de alabilsin. Bu, uygulamayı "bir kez bakılan site" olmaktan
 *  çıkarır; plan gerçek hayatta kullanılır.
 *
 *  Kullanım:
 *      GET /api/plan-ics.php?ids=3,7,12
 *      GET /api/plan-ics.php?ids=3,7,12&start=19:30
 *
 *  Cevap: text/calendar; charset=utf-8, dosya adı nereye-gun-plani.ics
 *
 *  Notlar:
 *    • Saatler "floating" (yerel) yazılır: takvim uygulaması saati olduğu
 *      gibi gösterir. X-WR-TIMEZONE yalnızca bilgi amaçlıdır.
 *    • Plan gece yarısını aşarsa bitiş tarihi ertesi güne taşınır.
 *    • Satırlar RFC 5545'e uygun şekilde 75 baytta katlanır.
 * ============================================================================
 */

// bootstrap: config, saat dilimi, PDO ve yardımcılar (place_minutes, mood_list...).
require_once __DIR__ . '/../../app/bootstrap.php';
// Servis katmanı: planByIds burada.
require_once __DIR__ . '/../../app/PlaceService.php';

// Bu uç nokta yalnızca indirme yapar; yazma yöntemleri erkenden reddedilir.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    // 405 + Allow: istemciye doğru yöntem bildirilir (RFC 7231).
    header('Allow: GET');
    http_response_code(405);
    // Düz metin: tarayıcıda indirme yerine okunabilir hata görünsün.
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Yalnızca GET desteklenir.';
    // Takvim üretimine hiç girilmez.
    exit;
}

// ---------------------------------------------------------------------------
// 1) ID'leri topla (en fazla 3 durak)
// ---------------------------------------------------------------------------
$ids = [];
// "3,7,12" → [3, 7, 12]; id hem anahtar hem değer, böylece tekrarlar elenir.
foreach (explode(',', (string) ($_GET['ids'] ?? '')) as $part) {
    // Boşluklar kırpılır, sayıya zorlanır; sayı olmayan parçalar 0'a düşer.
    $id = (int) trim($part);
    if ($id > 0) {
        $ids[$id] = $id;
    }
    // En fazla 3 durak: bundan sonrası hiç işlenmez.
    if (count($ids) >= 3) {
        break;
    }
}

// Mood isteğe bağlıdır; yalnızca beyaz listede varsa servise geçer.
// Geçersiz değer hata üretmez, sessizce yok sayılır.
$mood = trim((string) ($_GET['mood'] ?? ''));
// id yoksa plan da kurulamaz; aşağıdaki 404 dalına düşer.
$plan = $ids !== []
    ? (new PlaceService())->planByIds(
        array_values($ids),
        ics_start_param(), // ?start=19:30 → doğrulanmış saat veya null
        array_key_exists($mood, mood_list()) ? ['mood' => $mood] : []
    )
    : null;

// Plan yoksa veya mekanlar artık yayında değilse: indirme yerine düz metin hata.
if ($plan === null || $plan['stops'] === []) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bu plan bulunamadı veya mekanlar artık yayında değil.';
    exit;
}

// ---------------------------------------------------------------------------
// 2) Tarih ve saatleri hazırla
// ---------------------------------------------------------------------------
// Sunucunun ayarlı saat diliminde "şimdi" (bootstrap timezone'u belirler).
$date  = new DateTimeImmutable('now');
// Plan kendi başlangıç/bitişini taşımıyorsa şimdiki saatten başlar.
$start = $plan['start_at'] !== '' ? $plan['start_at'] : $date->format('H:i');
$end   = $plan['ends_at']  !== '' ? $plan['ends_at']  : $start;

// Seçilen saat bugün için geçmişte kaldıysa etkinlik yarına kurulur.
// (Ör. 23:50'de "00:30" seçildi → ertesi gün 00:30.)
// place_minutes: "HH:MM" → gün içi dakika; geçersizse null.
$startClock = place_minutes($start);
$nowClock   = ((int) $date->format('H')) * 60 + (int) $date->format('i');
// Karşılaştırma yalnızca saat üzerinden yapılır; tarih bugünden ileri alınmaz.
$eventDate  = ($startClock !== null && $startClock < $nowClock)
    ? $date->modify('+1 day')
    : $date;

// Metinden tarih-saat kurulur. Biçim bozuksa (teorik olarak) gece yarısına
// düşülür: istisna fırlatmak yerine makul bir etkinlik üretilir.
$startAt = DateTimeImmutable::createFromFormat('Y-m-d H:i', $eventDate->format('Y-m-d') . ' ' . $start)
    ?: $eventDate->setTime(0, 0);

// Bitiş her zaman başlangıç gününe yazılır; gece yarısı taşması bir sonraki adımda
// düzeltilir (böylece "23:00 → 01:00" gibi planlar 2 güne yayılmaz hatası olmaz).
$endAt = DateTimeImmutable::createFromFormat('Y-m-d H:i', $startAt->format('Y-m-d') . ' ' . $end)
    ?: $startAt;

// Plan gece yarısını aşmışsa bitiş ertesi gün olmalı.
if ($endAt <= $startAt) {
    $endAt = $endAt->modify('+1 day');
}

// ---------------------------------------------------------------------------
// 3) Takvim metnini kur
// ---------------------------------------------------------------------------
// Takvim kaydının başlığı: plan başlığı yoksa genel ad kullanılır.
$summary = 'Nereye? · ' . ($plan['title'] !== '' ? $plan['title'] : 'Gün planı');

$lines = [];
// Her durak tek satır olur: "1. 19:30 – 20:15 · Kafe X · Girne · adres · harita"
foreach ($plan['stops'] as $index => $stop) {
    $time = trim((string) ($stop['arrive_at'] ?? ''));
    $bits = []; // satırı oluşturan parçalar; boş olanlar sonra elenir

    // Varış saati varsa "gelinen – ayrılınan" aralığı yazılır.
    if ($time !== '') {
        $bits[] = $time . ' – ' . (string) ($stop['leave_at'] ?? '');
    }
    // Mekan adı her durumda eklenir (boşsa sonradan array_filter temizler).
    $bits[] = (string) ($stop['name'] ?? '');

    // Kategori ve şehir boş olanlar array_filter ile atılır; arada
    // gereksiz ", " kalmaz.
    $place = trim(implode(', ', array_filter([
        (string) ($stop['category_label'] ?? ''),
        (string) ($stop['city'] ?? ''),
    ])));
    if ($place !== '') {
        $bits[] = $place;
    }
    // Adres ve harita bağlantısı yalnızca doluysa eklenir.
    if (!empty($stop['address'])) {
        $bits[] = (string) $stop['address'];
    }
    if (!empty($stop['map_href'])) {
        $bits[] = (string) $stop['map_href'];
    }

    // Durak sırası 1'den başlar; boş parçalar yine elenir.
    $lines[] = ($index + 1) . '. ' . implode(' · ', array_filter($bits));
}

$description = implode("\n", $lines);
if (!empty($plan['share_url'])) {
    // HTTPS kapalı değilse https; HTTPS "off" string'i de kapalı sayılır.
    $scheme      = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    // Host başlığı istemciden gelir; burada yalnızca mutlak link kurmak için
    // kullanılır (ICS'i indiren kullanıcının kendi isteğine ait değer).
    $host        = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $shareUrl    = $scheme . '://' . $host . (string) $plan['share_url'];
    // Açıklamanın sonuna plan linki eklenir; ICS'i alan kişi tek tıkla açabilsin.
    $description .= "\n\nPlan linki: " . $shareUrl;
} else {
    $shareUrl = '';
}

// Konum alanı ilk duraktan türetilir: "Mekan Adı, Şehir".
$first   = $plan['stops'][0];
$location = trim(implode(', ', array_filter([
    (string) ($first['name'] ?? ''),
    (string) ($first['city'] ?? ''),
])));

// UID deterministik: aynı duraklar + aynı tarih → aynı UID. Böylece takvim
// uygulaması tekrar indirilen planı yeni etkinlik saymaz, mevcut kaydı günceller.
// sha1 burada güvenlik değil, sabit uzunlukta tekil kimlik üretmek için.
$uid = sha1(implode('-', array_keys($ids)) . '|' . $startAt->format('Y-m-d')) . '@nereye.local';

$ics = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',                     // RFC 5545'in zorunlu sürüm alanı
    'PRODID:-//Nereye//Gun Plani//TR', // üretici kimliği
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',                  // davet değil, "yayınlanan" bilgi
    'X-WR-CALNAME:' . ics_text($summary), // takvim adı: metin olduğu için kaçışlanır
    // Saat dilimi yalnızca bilgi amaçlıdır; DTSTART/DTEND yerel (floating) yazılır.
    'X-WR-TIMEZONE:' . (string) config('timezone', 'Europe/Nicosia'),
    'BEGIN:VEVENT',
    'UID:' . $uid,
    // Oluşturulma anı UTC'dir (Z soneki), diğer saatler yerel kalır.
    'DTSTAMP:' . gmdate('Ymd\THis\Z'),
    // Z yok = floating: takvim uygulaması saati olduğu gibi gösterir.
    'DTSTART:' . $startAt->format('Ymd\THis'),
    'DTEND:' . $endAt->format('Ymd\THis'),
    // Metin alanları (; , ve satır sonu içerebilir) ics_text ile kaçışlanır.
    'SUMMARY:' . ics_text($summary),
    'DESCRIPTION:' . ics_text($description),
    'LOCATION:' . ics_text($location),
];

if ($shareUrl !== '') {
    // URL bir metin alanı değil, URI'dir: kaçış yapılmaz ve mutlak olmalıdır.
    $ics[] = 'URL:' . $shareUrl;
}

// GEO yalnızca koordinatlar sayıysa eklenir; "35.34;33.32" biçimi RFC 5545'e uyar.
if (is_numeric($first['lat'] ?? null) && is_numeric($first['lng'] ?? null)) {
    $ics[] = 'GEO:' . (float) $first['lat'] . ';' . (float) $first['lng'];
}

$ics[] = 'END:VEVENT';
$ics[] = 'END:VCALENDAR';

$body = '';
// Her satır 75 baytta katlanır ve CRLF ile bitirilir (RFC 5545 satır sonu).
foreach ($ics as $line) {
    $body .= ics_fold($line) . "\r\n";
}

// ---------------------------------------------------------------------------
// 4) İndirme cevabı
// ---------------------------------------------------------------------------
// text/calendar: işletim sistemi/tarayıcı dosyayı takvim olarak tanısın.
header('Content-Type: text/calendar; charset=utf-8');
// attachment + sabit dosya adı: tarayıcıda indirme tetiklenir.
header('Content-Disposition: attachment; filename="nereye-gun-plani.ics"');
// Plan kişiye özel üretilir; ara önbelleklerde tutulmamalı.
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

// Gövde tek parça yazılır; başka çıktı (boşluk/BOM) ICS dosyasını bozar.
echo $body;

/**
 * Takvim isteğindeki isteğe bağlı başlangıç saatini okur.
 * Geçersizse null döner ve servis "şimdi"yi kullanır.
 */
function ics_start_param(): ?string
{
    // Dış girdi kırpılır; boşluklu " 19:30 " de geçerli sayılsın.
    $start = trim((string) ($_GET['start'] ?? ''));

    // Geçersiz biçimde null: çağıran taraf servisin varsayılanını kullanır.
    return place_minutes($start) === null ? null : $start;
}

/**
 * ICS metin alanlarını kaçırır: ters bölü, noktalı virgül, virgül ve satır sonu.
 * (RFC 5545 §3.3.11)
 */
function ics_text(string $value): string
{
    // Sıra önemli: önce ters bölü kaçışlanır; sonra eklenen kaçış karakterleri
    // (\; \, gibi) ikinci kez kaçışlanıp bozulmaz.
    $value = str_replace("\\", '\\\\', $value);
    // Satır sonları (CRLF, CR, LF) tek bir "\n" kaçışına indirilir.
    $value = str_replace(["\r\n", "\r", "\n"], '\\n', $value);
    // Alan ayırıcıları: kaçışlanmazsa takvim uygulaması alanı böler.
    $value = str_replace(';', '\\;', $value);
    $value = str_replace(',', '\\,', $value);

    return $value;
}

/**
 * Uzun satırları 75 baytta böler; devam satırları bir boşlukla başlar.
 * Türkçe karakterler UTF-8'de 2 bayt olduğu için mb_strcut kullanılır.
 */
function ics_fold(string $line): string
{
    // 75 baytı aşmayan satır olduğu gibi döner.
    if (strlen($line) <= 75) {
        return $line;
    }

    $out     = '';
    $chunk   = 75; // ilk satırda 75 bayt
    $offset  = 0;
    $length  = strlen($line); // bayt cinsinden toplam uzunluk

    // mb_strcut: çok baytlı UTF-8 karakteri ortadan kesmez; bayt sınırında
    // çalıştığı için RFC'nin istediği bayt sayısı korunur.
    while ($offset < $length) {
        $part = mb_strcut($line, $offset, $chunk, 'UTF-8');
        // İlk parça dışındaki satırlar bir boşlukla başlar (katlama kuralı).
        $out .= ($offset === 0 ? '' : ' ') . $part;
        $offset += strlen($part); // gerçekte yazılan bayt kadar ilerle
        $chunk   = 74; // devam satırlarında baştaki boşluk da sayılır
        if ($offset < $length) {
            $out .= "\r\n"; // satırlar arası ayırıcı
        }
    }

    return $out;
}
