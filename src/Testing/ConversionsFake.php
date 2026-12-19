<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Testing;

use Closure;
use PHPUnit\Framework\Assert;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\ConversionsManager;
use Wearepixel\Conversions\Event;
use Wearepixel\Conversions\Plan;

/**
 * Works out where each conversion would go, as the real manager does, but sends nothing.
 */
final class ConversionsFake extends ConversionsManager
{
    /** @var list<Plan> */
    private array $plans = [];

    public function dispatch(Plan $plan): Plan
    {
        return $this->plans[] = $plan;
    }

    /**
     * @param  ?Closure(Conversion, Plan): bool  $callback
     */
    public function assertSent(Event|string $event, ?Closure $callback = null): void
    {
        Assert::assertNotEmpty(
            $this->sent($event, $callback),
            "The expected [{$this->name($event)}] conversion was not sent.",
        );
    }

    public function assertSentTo(string $platform, Event|string $event): void
    {
        Assert::assertNotEmpty(
            $this->sent($event, fn (Conversion $conversion, Plan $plan) => $plan->sendsTo($platform)),
            "The expected [{$this->name($event)}] conversion was not sent to [{$platform}].",
        );
    }

    public function assertNotSentTo(string $platform, Event|string $event): void
    {
        Assert::assertEmpty(
            $this->sent($event, fn (Conversion $conversion, Plan $plan) => $plan->sendsTo($platform)),
            "An unexpected [{$this->name($event)}] conversion was sent to [{$platform}].",
        );
    }

    public function assertNotSent(Event|string $event): void
    {
        Assert::assertEmpty($this->sent($event), "An unexpected [{$this->name($event)}] conversion was sent.");
    }

    public function assertNothingSent(): void
    {
        Assert::assertEmpty($this->plans, 'Conversions were sent unexpectedly.');
    }

    public function assertSentCount(int $count): void
    {
        Assert::assertCount($count, $this->plans);
    }

    /**
     * @param  ?Closure(Conversion, Plan): bool  $callback
     * @return list<Plan>
     */
    public function sent(Event|string $event, ?Closure $callback = null): array
    {
        return array_values(array_filter(
            $this->plans,
            fn (Plan $plan) => $plan->conversion->is($event) && ($callback === null || $callback($plan->conversion, $plan)),
        ));
    }

    private function name(Event|string $event): string
    {
        return $event instanceof Event ? $event->value : $event;
    }
}
