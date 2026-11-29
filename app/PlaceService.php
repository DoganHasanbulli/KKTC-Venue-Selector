<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  app/PlaceService.php  —  İŞ KURALLARI / SEÇİM ALGORİTMASI
 * ============================================================================
 *  Uygulamanın kalbi burası. "Hangi mekan önerilsin?" ve "gün planı nasıl
 *  kurulsun?" kararları burada verilir. SQL yazılmaz; veriyi
 *  PlaceRepository'den ister, kuralı uygular, arayüzün kolayca kullanacağı
 *  hale getirir.
 *
 *  NEDEN ADİL RASTGELE (WEIGHTED RANDOM)?
 *  Saf random_int her seferinde aynı mekanı çıkarabilir. Biz her mekâna bir
 *  "şans ağırlığı" veriyoruz:
 *
 *      ağırlık = 1 / (1 + gösterim_sayısı ^ 1.35)
 *
 *  → Az gösterilen mekan daha yüksek ağırlık alır, çok çıkan yavaşlar.
 *  → Öne çıkanlar (is_featured) 1.75x, gizli hazineler 0.7x çarpan alır.
 *  → Son olarak ±%15 küçük bir rastgelelik eklenir ki sıra hiç şaşmasın.
 *
 *  YENİ NESİL FİLTRELER:
 *  → mood   : "Bugün nasıl bir gün?" (sakin, romantik, canlı...)
 *  → budget : "Cebimde en fazla ne var?" (fiyat seviyesi üst sınırı)
 *  → open   : yalnızca şu anda açık olan mekanlar
 *  → near   : konum izniyle 15 km içindeki mekanlar; yakın olan ağırlık alır
 *  → spend  : kategori × fiyat seviyesinden kişi başı tahmini harcama
 *  → plan   : 2-3 duraklı, paylaşılabilir gün rotası
 * ============================================================================
 */
require_once __DIR__ . '/PlaceRepository.php'; // SQL katmanı; servis doğrudan sorgu yazmaz

// Seçim algoritması ve gün planı kuralları bu sınıfta toplanır.
final class PlaceService
{
    private PlaceRepository $repo; // tüm veri erişimi bu nesne üzerinden yapılır

    // Repository dışarıdan verilebilir (test/DI); verilmezse kendi kurar.
    public function __construct(?PlaceRepository $repo = null)
    {
        $this->repo = $repo ?? new PlaceRepository();
    }

    /**
     * Rastgele bir mekan seçer.
     *
     * @param array{city?:string,category?:string,mood?:string,budget?:int,open?:bool} $filters
     * @param int[] $excluded Son gösterilenler (tekrar çıkmasın)
     * @return array{place:?array,pool:int,reset:bool}
     *         reset=true → "tekrar gösterme" listesi temizlendi (havuz bitti)
     */
    public function pick(array $filters = [], array $excluded = []): array
    {
        // Dışarıdan gelen filtreler config listelerine göre doğrulanır.
        $filters = $this->normalizeFilters($filters);

        // 1) Filtreye uyan ve daha önce gösterilmemiş adaylar
        $list  = $this->candidates($filters, $excluded);
        $reset = false; // havuz sıfırlandı mı? arayüz "baştan" bilgisini gösterir

        // 2) Havuz bittiyse (ör. şehirde 3 mekan var, 3'ü de gösterildi)
        //    listeyi sıfırlayıp baştan seçiyoruz. Buton asla boş dönmesin.
        if ($list === [] && $excluded !== []) {
            $list  = $this->candidates($filters, []); // dışlama olmadan yeniden dene
            $reset = true;
        }

        // Hâlâ aday yoksa (filtre çok dar): hata değil, boş sonuç döner.
        if ($list === []) {
            return ['place' => null, 'pool' => 0, 'reset' => $reset];
        }

        // 3) Ağırlıklı seçim + gösterim sayacı
        // Konum varsa yakınlık da ağırlığa eklenir (aşağıdaki weightedPick).
        $chosen = $this->weightedPick($list, $this->nearPoint($filters));
        $this->repo->markShown((int) $chosen['id']); // adalet sayacı artırılır

        return [
            'place' => $this->decorate($chosen, $filters), // arayüz alanları eklenmiş mekan
            'pool'  => count($list), // kaç aday arasından seçildi
            'reset' => $reset,
        ];
    }

    /**
     * Slot animasyonunda dönecek isimler.
     * Filtreye uyan havuzdan rastgele seçilir; son eleman JS tarafından
     * gerçek sonuçla değiştirilir.
     */
    public function names(array $filters = [], int $limit = 24): array
    {
        // Animasyon havuzu: dışlama yok, filtreye uyan tüm adaylar çekilir.
        $rows  = $this->candidates($this->normalizeFilters($filters), []);
        $names = array_values(array_filter(array_column($rows, 'name'))); // boş adlar atılır
        shuffle($names); // her istekte farklı sıra → animasyon canlı görünür

        return array_slice($names, 0, max(1, $limit)); // limit 0 gelse bile 1 isim döner
    }

    /** Filtreye uyan aday sayısı (arayüzdeki "kaç aday" rozeti için). */
    public function countCandidates(array $filters = []): int
    {
        // Dışlama listesi yok: rozet "toplam kaç aday var"ı gösterir.
        return count($this->candidates($this->normalizeFilters($filters), []));
    }

