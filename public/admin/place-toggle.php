<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  public/admin/place-toggle.php  —  HIZLI DURUM DEĞİŞTİRME (JSON API)
 * ============================================================================
 *  Admin listesindeki anahtarlar (switch) buraya fetch ile istek atar.
 *  Örnek gövde: { "id": 5, "flag": "is_active" }
 *
 *  İzin verilen alanlar repository içinde beyaz listeyle korunur:
 *    is_active | is_featured | is_hidden_gem
 * ============================================================================
 */

require_once __DIR__ . '/_init.php';
admin_guard();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_out(['ok' => false, 'error' => 'Sadece POST kabul edilir.'], 405);
}

// CSRF: fetch isteği X-CSRF-Token başlığı gönderir
if (!Csrf::check()) {
    json_out(['ok' => false, 'error' => 'Oturum doğrulaması başarısız. Sayfayı yenile.'], 419);
}

$raw     = file_get_contents('php://input');
$payload = json_decode((string) $raw, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$id   = (int) ($payload['id'] ?? 0);
$flag = (string) ($payload['flag'] ?? '');

if ($id <= 0) {
    json_out(['ok' => false, 'error' => 'Geçersiz mekan.'], 422);
}

$repo = new PlaceRepository();
$new  = $repo->toggleFlag($id, $flag);

if ($new === null) {
    json_out(['ok' => false, 'error' => 'Mekan veya alan bulunamadı.'], 404);
}

json_out([
    'ok'    => true,
    'id'    => $id,
    'flag'  => $flag,
    'value' => $new,
]);
