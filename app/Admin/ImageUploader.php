<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  app/Admin/ImageUploader.php  —  FOTOĞRAF YÜKLEME
 * ============================================================================
 *  Admin panelinden yüklenen fotoğrafı güvenle public/uploads içine kaydeder.
 *
 *  Güvenlik adımları:
 *   1) PHP upload hata kodları kontrol edilir
 *   2) Boyut limiti (config: limits.image_mb)
 *   3) İçerik tipi finfo ile GERÇEKTEN resim mi diye bakılır
 *      (dosya uzantısına güvenilmez, .php.jpg gibi hileler engellenir)
 *   4) getimagesize ile resim olduğu doğrulanır
 *   5) Rastgele dosya adı üretilir (tahmin edilemez)
 *   6) Çok büyükse GD ile küçültülür
 *
 *  Not: public/uploads/.htaccess PHP çalıştırmayı kapatır (Apache).
 * ============================================================================
 */
final class ImageUploader
{
    /** İzin verilen MIME tipleri ve karşılık gelen uzantılar. */
    private const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    /** Formda dosya var mı? */
    public function hasFile(string $field): bool
    {
        return isset($_FILES[$field])
            && is_array($_FILES[$field])
            && (int) ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }

    /**
     * Yüklenen dosyayı kaydeder ve veritabanına yazılacak yolu döndürür.
     * @return string  Örnek: "uploads/9f2c....webp"
     * @throws RuntimeException  Kullanıcıya gösterilecek Türkçe mesajla
     */
    public function upload(array $file): string
    {
        // 1) PHP'nin kendi hata kodları
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            $messages = [
                UPLOAD_ERR_INI_SIZE   => 'Dosya sunucunun izin verdiği boyuttan büyük.',
                UPLOAD_ERR_FORM_SIZE  => 'Dosya form limitinden büyük.',
                UPLOAD_ERR_PARTIAL    => 'Dosya yarım yüklendi, tekrar dene.',
                UPLOAD_ERR_NO_FILE    => 'Dosya seçilmedi.',
                UPLOAD_ERR_NO_TMP_DIR => 'Sunucuda geçici klasör yok.',
                UPLOAD_ERR_CANT_WRITE => 'Sunucu diske yazamadı.',
            ];
            throw new RuntimeException($messages[$error] ?? 'Fotoğraf yüklenemedi.');
        }

        // 2) Boyut
        $maxMb = (int) config('limits.image_mb', 5);
        if ((int) $file['size'] > $maxMb * 1024 * 1024) {
            throw new RuntimeException("Fotoğraf en fazla {$maxMb} MB olabilir.");
        }

        // 3) Gerçek MIME tipi
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) $finfo->file((string) $file['tmp_name']);
        if (!isset(self::ALLOWED[$mime])) {
            throw new RuntimeException('Sadece JPG, PNG, WEBP veya GIF yükleyebilirsin.');
        }

        // 4) Gerçekten resim mi? (bozuk dosyaları eler)
        $info = @getimagesize((string) $file['tmp_name']);
        if ($info === false) {
            throw new RuntimeException('Dosya geçerli bir fotoğraf değil.');
        }

        // 5) Güvenli ve benzersiz dosya adı
        $extension = self::ALLOWED[$mime];
        $filename  = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $extension;

        $uploadDir = BASE_PATH . '/public/uploads';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            throw new RuntimeException('uploads klasörü oluşturulamadı.');
        }

        $target = $uploadDir . '/' . $filename;
        if (!move_uploaded_file((string) $file['tmp_name'], $target)) {
            throw new RuntimeException('Fotoğraf kaydedilemedi. Klasör izinlerini kontrol et.');
        }

        // 6) Çok büyük fotoğrafları küçült (disk ve sayfa hızı için)
        $this->resizeIfNeeded($target, $mime);

        return 'uploads/' . $filename;
    }

    /**
     * Fotoğrafın en uzun kenarı config'deki limiti aşıyorsa orantılı küçültür.
     * Hata olursa orijinal dosya olduğu gibi kalır (işlem bozulmaz).
     */
    private function resizeIfNeeded(string $path, string $mime): void
    {
        if (!function_exists('imagecreatetruecolor') || $mime === 'image/gif') {
            return; // GD yoksa veya animasyonlu GIF ise dokunma
        }

        $info = @getimagesize($path);
        if ($info === false) {
            return;
        }

        [$width, $height] = $info;
        $maxSide = (int) config('limits.image_side', 1600);
        $longest = max($width, $height);

        if ($longest <= $maxSide) {
            return;
        }

        $ratio  = $maxSide / $longest;
        $newW   = max(1, (int) round($width * $ratio));
        $newH   = max(1, (int) round($height * $ratio));

        $source = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png'  => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            default      => null,
        };
        if (!$source) {
            return;
        }

        $canvas = imagecreatetruecolor($newW, $newH);

        // PNG/WebP saydamlığını koru
        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $newW, $newH, $transparent);
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newW, $newH, $width, $height);

        match ($mime) {
            'image/jpeg' => imagejpeg($canvas, $path, 85),
            'image/png'  => imagepng($canvas, $path, 6),
            'image/webp' => imagewebp($canvas, $path, 82),
            default      => null,
        };

        imagedestroy($source);
        imagedestroy($canvas);
    }

    /**
     * Bir fotoğraf dosyasını siler.
     * Sadece kendi uploads klasörümüzdeki dosyalara dokunur (path traversal koruması).
     */
    public function delete(?string $relativePath): void
    {
        $relativePath = trim((string) $relativePath);
        if ($relativePath === '' || !str_starts_with($relativePath, 'uploads/')) {
            return;
        }

        $uploadDir = realpath(BASE_PATH . '/public/uploads');
        $target    = realpath(BASE_PATH . '/public/' . $relativePath);

        if ($uploadDir === false || $target === false) {
            return;
        }

        // Dosya gerçekten uploads klasörünün içinde mi?
        if (str_starts_with($target, $uploadDir . DIRECTORY_SEPARATOR) && is_file($target)) {
            @unlink($target);
        }
    }
}