    /**
     * 2-3 duraklı, paylaşılabilir bir "gün planı" üretir.
     *
     * Neden rastgele üç mekan değil?
     *   Gerçek bir gün akışı kafe → yemek → bar sırasıyla kurulur. Aynı
     *   kategoriden üç mekan listelemek kullanıcıya "rota" hissi vermez.
     *   Bu yüzden önce kanonik sırayla, sonra kalan slotlar için diğer
     *   kategorilerden seçim yapılır.
     *
     * Uygulamayı rakipten ayıran kısım "varış saatli" seçim:
     *   • Plan seçilen başlangıç saatinden (veya "şimdi"den) kurulur; her
     *     durak için yol süresi ve kalma süresi hesaplanır. Böylece
     *     "18:40'ta orada olacaksın" denebilir.
     *   • Bir sonraki durak, varış anında kalma süresi + 15 dk daha açık
     *     kalan adaylar arasından seçilir. Yolda kapanan mekana göndermeyiz.
     *   • İlk durak, çevresinde en çok mekan olan bölgeden (çapa) seçilir;
     *     rota ada çapında dağılmaz, 45 km yarıçapında kalır.
     *   • Saat 20:00–03:59 arasındaysa sıra yemek → bar → kafe olur.
     *   • Plan saatinde hiçbir aday uymuyorsa boş plan döner; kapalı mekan
     *     "doldurma" için rotaya eklenmez.
     *   • Filtre darsa plan tek durakta kalabilir; arayüz bunu açıklar.
     *   • Her durak ve plan toplamı için kişi başı tahmini harcama eklenir.
     *
     * @return array{stops:array,route_href:?string,share_url:?string,stop_count:int,title:string,summary:string,legs:array,total_km:float,total_min:int,spend_per_person:?int,start_at:string,ends_at:string}
     */
    public function plan(array $filters = [], int $stops = 3, ?string $start = null): array
    {
        // Filtreler doğrulanır; plan tüm aday havuzundan kurulur (dışlama yok).
        $filters = $this->normalizeFilters($filters);
        $list    = $this->candidates($filters, []);

        // Aday yoksa boş plan döner; arayüz "uygun mekan yok" der.
        if ($list === []) {
            return $this->emptyPlan();
        }

        // Zaman çizelgesi: kullanıcı bir başlangıç saati seçtiyse o saatten,
        // seçmediyse "şimdi"den sonraki 10 dakikalık dilimden başlar.
        $startMinute = $this->startMinute($start); // "HH:MM" → dakika (yoksa şimdi)
        $clock       = $startMinute; // akış boyunca ilerleyen saat (dakika cinsinden)

        // Plan, "şu an" değil "plan saatinde" açık olan mekanlardan kurulur.
        // Örn. saat 17:00'de 21:00 için plan istenirse, 20:00'de kapanan
        // kafeler aday olmamalı. Hiçbir mekan uymuyorsa plan kurmayız;
        // kullanıcıyı kapalı bir mekana göndermek "plan" değildir.
        $fitsStart = array_values(array_filter(
            $list,
            static fn (array $place): bool => place_fits_at($place, $startMinute, 30) // en az 30 dk açık
        ));
        if ($fitsStart === []) {
            return $this->emptyPlan();
        }
        $list = $fitsStart; // havuz artık yalnızca başlangıç saatinde uygun mekanlar

        $stops = max(1, min(3, $stops)); // durak sayısı 1-3 aralığına sıkıştırılır

        // Akış sırası, "şimdi"ye değil planın başlangıç saatine göre belirlenir.
        // 19:30 için kafe → yemek → bar; 21:00 ve gece yarısı sonrası için
        // yemek → bar → kafe.
        $hour  = intdiv($startMinute, 60); // başlangıç saati (0-23)
        $order = ($hour >= 20 || $hour < 4) // 20:00–03:59 → gece akışı
            ? ['yemek', 'bar', 'kafe']
            : ['kafe', 'yemek', 'bar']; // diğer saatler → gündüz/akşam akışı

        // Kategoriye göre grupla; her gruptan ağırlıklı seçim yapılır.
        $byCategory = []; // kategori slug'ı → o kategorideki mekan listesi
        foreach ($list as $place) {
            $byCategory[(string) $place['category']][] = $place;
        }

        $chosen  = []; // plana giren duraklar (rotadaki sırayla)
        $usedIds = []; // aynı mekanın iki kez eklenmesini engeller

        // Çapa seçimi: gün planının ilk durağını "çevresinde en çok mekan
        // olan" bölgeden seçiyoruz. Böylece rota ada çapında dağılmaz;
        // 2-3 durak gerçekten yürütülebilir bir gün olur.
        //
        // Çapa, akış sırasındaki ilk kategoriden seçilir; ama o kategoride
        // planlanan kalma süresi + 15 dk açık kalan yoksa sıradaki kategoriye
        // geçilir. 19:30'da 20:00'de kapanan kafeyi çapa yapmak yerine
        // 23:30'a kadar açık restoranla başlamak daha iyi bir plandır.
        $anchorPool    = []; // çapa olabilecek adaylar
        $firstCategory = null; // çapanın kategorisi; akışta bir daha seçilmez

        foreach ([false, true] as $relaxed) { // ilk tur sıkı, ikinci tur gevşek koşul
            foreach ($order as $category) { // kategoriler kanonik akış sırasında denenir
                $pool = array_values(array_filter(
                    $byCategory[$category] ?? [], // o kategoride mekan yoksa boş dizi
                    function (array $place) use ($startMinute, $relaxed): bool {
                        // İlk turda tam kalma süresi + 15 dk, ikinci turda
                        // yalnızca 30 dk açık olma koşulu aranır.
                        $need = $relaxed
                            ? 30
                            : $this->stayMinutes((string) $place['category']) + 15;

                        return place_fits_at($place, $startMinute, $need); // başlangıçta açık mı?
                    }
                ));

                if ($pool !== []) { // ilk uygun kategori çapanın kategorisi olur
                    $anchorPool    = $pool;
                    $firstCategory = $category;
                    break 2; // içteki ve dıştaki döngüden birlikte çık
                }
            }
        }

        // Hiçbir kategoride uygun aday yoksa plan kurulamaz.
        if ($anchorPool === []) {
            return $this->emptyPlan();
        }

        // Çapa: seçilen havuzdan, çevresi en kalabalık bölgeyi tercih ederek seçilir.
        $anchor = $this->chooseAnchor($anchorPool, $list, $clock);

        $chosen[]  = $anchor; // planın ilk durağı
        $usedIds[] = (int) $anchor['id']; // bir daha seçilmesin

        $clock += $this->stayMinutes((string) $anchor['category']); // çapada geçen süre
        $prev   = $anchor; // sonraki durağın yol süresi buradan hesaplanır

        // 1. geçiş: kanonik gün akışı (çapanın kategorisi zaten seçildi)
        foreach ($order as $category) {
            // Yeterli durak toplandıysa ya da havuz tükendiyse döngü biter.
            if (count($chosen) >= $stops || count($chosen) >= count($list)) {
                break;
            }
            // Çapanın kategorisi atlanır; o kategoride mekan yoksa da atlanır.
            if ($category === $firstCategory || empty($byCategory[$category])) {
                continue;
            }

            // Bu kategoriden, henüz plana girmemiş adaylar.
            $pool = array_values(array_filter(
                $byCategory[$category],
                static fn (array $place): bool => !in_array((int) $place['id'], $usedIds, true)
            ));
            if ($pool === []) {
                continue;
            }

            // Zamana (varışta açık mı?) ve çapa mesafesine göre ağırlıklı seçim.
            $pick = $this->pickTimed($pool, $clock, $prev, $anchor);
            if ($pick === null) {
                continue; // bu kategori çapa bölgesinde yok; akışı bozmadan atla
            }

            $chosen[]  = $pick; // pickTimed $clock/$prev değerlerini güncelledi
            $usedIds[] = (int) $pick['id'];
        }

        // 2. geçiş: eksik slotları farklı kategorilerden tamamla
        while (count($chosen) < $stops && count($chosen) < count($list)) {
            // Henüz kullanılmamış tüm adaylar (kategori ayrımı yok).
            $pool = array_values(array_filter(
                $list,
                static fn (array $place): bool => !in_array((int) $place['id'], $usedIds, true)
            ));

            if ($pool === []) {
                break; // aday kalmadı
            }

            // Planda hiç temsil edilmeyen kategoriler öncelik kazanır (çeşitlilik).
            $usedCats = array_map(
                static fn (array $place): string => (string) $place['category'],
                $chosen
            );
            $freshCats = array_values(array_filter(
                $pool,
                static fn (array $place): bool => !in_array((string) $place['category'], $usedCats, true)
            ));

            // Önce yeni kategori, yoksa genel havuzdan seç.
            $pick = $this->pickTimed($freshCats !== [] ? $freshCats : $pool, $clock, $prev, $anchor);
            if ($pick === null && $freshCats !== []) {
                // Farklı türden uygun durak yoksa aynı türden (ör. ikinci bir
                // kafe) ekle: iki kafe, tek duraktan iyi bir gündür.
                $pick = $this->pickTimed($pool, $clock, $prev, $anchor);
            }
            if ($pick === null) {
                break; // çapa bölgesinde uygun durak kalmadı
            }

            $chosen[]  = $pick;
            $usedIds[] = (int) $pick['id'];
        }

        // Son güvence: filtre dar olduğu için plan tek durakta kalmasın.
        // Çapa bölgesinde uygun durak yoksa en yakın (ve hâlâ açık) mekanı
        // ekle; 2 duraklı kısa bir rota, tek duraktan daha kullanışlıdır.
        if ($stops >= 2 && count($chosen) === 1 && count($list) > 1) {
            $extra = $this->nearestExtra($list, $chosen, $clock, $anchor);
            if ($extra !== null) {
                $chosen[] = $extra; // ikinci durak eklendi
            }
        }

        // Plan da öneri sayılır: adalet algoritması bunu bilsin.
        foreach ($chosen as $place) {
            $this->repo->markShown((int) $place['id']); // her durak için sayaç artar
        }

        // Duraklar arayüz biçimine çevrilir (görsel, harita, açık/kapalı, gerekçe).
        $decorated = [];
        foreach ($chosen as $place) {
            $decorated[] = $this->decorate($place, $filters);
        }

        // Ortak plan cevabı: başlık, saatler, mesafe, paylaşım linki.
        return $this->planPayload($decorated, $filters, $startMinute);
    }

