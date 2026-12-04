<?php

declare(strict_types=1);

namespace Models;

use Lib\DB;

class Contact
{
    // Menambahkan kontak baru, mengembalikan ID kontak
    public static function add(
        string $userId,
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


    // Mengambil semua kontak milik pengguna.
    // EAGER LOADING (tanpa JOIN): query 1 mengambil kontak, query 2 mengambil SEMUA
    // akun pemilik nomor tersebut sekaligus (WHERE phone IN (...)), lalu digabung di PHP.
    // Jumlah query tetap 2 berapa pun jumlah kontaknya (bukan 1 query per kontak).
    public static function getAll(string $userId): array
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'SELECT id, user_id, contact_name, phone, created_at
             FROM contacts
             WHERE user_id = :user_id
             ORDER BY contact_name ASC'
        );

        $statement->execute([':user_id' => $userId]);

        $contacts = $statement->fetchAll(\PDO::FETCH_ASSOC);

        if ($contacts === []) {
            return [];
        }

        $phones = array_values(array_unique(array_column($contacts, 'phone')));
        $placeholders = implode(',', array_fill(0, count($phones), '?'));

        $userStatement = $db->prepare(
            "SELECT id, phone FROM users
             WHERE deleted_at IS NULL AND phone IN ($placeholders)"
        );
        $userStatement->execute($phones);

        $idByPhone = [];
        foreach ($userStatement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $idByPhone[$row['phone']] = $row['id'];
        }

        // contact_user_id = ID akun pemilik nomor (null jika akunnya sudah dihapus)
        foreach ($contacts as &$contact) {
            $contact['contact_user_id'] = $idByPhone[$contact['phone']] ?? null;
        }
        unset($contact);

        return $contacts;
    }


    // Mengambil satu kontak milik pengguna (null jika tidak ada / bukan miliknya)
    public static function findById(string $userId, int $contactId): ?array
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
        string $userId,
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
    public static function delete(string $userId, int $contactId): bool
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
