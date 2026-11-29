<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  public/admin/place-form.php  —  MEKAN EKLE / DÜZENLE FORMU
 * ============================================================================
 *  ?id=5  → mevcut mekanı düzenle
 *  ?id yok → yeni mekan
 * ============================================================================
 */

require_once __DIR__ . '/_init.php';
admin_guard();

$id    = (int) ($_GET['id'] ?? 0);
$place = admin_place_defaults();

if ($id > 0) {
    $found = (new PlaceRepository())->find($id);
    if ($found === null) {
        flash('error', 'Mekan bulunamadı veya silinmiş.');
        redirect('admin/places.php');
    }
    $place = array_merge($place, $found);
}

admin_view('place-form', [
    'title'    => $id > 0 ? 'Mekanı düzenle' : 'Yeni mekan',
    'subtitle' => $id > 0 ? $place['name'] : 'Listeye yeni bir yer ekle',
    'active'   => 'places',
    'admin'    => Auth::user(),
    'place'    => $place,
    'errors'   => [],
    'mode'     => $id > 0 ? 'edit' : 'create',
]);
