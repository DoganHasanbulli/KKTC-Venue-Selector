<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  public/admin/_init.php  —  ADMİN PANELİ ORTAK AÇILIŞI
 * ============================================================================
 *  Tüm admin sayfaları önce bunu yükler. Burada:
 *    • bootstrap (ayarlar, oturum, veritabanı)
 *    • admin panelinde gereken sınıflar
 *    • admin_guard()  → giriş yoksa login'e gönderir
 *    • admin_view()   → sayfayı admin layout'u ile basar
 *    • admin_place_defaults() → yeni mekan formunun boş değerleri
 * ============================================================================
 */

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/PlaceRepository.php';
require_once __DIR__ . '/../../app/PlaceService.php';
require_once __DIR__ . '/../../app/Admin/AdminRepository.php';
require_once __DIR__ . '/../../app/Admin/PlaceValidator.php';
require_once __DIR__ . '/../../app/Admin/ImageUploader.php';
require_once __DIR__ . '/../../app/Admin/StatsService.php';

/** Giriş yapılmamışsa login sayfasına yönlendirir. */
function admin_guard(): void
{
    Auth::requireLogin();
}

/**
 * Admin view'ini layout ile birlikte ekrana basar.
 * @param string $name views/admin içindeki dosya adı (uzantısız)
 * @param array  $data view'e aktarılacak değişkenler
 */
function admin_view(string $name, array $data = []): void
{
    $viewPath = BASE_PATH . '/views/admin/' . $name . '.php';
    if (!is_file($viewPath)) {
        throw new RuntimeException('Admin view bulunamadı: ' . $name);
    }

    extract($data, EXTR_SKIP);

    ob_start();
    require $viewPath;
    $content = ob_get_clean();

    require BASE_PATH . '/views/admin/layout.php';
}

/**
 * Yeni mekan formunun başlangıç değerleri.
 * Hem form hem kaydetme (hata durumunda) aynı yapıyı kullanır.
 */
function admin_place_defaults(): array
{
    return [
        'id'            => 0,
        'name'          => '',
        'description'   => '',
        'category'      => '',
        'city'          => '',
        'address'       => '',
        'price_level'   => 2,
        'lat'           => '',
        'lng'           => '',
        'map_url'       => '',
        'instagram'     => '',
        'phone'         => '',
        'emoji'         => '📍',
        'image'         => null,
        'image_url'     => '',
        'moods'         => '',
        'opens_at'      => '',
        'closes_at'     => '',
        'is_active'     => 1,
        'is_featured'   => 0,
        'is_hidden_gem' => 0,
        'shown_count'   => 0,
        'go_count'      => 0,
        'created_at'    => null,
        'updated_at'    => null,
    ];
}
