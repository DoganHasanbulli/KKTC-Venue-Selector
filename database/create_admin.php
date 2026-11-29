<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  database/create_admin.php  —  YENİ ADMİN HESABI
 * ============================================================================
 *  Terminalden çalıştırılır:
 *
 *      php database/create_admin.php kullanici_adi sifre
 *      php database/create_admin.php            (sorularak)
 *
 *  Aynı kullanıcı adı varsa şifresini günceller.
 *  Şifre asla düz metin saklanmaz: password_hash() kullanılır.
 * ============================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Bu dosya yalnızca terminalden çalıştırılabilir.\n");
}

require __DIR__ . '/../app/bootstrap.php';

// Argümanlar veya interaktif giriş
$username = trim((string) ($argv[1] ?? ''));
$password = (string) ($argv[2] ?? '');

if ($username === '') {
    echo "Kullanıcı adı: ";
    $username = trim((string) fgets(STDIN));
}

if ($password === '') {
    echo "Şifre (en az 6 karakter): ";
    $password = trim((string) fgets(STDIN));
}

if (mb_strlen($username) < 3) {
    fwrite(STDERR, "Hata: Kullanıcı adı en az 3 karakter olmalı.\n");
    exit(1);
}

if (mb_strlen($password) < 6) {
    fwrite(STDERR, "Hata: Şifre en az 6 karakter olmalı.\n");
    exit(1);
}

$repo = new AdminRepository();
$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = Database::connection()->prepare(
    'INSERT INTO admins (username, password_hash) VALUES (?, ?)
     ON CONFLICT (username) DO UPDATE SET password_hash = excluded.password_hash'
);
$stmt->execute([$username, $hash]);

$existing = $repo->findByUsername($username);
$action   = ($existing !== null) ? 'güncellendi' : 'oluşturuldu';

echo "\n✅ Admin hesabı {$action}: {$username}\n";
echo "   Giriş adresi: /admin/login.php\n\n";