    /**
     * Paylaşılan bir plan linkindeki id'leri yeniden yükler.
     * Mekan silinmişse sessizce atlanır; kalan duraklar gösterilir.
     *
     * @param int[] $ids
     * @param string|null $start Paylaşılan planın başlangıç saati
     * @param array $filters Başlığı ve paylaşım linkini doğru kurmak için mod
     * @return array{stops:array,route_href:?string,share_url:?string,stop_count:int}|null
     */
    public function planByIds(array $ids, ?string $start = null, array $filters = []): ?array
    {
        // Paylaşılan plan da aynı filtre doğrulamasından geçsin: başlık,
        // kişi başı harcama ve (varsa) kullanıcının kendi konumuna mesafe
        // tutarlı hesaplanır.
        $filters = $this->normalizeFilters($filters);

        $stops = []; // yeniden kurulan durak listesi
        $seen  = []; // aynı id iki kez işlenmesin (id → true)

        foreach ($ids as $id) {
            $id = (int) $id;
            // Geçersiz id, tekrar eden id ve 3'ten fazla durak atlanır.
            if ($id <= 0 || isset($seen[$id]) || count($stops) >= 3) {
                continue;
            }
            $seen[$id] = true;

            $place = $this->repo->find($id);
            // Kayıt yoksa veya mekan pasifleştirilmişse sessizce atlanır.
            if ($place === null || (int) $place['is_active'] !== 1) {
                continue;
            }
            $stops[] = $this->decorate($place, $filters); // arayüz alanları eklenir
        }

        // Hiçbir durak kalmadıysa plan yok; kaldıysa ortak cevap üretilir.
        return $stops === [] ? null : $this->planPayload($stops, $filters, $this->startMinute($start));
    }

    /**
     * Ana sayfa için filtre bilgileri ve genel istatistikler.
     * Şehir/kategori/mod sırası config.php'deki sırayla aynıdır.
     */
    public function catalog(): array
    {
        // Üç ayrı sayım sorgusu: şehir, kategori, genel toplamlar.
        $cityCounts = $this->repo->cityCounts(); // ['Girne' => 5, ...]
        $catCounts  = $this->repo->categoryCounts(); // ['kafe' => 8, ...]
        $totals     = $this->repo->totals(); // toplam/aktif/gösterim/gidiyorum

        // Şehir listesi config sırasını korur; sayaç yoksa 0 gösterilir.
        $cities = [];
        foreach (city_list() as $city) {
            $cities[] = [
                'name'  => $city,
                'count' => $cityCounts[$city] ?? 0,
            ];
        }

        // Kategori kartları: slug + görünen ad + emoji/renk + adet.
        $categories = [];
        foreach (category_list() as $slug => $meta) {
            $categories[] = [
                'slug'  => $slug,
                'label' => $meta['label'],
                'emoji' => $meta['emoji'],
                'color' => $meta['color'],
                'desc'  => $meta['desc'] ?? '', // açıklama opsiyonel
                'count' => $catCounts[$slug] ?? 0,
            ];
        }

        // Mod (ruh hali) kartları; adet gösterilmediği için sayım gerekmez.
        $moods = [];
        foreach (mood_list() as $slug => $meta) {
            $moods[] = [
                'slug'  => $slug,
                'label' => $meta['label'],
                'emoji' => $meta['emoji'],
                'color' => $meta['color'],
                'desc'  => $meta['desc'] ?? '',
            ];
        }

        // "Şimdi açık" sayısı: uydurma değil, gerçek saat bilgisinden hesaplanır.
        // Saati girilmemiş mekanlar sayıya katılmaz (bilinmeyen açık sayılmaz).
        // Yalnızca saat kolonları çekilir: sayım için tüm satır gerekmez.
        $now     = new DateTimeImmutable('now'); // tek "şimdi" → tüm satırlar aynı ana göre
        $openNow = 0; // açık mekan sayacı
        foreach ($this->repo->openHours() as $row) {
            if (place_is_open($row, $now) === true) { // yalnızca kesin "açık" sayılır
                $openNow++;
            }
        }

        return [
            'cities'        => $cities,
            'categories'    => $categories,
            'moods'         => $moods,
            'total'         => $totals['active'], // kullanıcıya gösterilen havuz
            'totalAll'      => $totals['total'],  // pasifler dahil tüm kayıtlar
            'openNow'       => $openNow,
            'cityCount'     => count(city_list()),
            'categoryCount' => count(category_list()),
            'moodCount'     => count($moods),
            'stats'         => [
                'shown' => $totals['shown'], // toplam gösterim
                'going' => $totals['going'], // toplam "gidiyorum"
            ],
        ];
    }

    /** "Gidiyorum" tıklaması: sayacı artır, güncel sayıyı döndür. */
    public function go(int $id): ?array
    {
        $place = $this->repo->find($id);
        // Pasif veya olmayan mekana tıklama sayılmaz.
        if ($place === null || (int) $place['is_active'] !== 1) {
            return null;
        }

        return [
            'id'       => $id,
            'go_count' => $this->repo->markGoing($id), // artırma sonrası güncel değer
        ];
    }

