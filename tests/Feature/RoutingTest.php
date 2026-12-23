<?php

declare(strict_types=1);

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Contracts\Platform;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Events\ConversionFailed;
use Wearepixel\Conversions\Events\ConversionSent;
use Wearepixel\Conversions\Events\ConversionSkipped;
use Wearepixel\Conversions\Facades\Conversions;
use Wearepixel\Conversions\Person;

beforeEach(fn () => fakePlatforms());

function sentTo(string $url): bool
{
    return Http::recorded(fn (Request $request) => str_starts_with($request->url(), rtrim($url, '*')))->isNotEmpty();
}

it('sends a conversion to every platform that can take it', function () {
    EventFacade::fake([ConversionSent::class]);

    $plan = Conversions::send(purchase());

    expect($plan->platforms)->toBe(['meta', 'tiktok', 'google', 'linkedin', 'openai'])
        ->and($plan->skipped)->toBe([]);

    foreach ([META_URL, TIKTOK_URL, GOOGLE_URL, LINKEDIN_URL, OPENAI_URL] as $url) {
        expect(sentTo($url))->toBeTrue();
    }

    EventFacade::assertDispatchedTimes(ConversionSent::class, 5);
});

it('leaves out a platform with no credentials', function () {
    config(['conversions.platforms.tiktok.access_token' => null]);

    $plan = Conversions::send(purchase());

    expect($plan->sendsTo('tiktok'))->toBeFalse()
        ->and($plan->reasonSkipped('tiktok'))->toContain('no credentials')
        ->and(sentTo(TIKTOK_URL))->toBeFalse()
        ->and(sentTo(META_URL))->toBeTrue();
});

it('does not send to LinkedIn when there is nothing to match a member on', function () {
    $plan = Conversions::send(Conversion::purchase()->clickIds(ClickIds::fromArray(['gclid' => 'gclid-123'])));

    expect($plan->reasonSkipped('linkedin'))->toContain('email address')
        ->and(sentTo(LINKEDIN_URL))->toBeFalse();
});

it('only reaches Google Ads and LinkedIn for events that have an ID configured', function () {
    $plan = Conversions::send(purchase()->id('lead-1')->orderId('lead-1'));
    expect($plan->sendsTo('google'))->toBeTrue();

    Http::swap(new Factory);
    fakePlatforms();

    $lead = Conversion::lead()->url('https://shop.test/contact')->person(purchase()->person)->clickIds(purchase()->clickIds);
    $plan = Conversions::send($lead);

    expect($plan->platforms)->toBe(['meta', 'tiktok', 'openai'])
        ->and($plan->reasonSkipped('google'))->toContain('No name or ID')
        ->and(sentTo(GOOGLE_URL))->toBeFalse()
        ->and(sentTo(LINKEDIN_URL))->toBeFalse();
});

it('never sends an event to a platform it is turned off for', function () {
    config(['conversions.events.purchase.meta' => false]);

    $plan = Conversions::send(purchase());

    expect($plan->reasonSkipped('meta'))->toContain('turned off')
        ->and(sentTo(META_URL))->toBeFalse()
        ->and(sentTo(TIKTOK_URL))->toBeTrue();
});

it('sends a custom event only to the platforms that accept custom names', function () {
    $plan = Conversions::send(
        Conversion::make('StartSelling')->url('https://shop.test/sell')->person(purchase()->person)->clickIds(purchase()->clickIds)
    );

    expect($plan->platforms)->toBe(['meta', 'tiktok', 'openai'])
        ->and($plan->reasonSkipped('google'))->toContain('No name or ID')
        ->and($plan->reasonSkipped('linkedin'))->toContain('No name or ID');

    Http::assertSent(fn (Request $request) => $request->url() !== GOOGLE_TOKEN_URL
        && ($request['data'][0]['event_name'] ?? $request['data'][0]['event'] ?? null) === 'StartSelling');
});

