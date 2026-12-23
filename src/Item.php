<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

use Wearepixel\Conversions\Support\Currency;

/**
 * One product in the conversion. Each platform is sent it under its own field names.
 */
final readonly class Item
{
    public ?string $id;

    /** The price of one, in the conversion's currency. */
    public ?float $price;

    public int $quantity;

    public function __construct(
        string|int|null $id = null,
        public ?string $name = null,
        float|int|string|null $price = null,
        int|float|string $quantity = 1,
        public ?string $category = null,
        public ?string $brand = null,
    ) {
        $this->id = $id === null || $id === '' ? null : (string) $id;
        $this->price = Currency::isRealAmount($price) ? (float) $price : null;
        $this->quantity = max(1, (int) $quantity);
    }
}
