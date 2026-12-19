<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Support;

final class Hasher
{
    public static function sha256(string $value): string
    {
        return hash('sha256', $value);
    }

    public static function email(string $email): string
    {
        return self::sha256(strtolower(trim($email)));
    }

    public static function text(string $value): string
    {
        return self::sha256(mb_strtolower(trim($value)));
    }

    /**
     * Meta's format for city, state and postcode: lower case with spaces and punctuation removed.
     */
    public static function compact(string $value): string
    {
        return self::sha256((string) preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($value)));
    }

    public static function phoneDigits(string $phone): string
    {
        return self::sha256(self::digits($phone));
    }

    public static function phoneE164(string $phone): string
    {
        return self::sha256('+'.self::digits($phone));
    }

    private static function digits(string $phone): string
    {
        return (string) preg_replace('/\D/', '', $phone);
    }
}
