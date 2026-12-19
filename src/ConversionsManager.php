<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Throwable;
use Wearepixel\Conversions\Contracts\Platform;
use Wearepixel\Conversions\Events\ConversionFailed;
use Wearepixel\Conversions\Events\ConversionSent;
use Wearepixel\Conversions\Events\ConversionSkipped;
use Wearepixel\Conversions\Exceptions\PlatformNotFound;
use Wearepixel\Conversions\Jobs\SendConversion;
use Wearepixel\Conversions\Platforms\GoogleAds;
use Wearepixel\Conversions\Platforms\LinkedIn;
use Wearepixel\Conversions\Platforms\Meta;
use Wearepixel\Conversions\Platforms\OpenAiAds;
use Wearepixel\Conversions\Platforms\TikTok;

class ConversionsManager
{
    private const array DRIVERS = [
        'meta' => Meta::class,
        'tiktok' => TikTok::class,
        'google' => GoogleAds::class,
        'linkedin' => LinkedIn::class,
        'openai' => OpenAiAds::class,
    ];

    /** @var array<string, Platform> */
    private array $platforms = [];

    /** @var array<string, Closure(string, array<string, mixed>, array<string, mixed>): Platform> */
    private array $customDrivers = [];

    public function __construct(
        protected readonly Repository $config,
        protected readonly Dispatcher $events,
    ) {}

    public function send(Conversion $conversion): Plan
    {
        return $this->pending()->send($conversion);
    }

    public function plan(Conversion $conversion): Plan
    {
        return $this->pending()->plan($conversion);
    }

    public function only(string ...$platforms): PendingSend
    {
        return $this->pending()->only(...$platforms);
    }

    public function except(string ...$platforms): PendingSend
    {
        return $this->pending()->except(...$platforms);
    }

    public function attributed(): PendingSend
    {
        return $this->pending()->attributed();
    }

    public function platform(string $name): Platform
    {
        return $this->platforms[$name] ??= $this->resolve($name);
    }

    /**
     * @param  Closure(string, array<string, mixed>, array<string, mixed>): Platform  $factory  Given the platform's name, its config and its column of the `events` config.
     */
    public function extend(string $driver, Closure $factory): static
    {
        $this->customDrivers[$driver] = $factory;
        $this->platforms = [];

        return $this;
    }

    /**
     * @param  ?list<string>  $only
     * @param  list<string>  $except
     */
    public function planFor(Conversion $conversion, ?array $only = null, array $except = [], bool $attributedOnly = false): Plan
    {
        $names = array_keys((array) $this->config->get('conversions.platforms', []));

        foreach ([...($only ?? []), ...$except] as $name) {
            if (! in_array($name, $names, true)) {
                throw PlatformNotFound::named($name);
            }
        }

        $names = array_values(array_diff($only ?? $names, $except));
        $blanket = $this->reasonNothingIsSent($conversion);
        $platforms = [];
        $skipped = [];

        foreach ($names as $name) {
            $reason = $blanket ?? $this->reasonSkipped($this->platform($name), $conversion, $attributedOnly);

            if ($reason === null) {
                $platforms[] = $name;
            } else {
                $skipped[$name] = $reason;
            }
        }

        return new Plan($conversion, $platforms, $skipped);
    }

    public function dispatch(Plan $plan): Plan
    {
        foreach ($plan->skipped as $platform => $reason) {
            $this->events->dispatch(new ConversionSkipped($plan->conversion, $platform, $reason));
        }

        foreach ($plan->platforms as $platform) {
            // A tracking failure must not become the visitor's error page, and a sync queue connection runs the job right here.
            try {
                $this->config->get('conversions.queue.enabled', true)
                    ? $this->queue($plan->conversion, $platform)
                    : $this->deliver($plan->conversion, $platform);
            } catch (Throwable $exception) {
                $this->failed($plan->conversion, $platform, $exception);
                report($exception);
            }
        }

        return $plan;
    }

    private function queue(Conversion $conversion, string $platform): void
    {
        SendConversion::dispatch($conversion, $platform)
            ->onConnection($this->config->get('conversions.queue.connection'))
            ->onQueue($this->config->get('conversions.queue.name'));
    }

    public function deliver(Conversion $conversion, string $platform): void
    {
        $this->platform($platform)->send($conversion);

        $this->events->dispatch(new ConversionSent($conversion, $platform));
    }

    public function failed(Conversion $conversion, string $platform, Throwable $exception): void
    {
        $this->events->dispatch(new ConversionFailed($conversion, $platform, $exception));
    }

    private function pending(): PendingSend
    {
        return new PendingSend($this);
    }

    private function reasonNothingIsSent(Conversion $conversion): ?string
    {
        if (! $this->config->get('conversions.enabled', true)) {
            return 'Conversions are disabled.';
        }

        if ($this->config->get('conversions.ignore_bots', true) && $conversion->person->isBot()) {
            return 'The user agent is a bot.';
        }

        return null;
    }

    private function reasonSkipped(Platform $platform, Conversion $conversion, bool $attributedOnly): ?string
    {
        if (! $platform->isConfigured()) {
            return 'The platform has no credentials configured.';
        }

        if ($attributedOnly && ! $platform->attributes($conversion->clickIds)) {
            return 'The conversion has no click ID from this platform.';
        }

        return $platform->rejects($conversion);
    }

    private function resolve(string $name): Platform
    {
        $config = $this->config->get("conversions.platforms.{$name}");

        if (! is_array($config)) {
            throw PlatformNotFound::named($name);
        }

        $driver = $config['driver'] ?? $name;

        $events = array_map(
            fn (mixed $platforms) => is_array($platforms) ? ($platforms[$name] ?? null) : null,
            (array) $this->config->get('conversions.events', []),
        );

        if (isset($this->customDrivers[$driver])) {
            return ($this->customDrivers[$driver])($name, $config, $events);
        }

        if (! isset(self::DRIVERS[$driver])) {
            throw PlatformNotFound::driver($name, is_string($driver) ? $driver : null);
        }

        return new (self::DRIVERS[$driver])($name, $config, $events);
    }
}
