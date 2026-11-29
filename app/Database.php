<?php
// PHP 8 katı tip modu: tip uyuşmazlıkları sessizce dönüştürülmez, hata verir.
declare(strict_types=1);

/**
 * ============================================================================
 *  app/Database.php  —  VERİTABANI BAĞLANTISI
 * ============================================================================
 *  Uygulamanın tamamı SQLite kullanır (PHP ile birlikte gelir, ayrı sunucu
 *  gerekmez). Bu sınıf "tek bağlantı" (singleton) mantığıyla çalışır:
 *  uygulama boyunca PDO nesnesi yalnızca bir kez oluşturulur.
 *
 *  Neden PDO?  Tüm sorgular parametreli (prepared statement) çalışır,
 *  yani SQL injection'a karşı korunmuş olur.
 * ============================================================================
 */
final class Database
{
    // "final": bu sınıfın miras alınması engellenir; tek davranış garantilenir.
    // Sınıfın tamamı yalnızca static üyelerden oluşur, nesne üretilmez.

    /** Bağlantı burada saklanır; null ise henüz bağlanmadık. */
    private static ?PDO $pdo = null;

    /** Dışarıdan new Database() yapılamasın (sadece static erişim). */
    private function __construct()
    {
        // Gövde bilinçli olarak boş: amaç yalnızca nesne üretimini kapatmak.
    }

    /**
     * Uygulamanın her yerinden çağrılan tek bağlantı noktası.
     *
     * @return PDO Açılmış (ve ayarlanmış) tek SQLite bağlantısı.
     */
    public static function connection(): PDO
    {
        // Daha önce bağlanıldıysa yeni bağlantı açılmaz; mevcut PDO döner.
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        // SQLite dosyasının yolu: proje kökünde storage/app.db.
        $path = BASE_PATH . '/storage/app.db';

        // storage klasörü yoksa oluştur (ilk kurulumda işe yarar)
        // dirname($path) → ".../storage"; 0775 izinleri, özyinelemeli oluşturma.
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }

        // "sqlite:" öneki PDO'nun SQLite sürücüsünü seçmesini sağlar;
        // dosya yoksa SQLite onu ilk yazmada oluşturur.
        self::$pdo = new PDO('sqlite:' . $path);
        // Hata durumunda sessiz kalmak yerine PDOException fırlatılsın.
        self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // Satırlar hem isimle hem indis ile değil, sadece isimle (assoc) gelsin.
        self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        // Emülasyon kapalı: prepared statement'lar gerçekten sunucuda hazırlanır
        // (SQL injection koruması ve tip davranışı daha öngörülebilir olur).
        self::$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

        // SQLite ayarları:
        // foreign_keys → ON DELETE CASCADE kuralları çalışsın
        // journal_mode WAL → aynı anda okuma/yazma daha akıcı olsun
        // busy_timeout → kilit anında hemen hata verme, 5 sn bekle
        self::$pdo->exec('PRAGMA foreign_keys = ON');   // varsayılan olarak KAPALI gelir, açılması şart
        self::$pdo->exec('PRAGMA journal_mode = WAL');  // -wal ve -shm yardımcı dosyaları oluşur
        self::$pdo->exec('PRAGMA busy_timeout = 5000'); // milisaniye cinsinden bekleme süresi

        // Veritabanı ilk kez oluşturulduysa tabloları ve örnek verileri hazırla.
        // (CLI'a hiç girmeden projeyi çalıştırabilmek için pratik bir kolaylık.)
        // Installer yalnızca burada, bağlantı kurulduktan hemen sonra yüklenir.
        require_once __DIR__ . '/Installer.php';
        // Kurulum tamamsa hızlıca döner; eksikse şema/seed işlemlerini yapar.
        Installer::runIfNeeded(self::$pdo);

        // Kurulmuş ve ayarlanmış bağlantı çağırana verilir.
        return self::$pdo;
    }

    /** Veritabanı dosyasının tam yolu (yedekleme/silme işlemleri için). */
    public static function path(): string
    {
        // connection() ile aynı yol; bağlantı açmadan dosya konumunu bildirir.
        return BASE_PATH . '/storage/app.db';
    }
}
