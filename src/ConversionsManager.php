<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        $defined = array_map(strval(...), array_keys((array) $this->config->get('conversions.platforms', [])));
        $blanket = $this->reasonNothingIsSent($conversion);
        $platforms = [];
        $skipped = [];
        $warnings = [];
        $anyConfigured = false;

        foreach (array_diff($except, $defined) as $name) {
            $warnings[] = "except() was given [{$name}], which is not defined in config/conversions.php, so it left nothing out.";
        }

        foreach (array_diff(array_map(strval(...), array_keys($conversion->platformProperties)), $defined) as $name) {
            $warnings[] = "properties() was given fields for [{$name}], which is not defined in config/conversions.php, so they went nowhere.";
        }

        foreach (array_values(array_diff($only ?? $defined, $except)) as $name) {
            if ($blanket !== null) {
                $skipped[$name] = $blanket;

                continue;
            }

            try {
                $platform = $this->platform($name);
                $configured = $platform->isConfigured();
                $reason = $this->reasonSkipped($platform, $conversion, $attributedOnly);
            } catch (PlatformNotFound $exception) {
                $skipped[$name] = $warnings[] = $exception->getMessage();

                continue;
            } catch (Throwable $exception) {
                $this->reportSafely($exception);
                // The message is left out, as a custom driver's could hold its credentials.
                $skipped[$name] = $warnings[] = "The [{$name}] platform failed with ".$exception::class.'.';

                continue;
            }

            $anyConfigured = $anyConfigured || $configured;

            if ($only !== null && ! $configured) {
                $warnings[] = "only() was given [{$name}], which has no credentials configured.";
            }

            if ($reason === null) {
                $platforms[] = $name;
            } else {
                $skipped[$name] = $reason;
            }
        }

        if ($only === null && $except === [] && $warnings === [] && ! $anyConfigured) {
            $warnings[] = 'No platform has credentials configured. Set CONVERSIONS_ENABLED=false if that is on purpose.';
        }

        return new Plan($conversion, $platforms, $skipped, $blanket === null ? $warnings : []);
    }

    public function dispatch(Plan $plan): Plan
    {
        foreach ($plan->warnings as $warning) {
            rescue(fn () => Log::warning("Conversion not sent as asked: {$warning}", ['event' => $plan->conversion->event, 'id' => $plan->conversion->id]), report: false);
        }

        foreach ($plan->skipped as $platform => $reason) {
            $this->attempt(fn () => $this->events->dispatch(new ConversionSkipped($plan->conversion, $platform, $reason)));
        }

        foreach ($plan->platforms as $platform) {
            if (! $this->config->get('conversions.queue.enabled', true)) {
                $this->sendSafely($plan->conversion, $platform, $this->deliver(...));

                continue;
            }

            $queue = fn () => $this->sendSafely($plan->conversion, $platform, $this->queue(...));

            // Left to Laravel, a queue that is down would throw when the caller's transaction commits, out of reach of sendSafely().
            $this->queuesAfterCommit() ? $this->attempt(fn () => DB::afterCommit($queue)) : $queue();
        }

        return $plan;
    }

    /**
     * A tracking failure must not become the visitor's error page, and a sync queue connection runs the job right here.
     *
     * @param  Closure(Conversion, string): void  $send
     */
    private function sendSafely(Conversion $conversion, string $platform, Closure $send): void
    {
        try {
            $send($conversion, $platform);
        } catch (Throwable $exception) {
            $this->reportSafely($exception);
            $this->attempt(fn () => $this->failed($conversion, $platform, $exception));
        }
    }

    private function attempt(Closure $callback): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            $this->reportSafely($exception);
        }
    }

    /**
     * Reporting writes to the log, which throws when the log itself cannot be written to.
     */
    private function reportSafely(Throwable $exception): void
    {
        rescue(fn () => report($exception), report: false);
    }

    private function queuesAfterCommit(): bool
    {
        $connection = $this->config->get('conversions.queue.connection') ?? $this->config->get('queue.default');

        return (bool) $this->config->get("queue.connections.{$connection}.after_commit", false);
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
