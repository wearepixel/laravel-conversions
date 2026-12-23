<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Platforms;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Wearepixel\Conversions\Contracts\Platform;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Event;
use Wearepixel\Conversions\Exceptions\PlatformRequestFailed;

abstract class AbstractPlatform implements Platform
{
    /** Config keys that must be filled before this platform can send anything. */
    protected const array REQUIRED = [];

    protected const array SECRETS = ['access_token', 'api_key', 'client_secret', 'refresh_token'];

    /** @var array<string, string> The platform's own name for each standard event. */
    protected const array STANDARD_EVENTS = [];

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, string|int|false|null>  $events  This platform's column of the `events` config.
     */
    public function __construct(
        protected readonly string $name,
        protected readonly array $config,
        protected readonly array $events = [],
    ) {}

    public function isConfigured(): bool
    {
        return array_all(static::REQUIRED, fn (string $key) => filled($this->config[$key] ?? null));
    }

    public function rejects(Conversion $conversion): ?string
    {
        if (($this->events[$conversion->event] ?? null) === false) {
            return "The [{$conversion->event}] event is turned off for this platform.";
        }

        if ($this->eventName($conversion) === null) {
            return "No name or ID is configured for the [{$conversion->event}] event.";
        }

        $maxAgeDays = $this->maxAgeDays($conversion);

        if ($maxAgeDays !== null && $conversion->occurredAt->lt(now()->subDays($maxAgeDays))) {
            return "The conversion happened more than {$maxAgeDays} days ago, which is older than this platform accepts.";
        }

        return null;
    }

    /**
     * How far back the platform accepts a conversion, or null when it sets no limit this package can check.
     */
    protected function maxAgeDays(Conversion $conversion): ?int
    {
        return null;
    }

    /**
     * The config wins, then the platform's own name for a standard event.
     */
    protected function eventName(Conversion $conversion): ?string
    {
        $configured = $this->events[$conversion->event] ?? null;

        if (is_string($configured) || is_int($configured)) {
            return (string) $configured;
        }

        $standard = $conversion->standardEvent();

        return $standard instanceof Event
            ? static::STANDARD_EVENTS[$standard->value] ?? null
            : $this->customEventName($conversion);
    }

    /**
     * What an event outside the standard list is sent as, or null when the platform only takes known events.
     */
    protected function customEventName(Conversion $conversion): ?string
    {
        return null;
    }

    /**
     * The custom data for a platform that takes free-form fields. The caller's own
     * properties win over the mapped items, and ones given for this platform win over all.
     *
     * @param  array<string, mixed>  $items  The conversion's items under this platform's field names.
     * @return array<string, mixed>
     */
    protected function customData(Conversion $conversion, array $items): array
    {
        return self::withoutEmpty([
            ...$items,
            ...$conversion->properties,
            ...self::withoutEmpty([
                'value' => $conversion->value,
                'currency' => $conversion->currency,
                'order_id' => $conversion->orderId,
            ]),
            ...$conversion->propertiesFor($this->name),
        ]);
    }

    protected function http(): PendingRequest
    {
        return Http::timeout(5)->connectTimeout(3)->acceptJson()->asJson();
    }

    protected function ensureSuccessful(Response $response): void
    {
        if (! $response->successful()) {
            throw $this->failure($response);
        }
    }

    protected function failure(Response $response): PlatformRequestFailed
    {
        $secrets = array_filter(
            array_intersect_key($this->config, array_flip(static::SECRETS)),
            fn (mixed $secret) => is_string($secret) && $secret !== '',
        );

        return PlatformRequestFailed::fromResponse($this->name, $response, array_values($secrets));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected static function withoutEmpty(array $values): array
    {
        return array_filter($values, fn (mixed $value) => $value !== null && $value !== '' && $value !== []);
    }
}
