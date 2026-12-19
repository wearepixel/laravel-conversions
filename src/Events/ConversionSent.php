<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Events;

use Wearepixel\Conversions\Conversion;

final readonly class ConversionSent
{
    public function __construct(
        public Conversion $conversion,
        public string $platform,
    ) {}
}
