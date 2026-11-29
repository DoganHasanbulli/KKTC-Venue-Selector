<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  app/Admin/Auth.php  —  GİRİŞ / OTURUM YÖNETİMİ
 * ============================================================================
 *  - Auth::attempt()  : kullanıcı adı + şifre doğrular, oturumu açar
 *  - Auth::check()    : bu istekte giriş yapılmış mı?
 *  - Auth::user()     : giriş yapan adminin bilgileri
 *  - Auth::logout()   : oturumu tamamen temizler
 *  - Auth::requireLogin() : giriş yoksa login sayfasına yönlendirir
 *
 *  Güvenlik notları:
 *   • password_verify() kullanılır (hash karşılaştırma)
 *   • Girişte session_regenerate_id(true) ile oturum kimliği yenilenir
 *     (session fixation saldırısını engeller)
 *   • 10 dakikada en fazla 5 hatalı deneme (brute-force koruması)
 * ============================================================================
 */
require_once __DIR__ . '/AdminRepository.php';

final class Auth
{
    private static ?array $cachedUser = null;
    private static bool $loaded = false;

    public static function check(): bool
    {
        return isset($_SESSION['admin_id']);
    }

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$cachedUser;
        }

        self::$loaded = true;
        if (!self::check()) {
            return null;
        }

        $repo = new AdminRepository();
        self::$cachedUser = $repo->findById((int) $_SESSION['admin_id']);
        return self::$cachedUser;
    }

    /**
     * Giriş denemesi.
     * @return array{ok:bool,message:string}
     */
    public static function attempt(string $username, string $password): array
    {
        $username = trim($username);
        $now      = time();
        $window   = (int) config('login.window', 600);
        $max      = (int) config('login.max_attempts', 5);

        // Süresi geçmiş denemeleri temizle
        $attempts = $_SESSION['_login_attempts'] ?? [];
        $attempts = array_values(array_filter(
            is_array($attempts) ? $attempts : [],
            static fn ($ts) => is_int($ts) && $ts > $now - $window
        ));

        if (count($attempts) >= $max) {
            $wait = max(1, (int) ceil(($attempts[0] + $window - $now) / 60));
            return ['ok' => false, 'message' => "Çok fazla hatalı deneme. {$wait} dakika sonra tekrar dene."];
        }

        if ($username === '' || $password === '') {
            return ['ok' => false, 'message' => 'Kullanıcı adı ve şifre zorunlu.'];
        }

        $repo  = new AdminRepository();
        $admin = $repo->findByUsername($username);

        // Kullanıcı yoksa da şifre yanlışsa da AYNI mesajı veriyoruz.
        // Böylece hangi kullanıcı adlarının var olduğu sızmaz.
        if ($admin === null || !password_verify($password, (string) $admin['password_hash'])) {
            $attempts[] = $now;
            $_SESSION['_login_attempts'] = $attempts;
            return ['ok' => false, 'message' => 'Kullanıcı adı veya şifre hatalı.'];
        }

        // PHP'nin önerdiği yeni hash algoritmasına sessizce geç
        if (password_needs_rehash((string) $admin['password_hash'], PASSWORD_DEFAULT)) {
            $repo->updatePassword((int) $admin['id'], $password);
        }

        // Oturum kimliğini yenile (güvenlik) ve bilgileri sakla
        session_regenerate_id(true);
        $_SESSION['admin_id']       = (int) $admin['id'];
        $_SESSION['admin_username'] = (string) $admin['username'];
        unset($_SESSION['_login_attempts']);

        self::$loaded = false;
        self::$cachedUser = null;

        return ['ok' => true, 'message' => 'Giriş başarılı.'];
    }

    public static function logout(): void
    {
        $_SESSION = [];

        // Cookie'yi de sil
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'],
                    'domain'   => $params['domain'],
                    'secure'   => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        session_destroy();
        self::$loaded = false;
        self::$cachedUser = null;
    }

    /** Giriş yoksa login sayfasına yönlendirir. */
    public static function requireLogin(): void
    {
        if (!self::check()) {
            redirect('admin/login.php');
        }
    }
}