    /**
     * Filtreleri güvenli ve tek biçimli hale getirir.
     * Dışarıdan gelen her değer config listeleriyle doğrulanır.
     */
    private function normalizeFilters(array $filters): array
    {
        // Şehir: config'deki şehir listesinde yoksa filtre kapatılır.
        $city = (string) ($filters['city'] ?? '');
        if (!in_array($city, city_list(), true)) {
            $city = '';
        }

        // Kategori: config'deki slug'lardan biri değilse filtre kapatılır.
        $category = (string) ($filters['category'] ?? '');
        if (!array_key_exists($category, category_list())) {
            $category = '';
        }

        // Mod: mood_list() anahtarlarıyla doğrulanır.
        $mood = (string) ($filters['mood'] ?? '');
        if (!array_key_exists($mood, mood_list())) {
            $mood = '';
        }

        // Bütçe: 1-3 arası fiyat seviyesi; aralık dışı değer "filtre yok" (0) sayılır.
        $budget = (int) ($filters['budget'] ?? 0);
        if ($budget < 1 || $budget > 3) {
            $budget = 0;
        }

        // "Yakınımdaki" filtresi yalnızca geçerli koordinatla çalışır.
        // Konum yoksa/bozuksa filtre sessizce kapanır; kullanıcıyı yanlışlıkla
        // tüm aday havuzundan mahrum bırakmayız.
        $near = !empty($filters['near']); // bayrak: kullanıcı konum paylaştı mı?
        $lat  = is_numeric($filters['lat'] ?? null) ? (float) $filters['lat'] : null;
        $lng  = is_numeric($filters['lng'] ?? null) ? (float) $filters['lng'] : null;

        // Yarıçap: istemciden gelebilir; gelmezse config varsayılanı (15 km).
        $radius = is_numeric($filters['radius'] ?? null)
            ? (float) $filters['radius']
            : (float) config('near.radius_km', 15);
        $radius = max(1.0, min(50.0, $radius)); // 1-50 km aralığına sabitlenir

        // Koordinat yoksa veya fiziksel olarak geçersizse yakınlık filtresi kapanır.
        if (!$near || $lat === null || $lng === null
            || abs($lat) > 90 || abs($lng) > 180) {
            $near = false;
            $lat  = null;
            $lng  = null;
        }

        // Servis içinde kullanılan tek biçimli filtre dizisi.
        return [
            'city'     => $city,
            'category' => $category,
            'mood'     => $mood,
            'budget'   => $budget,
            'open'     => !empty($filters['open']), // yalnızca şu an açık olanlar
            'near'     => $near,
            'lat'      => $lat,
            'lng'      => $lng,
            'radius'   => $radius,
        ];
    }

    /**
     * Repository'den adayları alır; "şimdi açık" ve "yakınımdaki"
     * filtrelerini uygular. Saat hesabı place_is_open() ile yapılır; böylece
     * gece yarısını aşan kapanışlar (18:00–02:00) doğru yorumlanır.
     *
     * Yakınımdaki filtresi koordinatı olmayan mekanları eler: kullanıcıya
     * "15 km içinde" deyip konumu bilinmeyen bir yeri göstermek dürüst olmaz.
     */
    private function candidates(array $filters, array $excluded): array
    {
        // SQL tarafı: şehir/kategori/mod/bütçe ve dışlama listesi.
        $list = $this->repo->candidates([
            'city'     => $filters['city'] ?? null,
            'category' => $filters['category'] ?? null,
            'mood'     => $filters['mood'] ?? null,
            'budget'   => $filters['budget'] ?? null,
            'exclude'  => $excluded,
        ]);

        // "Şimdi açık" filtresi PHP tarafında: saat yorumu tek yerde kalsın.
        if (!empty($filters['open'])) {
            $list = array_values(array_filter(
                $list,
                static fn (array $place): bool => place_is_open($place) === true // kesin açık
            ));
        }

        // "Yakınımdaki" filtresi: yarıçap içinde kalanlar, mesafeye göre elenir.
        $near = $this->nearPoint($filters);
        if ($near !== null) {
            $list = array_values(array_filter(
                $list,
                function (array $place) use ($near): bool {
                    $distance = $this->distanceKmTo($place, $near);

                    // Koordinatı olmayan (null) veya yarıçapı aşan mekan elenir.
                    return $distance !== null && $distance <= $near['radius'];
                }
            ));
        }

        return $list; // filtrelenmiş aday listesi
    }

    /**
     * Filtrelerde geçerli bir konum varsa onu sade bir noktaya indirger.
     * Aksi halde null döner; tüm mesafe hesapları bu kapıdan geçer.
     */
    private function nearPoint(array $filters): ?array
    {
        // Bayrak kapalıysa ya da koordinat sayı değilse konum yok sayılır.
        if (empty($filters['near'])
            || !is_numeric($filters['lat'] ?? null)
            || !is_numeric($filters['lng'] ?? null)) {
            return null;
        }

        return [
            'lat'    => (float) $filters['lat'],
            'lng'    => (float) $filters['lng'],
            // Yarıçap en az 1 km; ayarlanmamışsa config'deki varsayılan.
            'radius' => max(1.0, (float) ($filters['radius'] ?? config('near.radius_km', 15))),
        ];
    }

    /** Mekanın verilen konuma kuş uçuşu uzaklığı (km); koordinat yoksa null. */
    private function distanceKmTo(array $place, array $near): ?float
    {
        // Mekanın koordinatı yoksa mesafe hesaplanamaz.
        if (!is_numeric($place['lat'] ?? null) || !is_numeric($place['lng'] ?? null)) {
            return null;
        }

        // Kullanıcı noktası ile mekan noktası arasındaki haversine mesafesi.
        return $this->haversineKm(
            (float) $near['lat'],
            (float) $near['lng'],
            (float) $place['lat'],
            (float) $place['lng']
        );
    }

    /**
     * Ağırlıklı rulet çarkı. Aynı anda tek bir mekan döndürür.
     *
     * $near verilirse yakınlık ağırlığı da eklenir: 15 km yarıçapındaki
     * mekanlar arasında bile "ayağına en yakın olan" biraz daha sık çıkar.
     * Adalet algoritması bozulmaz; yalnızca mesafe bir çarpan olur.
     *
     * @param array|null $near ['lat' => float, 'lng' => float, 'radius' => float]
     */
    private function weightedPick(array $list, ?array $near = null): array
    {
        $weights = []; // her adayın hesaplanan ağırlığı (aynı sırada)
        $total   = 0.0; // ağırlıklar toplamı = rulet çarkının uzunluğu

        foreach ($list as $place) {
            $shown = (int) ($place['shown_count'] ?? 0); // kaç kez gösterildi

            // Üs 1.35: ilk birkaç gösterimde fark belirgin, sonra yavaşlar
            $weight = 1 / (1 + ($shown ** 1.35));

            if ((int) ($place['is_featured'] ?? 0) === 1) {
                $weight *= 1.75; // editörün öne çıkardığı mekanlar
            }
            if ((int) ($place['is_hidden_gem'] ?? 0) === 1) {
                $weight *= 0.7;  // gizli hazineler daha nadir ama sürprizli
            }

            // Yakınlık: merkeze 0 km → 1.9x, yarıçap sınırında → 1.0x.
            // Böylece "yakınımdaki" filtresi gerçekten yakını öne çıkarır.
            if ($near !== null) {
                $distance = $this->distanceKmTo($place, $near);
                if ($distance !== null) {
                    // closeness: 1 (merkezde) → 0 (yarıçap sınırında)
                    $closeness = max(0.0, 1 - min(1.0, $distance / max(1.0, (float) $near['radius'])));
                    $weight *= 1 + $closeness * 0.9; // en fazla +%90 ağırlık
                }
            }

            // ±%15 canlılık: aynı istatistikteki mekanlar arasında da çeşitlilik
            $weight *= 0.85 + (random_int(0, 1000) / 1000) * 0.30;

            $weights[] = $weight;
            $total    += $weight; // toplam, rulet aralığını belirler
        }

        // 0 ile toplam ağırlık arasında rastgele bir nokta
        $needle = (random_int(0, 1_000_000) / 1_000_000) * $total;
        $chosen = $list[count($list) - 1]; // yuvarlama hatalarına karşı güvenlik

        // Rulet: ağırlıkları sırayla düş; nokta sıfıra inince o aday seçilir.
        foreach ($list as $i => $place) {
            $needle -= $weights[$i];
            if ($needle <= 0) {
                $chosen = $place;
                break;
            }
        }

        return $chosen;
    }