it('limits a send to the named platforms', function () {
    $plan = Conversions::only('meta', 'linkedin')->send(purchase());

    expect($plan->platforms)->toBe(['meta', 'linkedin'])
        ->and(sentTo(TIKTOK_URL))->toBeFalse()
        ->and(sentTo(GOOGLE_URL))->toBeFalse()
        ->and(sentTo(OPENAI_URL))->toBeFalse();
});

it('excludes the named platforms from a send', function () {
    $plan = Conversions::except('meta', 'tiktok')->send(purchase());

    expect($plan->platforms)->toBe(['google', 'linkedin', 'openai'])
        ->and(sentTo(META_URL))->toBeFalse()
        ->and(sentTo(TIKTOK_URL))->toBeFalse();
});

it('sends only to the platform whose ad was clicked when asked for attributed platforms', function () {
    $conversion = Conversion::purchase()
        ->person(new Person(email: 'jane@example.com'))
        ->clickIds(ClickIds::fromArray(['ttclid' => 'ttclid-123']));

    $plan = Conversions::attributed()->send($conversion);

    expect($plan->platforms)->toBe(['tiktok'])
        ->and($plan->reasonSkipped('meta'))->toContain('no click ID')
        ->and(sentTo(META_URL))->toBeFalse()
        ->and(sentTo(LINKEDIN_URL))->toBeFalse()
        ->and(sentTo(OPENAI_URL))->toBeFalse();
});

it('plans without sending', function () {
    $plan = Conversions::plan(purchase());

    expect($plan->platforms)->toHaveCount(5);

    Http::assertNothingSent();
});

it('sends nothing for a bot', function () {
    EventFacade::fake([ConversionSkipped::class]);

    $plan = Conversions::send(purchase()->person(new Person(userAgent: 'Googlebot/2.1')));

    expect($plan->isEmpty())->toBeTrue()
        ->and($plan->skipped)->toHaveCount(5);

    Http::assertNothingSent();
    EventFacade::assertDispatchedTimes(ConversionSkipped::class, 5);
});

it('sends nothing when conversions are disabled', function () {
    config(['conversions.enabled' => false]);

    expect(Conversions::send(purchase())->isEmpty())->toBeTrue();

    Http::assertNothingSent();
});

it('logs a platform it was asked for but cannot send to, and still sends to the rest', function (array $config, string $reason) {
    config($config);
    Log::spy();

    $plan = Conversions::only('meta', 'tiktok')->send(purchase());

    expect($plan->platforms)->toBe(['meta'])
        ->and($plan->reasonSkipped('tiktok'))->toContain($reason)
        ->and(sentTo(META_URL))->toBeTrue()
        ->and(sentTo(TIKTOK_URL))->toBeFalse();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'tiktok')
        && $context === ['event' => 'purchase', 'id' => 'order-1001']);
})->with([
    'missing from the config' => [['conversions.platforms' => ['meta' => ['driver' => 'meta', 'pixel_id' => '111', 'access_token' => 'meta-token', 'api_version' => 'v27.0']]], 'not defined'],
    'no credentials' => [['conversions.platforms.tiktok.access_token' => null], 'no credentials'],
    'unknown driver' => [['conversions.platforms.tiktok.driver' => 'tictoc'], 'not supported'],
]);

it('logs when no platform is set up at all', function (array $platforms) {
    config(['conversions.platforms' => $platforms]);
    Log::spy();

    expect(Conversions::send(purchase())->isEmpty())->toBeTrue();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'No platform has credentials'));
})->with([
    'no credentials' => [['meta' => ['driver' => 'meta']]],
    'no platforms' => [[]],
]);

it('logs a platform name in except() that matches nothing', function () {
    Log::spy();

    expect(Conversions::except('metta')->send(purchase())->sendsTo('meta'))->toBeTrue();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'metta'));
});

it('stays quiet about a platform left without credentials on purpose, and when disabled', function () {
    config(['conversions.platforms.tiktok.access_token' => null]);
    Log::spy();

    Conversions::send(purchase());

    config(['conversions.enabled' => false]);
    Conversions::only('tiktok', 'snapchat')->send(purchase());

    Log::shouldNotHaveReceived('warning');
});

