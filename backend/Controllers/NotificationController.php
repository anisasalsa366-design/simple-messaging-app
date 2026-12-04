<?php

declare(strict_types=1);

namespace Controllers;

use Lib\Notifier;
use Models\DeviceToken;
use function Lib\responseJson;

class NotificationController
{
    private static function requireUserId(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (!isset($_SESSION['user_id'])) {
            responseJson(statusCode: 401, message: 'You are not logged in');
        }

        return (string) $_SESSION['user_id'];
    }

    // Membaca & memvalidasi token FCM dari body JSON
    private static function readToken(): string
    {
        $input = json_decode((string) file_get_contents('php://input'), true);

        if (!is_array($input)) {
            responseJson(statusCode: 400, message: 'Invalid request data');
        }

        $token = $input['token'] ?? '';

        // Token FCM web: huruf, angka, ':', '_', '-' (sekitar 150-200 karakter)
        if (!is_string($token) || !preg_match('/^[A-Za-z0-9:_\-]{20,512}$/', $token)) {
            responseJson(statusCode: 422, message: 'Invalid notification token');
        }

        return $token;
    }

    // POST /api/notifications/token  { token }
    public static function saveToken(): void
    {
        $userId = self::requireUserId();
        $token = self::readToken();

        try {
            DeviceToken::save($userId, $token, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));

            responseJson(statusCode: 200, message: 'Notification token saved');

        } catch (\PDOException $e) {
            error_log($e->getMessage());

            responseJson(statusCode: 500, message: 'Failed to save notification token');
        }
    }

    // DELETE /api/notifications/token  { token }
    public static function deleteToken(): void
    {
        $userId = self::requireUserId();
        $token = self::readToken();

        try {
            // Idempoten: sukses walau token memang sudah tidak ada
            DeviceToken::remove($userId, $token);

            responseJson(statusCode: 200, message: 'Notification token removed');

        } catch (\PDOException $e) {
            error_log($e->getMessage());

            responseJson(statusCode: 500, message: 'Failed to remove notification token');
        }
    }

    // POST /api/notifications/test  -> kirim notifikasi contoh ke semua perangkatku (simulasi)
    public static function test(): void
    {
        $userId = self::requireUserId();

        if (!Notifier::isConfigured()) {
            responseJson(
                statusCode: 503,
                message: 'Push notifications are not configured on the server'
            );
        }

        try {
            $result = Notifier::sendToUser($userId, [
                'title' => 'Serene Messaging',
                'body' => 'Ini notifikasi uji. Notifikasi pesan masuk berfungsi!',
                'sender_id' => 'test',
                'url' => 'chat.html',
            ]);

        } catch (\PDOException $e) {
            error_log($e->getMessage());

            responseJson(statusCode: 500, message: 'Failed to send test notification');
        }

        if ($result['devices'] === 0) {
            responseJson(
                statusCode: 404,
                message: 'No device registered. Enable notifications on this device first.'
            );
        }

        if ($result['sent'] === 0) {
            responseJson(
                data: ['devices' => $result['devices'], 'sent' => 0],
                statusCode: 502,
                message: 'Firebase did not accept the notification'
            );
        }

        responseJson(
            data: ['devices' => $result['devices'], 'sent' => $result['sent']],
            statusCode: 200,
            message: 'Test notification sent'
        );
    }
}
