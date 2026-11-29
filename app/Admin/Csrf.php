<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  app/Admin/Csrf.php  —  CSRF KORUMASI
 * ============================================================================
 *  CSRF (Cross-Site Request Forgery), kullanıcının oturumunu kullanarak
 *  başka bir siteden form gönderilmesidir. Çözüm: her formda, oturuma özel
 *  tahmin edilemez bir "token" göndeririz; sunucu bunu doğrular.
 *
 *  - Csrf::token()   → oturumdaki token'ı döndürür (yoksa üretir)
 *  - Csrf::field()   → formun içine konacak hidden input
 *  - Csrf::check()   → gelen token doğru mu?
 *  - Csrf::require() → değilse isteği reddeder
 * ============================================================================
 */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf'];
    }

    /** Formlara eklenecek gizli alan. */
    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    /**
     * Token doğrulaması. Hem normal formdan (_csrf) hem de fetch ile gelen
     * JSON isteklerinden (X-CSRF-Token başlığı) token kabul eder.
     */
    public static function check(?string $token = null): bool
    {
        $sent = $token
            ?? ($_POST['_csrf'] ?? null)
            ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

        if (!is_string($sent) || $sent === '') {
            return false;
        }

        // hash_equals: zamanlama saldırılarına karşı güvenli karşılaştırma
        return hash_equals(self::token(), $sent);
    }

    /** Doğrulama başarısızsa 419 ile isteği keser. */
    public static function require(): void
    {
        if (!self::check()) {
            http_response_code(419);
            if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'json')) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Oturum doğrulaması başarısız. Sayfayı yenileyin.']);
            } else {
                echo 'Oturum doğrulaması başarısız. Lütfen sayfayı yenileyip tekrar deneyin.';
            }
            exit;
        }
    }
}
