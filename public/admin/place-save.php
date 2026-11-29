<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  public/admin/place-save.php  —  MEKANI KAYDET (CONTROLLER)
 * ============================================================================
 *  Yeni mekan ekler veya mevcut mekanı günceller.
 *
 *  Sıra:
 *    1) Giriş + CSRF kontrolü
 *    2) Alan doğrulaması (PlaceValidator)
 *    3) Fotoğraf yükleme / silme (ImageUploader)
 *    4) Hata varsa formu hatalarla birlikte tekrar göster
 *    5) Hata yoksa veritabanına yaz, listeye dön
 * ============================================================================
 */

require_once __DIR__ . '/_init.php';
admin_guard();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect('admin/places.php');
}

Csrf::require();

$repo     = new PlaceRepository();
$id       = (int) ($_POST['id'] ?? 0);
$existing = $id > 0 ? $repo->find($id) : null;

if ($id > 0 && $existing === null) {
    flash('error', 'Düzenlemek istediğin mekan bulunamadı.');
    redirect('admin/places.php');
}

// 1) Metin alanlarını doğrula
$validator = new PlaceValidator();
$result    = $validator->validate($_POST);
$data      = $result['data'];
$errors    = $result['errors'];

// image_url form alanı veritabanı sütunu değil; ayrı ele alıyoruz
$imageUrl = trim((string) $data['image_url']);
unset($data['image_url']);

// 2) Fotoğraf işlemleri
$uploader = new ImageUploader();
$image    = $existing['image'] ?? null;

if ($uploader->hasFile('image_file')) {
    // Yeni dosya yüklendiyse eskiyi sil, yenisini kullan
    try {
        $newImage = $uploader->upload($_FILES['image_file']);
        $uploader->delete($image);
        $image = $newImage;
    } catch (RuntimeException $e) {
        $errors['image_file'] = $e->getMessage();
    }
} elseif (!empty($_POST['remove_image'])) {
    // "Fotoğrafı kaldır" işaretlendiyse
    $uploader->delete($image);
    $image = null;
} elseif ($imageUrl !== '') {
    // Dış bağlantı (https://...) kullanılıyorsa
    if ($image !== $imageUrl) {
        $uploader->delete($image);
    }
    $image = $imageUrl;
}

$data['image'] = $image;

// 3) Hata varsa formu tekrar göster (girilen değerler kaybolmaz)
if ($errors !== []) {
    $form = array_merge(
        admin_place_defaults(),
        $existing ?? [],
        $data,
        [
            'id'        => $id,
            'image'     => $image,
            'image_url' => $imageUrl,
        ]
    );

    admin_view('place-form', [
        'title'    => $id > 0 ? 'Mekanı düzenle' : 'Yeni mekan',
        'subtitle' => 'Lütfen işaretli alanları düzelt.',
        'active'   => 'places',
        'admin'    => Auth::user(),
        'place'    => $form,
        'errors'   => $errors,
        'mode'     => $id > 0 ? 'edit' : 'create',
    ]);
    return;
}

// 4) Kaydet
if ($existing !== null) {
    $repo->update($id, $data);
    flash('success', '“' . $data['name'] . '” güncellendi.');
} else {
    $repo->create($data);
    flash('success', '“' . $data['name'] . '” listeye eklendi.');
}

redirect('admin/places.php');
