<?php

namespace App\Support;

/**
 * Pakistani CNIC / phone normalisation.
 *
 * Storage format: CNIC as 13 bare digits, phones as E.164 (+92...).
 * Display format: CNIC as XXXXX-XXXXXXX-X, mobiles as 03XX-XXXXXXX.
 */
final class Identifiers
{
    /** Digits with optional dashes/spaces in any position, e.g. 31202-1234567-8 or 31202 1234567 8. */
    public const CNIC_PATTERN = '/^[\d\s-]+$/';

    public static function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    public static function normalizeCnic(string $value): string
    {
        return self::digits($value);
    }

    public static function isValidCnic(?string $value): bool
    {
        return $value !== null && strlen(self::digits($value)) === 13 && preg_match(self::CNIC_PATTERN, trim($value)) === 1;
    }

    public static function formatCnic(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $digits = self::digits($value);

        return strlen($digits) === 13
            ? substr($digits, 0, 5).'-'.substr($digits, 5, 7).'-'.substr($digits, 12)
            : $value;
    }

    /** Converts 0300 1234567 / 92-300-1234567 / +92 300 1234567 / 3001234567 into +923001234567. */
    public static function normalizePhone(string $value): string
    {
        $digits = self::digits($value);

        if (str_starts_with($digits, '0092')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '92') && strlen($digits) >= 11) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '0') && strlen($digits) >= 10) {
            return '+92'.substr($digits, 1);
        }

        if (str_starts_with($digits, '3') && strlen($digits) === 10) {
            return '+92'.$digits;
        }

        return $digits === '' ? '' : '+'.$digits;
    }

    public static function isValidMobile(?string $value): bool
    {
        return $value !== null && preg_match('/^\+923\d{9}$/', self::normalizePhone($value)) === 1;
    }

    /** Landlines (area code + number) or mobiles. */
    public static function isValidPhone(?string $value): bool
    {
        return $value !== null && preg_match('/^\+92\d{9,10}$/', self::normalizePhone($value)) === 1;
    }

    public static function formatPhone(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = self::normalizePhone($value);

        if (preg_match('/^\+92(3\d{2})(\d{7})$/', $normalized, $m)) {
            return '0'.$m[1].'-'.$m[2];
        }

        return str_starts_with($normalized, '+92') ? '0'.substr($normalized, 3) : $value;
    }

    /**
     * Work out which identifier a customer typed on the login form.
     *
     * @return array{type: 'email'|'phone'|'cnic', value: string}|null
     */
    public static function detect(string $input): ?array
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        if (str_contains($input, '@')) {
            return filter_var($input, FILTER_VALIDATE_EMAIL)
                ? ['type' => 'email', 'value' => mb_strtolower($input)]
                : null;
        }

        if (self::isValidCnic($input)) {
            return ['type' => 'cnic', 'value' => self::normalizeCnic($input)];
        }

        if (self::isValidMobile($input)) {
            return ['type' => 'phone', 'value' => self::normalizePhone($input)];
        }

        return null;
    }
}
