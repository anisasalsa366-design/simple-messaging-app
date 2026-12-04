<?php

declare(strict_types=1);

namespace Lib;

class ImageUpload
{
    private const MAX_SIZE = 5 * 1024 * 1024; // 5 MB

    private const ALLOWED_TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];

    // Memvalidasi file gambar (tanpa menyimpannya).
    // Mengembalikan ['ext' => 'png', 'mime' => 'image/png'].
    // Jika tidak valid, langsung mengirim response error (413 / 415 / 400).
    public static function validate(array $file): array
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            responseJson(statusCode: 413, message: 'Image maximum size is 5 MB');
        }

        if ($error !== UPLOAD_ERR_OK) {
            responseJson(statusCode: 400, message: 'Image upload failed');
        }

        if (($file['size'] ?? 0) > self::MAX_SIZE) {
            responseJson(statusCode: 413, message: 'Image maximum size is 5 MB');
        }

        // Isi file diperiksa langsung (bukan ekstensi atau Content-Type kiriman klien)
        $info = @getimagesize($file['tmp_name']);

        if ($info === false || !isset(self::ALLOWED_TYPES[$info[2]])) {
            responseJson(
                statusCode: 415,
                message: 'Only image files (JPG, PNG, GIF, WEBP) are allowed'
            );
        }

        return [
            'ext' => self::ALLOWED_TYPES[$info[2]],
            'mime' => $info['mime']
        ];
    }

    // Validasi + simpan sebagai file di backend/storage/<subdir>/ (dipakai foto profil).
    // Mengembalikan path relatif, mis. "profiles/ab12....jpg".
    public static function store(array $file, string $subdir): string
    {
        $type = self::validate($file);

        $directory = dirname(__DIR__) . '/storage/' . $subdir . '/';

        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            responseJson(statusCode: 500, message: 'Failed to save image');
        }

        $fileName = bin2hex(random_bytes(16)) . '.' . $type['ext'];

        if (!move_uploaded_file($file['tmp_name'], $directory . $fileName)) {
            responseJson(statusCode: 500, message: 'Failed to save image');
        }

        return $subdir . '/' . $fileName;
    }

    // Menghapus file yang sudah tersimpan (dipakai saat query database gagal)
    public static function delete(string $relativePath): void
    {
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return;
        }

        $path = dirname(__DIR__) . '/storage/' . $relativePath;

        if (is_file($path)) {
            @unlink($path);
        }
    }
}
