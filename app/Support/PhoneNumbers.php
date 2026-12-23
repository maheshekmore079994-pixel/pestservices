<?php

namespace App\Support;

/**
 * Normalises Indian mobile numbers so "+91 98765 43210", "098765-43210" and
 * "9876543210" are stored and matched as the same account identifier.
 */
class PhoneNumbers
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    public static function looksLikePhone(string $value): bool
    {
        return ! str_contains($value, '@') && preg_match('/^[\d\s+()-]{8,20}$/', trim($value)) === 1;
    }
}
