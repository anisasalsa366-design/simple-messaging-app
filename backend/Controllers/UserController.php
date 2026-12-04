<?php

declare(strict_types=1);

namespace Controllers;

use Lib\ImageUpload;
use Lib\Validator;
use Models\User;
use function Lib\responseJson;

class UserController
{
    /**
     * Registrasi pengguna baru
     * Menerima JSON (tanpa foto) atau multipart/form-data (dengan foto profil)
     */
    public static function register(): void
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $isMultipart = stripos($contentType, 'multipart/form-data') === 0;
        $profileFile = null;

        if ($isMultipart) {
            // Body melebihi post_max_size: PHP mengosongkan $_POST dan $_FILES
            if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                responseJson(statusCode: 413, message: 'Request is too large');
            }

            $data = $_POST;

            if (
                isset($_FILES['profile_picture'])
                && $_FILES['profile_picture']['error'] !== UPLOAD_ERR_NO_FILE
            ) {
                $profileFile = $_FILES['profile_picture'];
            }
        } else {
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

            // Foto profil hanya boleh berupa file gambar (multipart), bukan teks/URL
            $picture = $data['profile_picture'] ?? '';

            if (!is_string($picture) || trim($picture) !== '') {
                responseJson(
                    statusCode: 422,
                    message: 'Profile picture must be uploaded as an image file (multipart/form-data)'
                );
            }
        }

        $name = $data['name'] ?? null;
        $phone = $data['phone'] ?? null;
        $password = $data['password'] ?? null;

        if (
            !is_string($name) || trim($name) === '' ||
            !is_string($phone) || trim($phone) === '' ||
            !is_string($password) || $password === ''
        ) {
            responseJson(
                statusCode: 422,
                message: 'Name, phone, and password are required'
            );
        }

        // Validasi formulir: nama tanpa angka, nomor HP tanpa huruf
        $nameError = Validator::nameError($name);
        if ($nameError !== null) {
            responseJson(statusCode: 422, message: $nameError);
        }

        $phoneError = Validator::phoneError($phone);
        if ($phoneError !== null) {
            responseJson(statusCode: 422, message: $phoneError);
        }

        if (strlen($password) < 6) {
            responseJson(
                statusCode: 422,
                message: 'Password must be at least 6 characters'
            );
        }

        // bcrypt hanya memakai 72 byte pertama: password lebih panjang ditolak
        // agar tidak terpotong diam-diam
        if (strlen($password) > 72) {
            responseJson(
                statusCode: 422,
                message: 'Password must be at most 72 characters'
            );
        }

        $picturePath = '';

        // Nomor yang sudah terdaftar ditolak sebelum file disimpan
        try {
            if (User::findByPhone(Validator::cleanPhone($phone)) !== null) {
                responseJson(
                    statusCode: 409,
                    message: 'Phone number is already registered'
                );
            }
        } catch (\PDOException $e) {
            error_log($e->getMessage());
            responseJson(
                statusCode: 500,
                message: 'Registration failed. Please try again.'
            );
        }

        // Validasi (413/415) dan simpan foto profil bila ada
        if ($profileFile !== null) {
            $picturePath = ImageUpload::store($profileFile, 'profiles');
        }

        try {
            $id = User::create([
                'name' => trim($name),
                'phone' => Validator::cleanPhone($phone),
                'profile_picture' => $picturePath,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);

            responseJson(
                data: ['id' => $id, 'profile_picture' => $picturePath],
                statusCode: 201,
                message: 'User registered successfully'
            );

        } catch (\DomainException $e) {
            // Nomor sudah dipakai pendaftaran lain yang selesai lebih dulu
            if ($picturePath !== '') {
                ImageUpload::delete($picturePath);
            }

            responseJson(
                statusCode: 409,
                message: 'Phone number is already registered'
            );
        } catch (\RuntimeException $e) {
            if ($picturePath !== '') {
                ImageUpload::delete($picturePath);
            }

            error_log($e->getMessage());
            responseJson(
                statusCode: 503,
                message: 'Server is busy. Please try again.'
            );
        } catch (\PDOException $e) {
            if ($picturePath !== '') {
                ImageUpload::delete($picturePath);
            }

            // SQLSTATE 23000 = pelanggaran UNIQUE (dua pendaftaran bersamaan)
            if ($e->getCode() === '23000') {
                responseJson(
                    statusCode: 409,
                    message: 'Phone number is already registered'
                );
            }

            error_log($e->getMessage());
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
            $user = User::findByPhone(Validator::cleanPhone($phone));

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
            $_SESSION['user_id'] = (string) $user['id'];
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
            $user = User::findById((string) $_SESSION['user_id']);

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

        $userId = (string) $_SESSION['user_id'];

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
