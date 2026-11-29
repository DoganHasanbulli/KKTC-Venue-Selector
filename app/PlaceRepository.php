<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  app/PlaceRepository.php  —  VERİ ERİŞİM KATMANI
 * ============================================================================
 *  Bu sınıf YALNIZCA SQL bilir. "Hangi mekan seçilsin" gibi iş kararları
 *  burada verilmez (o iş PlaceService'in). Böylece:
 *
 *    - Sorguları tek yerde tutarız
 *    - Tüm sorgular parametreli olduğu için SQL injection riski kalmaz
 *    - İleride MySQL'e geçmek istersen sadece bu dosya değişir
 *
 *  Kullanılan tablolar: places, place_stats
 * ============================================================================
 */
final class PlaceRepository
{
    /** INSERT/UPDATE sırasında dışarıdan yazılmasına izin verilen sütunlar. */
    private const WRITABLE = [
        'name', 'description', 'category', 'city', 'address', 'price_level',
        'lat', 'lng', 'map_url', 'instagram', 'phone', 'emoji', 'image',
        'moods', 'opens_at', 'closes_at',
        'is_hidden_gem', 'is_featured', 'is_active',
    ];

    /** Hızlı durum değiştirmede izin verilen alanlar (beyaz liste). */
    private const FLAGS = ['is_active', 'is_featured', 'is_hidden_gem'];

    /**
     * Rastgele seçim için adayları getirir.
     *
     * @param array{
     *   city?:string|null,
     *   category?:string|null,
     *   mood?:string|null,
     *   budget?:int|null,
     *   exclude?:int[]
     * } $filters
     *   city/category/mood → eşleşme filtresi
     *   budget             → "en fazla" fiyat seviyesi (1-3)
     *   exclude            → bu id'ler adaylardan çıkarılır
     *
     * Not: "şimdi açık" filtresi SQL'de değil, PlaceService içinde PHP ile
     * uygulanır. Böylece gece yarısını aşan saatler tek bir yerde yorumlanır.
     */
    public function candidates(array $filters = []): array
    {
        // Temel sorgu: mekanlar (places) ve sayaçlar (place_stats) tek sorguda.
        // LEFT JOIN → istatistik satırı henüz olmayan mekan da aday olur;
        // COALESCE → o durumda sayaçlar 0 kabul edilir.
        $sql = 'SELECT p.*,
                       COALESCE(s.shown_count, 0) AS shown_count,
                       COALESCE(s.go_count, 0)    AS go_count
                FROM places p
                LEFT JOIN place_stats s ON s.place_id = p.id
                WHERE p.is_active = 1'; // pasif mekan aday havuzuna hiç girmez
        $args = []; // SQL'deki ? yer tutucularına sırayla bağlanacak değerler

        // Şehir filtresi: yalnızca dolu değer SQL'e eklenir (boş = filtre yok).
        $city = (string) ($filters['city'] ?? '');
        if ($city !== '') {
            $sql .= ' AND p.city = ?';
            $args[] = $city;
        }

        // Kategori filtresi: config'deki kategori slug'ı ile birebir eşleşir.
        $category = (string) ($filters['category'] ?? '');
        if ($category !== '') {
            $sql .= ' AND p.category = ?';
            $args[] = $category;
        }

        // Mod filtresi: moods sütunundaki virgüllü metinde tam kelime aranır.
        $mood = (string) ($filters['mood'] ?? '');
        if ($mood !== '') {
            // "sakin,romantik" metninde tam kelime araması:
            // başına/sonuna virgül ekleyip "%,sakin,%" arıyoruz. Böylece
            // "sakin" ile "sakinlik" gibi yanlış eşleşmeler olmaz.
            // REPLACE(..., ' ', '') → "sakin, romantik" yazımı da eşleşir.
            $sql .= " AND (',' || REPLACE(COALESCE(p.moods, ''), ' ', '') || ',') LIKE ?";
            $args[] = '%,' . $mood . ',%';
        }

        // Bütçe filtresi: 1-3 arası fiyat seviyesi üst sınırı ("en fazla").
        $budget = (int) ($filters['budget'] ?? 0);
        if ($budget >= 1 && $budget <= 3) {
            $sql .= ' AND p.price_level <= ?';
            $args[] = $budget;
        }

        // "NOT IN (?,?,?)" — kaç id varsa o kadar soru işareti üretiyoruz.
        // intval + array_unique: dışarıdan gelen değerler güvenli tamsayıya
        // indirilir, tekrar eden id'ler yalnızca bir kez bağlanır.
        $excluded = array_values(array_unique(array_map('intval', (array) ($filters['exclude'] ?? []))));
        if ($excluded !== []) {
            $marks = implode(',', array_fill(0, count($excluded), '?')); // ?,?,?
            $sql .= " AND p.id NOT IN ($marks)";
            foreach ($excluded as $id) {
                $args[] = $id; // hariç tutulacak id'ler sırayla bağlanır
            }
        }

        // Parametreli çalıştırma: değerler SQL metnine asla karışmaz.
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(); // tüm aday satırları (boş dizi olabilir)
    }

    /** Tek bir mekanı id ile getirir (yoksa null). */
    public function find(int $id): ?array
    {
        // places + place_stats birleşimi; istatistik yoksa sayaçlar 0 gelir.
        $stmt = Database::connection()->prepare(
            'SELECT p.*,
                    COALESCE(s.shown_count, 0) AS shown_count,
                    COALESCE(s.go_count, 0)    AS go_count
             FROM places p
             LEFT JOIN place_stats s ON s.place_id = p.id
             WHERE p.id = ?' // tek kayıt: birincil anahtar ile
        );
        $stmt->execute([$id]); // id parametre olarak bağlanır
        $place = $stmt->fetch();
        return $place === false ? null : $place; // kayıt yoksa null döner
    }

    /**
     * Admin listesi için filtreli/sayfalı kayıtlar.
     *
     * @param array{city?:string,category?:string,search?:string,active?:int} $filters
     * @param string $order  newest | oldest | name | shown | city
     */
    public function all(array $filters = [], int $limit = 100, int $offset = 0, string $order = 'newest'): array
    {
        $args = []; // WHERE koşulları ve LIMIT/OFFSET değerleri aynı dizide toplanır
        $where = $this->buildWhere($filters, $args); // "WHERE ..." ya da boş string

        // Sıralama beyaz listesi: kullanıcıdan gelen metni asla SQL'e sokmayız.
        $orders = [
            'newest' => 'p.created_at DESC, p.id DESC', // en yeni eklenen
            'oldest' => 'p.created_at ASC, p.id ASC',   // en eski eklenen
            'name'   => 'p.name COLLATE NOCASE ASC',    // alfabetik, büyük/küçük harf duyarsız
            'shown'  => 'shown_count DESC, p.name ASC', // en çok gösterilen
            'city'   => 'p.city ASC, p.name ASC',       // şehre göre gruplu
        ];
        $orderBy = $orders[$order] ?? $orders['newest']; // bilinmeyen sıra → varsayılan

        // Sayfalama: LIMIT/OFFSET de yer tutucu ile bağlanır.
        $sql = "SELECT p.*,
                       COALESCE(s.shown_count, 0) AS shown_count,
                       COALESCE(s.go_count, 0)    AS go_count,
                       s.last_shown_at
                FROM places p
                LEFT JOIN place_stats s ON s.place_id = p.id
                $where
                ORDER BY $orderBy
                LIMIT ? OFFSET ?";

        $args[] = $limit;  // kaç kayıt
        $args[] = $offset; // kaçıncı kayıttan sonra

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(); // sayfadaki kayıtlar
    }

    /** Filtrelere uyan toplam kayıt sayısı (sayfalama için). */
    public function count(array $filters = []): int
    {
        $args = []; // buildWhere değerleri referansla bu diziye ekler
        $where = $this->buildWhere($filters, $args); // all() ile aynı koşullar

        $stmt = Database::connection()->prepare("SELECT COUNT(*) FROM places p $where");
        $stmt->execute($args);
        return (int) $stmt->fetchColumn(); // tek sayı; int'e çevrilir
    }

    /** Yeni mekan ekler, oluşan id'yi döndürür. */
    public function create(array $data): int
    {
        $columns = []; // INSERT edilecek sütun adları
        $values  = []; // her sütun için :isim yer tutucusu
        $args    = []; // yer tutucu → değer eşlemesi

        // Yalnızca beyaz listedeki alanlar yazılır; gelen fazla anahtarlar yok sayılır.
        foreach (self::WRITABLE as $field) {
            if (array_key_exists($field, $data)) {
                $columns[] = $field;
                $values[]  = ':' . $field; // isimli parametre kullanılıyor
                $args[':' . $field] = $data[$field];
            }
        }

        $pdo = Database::connection();
        // Kolon listesi ve parametre listesi aynı sırada üretildiği için eşleşir.
        $stmt = $pdo->prepare(
            'INSERT INTO places (' . implode(', ', $columns) . ', created_at, updated_at)
             VALUES (' . implode(', ', $values) . ", datetime('now'), datetime('now'))"
        );
        $stmt->execute($args);

        $id = (int) $pdo->lastInsertId(); // yeni kaydın birincil anahtarı

        // Her mekânın bir istatistik satırı olmalı (sayaçlar 0'dan başlar)
        // INSERT OR IGNORE → satır zaten varsa hata vermez, dokunmaz.
        $pdo->prepare('INSERT OR IGNORE INTO place_stats (place_id) VALUES (?)')->execute([$id]);

        return $id;
    }

    /** Var olan mekanı günceller. */
    public function update(int $id, array $data): void
    {
        $sets = []; // "kolon = :kolon" parçaları
        $args = []; // isimli parametreler

        // Yalnızca beyaz listedeki ve veride bulunan alanlar güncellenir.
        foreach (self::WRITABLE as $field) {
            if (array_key_exists($field, $data)) {
                $sets[] = "$field = :$field";
                $args[':' . $field] = $data[$field];
            }
        }

        // Güncellenecek alan yoksa boş UPDATE çalıştırmaya gerek yok.
        if ($sets === []) {
            return;
        }

        $args[':id'] = $id; // WHERE için id
        // updated_at her güncellemede tazelenir.
        $stmt = Database::connection()->prepare(
            'UPDATE places SET ' . implode(', ', $sets) . ", updated_at = datetime('now') WHERE id = :id"
        );
        $stmt->execute($args);
    }

    /** Mekanı ve istatistiğini siler (CASCADE). */
    public function delete(int $id): void
    {
        // place_stats satırı şemadaki ON DELETE CASCADE ile birlikte silinir.
        Database::connection()->prepare('DELETE FROM places WHERE id = ?')->execute([$id]);
    }

    /**
     * Bir durum alanını tersine çevirir (aktif/pasif, öne çıkan, gizli hazine).
     * @return int|null Yeni değer (0/1) veya geçersiz alan/id ise null
     */
    public function toggleFlag(int $id, string $flag): ?int
    {
        // Beyaz liste kontrolü: sütun adı dışarıdan geliyor, SQL'e doğrudan sokulmaz.
        if (!in_array($flag, self::FLAGS, true)) {
            return null;
        }

        $pdo = Database::connection();
        // $flag yukarıda beyaz listeden geçtiği için burada güvenle gömülebilir.
        $stmt = $pdo->prepare("SELECT $flag FROM places WHERE id = ?");
        $stmt->execute([$id]);
        $current = $stmt->fetchColumn();

        // Kayıt yoksa (false) işlem yapılmaz.
        if ($current === false) {
            return null;
        }

        $new = ((int) $current) === 1 ? 0 : 1; // 1 → 0, 0 → 1
        $pdo->prepare("UPDATE places SET $flag = ?, updated_at = datetime('now') WHERE id = ?")
            ->execute([$new, $id]);

        return $new; // arayüz yeni durumu gösterebilsin
    }

    /** Mekan önerildiğinde gösterim sayacını artırır. */
    public function markShown(int $id): void
    {
        // Upsert: istatistik satırı yoksa 1 ile oluştur, varsa sayacı artır.
        // last_shown_at her gösterimde tazelenir (admin listesinde kullanılır).
        Database::connection()->prepare(
            "INSERT INTO place_stats (place_id, shown_count, last_shown_at)
             VALUES (?, 1, datetime('now'))
             ON CONFLICT (place_id) DO UPDATE SET
                shown_count   = shown_count + 1,
                last_shown_at = datetime('now')"
        )->execute([$id]);
    }

    /** "Gidiyorum" tıklamasını sayar ve güncel sayıyı döndürür. */
    public function markGoing(int $id): int
    {
        $pdo = Database::connection();
        // Aynı upsert deseni: satır yoksa oluştur, varsa go_count'u artır.
        $pdo->prepare(
            'INSERT INTO place_stats (place_id, go_count)
             VALUES (?, 1)
             ON CONFLICT (place_id) DO UPDATE SET go_count = go_count + 1'
        )->execute([$id]);

        // Artırma sonrası değeri okuyup arayüze döndürüyoruz.
        $stmt = $pdo->prepare('SELECT go_count FROM place_stats WHERE place_id = ?');
        $stmt->execute([$id]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Yalnızca açılış/kapanış saatlerini çeker.
     *
     * Neden ayrı bir sorgu? "Şimdi açık" sayısı için mekanların tüm
     * kolonlarını (açıklama, görsel, adres...) belleğe almak gereksiz.
     * Bu hafif sorgu, ana sayfa her açıldığında yapılan sayımı ucuzlatır.
     *
     * @return array<int,array{opens_at:?string,closes_at:?string}>
     */
    public function openHours(): array
    {
        // Saat tutmayan mekanlar da gelir; place_is_open() onları
        // "bilinmiyor" sayar, böylece sayıya yanlışlıkla eklenmezler.
        // query() → parametresiz olduğu için prepare/execute gerekmez.
        return Database::connection()
            ->query('SELECT opens_at, closes_at FROM places WHERE is_active = 1')
            ->fetchAll();
    }

    /** Aktif mekanların şehir bazında sayısı: ['Girne' => 5, ...] */
    public function cityCounts(): array
    {
        // GROUP BY city → her şehir için tek satır (şehir, adet).
        $rows = Database::connection()
            ->query('SELECT city, COUNT(*) AS total FROM places WHERE is_active = 1 GROUP BY city')
            ->fetchAll();

        $out = []; // şehir adı → adet eşlemesi
        foreach ($rows as $row) {
            $out[$row['city']] = (int) $row['total']; // SQL'den gelen sayı int'e çevrilir
        }
        return $out;
    }

    /** Aktif mekanların kategori bazında sayısı: ['kafe' => 8, ...] */
    public function categoryCounts(): array
    {
        // GROUP BY category → her kategori slug'ı için tek satır.
        $rows = Database::connection()
            ->query('SELECT category, COUNT(*) AS total FROM places WHERE is_active = 1 GROUP BY category')
            ->fetchAll();

        $out = []; // kategori slug'ı → adet eşlemesi
        foreach ($rows as $row) {
            $out[$row['category']] = (int) $row['total'];
        }
        return $out;
    }

    /** Admin dashboard için genel toplamlar. */
    public function totals(): array
    {
        // Tek sorguda tüm sayısal özetler: CASE WHEN ile koşullu sayım.
        $row = Database::connection()->query(
            "SELECT
                COUNT(*)                                        AS total,
                SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END)  AS active,
                SUM(CASE WHEN is_hidden_gem = 1 THEN 1 ELSE 0 END) AS hidden_gem,
                SUM(CASE WHEN is_featured = 1 THEN 1 ELSE 0 END)   AS featured,
                COUNT(DISTINCT city)                            AS cities,
                COUNT(DISTINCT category)                        AS categories
             FROM places"
        )->fetch();

        // Sayaç toplamları ayrı tablodan; COALESCE boş tabloda 0 verir.
        $stats = Database::connection()->query(
            'SELECT COALESCE(SUM(shown_count), 0) AS shown,
                    COALESCE(SUM(go_count), 0)    AS going
             FROM place_stats'
        )->fetch();

        // Tüm değerler arayüz için int'e çevrilir; ?? 0 sorgu null dönerse güvence.
        return [
            'total'      => (int) ($row['total'] ?? 0),
            'active'     => (int) ($row['active'] ?? 0),
            'hidden_gem' => (int) ($row['hidden_gem'] ?? 0),
            'featured'   => (int) ($row['featured'] ?? 0),
            'cities'     => (int) ($row['cities'] ?? 0),
            'categories' => (int) ($row['categories'] ?? 0),
            'shown'      => (int) ($stats['shown'] ?? 0),
            'going'      => (int) ($stats['going'] ?? 0),
        ];
    }

    /** En çok önerilen mekanlar (dashboard listesi). */
    public function topPlaces(int $limit = 5): array
    {
        // Yalnızca aktif mekanlar; sıralama gösterim sayısına göre azalan.
        $stmt = Database::connection()->prepare(
            'SELECT p.*, COALESCE(s.shown_count, 0) AS shown_count, COALESCE(s.go_count, 0) AS go_count
             FROM places p
             LEFT JOIN place_stats s ON s.place_id = p.id
             WHERE p.is_active = 1
             ORDER BY shown_count DESC, p.name ASC
             LIMIT ?'
        );
        $stmt->execute([$limit]); // LIMIT parametre olarak bağlanır
        return $stmt->fetchAll();
    }

    /** Öne çıkan (is_featured=1) aktif mekanlar — ana sayfa vitrini. */
    public function featured(int $limit = 3): array
    {
        // Vitrin: aktif + editörün öne çıkardığı kayıtlar, en son güncellenen başta.
        $stmt = Database::connection()->prepare(
            'SELECT p.*, COALESCE(s.shown_count, 0) AS shown_count, COALESCE(s.go_count, 0) AS go_count
             FROM places p
             LEFT JOIN place_stats s ON s.place_id = p.id
             WHERE p.is_active = 1 AND p.is_featured = 1
             ORDER BY p.updated_at DESC, p.id DESC
             LIMIT ?'
        );
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }

    /** Son güncellenen mekanlar (dashboard listesi). */
    public function recentPlaces(int $limit = 5): array
    {
        // Burada istatistik join'ine gerek yok; sadece "son dokunulanlar" listesi.
        $stmt = Database::connection()->prepare(
            'SELECT * FROM places ORDER BY updated_at DESC, id DESC LIMIT ?'
        );
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }

    /**
     * Filtre dizisinden "WHERE ..." cümlesi üretir.
     * $args dizisine değerleri ekler (referansla).
     */
    private function buildWhere(array $filters, array &$args): string
    {
        $where = []; // her koşul ayrı parça; sonda AND ile birleştirilir

        // Aktiflik filtresi: 0 da geçerli bir değer olduğu için
        // null/'' kontrolü ayrıca yapılır (empty() 0'ı yanlış eler).
        if (array_key_exists('active', $filters) && $filters['active'] !== null && $filters['active'] !== '') {
            $where[] = 'p.is_active = ?';
            $args[]  = (int) $filters['active'];
        }

        // Şehir filtresi (boş değer filtre sayılmaz).
        if (!empty($filters['city'])) {
            $where[] = 'p.city = ?';
            $args[]  = (string) $filters['city'];
        }

        // Kategori filtresi (slug).
        if (!empty($filters['category'])) {
            $where[] = 'p.category = ?';
            $args[]  = (string) $filters['category'];
        }

        // Serbest metin araması: dört kolonda LIKE; % joker karakterleri
        // PHP tarafında eklenir, kullanıcı metni olduğu gibi SQL'e girmez.
        if (!empty($filters['search'])) {
            $needle = '%' . trim((string) $filters['search']) . '%';
            $where[] = '(p.name LIKE ? OR p.description LIKE ? OR p.address LIKE ? OR p.city LIKE ?)';
            array_push($args, $needle, $needle, $needle, $needle); // 4 kolon → 4 değer
        }

        // Hiç koşul yoksa WHERE üretilmez (sorgu olduğu gibi çalışır).
        return $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
    }
}
