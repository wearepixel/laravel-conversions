<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Wearepixel\Conversions\ConversionsManager;
use Wearepixel\Conversions\Exceptions\PlatformRequestFailed;
use Wearepixel\Conversions\Facades\Conversions;
use Wearepixel\Conversions\Jobs\SendConversion;

beforeEach(fn () => config([
    'conversions.queue.enabled' => true,
    'conversions.queue.connection' => 'redis',
    'conversions.queue.name' => 'tracking',
]));

it('queues one encrypted job per platform', function () {
    Bus::fake();
    Http::fake();

    Conversions::only('meta', 'tiktok')->send(purchase());

    Bus::assertDispatchedTimes(SendConversion::class, 2);
    Bus::assertDispatched(SendConversion::class, fn (SendConversion $job) => $job->platform === 'tiktok'
        && $job->connection === 'redis'
        && $job->queue === 'tracking'
        && $job instanceof ShouldBeEncrypted);

    Http::assertNothingSent();
});

it('survives being serialised onto a queue', function () {
    fakePlatforms();

    $job = unserialize(serialize(new SendConversion(purchase(), 'meta')));
    $job->handle(app(ConversionsManager::class));

    Http::assertSent(fn ($request) => $request['data'][0]['event_id'] === 'order-1001');
});

it('fails without retrying when the platform rejects the payload', function () {
    Http::fake([META_URL => Http::response(['error' => 'bad'], 400)]);

    $job = (new SendConversion(purchase(), 'meta'))->withFakeQueueInteractions();
    $job->handle(app(ConversionsManager::class));

    $job->assertFailed();
});

it('retries when the platform is unavailable', function () {
    Http::fake([META_URL => Http::response(status: 503)]);

    $job = (new SendConversion(purchase(), 'meta'))->withFakeQueueInteractions();

    expect(fn () => $job->handle(app(ConversionsManager::class)))->toThrow(PlatformRequestFailed::class);

    $job->assertNotFailed();
});
