<?php

declare(strict_types=1);

namespace App\Support;

/**
 * One stored form for a phone number, so «050 123 45 67», «+994 50 123-45-67» and
 * «994501234567» are the same account (pre-launch QA 16.12.2026: they registered twice and
 * logged into different accounts). Azerbaijani numbers become +994XXXXXXXXX; anything else
 * keeps its digits behind a «+».
 */
final class Phone
{
    public static function normalize(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '994') && strlen($digits) === 12) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '+994'.substr($digits, 1);
        }
        if (strlen($digits) === 9) {
            return '+994'.$digits;
        }

        return '+'.$digits;
    }

    /** A plausible number: 10–15 digits once normalised. */
    public static function isValid(?string $phone): bool
    {
        $normalized = self::normalize($phone);

        return $normalized !== null && (bool) preg_match('/^\+\d{10,15}$/', $normalized);
    }
}
