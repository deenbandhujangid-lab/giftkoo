<?php

namespace App\Support;

/**
 * Small helpers: clean input, format money and dates.
 */
class Fmt
{
    /**
     * Read a text field from request data. Anything that is not plain text/number becomes ''.
     */
    public static function str(mixed $value, int $maxLength = 5000): string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        return is_string($value) ? mb_substr(trim($value), 0, $maxLength) : '';
    }

    /** Read a whole number id. Returns 0 when it is not a valid id. */
    public static function int(mixed $value): int
    {
        return is_scalar($value) && ctype_digit((string) $value) ? (int) $value : 0;
    }

    public static function validEmail(string $email): bool
    {
        return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function validMobile(string $mobile): bool
    {
        return preg_match('/^\+?[0-9 ]{8,15}$/', $mobile) === 1;
    }

    /** Rupee amount with Indian grouping: 245000 -> ₹2,45,000 */
    public static function money(mixed $amount): string
    {
        $parts = explode('.', number_format(abs((float) $amount), 2, '.', ''));
        $int = $parts[0];
        if (strlen($int) > 3) {
            $int = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($int, 0, -3)) . ',' . substr($int, -3);
        }
        return ((float) $amount < 0 ? '-' : '') . '₹' . $int . ($parts[1] === '00' ? '' : '.' . $parts[1]);
    }

    /** "2026-11-30 10:00:00" -> "30 Nov 2026" */
    public static function date(?string $value): string
    {
        return $value ? date('d M Y', strtotime($value)) : '-';
    }
}