    /**
     * Gün planının çapasını seçer: başlangıçta açık olanlar arasından,
     * 45 km çevresinde en çok mekan bulunan bölgeyi tercih eder.
     *
     * Neden? Rastgele ilk durak Karpaz'da, ikinci durak Lefke'de olursa
     * "gün planı" 3 saatlik yol olur. Yoğun bölgeden başlamak rotayı
     * gerçekçi kılar; eşit yoğunluktaki adaylar arasında adalet algoritması
     * yine devreye girer.
     */
    private function chooseAnchor(array $pool, array $all, int $start): array
    {
        // Çapa, planlanan kalma süresi + 15 dk pay kadar açık kalmalı.
        $fit = array_values(array_filter(
            $pool,
            fn (array $place): bool => place_fits_at(
                $place,
                $start,
                $this->stayMinutes((string) $place['category']) + 15
            )
        ));
        // Uyan varsa havuz daraltılır; yoksa mevcut havuzla devam edilir.
        if ($fit !== []) {
            $pool = $fit;
        }

        // Önce "arkasından ikinci durak gelebilecek" çapaları tercih et.
        // Aksi halde plan, çevresinde açık ikinci mekan olmayan bir bölgede
        // başlayıp tek durakta kalıyordu.
        $withNext = array_values(array_filter(
            $pool,
            fn (array $place): bool => $this->hasSecondStop($place, $all, $start)
        ));
        if ($withNext !== []) {
            $pool = $withNext;
        }

        $bestCount = -1; // en yüksek komşu sayısı (henüz yok)
        $counts    = []; // aday id → 45 km içindeki mekan sayısı

        foreach ($pool as $candidate) {
            $counts[(int) $candidate['id']] = $this->clusterCount($candidate, $all, 45);
            $bestCount = max($bestCount, $counts[(int) $candidate['id']]);
        }

        // En yoğun bölge her zaman aynı çıkmasın: en iyi bölgeye bir mekan
        // yakınlığındaki adayları da havuza al.
        $threshold = max(1, $bestCount - 1); // en iyiden en fazla 1 eksik
        $nearBest  = array_values(array_filter(
            $pool,
            static fn (array $candidate): bool => $counts[(int) $candidate['id']] >= $threshold
        ));

        // Son seçim yine adalet algoritmasıyla: yoğun bölge içinde ağırlıklı.
        return $this->weightedPick($nearBest !== [] ? $nearBest : $pool);
    }

    /**
     * Çapadan sonra, varış anında hâlâ açık olan ikinci bir durak var mı?
     * Çapa seçiminde "tek durakta kalan plan" sorununu baştan önler.
     */
    private function hasSecondStop(array $anchor, array $all, int $start): bool
    {
        // Çapadan ayrılma saati: başlangıç + çapada kalma süresi.
        $base = $start + $this->stayMinutes((string) $anchor['category']);

        foreach ($all as $other) {
            // Aynı mekan ikinci durak olamaz.
            if ((int) $other['id'] === (int) $anchor['id']) {
                continue;
            }
            // 45 km dışındaki aday "rota" sayılmaz.
            if (!$this->withinKm($anchor, $other, 45)) {
                continue;
            }

            // Varış: çapadan ayrılış + tahmini yol süresi.
            $arrive = $base + $this->travelMinutes($anchor, $other);
            // Kalma süresi + 15 dk pay kadar açık kalmalı.
            $need   = $this->stayMinutes((string) $other['category']) + 15;
            if (place_fits_at($other, $arrive, $need)) {
                return true; // en az bir uygun ikinci durak bulundu
            }
        }

        return false;
    }

