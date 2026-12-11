<?php

namespace App\Support;

class Isbn
{
    /**
     * Strip separators and normalise an ISBN to digits (a trailing X is kept for ISBN-10).
     */
    public static function normalize(?string $value): string
    {
        return strtoupper(preg_replace('/[^0-9Xx]/', '', (string) $value));
    }

    /**
     * Normalise a scanned barcode / QR payload: trim, drop inner whitespace, uppercase.
     */
    public static function normalizeCode(?string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim((string) $value)));
    }

    public static function isValid10(string $isbn): bool
    {
        if (! preg_match('/^\d{9}[\dX]$/', $isbn)) {
            return false;
        }

        $sum = 0;

        for ($index = 0; $index < 9; $index++) {
            $sum += (10 - $index) * (int) $isbn[$index];
        }

        $sum += $isbn[9] === 'X' ? 10 : (int) $isbn[9];

        return $sum % 11 === 0;
    }

    public static function isValid13(string $isbn): bool
    {
        if (! preg_match('/^\d{13}$/', $isbn)) {
            return false;
        }

        return self::checkDigit13(substr($isbn, 0, 12)) === $isbn[12];
    }

    /**
     * ISBN-13 for any valid ISBN-10 or ISBN-13 input (with or without separators).
     */
    public static function toIsbn13(?string $value): ?string
    {
        $isbn = self::normalize($value);

        if (strlen($isbn) === 13) {
            return self::isValid13($isbn) ? $isbn : null;
        }

        if (strlen($isbn) === 10 && self::isValid10($isbn)) {
            return self::fromIsbn10($isbn);
        }

        return null;
    }

    /**
     * Best-effort ISBN-13 even when the scanned check digit is damaged, so a
     * lookup can still be attempted for a real-world barcode.
     */
    public static function candidate(?string $value): ?string
    {
        $isbn = self::normalize($value);

        if (strlen($isbn) === 13 && preg_match('/^97[89]\d{10}$/', $isbn)) {
            return $isbn;
        }

        if (strlen($isbn) === 10 && preg_match('/^\d{9}[\dX]$/', $isbn)) {
            return self::fromIsbn10($isbn);
        }

        return null;
    }

    public static function checkDigit13(string $core): string
    {
        $sum = 0;

        foreach (str_split($core) as $index => $digit) {
            $sum += (int) $digit * ($index % 2 === 0 ? 1 : 3);
        }

        return (string) ((10 - ($sum % 10)) % 10);
    }

    /**
     * Display form, e.g. 978-602-1234-56-7.
     */
    public static function format13(string $isbn): string
    {
        if (strlen($isbn) !== 13) {
            return $isbn;
        }

        return substr($isbn, 0, 3).'-'.substr($isbn, 3, 3).'-'.substr($isbn, 6, 4).'-'.substr($isbn, 10, 2).'-'.substr($isbn, 12, 1);
    }

    protected static function fromIsbn10(string $isbn): string
    {
        $core = '978'.substr($isbn, 0, 9);

        return $core.self::checkDigit13($core);
    }
}
