<?php

namespace ESolution\Laravel2FA\Helpers;

class Base32
{
    protected static string $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function encode(string $data): string
    {
        $binary = '';
        foreach (str_split($data) as $c) {
            $binary .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $chunks = str_split($binary, 5);
        $out = '';
        foreach ($chunks as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $out .= self::$alphabet[bindec($chunk)];
        }
        while (strlen($out) % 8 !== 0) $out .= '=';
        return $out;
    }

    public static function decode(string $b32): string
    {
        $b32 = rtrim(strtoupper($b32), '=');
        $binary = '';
        for ($i=0; $i<strlen($b32); $i++) {
            $pos = strpos(self::$alphabet, $b32[$i]);
            if ($pos === false) continue;
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $bytes = str_split($binary, 8);
        $out = '';
        foreach ($bytes as $byte) {
            if (strlen($byte) < 8) continue;
            $out .= chr(bindec($byte));
        }
        return $out;
    }

    public static function randomSecret(int $length = 20): string
    {
        return self::encode(random_bytes($length));
    }
}
