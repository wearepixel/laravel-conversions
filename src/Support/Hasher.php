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

    /**
     * Google matches Gmail addresses with the dots and any +suffix removed from the mailbox name.
     *
     * @see https://developers.google.com/data-manager/api/devguides/concepts/formatting
     */
    public static function googleEmail(string $email): string
    {
        $email = (string) preg_replace('/\s+/', '', strtolower($email));
        [$mailbox, $domain] = [...explode('@', $email, 2), ''];

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $mailbox = str_replace('.', '', explode('+', $mailbox, 2)[0]);
        }

        return self::sha256($mailbox.'@'.$domain);
    }

    /**
     * Lower case with spaces and punctuation removed, which is how Meta and OpenAI Ads both want a name.
     */
    public static function name(string $value): string
    {
        return self::sha256((string) preg_replace('/[\s\p{P}\p{S}]/u', '', mb_strtolower($value)));
    }

    /**
     * Meta's format for city, state and country: lower case with spaces and punctuation removed.
     */
    public static function compact(string $value): string
    {
        return self::sha256((string) preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($value)));
    }

    /**
     * Meta takes the first five digits of a US ZIP+4 and any other postcode whole.
     */
    public static function postcode(string $postcode): string
    {
        return preg_match('/^\s*(\d{5})-\d{4}\s*$/D', $postcode, $zip) === 1
            ? self::sha256($zip[1])
            : self::compact($postcode);
    }

    public static function phoneDigits(string $phone): string
    {
        return self::sha256(self::internationalDigits($phone));
    }

    public static function phoneE164(string $phone): string
    {
        return self::sha256('+'.self::internationalDigits($phone));
    }

    /**
     * The number with its country code and no plus sign. A number written the
     * local way, such as 0412 345 678, only gains its country code when
     * `phone_country_code` is configured.
     */
    public static function internationalDigits(string $phone): string
    {
        // Drops an extension (ext 5, x12) and the bracketed trunk zero of +61 (0)412 345 678.
        $phone = (string) preg_replace(['/\s*(?:ext\.?|x|#)\s*\d+\s*$/i', '/\(0\)/'], '', $phone);
        $digits = (string) preg_replace('/\D/', '', $phone);

        if (str_starts_with(trim($phone), '+')) {
            return ltrim($digits, '0');
        }

        // 00 and 0011 are the international dialling prefixes for most of the world and for Australia.
        if (preg_match('/^00(?:11)?([1-9]\d+)$/', $digits, $international) === 1) {
            return $international[1];
        }

        $countryCode = (string) preg_replace('/\D/', '', (string) config('conversions.phone_country_code'));
        $local = ltrim($digits, '0');

        if ($countryCode === '' || ($local === $digits && str_starts_with($digits, $countryCode))) {
            return $local;
        }

        return $countryCode.$local;
    }
}
