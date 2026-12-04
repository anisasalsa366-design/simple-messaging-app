<?php

declare(strict_types=1);

namespace Models;

use Lib\DB;

class Chat
{
    // Menyimpan pesan teks, mengembalikan ID pesan
    public static function send(
        string $senderId,
        string $receiverId,
        string $message
    ): int {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'INSERT INTO chats
                (reference, user_id, user_id2, message, image, file)
             VALUES
                (:reference, :user_id, :user_id2, :message, :image, :file)'
        );

        $statement->execute([
            ':reference' => bin2hex(random_bytes(16)),
            ':user_id' => $senderId,
            ':user_id2' => $receiverId,
            ':message' => $message,
            ':image' => '',
            ':file' => ''
        ]);

        return (int) $db->lastInsertId();
    }

    // Menyimpan pesan gambar: isi gambar disimpan di database (kolom image_data)
    public static function sendImage(
        string $senderId,
        string $receiverId,
        string $caption,
        string $imageBinary,
        string $imageMime
    ): int {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'INSERT INTO chats
                (reference, user_id, user_id2, message, image, image_data, image_mime, file)
             VALUES
                (:reference, :user_id, :user_id2, :message, :image, :image_data, :image_mime, :file)'
        );

        $statement->bindValue(':reference', bin2hex(random_bytes(16)));
        $statement->bindValue(':user_id', $senderId, \PDO::PARAM_STR);
        $statement->bindValue(':user_id2', $receiverId, \PDO::PARAM_STR);
        $statement->bindValue(':message', $caption);
        $statement->bindValue(':image', '');
        $statement->bindValue(':image_data', $imageBinary, \PDO::PARAM_LOB);
        $statement->bindValue(':image_mime', $imageMime);
        $statement->bindValue(':file', '');
        $statement->execute();

        return (int) $db->lastInsertId();
    }

    // Riwayat percakapan dua pengguna. $afterId > 0 = hanya pesan yang lebih baru
    // (dipakai frontend untuk polling pesan masuk). Isi gambar TIDAK ikut diambil;
    // has_image menandai pesan bergambar dan gambarnya diambil lewat endpoint tersendiri.
    public static function getConversation(
        string $userId,
        string $contactUserId,
        int $afterId = 0
    ): array {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'SELECT
                id,
                user_id,
                user_id2,
                message,
                image,
                (image_mime IS NOT NULL) AS has_image,
                file,
                created_at,
                read_at
             FROM chats
             WHERE
                ((user_id = :user_id AND user_id2 = :contact_user_id)
                 OR
                 (user_id = :contact_user_id AND user_id2 = :user_id))
                AND id > :after_id
             ORDER BY created_at ASC, id ASC'
        );

        $statement->execute([
            ':user_id' => $userId,
            ':contact_user_id' => $contactUserId,
            ':after_id' => $afterId
        ]);

        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['has_image'] = (bool) $row['has_image'];
        }

        return $rows;
    }

    // Menandai pesan dari $senderId kepada $userId sebagai sudah dibaca
    public static function markRead(string $userId, string $senderId): void
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'UPDATE chats
             SET read_at = NOW()
             WHERE user_id2 = :user_id
               AND user_id = :sender_id
               AND read_at IS NULL'
        );

        $statement->execute([
            ':user_id' => $userId,
            ':sender_id' => $senderId
        ]);
    }

    // Mengambil isi gambar satu pesan (null jika pesan itu bukan gambar)
    public static function findImage(int $messageId): ?array
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'SELECT user_id, user_id2, image_data, image_mime
             FROM chats
             WHERE id = :id AND image_mime IS NOT NULL
             LIMIT 1'
        );

        $statement->execute([':id' => $messageId]);

        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    // Ringkasan percakapan untuk daftar kontak (gaya WhatsApp):
    //   'last'   => pesan terakhir per lawan bicara  [id lawan => baris pesan]
    //   'unread' => jumlah pesan belum dibaca        [id lawan => jumlah]
    // EAGER LOADING tanpa JOIN: 3 query tetap untuk seluruh kontak.
    //   1) ID pesan terakhir per lawan bicara (GROUP BY)
    //   2) isi pesan-pesan tersebut sekaligus (WHERE id IN (...)), digabung di PHP
    //   3) jumlah belum dibaca per pengirim
    public static function summaryFor(string $userId): array
    {
        $db = DB::getInstance();

        $idsStatement = $db->prepare(
            'SELECT
                IF(user_id = :me_a, user_id2, user_id) AS other_id,
                MAX(id) AS last_id
             FROM chats
             WHERE user_id = :me_b OR user_id2 = :me_c
             GROUP BY other_id'
        );

        $idsStatement->execute([
            ':me_a' => $userId,
            ':me_b' => $userId,
            ':me_c' => $userId
        ]);

        $lastIdByOther = [];

        foreach ($idsStatement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $lastIdByOther[$row['other_id']] = (int) $row['last_id'];
        }

        $last = [];

        if ($lastIdByOther !== []) {
            $ids = array_values($lastIdByOther);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));

            $messageStatement = $db->prepare(
                "SELECT id, user_id, message,
                        (image_mime IS NOT NULL) AS has_image, created_at
                 FROM chats
                 WHERE id IN ($placeholders)"
            );
            $messageStatement->execute($ids);

            $messageById = [];
            foreach ($messageStatement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $messageById[(int) $row['id']] = $row;
            }

            foreach ($lastIdByOther as $otherId => $lastId) {
                if (isset($messageById[$lastId])) {
                    $last[$otherId] = $messageById[$lastId];
                }
            }
        }

        $unreadStatement = $db->prepare(
            'SELECT user_id AS sender_id, COUNT(*) AS total
             FROM chats
             WHERE user_id2 = :me AND read_at IS NULL
             GROUP BY user_id'
        );

        $unreadStatement->execute([':me' => $userId]);

        $unread = [];

        foreach ($unreadStatement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $unread[$row['sender_id']] = (int) $row['total'];
        }

        return ['last' => $last, 'unread' => $unread];
    }
}
