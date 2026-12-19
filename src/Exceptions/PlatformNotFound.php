<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Exceptions;

use InvalidArgumentException;

final class PlatformNotFound extends InvalidArgumentException
{
    public static function named(string $name): self
    {
        return new self("Conversion platform [{$name}] is not defined in config/conversions.php.");
    }

    public static function driver(string $name, ?string $driver): self
    {
        return new self("Conversion platform [{$name}] uses the driver [{$driver}], which is not supported. Register it with Conversions::extend().");
    }
}
