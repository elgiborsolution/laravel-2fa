<?php

namespace ESolution\Laravel2FA\Helpers;

class TOTP
{
    public static function now(string $secret, int $digits = 6, int $period = 30, string $algo = 'sha1'): string
    {
        $counter = floor(time() / $period);
        return self::at($secret, $counter, $digits, $algo);
    }

    public static function verify(string $secret, string $code, int $digits = 6, int $period = 30, string $algo = 'sha1', int $drift = 30): bool
    {
        return self::match($secret, $code, $digits, $period, $algo, $drift) !== null;
    }

    /**
     * Time-step counter the code is valid for, or null.
     */
    public static function match(string $secret, string $code, int $digits = 6, int $period = 30, string $algo = 'sha1', int $drift = 30): ?int
    {
        $counter = intdiv(time(), $period);
        $window = max(1, intdiv($drift, $period));
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(self::at($secret, $counter + $i, $digits, $algo), $code)) {
                return $counter + $i;
            }
        }
        return null;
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
