<?php

declare(strict_types=1);

namespace Controllers;

use Lib\DB;
use Models\Chat;
use function Lib\responseJson;

class ChatController
{
    private static function getLoggedInUserId(): int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (!isset($_SESSION['user_id'])) {
            responseJson(
                statusCode: 401,
                message: 'You are not logged in'
            );
        }

        return (int) $_SESSION['user_id'];
    }

    private static function findReceiver(int $userId, int $contactId): ?int
    {
        $db = DB::getInstance();

        $statement = $db->prepare(
            'SELECT users.id
             FROM contacts
             INNER JOIN users
                ON users.phone COLLATE utf8mb4_general_ci
                = contacts.phone COLLATE utf8mb4_general_ci
             WHERE contacts.id = :contact_id
               AND contacts.user_id = :user_id
               AND users.deleted_at IS NULL
             LIMIT 1'
        );

        $statement->execute([
            ':contact_id' => $contactId,
            ':user_id' => $userId
        ]);

        $receiver = $statement->fetch(\PDO::FETCH_ASSOC);

        return $receiver ? (int) $receiver['id'] : null;
    }

    public static function send(): void
    {
        $userId = self::getLoggedInUserId();

        $input = json_decode(file_get_contents('php://input'), true);

        if (!is_array($input)) {
            responseJson(statusCode: 400, message: 'Invalid request data');
        }

        $contactId = (int) ($input['contact_id'] ?? 0);
        $message = trim($input['message'] ?? '');

        if ($contactId <= 0) {
            responseJson(statusCode: 422, message: 'Invalid contact');
        }

        if ($message === '') {
            responseJson(statusCode: 422, message: 'Message cannot be empty');
        }

        try {
            $receiverId = self::findReceiver($userId, $contactId);

            if ($receiverId === null) {
                responseJson(
                    statusCode: 404,
                    message: 'Contact does not have a registered account'
                );
            }

            if ($receiverId === $userId) {
                responseJson(
                    statusCode: 422,
                    message: 'You cannot send a message to yourself'
                );
            }

            Chat::send($userId, $receiverId, $message);

            responseJson(
                data: [],
                statusCode: 201,
                message: 'Message sent successfully'
            );

        } catch (\PDOException $e) {
            responseJson(
                data: [],
                statusCode: 500,
                message: $e->getMessage()
            );
        }
    }

    public static function conversation(): void
    {
        $userId = self::getLoggedInUserId();
        $contactId = (int) ($_GET['contact_id'] ?? 0);

        if ($contactId <= 0) {
            responseJson(statusCode: 422, message: 'Invalid contact');
        }

        try {
            $receiverId = self::findReceiver($userId, $contactId);

            if ($receiverId === null) {
                responseJson(
                    statusCode: 404,
                    message: 'Contact does not have a registered account'
                );
            }

            if ($receiverId === $userId) {
                responseJson(statusCode: 422, message: 'Invalid conversation');
            }

            $messages = Chat::getConversation($userId, $receiverId);

            responseJson(
                data: $messages,
                statusCode: 200,
                message: 'Conversation retrieved successfully'
            );

        } catch (\PDOException $e) {
            responseJson(
                data: [],
                statusCode: 500,
                message: $e->getMessage()
            );
        }
    }

    public static function uploadImage(): void
    {
        $userId = self::getLoggedInUserId();

        $contactId = (int) ($_POST['contact_id'] ?? 0);
        $message = trim($_POST['message'] ?? '');

        if ($contactId <= 0) {
            responseJson(statusCode: 422, message: 'Invalid contact');
        }

        if (!isset($_FILES['image'])) {
            responseJson(statusCode: 400, message: 'No image provided');
        }

        $image = $_FILES['image'];

        if ($image['error'] !== UPLOAD_ERR_OK) {
            responseJson(statusCode: 400, message: 'Image upload failed');
        }

        if ($image['size'] > 5 * 1024 * 1024) {
            responseJson(statusCode: 422, message: 'Image maximum size is 5 MB');
        }

        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp'
        ];

        $mimeType = mime_content_type($image['tmp_name']);

        if (!isset($allowedTypes[$mimeType])) {
            responseJson(statusCode: 422, message: 'Invalid image format');
        }

        try {
            $receiverId = self::findReceiver($userId, $contactId);

            if ($receiverId === null || $receiverId === $userId) {
                responseJson(statusCode: 404, message: 'Invalid recipient');
            }

            $storagePath = dirname(__DIR__) . '/storage/';

            if (!is_dir($storagePath)) {
                mkdir($storagePath, 0755, true);
            }

            $imageName = bin2hex(random_bytes(16))
                . '.' . $allowedTypes[$mimeType];

            if (!move_uploaded_file(
                $image['tmp_name'],
                $storagePath . $imageName
            )) {
                responseJson(
                    statusCode: 500,
                    message: 'Failed to save image'
                );
            }

            Chat::send(
                $userId,
                $receiverId,
                $message,
                $imageName
            );

            responseJson(
                data: [
                    'image' => '/chat-app/backend/storage/' . $imageName
                ],
                statusCode: 201,
                message: 'Image sent successfully'
            );

        } catch (\PDOException $e) {
            responseJson(
                data: [],
                statusCode: 500,
                message: $e->getMessage()
            );
        }
    }
}
