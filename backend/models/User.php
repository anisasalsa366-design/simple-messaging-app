<?php

declare(strict_types=1);

namespace Models;

use Lib\DB;
use Lib\Uuid;

class User
{
    // Membuat pengguna baru dengan ID UUID v7 hasil generasi, mengembalikan ID-nya.
    //
    // PENCEGAHAN RACE CONDITION (dua pendaftaran bersamaan dengan nomor yang sama):
    //   1) GET_LOCK per nomor HP: permintaan kedua menunggu sampai yang pertama selesai
    //   2) di dalam transaksi, nomor diperiksa ulang dengan SELECT ... FOR UPDATE
    //      (validasi atomik) -> DomainException('phone_taken') bila sudah dipakai
    //   3) UNIQUE KEY users_unique tetap menjadi jaring pengaman terakhir di database
    // ID ganda tidak mungkin terjadi: UUID v7 punya 74 bit acak + PRIMARY KEY; bila
    // tabrakan ID (praktis mustahil) terjadi, ID dibuat ulang hingga 3 kali.
    public static function create(array $attributes): string
    {
        $db = DB::getInstance();

        $lockName = 'register:' . md5($attributes['phone']);

        $lock = $db->prepare('SELECT GET_LOCK(:name, 5)');
        $lock->execute([':name' => $lockName]);

        if ((int) $lock->fetchColumn() !== 1) {
            throw new \RuntimeException('Could not acquire registration lock');
        }

        try {
            for ($attempt = 1; ; $attempt++) {
                try {
                    return self::insertUser($db, $attributes);
                } catch (\PDOException $e) {
                    $idCollision = ($e->errorInfo[1] ?? 0) === 1062
                        && str_contains($e->getMessage(), 'PRIMARY');

                    if (!$idCollision || $attempt >= 3) {
                        throw $e;
                    }
                }
            }
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(:name)');
            $release->execute([':name' => $lockName]);
        }
    }

    private static function insertUser(\PDO $db, array $attributes): string
    {
        try {
            $db->beginTransaction();

            // Validasi atomik: baris nomor ini dikunci selama transaksi berjalan
            $check = $db->prepare(
                'SELECT id FROM users WHERE phone = :phone FOR UPDATE'
            );
            $check->execute([':phone' => $attributes['phone']]);

            if ($check->fetchColumn() !== false) {
                throw new \DomainException('phone_taken');
            }

            $userId = Uuid::v7();

            $statement = $db->prepare(
                'INSERT INTO users (id, name, phone, profile_picture)
                 VALUES (:id, :name, :phone, :profile_picture)'
            );

            $statement->execute([
                ':id' => $userId,
                ':name' => $attributes['name'],
                ':phone' => $attributes['phone'],
                ':profile_picture' => $attributes['profile_picture'],
            ]);

            $credentialStatement = $db->prepare(
                'INSERT INTO user_credentials (user_id, password_hash)
                 VALUES (:user_id, :password_hash)'
            );

            $credentialStatement->execute([
                ':user_id' => $userId,
                ':password_hash' => $attributes['password_hash'],
            ]);

            $db->commit();

            return $userId;

        } catch (\Throwable $e) {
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

    public static function findById(string $id): ?array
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

    public static function findPasswordHashById(string $id): ?string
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
    public static function delete(string $id): bool
    {
        $db = DB::getInstance();

        $statement = $db->prepare('DELETE FROM users WHERE id = :id');
        $statement->execute([':id' => $id]);

        return $statement->rowCount() > 0;
    }
}
