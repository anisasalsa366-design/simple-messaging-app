<?php

declare(strict_types=1);

namespace Lib;

use Models\DeviceToken;

/**
 * Pengirim notifikasi push lewat Firebase Cloud Messaging (FCM HTTP v1).
 *
 * Alur:
 *   1) Baca file service account JSON (rahasia, di backend/secrets/).
 *   2) Tanda tangani JWT (RS256) dengan private key, tukarkan ke access token OAuth2
 *      di Google (access token disimpan di cache file sampai hampir kedaluwarsa).
 *   3) POST pesan ke https://fcm.googleapis.com/v1/projects/{project}/messages:send
 *      untuk setiap token perangkat penerima.
 *
 * Seluruh kegagalan di sini DITELAN (dicatat ke error_log): gagal mengirim notifikasi
 * tidak boleh menggagalkan pengiriman pesan chat. Jika service account belum ada,
 * notifikasi otomatis nonaktif dan aplikasi berjalan seperti biasa.
 */
class Notifier
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    // Lokasi service account: dapat diubah lewat FCM_SERVICE_ACCOUNT di .env
    private static function serviceAccountPath(): string
    {
        $path = getenv('FCM_SERVICE_ACCOUNT');

        return ($path !== false && $path !== '')
            ? $path
            : dirname(__DIR__) . '/secrets/firebase-service-account.json';
    }

    private static function loadServiceAccount(): ?array
    {
        $path = self::serviceAccountPath();

        if (!is_file($path)) {
            return null;
        }

        $account = json_decode((string) file_get_contents($path), true);

        if (
            !is_array($account)
            || empty($account['client_email'])
            || empty($account['private_key'])
            || empty($account['project_id'])
        ) {
            error_log('Notifier: service account JSON tidak valid');
            return null;
        }

        $account['token_uri'] = $account['token_uri'] ?? 'https://oauth2.googleapis.com/token';

        return $account;
    }

    public static function isConfigured(): bool
    {
        return self::loadServiceAccount() !== null;
    }

    private static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    // Mengirim request HTTP; mengembalikan [status, body]
    private static function http(string $url, array $headers, string $body): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
        ]);

        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($response === false) {
            throw new \RuntimeException('HTTP error: ' . $error);
        }

        return [$status, (string) $response];
    }

    // Access token OAuth2 (di-cache supaya tidak meminta token baru setiap pesan)
    private static function accessToken(array $account): string
    {
        $cacheFile = dirname(__DIR__) . '/storage/fcm-token-' . md5($account['client_email']) . '.json';

        if (is_file($cacheFile)) {
            $cached = json_decode((string) file_get_contents($cacheFile), true);

            if (is_array($cached) && ($cached['expires_at'] ?? 0) > time() + 60) {
                return (string) $cached['access_token'];
            }
        }

        $now = time();
        $header = self::base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = self::base64Url((string) json_encode([
            'iss' => $account['client_email'],
            'scope' => self::SCOPE,
            'aud' => $account['token_uri'],
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signature = '';
        $signed = openssl_sign("$header.$claims", $signature, $account['private_key'], OPENSSL_ALGO_SHA256);

        if (!$signed) {
            throw new \RuntimeException('Gagal menandatangani JWT (private key tidak valid)');
        }

        $assertion = "$header.$claims." . self::base64Url($signature);

        [$status, $body] = self::http(
            $account['token_uri'],
            ['Content-Type: application/x-www-form-urlencoded'],
            http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ])
        );

        $token = json_decode($body, true);

        if ($status !== 200 || empty($token['access_token'])) {
            throw new \RuntimeException("Gagal mendapat access token (HTTP $status)");
        }

        @file_put_contents($cacheFile, json_encode([
            'access_token' => $token['access_token'],
            'expires_at' => $now + (int) ($token['expires_in'] ?? 3600),
        ]), LOCK_EX);
        @chmod($cacheFile, 0600);

        return (string) $token['access_token'];
    }

    // Mengirim ke satu token. Mengembalikan 'ok', 'invalid' (token harus dihapus) atau 'error'.
    private static function pushToToken(array $account, string $accessToken, string $token, array $data): string
    {
        $base = getenv('FCM_API_BASE') ?: 'https://fcm.googleapis.com';
        $url = rtrim($base, '/') . '/v1/projects/' . rawurlencode($account['project_id']) . '/messages:send';

        $payload = [
            'message' => [
                'token' => $token,
                // "data-only": service worker yang menampilkan notifikasinya (lihat frontend/sw.js)
                'data' => array_map('strval', $data),
                'webpush' => ['headers' => ['Urgency' => 'high', 'TTL' => '3600']],
            ],
        ];

        [$status, $body] = self::http(
            $url,
            ['Authorization: Bearer ' . $accessToken, 'Content-Type: application/json'],
            (string) json_encode($payload)
        );

        if ($status === 200) {
            return 'ok';
        }

        $error = json_decode($body, true)['error'] ?? [];
        $code = $error['status'] ?? '';

        // Token kedaluwarsa / bukan token FCM yang valid -> hapus dari database
        if ($status === 404 || $code === 'NOT_FOUND' || $code === 'UNREGISTERED' || $code === 'INVALID_ARGUMENT') {
            return 'invalid';
        }

        error_log("Notifier: FCM menolak pesan (HTTP $status $code)");
        return 'error';
    }

    /**
     * Mengirim satu notifikasi ke semua perangkat milik $userId.
     * Mengembalikan ['configured' => bool, 'devices' => int, 'sent' => int].
     */
    public static function sendToUser(string $userId, array $data): array
    {
        $result = ['configured' => false, 'devices' => 0, 'sent' => 0];

        try {
            $account = self::loadServiceAccount();

            if ($account === null) {
                return $result;
            }

            $result['configured'] = true;

            $tokens = DeviceToken::tokensFor($userId);
            $result['devices'] = count($tokens);

            if ($tokens === []) {
                return $result;
            }

            $accessToken = self::accessToken($account);

            foreach ($tokens as $token) {
                $outcome = self::pushToToken($account, $accessToken, $token, $data);

                if ($outcome === 'ok') {
                    $result['sent']++;
                } elseif ($outcome === 'invalid') {
                    DeviceToken::purge($token);
                }
            }
        } catch (\Throwable $e) {
            error_log('Notifier: ' . $e->getMessage());
        }

        return $result;
    }

    /**
     * Menjadwalkan notifikasi "pesan baru" untuk dikirim SETELAH respons API terkirim ke
     * pengirim (php-fpm: fastcgi_finish_request), sehingga mengirim pesan tidak jadi lambat.
     * Tanpa php-fpm, pengiriman berjalan di akhir request dengan batas waktu pendek.
     */
    public static function queueNewMessage(string $receiverId, string $senderId, string $senderName, string $text, bool $hasImage): void
    {
        register_shutdown_function(static function () use ($receiverId, $senderId, $senderName, $text, $hasImage): void {
            if (!self::isConfigured()) {
                return;
            }

            ignore_user_abort(true);

            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }

            $preview = $hasImage
                ? "\u{1F4F7} " . ($text !== '' ? $text : 'Photo')
                : $text;

            self::sendToUser($receiverId, [
                'title' => $senderName,
                'body' => mb_substr($preview, 0, 120),
                'sender_id' => $senderId,
                'url' => 'chat.html',
            ]);
        });
    }
}