it('does not let a failing listener reach the visitor', function () {
    config(['conversions.events.purchase.meta' => false]);
    EventFacade::listen(ConversionSkipped::class, fn () => throw new RuntimeException('listener down'));

    expect(Conversions::send(purchase())->sendsTo('tiktok'))->toBeTrue()
        ->and(sentTo(TIKTOK_URL))->toBeTrue();
});

it('supports a custom driver', function () {
    $received = [];

    config(['conversions.platforms.pinterest' => ['driver' => 'pinterest', 'token' => 'abc']]);

    Conversions::extend('pinterest', function (string $name, array $config) use (&$received) {
        return new class($received) implements Platform
        {
            public function __construct(private array &$received) {}

            public function isConfigured(): bool
            {
                return true;
            }

            public function attributes(ClickIds $clickIds): bool
            {
                return false;
            }

            public function rejects(Conversion $conversion): ?string
            {
                return null;
            }

            public function send(Conversion $conversion): void
            {
                $this->received[] = $conversion->id;
            }
        };
    });

    $plan = Conversions::only('pinterest')->send(purchase());

    expect($plan->platforms)->toBe(['pinterest'])
        ->and($received)->toBe(['order-1001']);
});

it('sends to the other platforms when one cannot be set up', function (array $config, ?Closure $factory = null) {
    config($config);
    Log::spy();

    if ($factory !== null) {
        Conversions::extend('broken', $factory);
    }

    $plan = Conversions::send(purchase());

    expect($plan->platforms)->toContain('meta')
        ->and($plan->warnings)->toHaveCount(1)
        ->and(implode($plan->warnings))->not->toContain('secret-token')
        ->and(sentTo(META_URL))->toBeTrue();
})->with([
    'driver that throws' => [['conversions.platforms.tiktok.driver' => 'broken'], fn () => fn () => throw new RuntimeException('secret-token')],
    'driver that returns nothing' => [['conversions.platforms.tiktok.driver' => 'broken'], fn () => fn () => null],
    'driver that is not a name' => [['conversions.platforms.tiktok.driver' => ['tiktok']]],
    'platform listed without settings' => [['conversions.platforms.0' => 'tiktok']],
]);

it('still sends when the log cannot be written to', function () {
    config([
        'logging.default' => 'broken',
        'logging.channels.broken' => ['driver' => 'single', 'path' => '/dev/null/nope.log'],
        'logging.channels.emergency.path' => '/dev/null/nope.log',
        'conversions.events.purchase.linkedin' => false,
    ]);
    EventFacade::listen(ConversionSkipped::class, fn () => throw new RuntimeException('listener down'));

    Conversions::only('snapchat', 'linkedin', 'meta')->send(purchase()->value(NAN, 'AUD'));

    expect(sentTo(META_URL))->toBeTrue();
});

it('does not fail the transaction it was sent in when the queue is down', function () {
    config([
        'conversions.queue.enabled' => true,
        'conversions.queue.connection' => 'down',
        'queue.connections.down' => ['driver' => 'down', 'after_commit' => true],
    ]);
    Queue::extend('down', fn () => throw new RuntimeException('queue down'));
    $failed = [];
    EventFacade::listen(ConversionFailed::class, function (ConversionFailed $event) use (&$failed) {
        $failed[] = $event->platform;
    });

    $during = DB::transaction(function () use (&$failed) {
        Conversions::only('meta')->send(purchase());

        return $failed;
    });

    expect($during)->toBe([])->and($failed)->toBe(['meta']);
});

it('logs fields meant for a platform that is not in the config', function () {
    Log::spy();

    Conversions::send(purchase()->properties(['status' => 'new'], for: 'metta'));

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'metta'));
});

it('does not call the setup empty when except() left out the only platform', function () {
    config(['conversions.platforms' => ['meta' => config('conversions.platforms.meta')]]);
    Log::spy();

    Conversions::except('meta')->send(purchase());

    Log::shouldNotHaveReceived('warning');
});
