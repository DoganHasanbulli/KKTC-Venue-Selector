<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  public/admin/index.php  —  DASHBOARD (CONTROLLER)
 * ============================================================================
 *  Genel istatistikleri toplar ve dashboard view'ine verir.
 * ============================================================================
 */

require_once __DIR__ . '/_init.php';
admin_guard();

$stats = (new StatsService())->dashboard();

admin_view('dashboard', [
    'title'    => 'Panel',
    'subtitle' => 'Genel bakış ve hızlı işlemler',
    'active'   => 'dashboard',
    'admin'    => Auth::user(),
    'stats'    => $stats,
]);
