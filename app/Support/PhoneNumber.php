<?php

namespace App\Support;

/**
 * Stores Indonesian mobile numbers as +62, so 0812…, 62812… and +62812… are the same number.
 */
final class PhoneNumber
{
    /**
     * Remove separators and turn a local or 62-prefixed mobile number into +62.
     *
     * Anything that is not an Indonesian mobile number is returned without its
     * separators, so validation can reject it.
     */
    public static function normalize(string $value): string
    {
        $number = str_replace([' ', '-', '.', '(', ')'], '', $value);

        return match (true) {
            str_starts_with($number, '08') => '+62'.substr($number, 1),
            str_starts_with($number, '628') => '+'.$number,
            default => $number,
        };
    }

    /**
     * Show a +62 number in local form, grouped as 0812-3456-7890.
     */
    public static function display(string $e164): string
    {
        $local = '0'.substr($e164, 3);

        return implode('-', [substr($local, 0, 4), substr($local, 4, 4), substr($local, 8)]);
    }
}
