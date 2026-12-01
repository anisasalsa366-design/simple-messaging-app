<?php

declare(strict_types=1);

namespace Models;

use Lib\DB;

class Chat
{
    public static function send(
        int $senderId,
        int $receiverId,
        string $message = '',
        string $image = ''
    ): bool {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'INSERT INTO chats
                (reference, user_id, user_id2, message, image, file)
             VALUES
                (:reference, :user_id, :user_id2, :message, :image, :file)'
        );

        return $statement->execute([
            ':reference' => bin2hex(random_bytes(16)),
            ':user_id' => $senderId,
            ':user_id2' => $receiverId,
            ':message' => $message,
            ':image' => $image,
            ':file' => ''
        ]);
    }

    public static function getConversation(
        int $userId,
        int $contactUserId
    ): array {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'SELECT
                id,
                user_id,
                user_id2,
                message,
                image,
                file,
                created_at
             FROM chats
             WHERE
                (user_id = :user_id AND user_id2 = :contact_user_id)
                OR
                (user_id = :contact_user_id AND user_id2 = :user_id)
             ORDER BY created_at ASC, id ASC'
        );

        $statement->execute([
            ':user_id' => $userId,
            ':contact_user_id' => $contactUserId
        ]);

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }
}
