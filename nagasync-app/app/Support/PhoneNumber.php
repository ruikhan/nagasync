<?php

namespace App\Support;

class PhoneNumber
{
    public const REGEX = '/^(?:(\+?63|0)9\d{9}|\+(?!63)[1-9]\d{6,14})$/';

    /** Strip spaces, hyphens, and parentheses before validation. */
    public static function clean(?string $raw): ?string
    {
        $trimmed = trim((string) $raw);

        return $trimmed === '' ? null : preg_replace('/[\s\-()]/', '', $trimmed);
    }

    /** Normalize "09171234567" / "639171234567" / "+639171234567" to "+639171234567", preserving other E.164 codes. */
    public static function normalize(?string $phone): ?string
    {
        $cleaned = self::clean($phone);
        if ($cleaned === null) {
            return null;
        }

        $digits = ltrim($cleaned, '+');
        if (str_starts_with($digits, '0') || str_starts_with($digits, '63')) {
            return '+63' . substr($digits, str_starts_with($digits, '0') ? 1 : 2);
        }

        return '+' . $digits;
    }
}
