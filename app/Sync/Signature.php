<?php

namespace App\Sync;

class Signature
{
    public static function make(string $secret, string $time, string $payload): string
    {
        return hash_hmac('sha256', $time . "\n" . $payload, $secret);
    }

    public static function valid(string $secret, ?string $time, ?string $sig, string $payload): bool
    {
        if ($secret === '' || !$time || !$sig || !ctype_digit($time) || abs(time() - (int) $time) > 300) {
            return false;
        }
        return hash_equals(self::make($secret, $time, $payload), $sig);
    }
}
