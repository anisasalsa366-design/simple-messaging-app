<?php

declare(strict_types=1);

namespace Controllers;

use Lib\DB;
use Lib\ImageUpload;
use Lib\Notifier;
use Models\Chat;
use Models\User;
use function Lib\responseJson;

class ChatController
{
    private const MAX_MESSAGE_LENGTH = 2000;

    private static function getLoggedInUserId(): string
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

        return (string) $_SESSION['user_id'];
    }

    // Mencari ID pengguna tujuan dari kontak milik pengguna yang sedang login
    private static function findReceiver(string $userId, int $contactId): ?string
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

        return $receiver ? (string) $receiver['id'] : null;
    }

    // Memastikan kontak valid dan punya akun, mengembalikan ID penerima
    private static function requireReceiver(string $userId, int $contactId): string
    {
        if ($contactId <= 0) {
            responseJson(statusCode: 422, message: 'Invalid contact');
        }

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

        return $receiverId;
    }

    // Memvalidasi teks pesan (boleh kosong hanya bila $allowEmpty)
    private static function validateMessage(mixed $message, bool $allowEmpty): string
    {
        if ($message === null) {
            $message = '';
        }

        if (!is_string($message)) {
            responseJson(statusCode: 422, message: 'Message must be text');
        }

        $message = trim($message);

        if ($message === '' && !$allowEmpty) {
            responseJson(statusCode: 422, message: 'Message cannot be empty');
        }

        if (mb_strlen($message) > self::MAX_MESSAGE_LENGTH) {
            responseJson(
                statusCode: 422,
                message: 'Message is too long (maximum 2000 characters)'
            );
        }

        return $message;
    }

    // Memicu notifikasi push ke penerima (dikirim setelah respons; gagal = diabaikan)
    private static function notifyReceiver(string $senderId, string $receiverId, string $text, bool $hasImage): void
    {
        $sender = User::findById($senderId);

        Notifier::queueNewMessage(
            $receiverId,
            $senderId,
            (string) ($sender['name'] ?? 'Serene Messaging'),
            $text,
            $hasImage
        );
    }

    // POST /api/chat/messages  { contact_id, message }
    public static function send(): void
    {
        $userId = self::getLoggedInUserId();

        $input = json_decode((string) file_get_contents('php://input'), true);

        if (!is_array($input)) {
            responseJson(statusCode: 400, message: 'Invalid request data');
        }

        $contactId = (int) ($input['contact_id'] ?? 0);
        $message = self::validateMessage($input['message'] ?? '', false);

        try {
            $receiverId = self::requireReceiver($userId, $contactId);

            $messageId = Chat::send($userId, $receiverId, $message);

            self::notifyReceiver($userId, $receiverId, $message, false);

            responseJson(
                data: ['id' => $messageId],
                statusCode: 201,
                message: 'Message sent successfully'
            );

        } catch (\PDOException $e) {
            error_log($e->getMessage());

            responseJson(statusCode: 500, message: 'Failed to send message');
        }
    }

    // GET /api/chat/messages?contact_id=1[&after_id=10]
    public static function conversation(): void
    {
        $userId = self::getLoggedInUserId();

        $contactId = (int) ($_GET['contact_id'] ?? 0);
        $afterId = max(0, (int) ($_GET['after_id'] ?? 0));

        try {
            $receiverId = self::requireReceiver($userId, $contactId);

            $messages = Chat::getConversation($userId, $receiverId, $afterId);

            // Pesan lawan bicara dianggap dibaca saat percakapan dibuka dan terlihat.
            // Frontend mengirim mark_read=0 jika tab sedang tidak aktif.
            if (($_GET['mark_read'] ?? '1') !== '0') {
                Chat::markRead($userId, $receiverId);
            }

            responseJson(
                data: $messages,
                statusCode: 200,
                message: 'Conversation retrieved successfully'
            );

        } catch (\PDOException $e) {
            error_log($e->getMessage());

            responseJson(
                statusCode: 500,
                message: 'Failed to retrieve conversation'
            );
        }
    }

    // POST /api/chat/image  (multipart: contact_id, image, message[opsional])
    public static function uploadImage(): void
    {
        $userId = self::getLoggedInUserId();

        // Body melebihi post_max_size: PHP mengosongkan $_POST dan $_FILES
        if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            responseJson(statusCode: 413, message: 'Image maximum size is 5 MB');
        }

        $contactId = (int) ($_POST['contact_id'] ?? 0);
        $message = self::validateMessage($_POST['message'] ?? '', true);

        if (
            !isset($_FILES['image'])
            || $_FILES['image']['error'] === UPLOAD_ERR_NO_FILE
        ) {
            responseJson(statusCode: 400, message: 'No image provided');
        }

        try {
            // Kontak diperiksa lebih dulu, baru gambar divalidasi (413 / 415)
            $receiverId = self::requireReceiver($userId, $contactId);

            $type = ImageUpload::validate($_FILES['image']);

            $binary = file_get_contents($_FILES['image']['tmp_name']);

            if ($binary === false) {
                responseJson(statusCode: 500, message: 'Failed to read image');
            }

            // Isi gambar disimpan di database (kolom chats.image_data)
            $messageId = Chat::sendImage(
                $userId,
                $receiverId,
                $message,
                $binary,
                $type['mime']
            );

            self::notifyReceiver($userId, $receiverId, $message, true);

            responseJson(
                data: ['id' => $messageId],
                statusCode: 201,
                message: 'Image sent successfully'
            );

        } catch (\PDOException $e) {
            error_log($e->getMessage());

            responseJson(statusCode: 500, message: 'Failed to send image');
        }
    }

    // GET /api/chat/images/{id}
    // Menampilkan gambar pesan dari database. Hanya pengirim dan penerima
    // pesan tersebut yang boleh melihatnya.
    public static function image(string $id): void
    {
        $userId = self::getLoggedInUserId();

        try {
            $image = Chat::findImage((int) $id);

        } catch (\PDOException $e) {
            error_log($e->getMessage());

            responseJson(statusCode: 500, message: 'Failed to load image');
        }

        if (
            $image === null
            || ((string) $image['user_id'] !== $userId && (string) $image['user_id2'] !== $userId)
        ) {
            responseJson(statusCode: 404, message: 'Image not found');
        }

        header('Content-Type: ' . $image['image_mime']);
        header('Content-Length: ' . strlen($image['image_data']));
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');

        echo $image['image_data'];
        exit;
    }
}
