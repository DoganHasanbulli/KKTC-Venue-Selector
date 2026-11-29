<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  app/Admin/StatsService.php  —  DASHBOARD VERİLERİ
 * ============================================================================
 *  Admin ana sayfasındaki kartları, grafikleri ve listeleri besler.
 *  Hesaplama işlerini repository'den alır, sunuma hazır hale getirir.
 * ============================================================================
 */
final class StatsService
{
    private PlaceRepository $places;

    public function __construct(?PlaceRepository $repo = null)
    {
        $this->places = $repo ?? new PlaceRepository();
    }

    /** Dashboard'ın ihtiyaç duyduğu tüm veri. */
    public function dashboard(): array
    {
        $totals     = $this->places->totals();
        $cityCounts = $this->places->cityCounts();
        $catCounts  = $this->places->categoryCounts();

        // Şehir dağılımını config sırasına göre diziye çevir
        $cities = [];
        foreach (city_list() as $city) {
            $cities[] = ['name' => $city, 'count' => $cityCounts[$city] ?? 0];
        }

        // Kategori dağılımı + yüzdeler (bar grafikleri için)
        $maxCount   = max(1, ...array_values($catCounts ?: [1]));
        $categories = [];
        foreach (category_list() as $slug => $meta) {
            $count = $catCounts[$slug] ?? 0;
            $categories[] = [
                'slug'    => $slug,
                'label'   => $meta['label'],
                'emoji'   => $meta['emoji'],
                'color'   => $meta['color'],
                'count'   => $count,
                'percent' => (int) round($count / $maxCount * 100),
            ];
        }

        $topPlaces = array_map(function (array $place): array {
            $place['image_url'] = place_image_url($place);
            $place['category_label'] = category_meta((string) $place['category'])['label'];
            return $place;
        }, $this->places->topPlaces(5));

        $recent = array_map(function (array $place): array {
            $place['image_url'] = place_image_url($place);
            $place['category_label'] = category_meta((string) $place['category'])['label'];
            return $place;
        }, $this->places->recentPlaces(5));

        return [
            'totals'     => $totals,
            'cities'     => $cities,
            'categories' => $categories,
            'topPlaces'  => $topPlaces,
            'recent'     => $recent,
            'poolHealth' => $totals['total'] > 0
                ? (int) round($totals['active'] / max(1, $totals['total']) * 100)
                : 0,
        ];
    }
}
