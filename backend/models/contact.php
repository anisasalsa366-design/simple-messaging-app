<?php

declare(strict_types=1);

namespace Models;

use Lib\DB;

class Contact
{
    // Menambahkan kontak baru, mengembalikan ID kontak
    public static function add(
        int $userId,
        string $contactName,
        string $phone
    ): int {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'INSERT INTO contacts
                (user_id, contact_name, phone)
             VALUES
                (:user_id, :contact_name, :phone)'
        );

        $statement->execute([
            ':user_id' => $userId,
            ':contact_name' => $contactName,
            ':phone' => $phone
        ]);

        return (int) $db->lastInsertId();
    }


    // Mengambil semua kontak milik pengguna
    public static function getAll(int $userId): array
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'SELECT
                id,
                user_id,
                contact_name,
                phone,
                created_at
             FROM contacts
             WHERE user_id = :user_id
             ORDER BY contact_name ASC'
        );

        $statement->execute([
            ':user_id' => $userId
        ]);

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }


    // Mengambil satu kontak milik pengguna (null jika tidak ada / bukan miliknya)
    public static function findById(int $userId, int $contactId): ?array
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'SELECT id, user_id, contact_name, phone, created_at
             FROM contacts
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
        );

        $statement->execute([
            ':id' => $contactId,
            ':user_id' => $userId
        ]);

        $contact = $statement->fetch(\PDO::FETCH_ASSOC);

        return $contact ?: null;
    }


    // Mengubah nama dan nomor kontak
    public static function update(
        int $userId,
        int $contactId,
        string $contactName,
        string $phone
    ): bool {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'UPDATE contacts
             SET contact_name = :contact_name, phone = :phone
             WHERE id = :id AND user_id = :user_id'
        );

        return $statement->execute([
            ':contact_name' => $contactName,
            ':phone' => $phone,
            ':id' => $contactId,
            ':user_id' => $userId
        ]);
    }


    // Menghapus kontak, true jika ada baris yang terhapus
    public static function delete(int $userId, int $contactId): bool
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'DELETE FROM contacts
             WHERE id = :id AND user_id = :user_id'
        );

        $statement->execute([
            ':id' => $contactId,
            ':user_id' => $userId
        ]);

        return $statement->rowCount() > 0;
    }
}
