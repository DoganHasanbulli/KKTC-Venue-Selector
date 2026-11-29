<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  database/migrate.php  —  VERİTABANI KURULUMU / SIFIRLAMA
 * ============================================================================
 *  Terminalden çalıştırılır:
 *
 *      php database/migrate.php           → tabloları kur, eksikse örnek veri ekle
 *      php database/migrate.php --fresh   → veritabanını SİL ve sıfırdan kur
 *
 *  --fresh seçeneği tüm mekanları, istatistikleri ve admin hesaplarını siler.
 *  Dikkatli kullan!
 * ============================================================================
 */

// Bu dosya tarayıcıdan çalıştırılmasın (sadece terminal).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Bu dosya yalnızca terminalden çalıştırılabilir.\n");
}

require __DIR__ . '/../app/bootstrap.php';

$start = microtime(true);
$args  = $argv ?? [];
$fresh = in_array('--fresh', $args, true) || in_array('-f', $args, true);

if ($fresh) {
    echo "• Eski veritabanı siliniyor...\n";
    foreach ([Database::path(), Database::path() . '-wal', Database::path() . '-shm'] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}

// Bağlantı kurulduğunda Installer otomatik olarak şemayı + örnek veriyi hazırlar.
$pdo = Database::connection();

$places = (int) $pdo->query('SELECT COUNT(*) FROM places')->fetchColumn();
$admins = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
$active = (int) $pdo->query('SELECT COUNT(*) FROM places WHERE is_active = 1')->fetchColumn();

echo "\n";
echo "  Nereye? — Veritabanı hazır ✅\n";
echo "  ----------------------------------------\n";
echo "  Dosya        : storage/app.db\n";
echo "  Mekan        : {$places} (aktif: {$active})\n";
echo "  Admin hesabı : {$admins}\n";
echo "  Süre         : " . number_format(microtime(true) - $start, 3) . " sn\n\n";

if ($admins === 0) {
    echo "  Admin oluşturmak için:\n";
    echo "    php database/create_admin.php kullanici sifre\n\n";
} elseif (($argv[1] ?? '') !== '--fresh') {
    echo "  İlk kurulumda varsayılan hesap: admin / admin123\n";
    echo "  Güvenlik için panelden hemen değiştir: /admin/profile.php\n\n";
}

echo "  Sunucuyu başlatmak için:\n";
echo "    php -S localhost:8000 -t public\n";
echo "  Sonra tarayıcıda: http://localhost:8000\n\n";
