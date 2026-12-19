<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Events;

use Throwable;
use Wearepixel\Conversions\Conversion;

final readonly class ConversionFailed
{
    public function __construct(
        public Conversion $conversion,
        public string $platform,
        public Throwable $exception,
    ) {}
}
