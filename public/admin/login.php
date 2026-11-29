<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  public/admin/login.php  —  ADMİN GİRİŞİ (CONTROLLER)
 * ============================================================================
 *  GET  → login formunu gösterir
 *  POST → Auth::attempt() ile doğrular
 *
 *  Hatalı denemeler Auth sınıfında sınırlandırılır (10 dk / 5 deneme).
 * ============================================================================
 */

require_once __DIR__ . '/_init.php';

// Zaten giriş yapılmışsa panele gönder
if (Auth::check()) {
    redirect('admin/index.php');
}

$error    = null;
$username = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::require();

    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $result = Auth::attempt($username, $password);

    if ($result['ok']) {
        flash('success', 'Tekrar hoş geldin, ' . $username . '.');
        redirect('admin/index.php');
    }

    $error = $result['message'];
}

// ilk kurulum ipucu: tek admin varsa ve debug açıksa göster
$adminCount = (new AdminRepository())->count();
$showDemo   = (bool) config('debug') && $adminCount === 1;

require BASE_PATH . '/views/admin/login.php';
