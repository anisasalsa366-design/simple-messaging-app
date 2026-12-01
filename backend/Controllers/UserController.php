<?php

declare(strict_types=1);

namespace Controllers;

use Models\User;
use function Lib\responseJson;

class UserController
{
    /**
     * Registrasi pengguna baru
     */
    public static function register(): void
    {
        // Membaca data JSON dari frontend
        $input = file_get_contents('php://input');

        if ($input === false) {
            responseJson(
                statusCode: 500,
                message: 'Unable to read request body'
            );
        }

        $data = json_decode($input, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            responseJson(
                statusCode: 400,
                message: 'Request body must be a valid JSON object'
            );
        }

        // Mengambil data dari frontend
        $name = $data['name'] ?? null;
        $phone = $data['phone'] ?? null;
        $password = $data['password'] ?? null;
        $profilePicture = $data['profile_picture'] ?? '';

        // Validasi data
        if (
            !is_string($name) || trim($name) === '' ||
            !is_string($phone) || trim($phone) === '' ||
            !is_string($password) || strlen($password) < 6 ||
            !is_string($profilePicture)
        ) {
            responseJson(
                statusCode: 422,
                message: 'Name, phone, password (minimum 6 characters), and profile_picture are required'
            );
        }

        try {
            // Membuat hash password
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            // Menyimpan data pengguna dan hash password
            $id = User::create([
                'name' => trim($name),
                'phone' => trim($phone),
                'profile_picture' => trim($profilePicture),
                'password_hash' => $passwordHash,
            ]);

            responseJson(
                data: ['id' => $id],
                statusCode: 201,
                message: 'User registered successfully'
            );

        } catch (\PDOException $e) {
            // SQLSTATE 23000 = pelanggaran UNIQUE (nomor sudah terdaftar)
            if ($e->getCode() === '23000') {
                responseJson(
                    statusCode: 409,
                    message: 'Phone number is already registered'
                );
            }

            responseJson(
                statusCode: 500,
                message: 'Registration failed. Please try again.'
            );
        }
    }

    /**
     * Login pengguna
     */
    public static function login(): void
    {
        // Membaca data JSON dari frontend
        $input = file_get_contents('php://input');

        if ($input === false) {
            responseJson(
                statusCode: 500,
                message: 'Unable to read request body'
            );
        }

        $data = json_decode($input, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            responseJson(
                statusCode: 400,
                message: 'Request body must be a valid JSON object'
            );
        }

        // Mengambil nomor telepon dan password
        $phone = $data['phone'] ?? null;
        $password = $data['password'] ?? null;

        // Validasi input
        if (
            !is_string($phone) || trim($phone) === '' ||
            !is_string($password) || $password === ''
        ) {
            responseJson(
                statusCode: 422,
                message: 'Phone number and password are required'
            );
        }

        try {
            // Mencari pengguna berdasarkan nomor telepon
            $user = User::findByPhone(trim($phone));

            // Memeriksa password
            if (
                !$user ||
                !password_verify($password, $user['password_hash'])
            ) {
                responseJson(
                    statusCode: 401,
                    message: 'Invalid phone number or password'
                );
            }

            // Mengatur cookie session
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => false,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);

            // Memulai session
            if (session_status() !== PHP_SESSION_ACTIVE) {
                session_start();
            }

            // Mengganti ID session setelah login
            session_regenerate_id(true);

            // Menyimpan identitas pengguna di session server
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user_name'] = $user['name'];

            // Mengirim informasi pengguna tanpa password hash
            responseJson(
                data: [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'phone' => $user['phone'],
                    'profile_picture' => $user['profile_picture']
                ],
                statusCode: 200,
                message: 'Login successful'
            );

        } catch (\PDOException $e) {
            responseJson(
                statusCode: 500,
                message: 'Login failed. Please try again.'
            );
        }
    }
    
    /**
     * Memeriksa session pengguna yang sedang login
     */
    public static function me(): void
    {
        // Memulai session untuk membaca identitas pengguna
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        // Memeriksa apakah pengguna sudah login
        if (!isset($_SESSION['user_id'])) {
            responseJson(
                statusCode: 401,
                message: 'You are not logged in'
            );
        }

        try {
            // Mengambil data pengguna berdasarkan ID session
            $user = User::findById((int) $_SESSION['user_id']);

            if (!$user) {
                $_SESSION = [];
                session_destroy();

                responseJson(
                    statusCode: 401,
                    message: 'User account not found'
                );
            }

            responseJson(
                data: [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'phone' => $user['phone'],
                    'profile_picture' => $user['profile_picture']
                ],
                statusCode: 200,
                message: 'Session is active'
            );

        } catch (\PDOException $e) {
            responseJson(
                statusCode: 500,
                message: 'Unable to verify session'
            );
        }
    }

    public static function logout(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        // Hapus seluruh data session
        $_SESSION = [];

        // Hapus cookie session dari browser
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        // Hancurkan session di server
        session_destroy();

        responseJson(
            data: [],
            statusCode: 200,
            message: 'Logout successful'
        );
    }

    /**
     * Menghapus akun pengguna yang sedang login
     * Body JSON: { "password": "..." } (konfirmasi password)
     */
    public static function deleteAccount(): void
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

        $userId = (int) $_SESSION['user_id'];

        $data = json_decode((string) file_get_contents('php://input'), true);

        if (!is_array($data)) {
            responseJson(
                statusCode: 400,
                message: 'Request body must be a valid JSON object'
            );
        }

        $password = $data['password'] ?? null;

        if (!is_string($password) || $password === '') {
            responseJson(
                statusCode: 422,
                message: 'Password confirmation is required'
            );
        }

        try {
            $hash = User::findPasswordHashById($userId);

            if ($hash === null) {
                responseJson(
                    statusCode: 404,
                    message: 'User account not found'
                );
            }

            if (!password_verify($password, $hash)) {
                responseJson(
                    statusCode: 403,
                    message: 'Incorrect password'
                );
            }

            User::delete($userId);

            // Akhiri session setelah akun dihapus
            $_SESSION = [];
            session_destroy();

            responseJson(
                data: [],
                statusCode: 200,
                message: 'Account deleted successfully'
            );

        } catch (\PDOException $e) {
            responseJson(
                statusCode: 500,
                message: 'Failed to delete account'
            );
        }
    }

}
