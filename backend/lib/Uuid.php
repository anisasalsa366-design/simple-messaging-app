<?php

declare(strict_types=1);

namespace Lib;

class Uuid
{
    // UUID versi 7 (RFC 9562): 48 bit waktu (milidetik) + 74 bit acak dari CSPRNG.
    // Tidak bisa ditebak seperti AUTO_INCREMENT, tetapi tetap berurutan menurut waktu
    // sehingga insert ke primary key InnoDB tidak memecah index seperti UUID v4.
    public static function v7(): string
    {
        $milliseconds = (int) floor(microtime(true) * 1000);

        // 48 bit waktu = 6 byte terakhir dari integer 64 bit (big-endian)
        $bytes = substr(pack('J', $milliseconds), 2, 6) . random_bytes(10);

        // Versi 7 pada 4 bit atas byte ke-7, varian RFC 4122 pada 2 bit atas byte ke-9
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x70);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}
