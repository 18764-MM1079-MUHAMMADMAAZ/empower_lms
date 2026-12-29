<?php

namespace App\Modules\Certificates\Services;

/** Ten random characters without the ones that look alike (0 and O, 1 and I). Too many to guess. */
class CertificateNumber
{
    private const string LETTERS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public static function make(): string
    {
        $random = '';

        for ($i = 0; $i < 10; $i++) {
            $random .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        return self::format($random);
    }

    /** Reads a number as people type it. Null when it cannot be one. */
    public static function read(string $typed): ?string
    {
        $letters = preg_replace('/^EMP/', '', preg_replace('/[\s-]+/', '', strtoupper($typed)));

        return preg_match('/^['.self::LETTERS.']{10}$/D', $letters) === 1 ? self::format($letters) : null;
    }

    /**
     * What a typed number can stand for. Certificates from Moodle have ten letters and digits of their own.
     *
     * @return list<string>
     */
    public static function candidates(string $typed): array
    {
        return array_values(array_filter([self::read($typed), preg_match('/\A[A-Za-z0-9]{10}\z/', $typed) === 1 ? $typed : null]));
    }

    private static function format(string $letters): string
    {
        return 'EMP-'.substr($letters, 0, 5).'-'.substr($letters, 5);
    }
}
