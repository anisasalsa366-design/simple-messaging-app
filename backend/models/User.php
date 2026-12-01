<?php

declare(strict_types=1);

namespace Models;

use Lib\DB;

class User
{
    public static function create(array $attributes): int
    {
        $db = DB::getInstance();

        try {
            // Memulai transaksi database
            $db->beginTransaction();

            // Menyimpan data pengguna ke tabel users
            $statement = $db->prepare(
                'INSERT INTO users (name, phone, profile_picture)
                 VALUES (:name, :phone, :profile_picture)'
            );

            $statement->execute([
                ':name' => $attributes['name'],
                ':phone' => $attributes['phone'],
                ':profile_picture' => $attributes['profile_picture'],
            ]);

            // Mengambil ID pengguna yang baru dibuat
            $userId = (int) $db->lastInsertId();

            // Menyimpan hash password ke tabel user_credentials
            $credentialStatement = $db->prepare(
                'INSERT INTO user_credentials (user_id, password_hash)
                 VALUES (:user_id, :password_hash)'
            );

            $credentialStatement->execute([
                ':user_id' => $userId,
                ':password_hash' => $attributes['password_hash'],
            ]);

            // Menyelesaikan transaksi
            $db->commit();

            return $userId;

        } catch (\Throwable $e) {
            // Membatalkan transaksi jika terjadi kesalahan
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $e;
        }
    }


    public static function findByPhone(string $phone): ?array
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'SELECT
                users.id,
                users.name,
                users.phone,
                users.profile_picture,
                user_credentials.password_hash
            FROM users
            INNER JOIN user_credentials
                ON users.id = user_credentials.user_id
            WHERE users.phone = :phone
            AND users.deleted_at IS NULL
            LIMIT 1'
        );

        $statement->execute([
            ':phone' => $phone,
        ]);

        $user = $statement->fetch(\PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    public static function findById(int $id): ?array
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'SELECT id, name, phone, profile_picture
             FROM users
             WHERE id = :id
             AND deleted_at IS NULL
             LIMIT 1'
        );

        $statement->execute([
            ':id' => $id,
        ]);

        $user = $statement->fetch(\PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    public static function findPasswordHashById(int $id): ?string
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'SELECT user_credentials.password_hash
             FROM users
             INNER JOIN user_credentials
                ON users.id = user_credentials.user_id
             WHERE users.id = :id
             AND users.deleted_at IS NULL
             LIMIT 1'
        );

        $statement->execute([':id' => $id]);

        $hash = $statement->fetchColumn();

        return $hash === false ? null : (string) $hash;
    }

    // Hapus permanen. user_credentials & contacts ikut terhapus (ON DELETE CASCADE)
    public static function delete(int $id): bool
    {
        $db = DB::getInstance();

        $statement = $db->prepare('DELETE FROM users WHERE id = :id');
        $statement->execute([':id' => $id]);

        return $statement->rowCount() > 0;
    }
}
