<?php

declare(strict_types=1);

namespace Models;

use Lib\DB;

// Token perangkat Firebase Cloud Messaging milik pengguna (satu pengguna bisa punya banyak perangkat)
class DeviceToken
{
    // Menyimpan token. Token yang sama dipindahkan ke pengguna terbaru, sehingga
    // setelah ganti akun di browser yang sama pesan akun lama tidak ikut terkirim.
    public static function save(string $userId, string $token, string $userAgent): void
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'INSERT INTO device_tokens (user_id, token, user_agent)
             VALUES (:user_id, :token, :user_agent)
             ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                user_agent = VALUES(user_agent),
                updated_at = CURRENT_TIMESTAMP'
        );

        $statement->execute([
            ':user_id' => $userId,
            ':token' => $token,
            ':user_agent' => mb_substr($userAgent, 0, 255)
        ]);
    }

    // Menghapus token milik pengguna (mis. saat logout). Mengembalikan true bila ada yang terhapus.
    public static function remove(string $userId, string $token): bool
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'DELETE FROM device_tokens WHERE user_id = :user_id AND token = :token'
        );

        $statement->execute([':user_id' => $userId, ':token' => $token]);

        return $statement->rowCount() > 0;
    }

    // Menghapus token yang ditolak FCM (perangkat sudah tidak terdaftar)
    public static function purge(string $token): void
    {
        $db = DB::getInstance();

        $statement = $db->prepare('DELETE FROM device_tokens WHERE token = :token');
        $statement->execute([':token' => $token]);
    }

    // Semua token milik satu pengguna
    public static function tokensFor(string $userId): array
    {
        $db = DB::getInstance();

        $statement = $db->prepare('SELECT token FROM device_tokens WHERE user_id = :user_id');
        $statement->execute([':user_id' => $userId]);

        return $statement->fetchAll(\PDO::FETCH_COLUMN);
    }
}
