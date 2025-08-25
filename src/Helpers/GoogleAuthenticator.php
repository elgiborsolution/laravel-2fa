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

class TOTP
{
    public static function now(string $secret, int $digits = 6, int $period = 30, string $algo = 'sha1'): string
    {
        $counter = floor(time() / $period);
        return self::at($secret, $counter, $digits, $algo);
    }

    public static function verify(string $secret, string $code, int $digits = 6, int $period = 30, string $algo = 'sha1', int $drift = 30): bool
    {
        $counter = floor(time() / $period);
        $window = max(1, intdiv($drift, $period));
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(self::at($secret, $counter + $i, $digits, $algo), $code)) {
                return true;
            }
        }
        return false;
    }

    public static function at(string $secret, int $counter, int $digits = 6, string $algo = 'sha1'): string
    {
        $key = Base32::decode($secret);
        $binCounter = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac($algo, $binCounter, $key, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $truncated = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;
        $code = $truncated % (10 ** $digits);
        return str_pad((string)$code, $digits, '0', STR_PAD_LEFT);
    }

    public static function otpauthUri(string $secret, string $label, string $issuer, int $digits = 6, int $period = 30): string
    {
        $label = rawurlencode($label);
        $issuer = rawurlencode($issuer);
        return "otpauth://totp/{$issuer}:{$label}?secret={$secret}&issuer={$issuer}&period={$period}&digits={$digits}";
    }
}
