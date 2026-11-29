<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  public/admin/places.php  —  MEKAN LİSTESİ (CONTROLLER)
 * ============================================================================
 *  Arama, şehir/kategori/durum filtresi, sıralama ve sayfalama.
 *  Tüm filtreler GET parametresi olarak taşınır (link paylaşılabilir).
 * ============================================================================
 */

require_once __DIR__ . '/_init.php';
admin_guard();

$repo = new PlaceRepository();

// --------------------------- Filtreleri oku ---------------------------
$search = trim((string) ($_GET['q'] ?? ''));

$city = (string) ($_GET['city'] ?? '');
if (!in_array($city, city_list(), true)) {
    $city = '';
}

$category = (string) ($_GET['category'] ?? '');
if (!array_key_exists($category, category_list())) {
    $category = '';
}

$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['', 'active', 'inactive'], true)) {
    $status = '';
}

$order = (string) ($_GET['order'] ?? 'newest');
if (!in_array($order, ['newest', 'oldest', 'name', 'shown', 'city'], true)) {
    $order = 'newest';
}

$filters = [
    'search'   => $search,
    'city'     => $city,
    'category' => $category,
    'active'   => $status === 'active' ? 1 : ($status === 'inactive' ? 0 : null),
];

// --------------------------- Sayfalama ---------------------------
$perPage = (int) config('limits.admin_page', 12);
$total   = $repo->count($filters);
$pages   = max(1, (int) ceil($total / $perPage));
$page    = max(1, min($pages, (int) ($_GET['page'] ?? 1)));
$offset  = ($page - 1) * $perPage;

$places = $repo->all($filters, $perPage, $offset, $order);

// Listede gösterilecek toplam (filtresiz) mekan sayısı
$allTotal = $repo->count([]);

admin_view('places-list', [
    'title'      => 'Mekanlar',
    'subtitle'   => $total . ' kayıt bulundu',
    'active'     => 'places',
    'admin'      => Auth::user(),
    'places'     => $places,
    'total'      => $total,
    'allTotal'   => $allTotal,
    'page'       => $page,
    'pages'      => $pages,
    'perPage'    => $perPage,
    'filters'    => ['q' => $search, 'city' => $city, 'category' => $category, 'status' => $status, 'order' => $order],
]);
