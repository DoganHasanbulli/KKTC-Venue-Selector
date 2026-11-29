<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  public/admin/place-delete.php  —  MEKAN SİL (CONTROLLER)
 * ============================================================================
 *  Yalnızca POST + geçerli CSRF token kabul eder.
 *  Mekanın fotoğrafı diskten, kaydı ve istatistiği veritabanından silinir.
 * ============================================================================
 */

require_once __DIR__ . '/_init.php';
admin_guard();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect('admin/places.php');
}

Csrf::require();

$id   = (int) ($_POST['id'] ?? 0);
$repo = new PlaceRepository();
$place = $id > 0 ? $repo->find($id) : null;

if ($place === null) {
    flash('error', 'Silinecek mekan bulunamadı.');
    redirect('admin/places.php');
}

// Önce dosyayı, sonra kaydı sil (kayıt silinemezse fotoğraf da kalır)
$uploader = new ImageUploader();
$uploader->delete($place['image']);

$repo->delete($id);

flash('success', '“' . $place['name'] . '” silindi.');
redirect('admin/places.php');
