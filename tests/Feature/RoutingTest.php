<?php

declare(strict_types=1);

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Http;
use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Contracts\Platform;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Events\ConversionSent;
use Wearepixel\Conversions\Events\ConversionSkipped;
use Wearepixel\Conversions\Exceptions\PlatformNotFound;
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

it('does not send to Google Ads without a Google click ID', function () {
    $conversion = Conversion::purchase()->person(new Person(email: 'jane@example.com'));

    $plan = Conversions::send($conversion);

    expect($plan->reasonSkipped('google'))->toContain('gclid')
        ->and(sentTo(GOOGLE_URL))->toBeFalse()
        ->and(sentTo(GOOGLE_TOKEN_URL))->toBeFalse();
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

    $lead = Conversion::lead()->person(purchase()->person)->clickIds(purchase()->clickIds);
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
        Conversion::make('StartSelling')->person(purchase()->person)->clickIds(purchase()->clickIds)
    );

    expect($plan->platforms)->toBe(['meta', 'tiktok'])
        ->and(sentTo(OPENAI_URL))->toBeFalse();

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

it('rejects a platform name that is not configured', function () {
    Conversions::only('snapchat')->send(purchase());
})->throws(PlatformNotFound::class);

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