    /** Bir mekanın $radius km çevresinde kaç mekan var? (Kendisi hariç.) */
    private function clusterCount(array $candidate, array $all, float $radius): int
    {
        $count = 0; // komşu sayacı
        foreach ($all as $other) {
            // Kendisi komşu sayılmaz.
            if ((int) $other['id'] === (int) $candidate['id']) {
                continue;
            }
            if ($this->withinKm($candidate, $other, $radius)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Tek durakta kalan planı en yakın uygun mekanla tamamlar.
     * Yalnızca varış anında hâlâ açık olan adaylar eklenir; kapanmış bir
     * mekanı "doldurma" için plana koymak kullanıcıyı boşa yola çıkarır.
     * Çapa bölgesi dışına taşan adaylar da elenir.
     */
    private function nearestExtra(array $list, array $chosen, int $clock, ?array $anchor = null): ?array
    {
        // Plana giren id'ler: aynı mekan ikinci kez eklenmesin.
        $used = array_map(
            static fn (array $place): int => (int) $place['id'],
            $chosen
        );
        $prev = $chosen[count($chosen) - 1]; // yol süresi son duraktan hesaplanır

        $fit = []; // zaman/mesafe koşullarını geçen adaylar

        foreach ($list as $candidate) {
            // Kullanılmış mekan atlanır.
            if (in_array((int) $candidate['id'], $used, true)) {
                continue;
            }
            // Çapa bölgesi (45 km) dışına taşan aday rota bütünlüğünü bozar.
            if ($anchor !== null && !$this->withinKm($anchor, $candidate, 45)) {
                continue;
            }

            // Varış saati: şu anki saat + son duraktan yol süresi.
            $arrive = $clock + $this->travelMinutes($prev, $candidate);
            // Kalma süresi + 15 dk pay kadar açık kalmalı.
            $need   = $this->stayMinutes((string) $candidate['category']) + 15;
            if (place_fits_at($candidate, $arrive, $need)) {
                $fit[] = $candidate;
            }
        }

        // Uygun aday yoksa plan tek durakta kalır.
        if ($fit === []) {
            return null;
        }

        // Yol süresine göre artan sıralama: en yakın adaylar başa gelir.
        usort(
            $fit,
            fn (array $a, array $b): int =>
                $this->travelMinutes($prev, $a) <=> $this->travelMinutes($prev, $b)
        );

        // En yakın iki aday arasında ağırlıklı seçim: her zaman aynı mekan
        // çıkmasın, ama rota dağılmasın.
        return $this->weightedPick(array_slice($fit, 0, 2));
    }

    /**
     * Zamanı ve coğrafyayı bilen seçim.
     *
     * Adaylar önce varış anında açık kalma koşulundan geçer; ardından
     * planın ilk durağına (çapa) 45 km'den uzak olanlar elenir. Böylece
     * "Karpaz'da kahve, Lefke'de yemek" gibi 3 saatlik rotalar oluşmaz.
     * Uygun aday yoksa null döner; çağıran taraf o kategoriyi atlar.
     *
     * @param array      $pool   Aynı kategoriden adaylar
     * @param int        $clock  Planın o anki saati (dakika)
     * @param array|null $prev   Bir önceki durak
     * @param array|null $anchor Planın ilk durağı (çapa)
     */
    private function pickTimed(array $pool, int &$clock, ?array &$prev, ?array $anchor = null): ?array
    {
        $fit = []; // koşulları geçen adaylar

        foreach ($pool as $candidate) {
            // Çapa bölgesi dışındaki aday, rota dağılmasın diye elenir.
            if ($anchor !== null && !$this->withinKm($anchor, $candidate, 45)) {
                continue;
            }

            // Varış saati: önceki durak varsa yol süresi eklenir.
            $arrive = $clock + ($prev !== null ? $this->travelMinutes($prev, $candidate) : 0);
            // Durak, planlanan kalma süresi + 15 dk pay kadar açık kalmalı.
            // Yalnızca "30 dk açık" aramak, kapanmak üzere olan mekanları
            // seçip planda "sıkışık" uyarısı üretiyordu.
            $need = $this->stayMinutes((string) $candidate['category']) + 15;
            if (place_fits_at($candidate, $arrive, $need)) {
                $fit[] = $candidate;
            }
        }

        // Uygun aday yoksa çağıran taraf bu kategoriyi atlar.
        if ($fit === []) {
            return null;
        }

        // Çapa bölgesinde kalanlar arasında bir önceki durağa en yakın
        // seçenekleri öne al: 35 dk'dan uzun her bacak planı yorar.
        if ($prev !== null) {
            $near = array_values(array_filter(
                $fit,
                fn (array $candidate): bool => $this->travelMinutes($prev, $candidate) <= 35
            ));
            // Yakın aday varsa havuz ona daraltılır; yoksa tümü kalır.
            if ($near !== []) {
                $fit = $near;
            }
        }

        // Adalet algoritması burada da devrede.
        $pick   = $this->weightedPick($fit);
        // Seçilen durağa gerçek varış saati yeniden hesaplanır.
        $arrive = $clock + ($prev !== null ? $this->travelMinutes($prev, $pick) : 0);

        // Referans parametreler güncellenir: sonraki durak buradan devam eder.
        $clock = $arrive + $this->stayMinutes((string) $pick['category']);
        $prev  = $pick;

        return $pick;
    }

    /** İki mekan $max km yarıçapında mı? Koordinat yoksa iyimser davranır. */
    private function withinKm(array $a, array $b, float $max): bool
    {
        // Koordinat eksikse mesafe bilinmiyor: adayı elemek yerine kabul et.
        if (!is_numeric($a['lat'] ?? null) || !is_numeric($a['lng'] ?? null)
            || !is_numeric($b['lat'] ?? null) || !is_numeric($b['lng'] ?? null)) {
            return true;
        }

        // Kuş uçuşu mesafe sınırın altında mı?
        return $this->haversineKm(
            (float) $a['lat'], (float) $a['lng'],
            (float) $b['lat'], (float) $b['lng']
        ) <= $max;
    }

    /** Şu andan sonraki 10 dakikalık dilim: 14:32 → 14:40. */
    private function nextStartMinute(): int
    {
        $now = new DateTimeImmutable('now');
        // Saat + dakika → gün içi dakika; +5 dk hazırlık payı eklenir.
        $min = ((int) $now->format('H')) * 60 + (int) $now->format('i') + 5;

        // 10'un katına yukarı yuvarla; 1440 = bir gün → gece yarısında 0'a döner.
        return ((int) (ceil($min / 10) * 10)) % 1440;
    }

    /**
     * Planın başlangıç dakikası. Kullanıcı "HH:MM" verdiyse onu kullanır;
     * vermediyse "şimdi"ye en yakın 10 dakikalık dilime yuvarlar.
     * Böylece aynı paylaşım linki her açılışta aynı saatleri gösterir.
     */
    private function startMinute(?string $start): int
    {
        $minute = place_minutes($start); // "18:30" → 1110, geçersizse null

        return $minute ?? $this->nextStartMinute(); // saat yoksa "şimdi"
    }

    /**
     * Kategoriye göre tahmini kalma süresi (dakika).
     * Bu sayılar planın "ne zaman biter?" sorusuna dürüst cevap vermesini sağlar.
     */
    private function stayMinutes(string $category): int
    {
        // Bilinmeyen kategori için güvenli varsayılan: 60 dk.
        return [
            'kafe'   => 45,
            'yemek'  => 75,
            'bar'    => 60,
            'macera' => 90,
            'serin'  => 60,
        ][$category] ?? 60;
    }

    /** İki mekan arasındaki tahmini yol süresi (dk); koordinat yoksa 0. */
    private function travelMinutes(array $a, array $b): int
    {
        // Koordinat eksikse yol süresi bilinemez; 0 kabul edilir.
        if (!is_numeric($a['lat'] ?? null) || !is_numeric($a['lng'] ?? null)
            || !is_numeric($b['lat'] ?? null) || !is_numeric($b['lng'] ?? null)) {
            return 0;
        }

        // Kuş uçuşu mesafe × 1.3 → gerçek yol tahmini (dolambaç payı).
        $km = $this->haversineKm(
            (float) $a['lat'], (float) $a['lng'],
            (float) $b['lat'], (float) $b['lng']
        ) * 1.3;

        // Ortalama 32 km/s + 4 dk park/paylaşım payı; en az 4 dk.
        return max(4, (int) round($km / 32 * 60) + 4);
    }

    /**
     * Plan cevabını ortak biçime getirir: başlık, duraklar, harita rotası,
     * paylaşılabilir link ve duraklar arası mesafe/süre tahmini.
     *
     * @param array $places Dekore edilmiş mekanlar
     * @param array $filters Aktif filtreler (başlığı moda göre seçmek için)
     * @param int|null $startMinute Planın başlangıç dakikası; null ise "şimdi"
     */
    private function planPayload(array $places, array $filters = [], ?int $startMinute = null): array
    {
        // Paylaşım linki için durakların id sırası.
        $ids = array_map(static fn (array $place): int => (int) $place['id'], $places);

        // Durak rollerini (Kahve molası / Yemek durağı / Gece kapanışı)
        // ve kategori özetini burada üretiyoruz; arayüz sadece gösterir.
        $summaryParts = []; // "☕ Kafe → 🍽️ Yemek → 🍸 Bar" parçaları
        $total        = count($places); // durak sayısı (rol etiketleri için)
        $spendTotal   = 0; // bilinen harcamaların toplamı
        $spendKnown   = 0; // harcaması bilinen durak sayısı

        foreach ($places as $index => $place) {
            // Sıraya göre insan diliyle rol etiketi (Başlangıç/Ara durak/Kapanış).
            $places[$index]['step_label'] = $this->stepLabel($place, $index, $total);

            // Özet satırı için "emoji + kategori adı" (ör. "☕ Kafe").
            $label = trim((string) ($place['category_emoji'] ?? '') . ' ' . (string) ($place['category_label'] ?? ''));
            if ($label !== '') {
                $summaryParts[] = $label;
            }

            // Kişi başı toplam: bilinen tahminleri topla; hiçbiri yoksa null.
            if (isset($place['spend']) && $place['spend'] !== null) {
                $spendTotal += (int) $place['spend'];
                $spendKnown++;
            }
        }

        // Duraklar arası mesafe/süre listesi (Plan cevabının "legs" alanı).
        $legs = $this->routeLegs($places);

        // Varış saatli zaman çizelgesi. Plan seçilen başlangıç saatinden
        // (veya "şimdi"den) başlar; her durak için yol + kalma süresi eklenir.
        // Bu, kullanıcıya "18:40'ta orada olacaksın, 21:10'da plan biter"
        // diyebilmemizi sağlar.
        $clock = $startMinute ?? $this->nextStartMinute(); // dakika cinsinden saat
        $start = $clock; // planın başlangıcı; paylaşım linkine yazılır

        foreach ($places as $index => $place) {
            // İlk durak hariç: önceki bacak kadar yol süresi eklenir.
            if ($index > 0 && isset($legs[$index - 1])) {
                $clock += (int) $legs[$index - 1]['min'];
            }

            $arrive = $clock; // bu durağa varış
            $stay   = $this->stayMinutes((string) ($place['category'] ?? ''));
            $leave  = $arrive + $stay; // duraktan ayrılış

            // Saatler arayüzde "18:40" biçiminde gösterilir.
            $places[$index]['arrive_at'] = place_clock($arrive);
            $places[$index]['leave_at']  = place_clock($leave);
            $places[$index]['stay_min']  = $stay;

            // Kapanışa ne kadar kaldı? "Sıkışık" ise arayüz uyarır.
            $close           = place_close_minute($place); // kapanış dakikası veya null
            $timing          = 'ok'; // ok | tight
            $timingNote      = '';
            if ($close !== null) {
                $open = place_minutes($place['opens_at'] ?? ''); // açılış dakikası
                // Varış, açılıştan önceyse kapanış ertesi güne kayar; 1440 eklenir.
                $adj  = $arrive;
                if ($open !== null) {
                    while ($adj < $open) {
                        $adj += 1440; // bir gün ekle
                    }
                }
                $left = $close - $adj; // kapanışa kalan dakika
                if ($left <= 0) {
                    // Dar filtrede kapalı mekan tek seçenek olabilir; bunu
                    // "0 dk sonra kapanıyor" diye yumuşatmak yerine açıkça
                    // söylüyoruz. Kullanıcı yola çıkmadan bilsin.
                    $timing     = 'tight';
                    $timingNote = 'varışta kapalı olabilir';
                } elseif ($left < $stay + 15) {
                    // Kalma süresi + 15 dk pay yetmiyorsa "sıkışık" uyarısı.
                    $timing     = 'tight';
                    $timingNote = $left . ' dk sonra kapanıyor';
                }
            }

            $places[$index]['timing']      = $timing;
            $places[$index]['timing_note'] = $timingNote;

            $clock = $leave; // bir sonraki durak buradan devam eder
        }

        // Paylaşılabilir link: durakların id sırası + başlangıç saati.
        $share = '?plan=' . implode(',', $ids)
            . '&start=' . rawurlencode(place_clock($start));

        // Modu da taşı: paylaşılan planı açan kişi aynı editoryal başlığı
        // ("Sakin bir gün" gibi) görsün ve filtreler geri yüklensin.
        if (($filters['mood'] ?? '') !== '') {
            $share .= '&mood=' . rawurlencode((string) $filters['mood']);
        }

        return [
            'stops'      => $places, // her durak: saat, rol, açık/kapalı, gerekçe
            'title'      => $this->planTitle($places, $filters), // moda göre başlık
            'summary'    => implode(' → ', $summaryParts), // "☕ Kafe → 🍽️ Yemek"
            'route_href' => $this->routeHref($places), // Google Maps çok duraklı link
            'share_url'  => url('') . $share, // mutlak paylaşım adresi
            'mood'       => (string) ($filters['mood'] ?? ''),
            'stop_count' => $total,
            'legs'       => $legs,
            'total_km'   => round(array_sum(array_column($legs, 'km')), 1), // tüm bacaklar
            'total_min'  => (int) array_sum(array_column($legs, 'min')), // yalnızca yol süresi
            'spend_per_person' => $spendKnown > 0 ? $spendTotal : null, // bilinmiyorsa null
            'start_at'   => place_clock($start), // "18:40"
            'ends_at'    => place_clock($clock), // son duraktan ayrılış
        ];
    }

    /** Plan kurulacak mekan yoksa arayüzün beklediği boş cevap. */
    private function emptyPlan(): array
    {
        // Alanlar planPayload() ile aynı: arayüz tek biçim bekler.
        return [
            'stops'      => [],
            'title'      => 'Günün rotası',
            'summary'    => '',
            'route_href' => null, // harita linki yok
            'share_url'  => null, // paylaşılacak plan yok
            'stop_count' => 0,
            'legs'       => [],
            'total_km'   => 0.0,
            'total_min'  => 0,
            'spend_per_person' => null,
            'start_at'   => '',
            'ends_at'    => '',
            'mood'       => '',
        ];
    }

    /**
     * Plan başlığı: mod varsa o modun editoryal adı ("Sakin bir gün"),
     * yoksa durakların ortak modundan türetilir.
     */
    private function planTitle(array $places, array $filters = []): string
    {
        $mood = (string) ($filters['mood'] ?? '');

        // Filtrede mod yoksa durakların mod kesişimine bakılır.
        if ($mood === '') {
            $sets = []; // her durağın mod slug listesi
            foreach ($places as $place) {
                $sets[] = array_column($place['mood_tags'] ?? [], 'slug');
            }
            if ($sets !== []) {
                // array_intersect(...$sets): tüm duraklarda ortak olan modlar.
                $common = array_intersect(...$sets);
                $mood   = (string) (array_values($common)[0] ?? ''); // ilk ortak mod
            }
        }

        // Mod bulunduysa config'deki editoryal plan adı kullanılır.
        if ($mood !== '') {
            $meta = mood_meta($mood);
            return (string) ($meta['plan'] ?? 'Günün rotası');
        }

        return 'Günün rotası'; // hiç mod yoksa nötr başlık
    }

    /**
     * Durağın gün içindeki rolü. Kategoriye göre insan diliyle söylenir;
     * bilinmeyen kategorilerde sıraya göre başlangıç/kapanış denir.
     */
    private function stepLabel(array $place, int $index, int $total): string
    {
        // Kategori → rol eşlemesi (kafeler kahve molası vb.).
        $map = [
            'kafe'  => 'Kahve molası',
            'yemek' => 'Yemek durağı',
            'bar'   => 'Gece kapanışı',
        ];

        $category = (string) ($place['category'] ?? '');
        if (isset($map[$category])) {
            return $map[$category]; // bilinen kategori
        }
        if ($index === 0) {
            return 'Başlangıç'; // ilk durak
        }
        if ($index === $total - 1) {
            return 'Kapanış'; // son durak
        }

        return 'Ara durak'; // aradaki duraklar
    }

    /**
     * Duraklar arası mesafe ve süre tahmini.
     *
     * Kuş uçuşu mesafe × 1.3 yol katsayısı; ortalama 32 km/s + her durakta
     * 4 dk park/paylaşım payı. Bu bir navigasyon vaadi değil, kullanıcıya
     * "bu plan ne kadar sürer?" fikri veren dürüst bir tahmindir.
     *
     * @return array<int, array{from:string,to:string,km:float,min:int}>
     */
    private function routeLegs(array $places): array
    {
        $legs  = []; // her ardışık durak çifti için bir bacak
        $count = count($places);

        // 1'den başlar: her adımda (i-1) → i bacağı hesaplanır.
        for ($i = 1; $i < $count; $i++) {
            $a = $places[$i - 1]; // kalkış
            $b = $places[$i];     // varış

            // Koordinatı eksik olan çift için bacak üretilmez (atlama).
            if (!is_numeric($a['lat'] ?? null) || !is_numeric($a['lng'] ?? null)
                || !is_numeric($b['lat'] ?? null) || !is_numeric($b['lng'] ?? null)) {
                continue;
            }

            // Kuş uçuşu mesafe × 1.3 → tahmini yol mesafesi.
            $km = $this->haversineKm(
                (float) $a['lat'], (float) $a['lng'],
                (float) $b['lat'], (float) $b['lng']
            ) * 1.3;

            $legs[] = [
                'from' => (string) ($a['name'] ?? ''), // kalkış mekanı adı
                'to'   => (string) ($b['name'] ?? ''), // varış mekanı adı
                'km'   => round($km, 1), // 0,1 km hassasiyet
                'min'  => max(4, (int) round($km / 32 * 60) + 4), // en az 4 dk
            ];
        }

        return $legs;
    }

    /** İki koordinat arasındaki kuş uçuşu mesafe (km). */
    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371.0;
        $dLat  = deg2rad($lat2 - $lat1);
        $dLng  = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Google Maps çok duraklı yol tarifi linki.
     * İlk durak başlangıç, son durak hedef, aradakiler waypoint olur.
     */
    private function routeHref(array $places): ?string
    {
        $coords = [];
        foreach ($places as $place) {
            $lat = $place['lat'] ?? null;
            $lng = $place['lng'] ?? null;
            if ($lat !== null && $lng !== null && $lat !== '' && $lng !== '') {
                $coords[] = $lat . ',' . $lng;
            }
        }

        if ($coords === []) {
            return $places === [] ? null : map_link($places[0]);
        }
        if (count($coords) === 1) {
            return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($coords[0]);
        }

        $destination = array_pop($coords);
        $waypoints   = implode('|', $coords);

        return 'https://www.google.com/maps/dir/?api=1'
            . '&destination=' . rawurlencode($destination)
            . '&waypoints=' . rawurlencode($waypoints)
            . '&travelmode=driving';
    }

    /**
     * Veritabanı satırını arayüzün beklediği biçime çevirir.
     * (Görsel adresi, harita linki, kategori etiketi, fiyat, modlar,
     *  açık/kapalı durumu ve "neden bu?" gerekçeleri...)
     *
     * @param array $filters Aktif filtreler; gerekçeler buna göre üretilir.
     */
    private function decorate(array $place, array $filters = []): array
    {
        $meta = category_meta((string) $place['category']);

        $place['id']            = (int) $place['id'];
        $place['price_level']   = (int) $place['price_level'];
        $place['shown_count']   = (int) ($place['shown_count'] ?? 0);
        $place['go_count']      = (int) ($place['go_count'] ?? 0);
        $place['is_hidden_gem'] = (int) ($place['is_hidden_gem'] ?? 0);
        $place['is_featured']   = (int) ($place['is_featured'] ?? 0);

        $place['image_url']      = place_image_url($place);
        $place['map_href']       = map_link($place);
        $place['category_label'] = $meta['label'];
        $place['category_emoji'] = $meta['emoji'];
        $place['category_color'] = $meta['color'];
        $place['price_label']    = price_label((int) $place['price_level']);

        // Kişi başı tahmini harcama: bütçe filtresinin somut karşılığı.
        $place['spend'] = place_spend($place);

        // Kullanıcı konumunu paylaştıysa karta "3,4 km" gibi mesafe eklenir.
        $place['distance_km'] = null;
        $near = $this->nearPoint($filters);
        if ($near !== null) {
            $distance = $this->distanceKmTo($place, $near);
            if ($distance !== null) {
                $place['distance_km'] = round($distance, 1);
            }
        }

        // Mod etiketleri ve çalışma saati bilgisi
        $place['mood_tags'] = place_moods($place);

        $openInfo = place_open_info($place);
        $place['is_open']     = $openInfo['open'];
        $place['open_state']  = $openInfo['state'];
        $place['open_label']  = $openInfo['label'];
        $place['open_detail'] = $openInfo['detail'];
        $place['hours_label'] = place_hours_label($place);

        // "Neden bu mekan çıktı?" şeffaflığı: rakiplerin çoğunda yok.
        $place['match_reasons'] = $this->matchReasons($place, $filters);

        // Harita/link alanları kullanıcıya boş gitmesin
        $place['instagram'] = ltrim(trim((string) ($place['instagram'] ?? '')), '@');

        return $place;
    }

    /**
     * Seçilen mekanın aktif filtrelere neden uyduğunu kısa etiketlerle
     * açıklar. Arayüzde "Neden bu?" satırında gösterilir.
     *
     * @return string[] En fazla 3 gerekçe
     */
    private function matchReasons(array $place, array $filters): array
    {
        $reasons = [];

        // "Yakınımdaki" en somut gerekçedir: önce onu söyle.
        if (!empty($filters['near'])
            && isset($place['distance_km'])
            && $place['distance_km'] !== null) {
            $reasons[] = 'Yakınında (' . number_format((float) $place['distance_km'], 1, ',', '.') . ' km)';
        }

        $mood = (string) ($filters['mood'] ?? '');
        if ($mood !== '') {
            $slugs = array_column($place['mood_tags'] ?? [], 'slug');
            if (in_array($mood, $slugs, true)) {
                $reasons[] = mood_meta($mood)['label'] . ' moduna uygun';
            }
        }

        $budget = (int) ($filters['budget'] ?? 0);
        if ($budget > 0 && (int) $place['price_level'] <= $budget) {
            $reasons[] = 'Bütçene uygun';
        }

        if (!empty($filters['open']) && $place['is_open'] === true) {
            $reasons[] = $place['open_state'] === 'closing'
                ? $place['open_detail']
                : 'Şu an açık';
        }

        $city = (string) ($filters['city'] ?? '');
        if ($city !== '') {
            $reasons[] = $city;
        }

        $category = (string) ($filters['category'] ?? '');
        if ($category !== '' && isset($place['category_label'])) {
            $reasons[] = $place['category_label'];
        }

        // Filtre yoksa bile açık olması ve gizli hazine olması konuşulmaya değer.
        if ($place['is_open'] === true && count($reasons) < 3 && !in_array('Şu an açık', $reasons, true)) {
            $reasons[] = $place['open_state'] === 'closing'
                ? $place['open_detail']
                : 'Şu an açık';
        }
        if ($place['is_hidden_gem'] === 1 && count($reasons) < 3) {
            $reasons[] = 'Gizli hazine';
        }

        if ($reasons === []) {
            $reasons[] = 'Adil sırayla seçildi';
        }

        return array_values(array_slice($reasons, 0, 3));
    }
}
