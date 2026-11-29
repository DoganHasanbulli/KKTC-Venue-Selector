<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  app/Installer.php  —  OTOMATİK KURULUM
 * ============================================================================
 *  Veritabanı dosyası ilk kez oluşturulduğunda (veya tablolar yoksa) devreye
 *  girer ve sırayla:
 *
 *    1) schema.sql ile tabloları oluşturur
 *    2) Örnek mekanları (seed.php) yalnızca BİR kez ekler
 *    3) Hiç admin yoksa varsayılan admin hesabını açar
 *
 *  "Yalnızca bir kez" kontrolü settings tablosundaki işaretlerle yapılır.
 *  Böylece admin panelinden tüm mekanları silsen bile seed tekrar çalışmaz.
 *
 *  Elle kurulum için: php database/migrate.php
 * ============================================================================
 */
final class Installer
{
    public static function runIfNeeded(PDO $pdo): void
    {
        // 1) Tablolar var mı? yoksa şemayı kur.
        $hasPlaces = $pdo->query(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'places'"
        )->fetchColumn();

        if (!$hasPlaces) {
            $schema = file_get_contents(BASE_PATH . '/database/schema.sql');
            if ($schema === false) {
                throw new RuntimeException('database/schema.sql okunamadı.');
            }
            $pdo->exec($schema);
        }

        // 1b) Eski veritabanlarını bozmadan yeni sütunları ekle.
        // CREATE TABLE IF NOT EXISTS mevcut tabloya sütun eklemez; bu yüzden
        // mod ve çalışma saati alanlarını ayrıca kontrol ediyoruz.
        self::migrateFeatureColumns($pdo);

        // 2) Örnek veriler: settings tablosunda "seeded=1" işareti yoksa ekle.
        if (self::get($pdo, 'seeded') !== '1') {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM places')->fetchColumn();
            if ($count === 0) {
                self::seedPlaces($pdo);
            }
            self::set($pdo, 'seeded', '1');
        }

        // 3) Varsayılan admin: hiç hesap yoksa oluştur.
        if (self::get($pdo, 'admin_seeded') !== '1') {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
            if ($count === 0) {
                self::createDefaultAdmin($pdo);
            }
            self::set($pdo, 'admin_seeded', '1');
        }

        // 4) Eski kayıtlar boş mod/saat ile kalmasın: kategoriye göre
        // güvenli varsayılanlar yaz. Yalnızca bir kez çalışır.
        self::backfillFeatures($pdo);
    }

    /**
     * Mevcut veritabanına yeni sütunları ekler.
     * PRAGMA table_info ile hangi sütunların olduğunu okur; eksik olanı ekler.
     */
    private static function migrateFeatureColumns(PDO $pdo): void
    {
        $columns = array_column(
            $pdo->query('PRAGMA table_info(places)')->fetchAll(),
            'name'
        );

        if (!in_array('moods', $columns, true)) {
            $pdo->exec("ALTER TABLE places ADD COLUMN moods TEXT NOT NULL DEFAULT ''");
        }
        if (!in_array('opens_at', $columns, true)) {
            $pdo->exec('ALTER TABLE places ADD COLUMN opens_at TEXT');
        }
        if (!in_array('closes_at', $columns, true)) {
            $pdo->exec('ALTER TABLE places ADD COLUMN closes_at TEXT');
        }
    }

    /**
     * Mod/saat alanı boş kalan eski kayıtları kategoriye göre doldurur.
     * Kullanıcının girdiği mevcut değerlerin üzerine YAZMAZ.
     */
    private static function backfillFeatures(PDO $pdo): void
    {
        if (self::get($pdo, 'features_backfilled') === '1') {
            return;
        }

        $defaults = [
            'kafe'  => ['sakin,lezzet', '09:00', '23:00'],
            'bar'   => ['canli,romantik', '18:00', '02:00'],
            'yemek' => ['lezzet,canli', '12:00', '23:00'],
        ];

        $moodStmt = $pdo->prepare(
            "UPDATE places SET moods = ?
             WHERE category = ? AND (moods IS NULL OR TRIM(moods) = '')"
        );
        $hourStmt = $pdo->prepare(
            "UPDATE places SET opens_at = ?, closes_at = ?
             WHERE category = ? AND (opens_at IS NULL OR TRIM(opens_at) = '')"
        );

        foreach ($defaults as $category => [$moods, $opens, $closes]) {
            $moodStmt->execute([$moods, $category]);
            $hourStmt->execute([$opens, $closes, $category]);
        }

        self::set($pdo, 'features_backfilled', '1');
    }

    /** seed.php'deki diziyi okuyup mekanları ve istatistik satırlarını ekler. */
    private static function seedPlaces(PDO $pdo): void
    {
        $places = require BASE_PATH . '/database/seed.php';
        if (!is_array($places)) {
            return;
        }

        $insert = $pdo->prepare(
            'INSERT INTO places
                (name, description, category, city, address, price_level, lat, lng,
                 map_url, instagram, phone, emoji, image, moods, opens_at, closes_at,
                 is_hidden_gem, is_featured, is_active)
             VALUES
                (:name, :description, :category, :city, :address, :price_level, :lat, :lng,
                 :map_url, :instagram, :phone, :emoji, :image, :moods, :opens_at, :closes_at,
                 :is_hidden_gem, :is_featured, 1)'
        );
        $stats = $pdo->prepare('INSERT INTO place_stats (place_id) VALUES (?)');

        $pdo->beginTransaction();
        try {
            foreach ($places as $place) {
                $insert->execute([
                    ':name'          => $place['name'],
                    ':description'   => $place['description'],
                    ':category'      => $place['category'],
                    ':city'          => $place['city'],
                    ':address'       => $place['address'] ?? null,
                    ':price_level'   => $place['price_level'] ?? 2,
                    ':lat'           => $place['lat'] ?? null,
                    ':lng'           => $place['lng'] ?? null,
                    ':map_url'       => $place['map_url'] ?? null,
                    ':instagram'     => $place['instagram'] ?? null,
                    ':phone'         => $place['phone'] ?? null,
                    ':emoji'         => $place['emoji'] ?? '📍',
                    ':image'         => $place['image'] ?? null,
                    ':moods'         => $place['moods'] ?? '',
                    ':opens_at'      => $place['opens_at'] ?? null,
                    ':closes_at'     => $place['closes_at'] ?? null,
                    ':is_hidden_gem' => !empty($place['is_hidden_gem']) ? 1 : 0,
                    ':is_featured'   => !empty($place['is_featured']) ? 1 : 0,
                ]);

                $stats->execute([(int) $pdo->lastInsertId()]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * İlk giriş için varsayılan hesap.
     * Kullanıcı adı: admin   Şifre: admin123
     * (Güvenlik için panelden "Profil" sayfasından hemen değiştir.)
     */
    private static function createDefaultAdmin(PDO $pdo): void
    {
        $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)');
        $stmt->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT)]);
    }

    /** settings tablosundan değer okur. */
    private static function get(PDO $pdo, string $key): ?string
    {
        $stmt = $pdo->prepare('SELECT value FROM settings WHERE key = ?');
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (string) $value;
    }

    /** settings tablosuna değer yazar (varsa günceller). */
    private static function set(PDO $pdo, string $key, string $value): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO settings (key, value) VALUES (?, ?)
             ON CONFLICT (key) DO UPDATE SET value = excluded.value'
        );
        $stmt->execute([$key, $value]);
    }
}
