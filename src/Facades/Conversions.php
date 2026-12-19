<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Facades;

use Illuminate\Support\Facades\Facade;
use Wearepixel\Conversions\ConversionsManager;
use Wearepixel\Conversions\Testing\ConversionsFake;

/**
 * @method static \Wearepixel\Conversions\Plan send(\Wearepixel\Conversions\Conversion $conversion)
 * @method static \Wearepixel\Conversions\Plan plan(\Wearepixel\Conversions\Conversion $conversion)
 * @method static \Wearepixel\Conversions\PendingSend only(string ...$platforms)
 * @method static \Wearepixel\Conversions\PendingSend except(string ...$platforms)
 * @method static \Wearepixel\Conversions\PendingSend attributed()
 * @method static \Wearepixel\Conversions\Contracts\Platform platform(string $name)
 * @method static \Wearepixel\Conversions\ConversionsManager extend(string $driver, \Closure $factory)
 *
 * @see ConversionsManager
 */
final class Conversions extends Facade
{
    public static function fake(): ConversionsFake
    {
        $fake = new ConversionsFake(self::$app['config'], self::$app['events']);

        self::swap($fake);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return ConversionsManager::class;
    }
}
