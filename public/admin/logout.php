<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  public/admin/logout.php  —  OTURUMU KAPAT
 * ============================================================================
 *  Oturumu tamamen temizler ve login sayfasına döner.
 * ============================================================================
 */

require_once __DIR__ . '/_init.php';

Auth::logout();
flash('success', 'Güvenle çıkış yaptın.');
redirect('admin/login.php');
