<?php

declare(strict_types=1);

namespace Lib;

class Validator
{
    // Menghapus spasi, tanda hubung, dan tanda kurung dari nomor telepon
    public static function cleanPhone(string $phone): string
    {
        return preg_replace('/[\s\-()]/', '', trim($phone)) ?? '';
    }

    // Mengembalikan pesan error, atau null jika nomor valid.
    // Aturan: tidak boleh ada huruf; hanya angka (boleh diawali +), 8-15 digit.
    public static function phoneError(string $phone): ?string
    {
        $clean = self::cleanPhone($phone);

        if (preg_match('/\p{L}/u', $clean)) {
            return 'Phone number must not contain letters';
        }

        if (!preg_match('/^\+?[0-9]{8,15}$/', $clean)) {
            return 'Phone number must contain 8-15 digits (optionally starting with +)';
        }

        return null;
    }

    // Mengembalikan pesan error, atau null jika nama valid.
    // Aturan: tidak boleh ada angka; hanya huruf, spasi, titik, apostrof, tanda hubung.
    public static function nameError(string $name): ?string
    {
        $name = trim($name);

        if ($name === '') {
            return 'Name is required';
        }

        if (preg_match('/\d/', $name)) {
            return 'Name must not contain numbers';
        }

        if (mb_strlen($name) > 100) {
            return 'Name is too long (maximum 100 characters)';
        }

        if (!preg_match("/^\p{L}[\p{L}\s.'\-]*$/u", $name)) {
            return "Name may only contain letters, spaces, '.', ''' and '-'";
        }

        return null;
    }
}
