<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  public/admin/profile.php  —  PROFİL / ŞİFRE DEĞİŞTİRME (CONTROLLER)
 * ============================================================================
 *  Güvenlik için mevcut şifre istenir. Yeni şifre en az 6 karakter olmalı
 *  ve iki alanda aynı yazılmalıdır.
 * ============================================================================
 */

require_once __DIR__ . '/_init.php';
admin_guard();

$admin  = Auth::user();
$errors = [];

if (($admin === null)) {
    Auth::logout();
    redirect('admin/login.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::require();

    $current = (string) ($_POST['current_password'] ?? '');
    $new     = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['new_password_confirm'] ?? '');

    if (!password_verify($current, (string) $admin['password_hash'])) {
        $errors['current_password'] = 'Mevcut şifren doğru değil.';
    }

    if (mb_strlen($new) < 6) {
        $errors['new_password'] = 'Yeni şifre en az 6 karakter olmalı.';
    }

    if ($new !== $confirm) {
        $errors['new_password_confirm'] = 'Yeni şifreler birbiriyle eşleşmiyor.';
    }

    if ($errors === []) {
        (new AdminRepository())->updatePassword((int) $admin['id'], $new);
        flash('success', 'Şifren güncellendi.');
        redirect('admin/profile.php');
    }
}

admin_view('profile', [
    'title'    => 'Profil',
    'subtitle' => 'Hesap bilgileri ve şifre',
    'active'   => 'profile',
    'admin'    => $admin,
    'errors'   => $errors,
]);
