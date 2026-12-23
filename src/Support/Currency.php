<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Support;

final class Currency
{
    /** Keeps every currency's minor-unit amount inside an integer. */
    private const float LARGEST_AMOUNT = 1e12;

    /** ISO 4217 currencies whose minor unit is not a hundredth. */
    private const array DECIMALS = [
        'BIF' => 0, 'CLP' => 0, 'DJF' => 0, 'GNF' => 0, 'ISK' => 0, 'JPY' => 0, 'KMF' => 0, 'KRW' => 0,
        'PYG' => 0, 'RWF' => 0, 'UGX' => 0, 'UYI' => 0, 'VND' => 0, 'VUV' => 0, 'XAF' => 0, 'XOF' => 0, 'XPF' => 0,
        'BHD' => 3, 'IQD' => 3, 'JOD' => 3, 'KWD' => 3, 'LYD' => 3, 'OMR' => 3, 'TND' => 3,
        'CLF' => 4, 'UYW' => 4,
    ];

    /**
     * @phpstan-assert-if-true float|int|numeric-string $amount
     */
    public static function isRealAmount(mixed $amount): bool
    {
        return is_numeric($amount) && is_finite((float) $amount) && abs((float) $amount) <= self::LARGEST_AMOUNT;
    }

    /**
     * @phpstan-assert-if-true string $code
     */
    public static function isCode(mixed $code): bool
    {
        return is_string($code) && preg_match('/^[A-Z]{3}$/D', $code) === 1;
    }

    /**
     * The amount as a whole number of the currency's minor unit: 129.95 AUD is 12995, 1500 JPY is 1500.
     */
    public static function minorUnits(float $amount, string $currency): int
    {
        return (int) round($amount * 10 ** (self::DECIMALS[strtoupper($currency)] ?? 2));
    }
}
