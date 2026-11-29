<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  app/Admin/AdminRepository.php  —  ADMİN VERİ ERİŞİMİ
 * ============================================================================
 *  Sadece admins tablosuyla ilgilenir.
 *  Şifreler password_hash() ile saklanır; asla düz metin okunmaz/yazılmaz.
 * ============================================================================
 */
final class AdminRepository
{
    public function findByUsername(string $username): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM admins WHERE username = ? LIMIT 1'
        );
        $stmt->execute([$username]);
        $admin = $stmt->fetch();
        return $admin === false ? null : $admin;
    }

    public function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM admins WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $admin = $stmt->fetch();
        return $admin === false ? null : $admin;
    }

    public function count(): int
    {
        return (int) Database::connection()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    }

    /** Şifreyi günceller (hash'leyerek). */
    public function updatePassword(int $id, string $plainPassword): void
    {
        $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
        Database::connection()
            ->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
            ->execute([$hash, $id]);
    }
}
