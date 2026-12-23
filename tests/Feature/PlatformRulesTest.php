<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Facades\Conversions;
use Wearepixel\Conversions\Person;
use Wearepixel\Conversions\Source;

beforeEach(fn () => fakePlatforms());

/**
 * @return array<string, mixed>
 */
function bodySentTo(string $url): array
{
    $recorded = Http::recorded(fn (Request $request) => str_starts_with($request->url(), rtrim($url, '*')));

    expect($recorded)->not->toBeEmpty();

    return $recorded->first()[0]->data();
}

it('hashes a local phone number with the configured country code', function () {
    config(['conversions.phone_country_code' => '61']);

    Conversions::only('meta', 'tiktok', 'openai')->send(purchase()->person(new Person(phone: '0412 345 678')));

    expect(bodySentTo(META_URL)['data'][0]['user_data']['ph'])->toBe([hash('sha256', '61412345678')])
        ->and(bodySentTo(TIKTOK_URL)['data'][0]['user']['phone'])->toBe(hash('sha256', '+61412345678'))
        ->and(bodySentTo(OPENAI_URL)['events'][0]['user']['phone_numbers_sha256'])->toBe([hash('sha256', '61412345678')]);
});

it('leaves a phone number that already has its country code alone', function (string $phone) {
    config(['conversions.phone_country_code' => '61']);

    Conversions::only('meta')->send(purchase()->person(new Person(phone: $phone)));

    expect(bodySentTo(META_URL)['data'][0]['user_data']['ph'])->toBe([hash('sha256', '14155552671')]);
})->with(['+1 (415) 555-2671', '0011 1 415 555 2671', '001 415 555 2671']);

it('hashes names and US postcodes the way Meta asks for them', function () {
    Conversions::only('meta')->send(purchase()->person(new Person(
        firstName: ' Mary-Jane ',
        lastName: "O'Connor",
        postcode: '94107-1234',
        country: 'US',
    )));

    $user = bodySentTo(META_URL)['data'][0]['user_data'];

    expect($user['fn'])->toBe([hash('sha256', 'maryjane')])
        ->and($user['ln'])->toBe([hash('sha256', 'oconnor')])
        ->and($user['zp'])->toBe([hash('sha256', '94107')])
        ->and($user['country'])->toBe([hash('sha256', 'us')]);
});

it('does not send Meta or OpenAI Ads a conversion older than they accept', function () {
    $plan = Conversions::plan(purchase()->at(now()->subDays(8)));

    expect($plan->reasonSkipped('meta'))->toContain('7 days')
        ->and($plan->reasonSkipped('openai'))->toContain('7 days')
        ->and($plan->sendsTo('linkedin'))->toBeTrue()
        ->and($plan->sendsTo('google'))->toBeTrue();
});

it('gives Meta longer for a conversion that happened in store', function () {
    $plan = Conversions::plan(purchase()->source(Source::InStore)->at(now()->subDays(30)));

    expect($plan->sendsTo('meta'))->toBeTrue();
});

it('does not send LinkedIn a conversion older than 90 days', function () {
    expect(Conversions::plan(purchase()->at(now()->subDays(91)))->reasonSkipped('linkedin'))->toContain('90 days');
});

it('keeps the Meta click ID the pixel stored when the link still carries the same fbclid', function () {
    $request = HttpRequest::create('/landing?fbclid=IwAR123', cookies: ['_fbc' => 'fb.1.1700000000000.IwAR123']);

    expect(ClickIds::fromRequest($request)->get('fbc'))->toBe('fb.1.1700000000000.IwAR123');
});

it('replaces the stored Meta click ID when the visitor arrives from a new ad', function () {
    $this->travelTo('2026-01-01 00:00:00');

    $request = HttpRequest::create('/landing?fbclid=IwAR999', cookies: ['_fbc' => 'fb.1.1700000000000.IwAR123']);

    expect(ClickIds::fromRequest($request)->get('fbc'))->toBe('fb.1.'.now()->getTimestampMs().'.IwAR999');
});

it('does not send TikTok an app conversion', function () {
    $plan = Conversions::send(purchase()->source(Source::App));

    expect($plan->reasonSkipped('tiktok'))->toContain('App ID');

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'tiktok'));
});

it('sends Google Ads a conversion that has an email address and no click ID', function () {
    $plan = Conversions::only('google')->send(
        Conversion::purchase()->person(new Person(email: ' Jane.Doe+shop@Gmail.com ', phone: '+61 412 345 678'))
    );

    $body = bodySentTo('https://datamanager.googleapis.com/v1/events:ingest');

    expect($plan->sendsTo('google'))->toBeTrue()
        ->and($body['encoding'])->toBe('HEX')
        ->and($body['events'][0])->not->toHaveKey('adIdentifiers')
        ->and($body['events'][0]['userData']['userIdentifiers'])->toBe([
            ['emailAddress' => hash('sha256', 'janedoe@gmail.com')],
            ['phoneNumber' => hash('sha256', '+61412345678')],
        ]);
});

it('does not send to Google Ads with neither a click ID nor a person to match', function () {
    $plan = Conversions::send(Conversion::purchase()->person(new Person(ipAddress: '203.0.113.9')));

    expect($plan->reasonSkipped('google'))->toContain('gclid');

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'google'));
});

it('sends LinkedIn an IP address only when it is IPv4', function () {
    Conversions::only('linkedin')->send(purchase()->person(new Person(ipAddress: '2001:db8::1')));

    expect(array_column(bodySentTo(LINKEDIN_URL)['user']['userIds'], 'idType'))
        ->toBe(['SHA256_EMAIL', 'LINKEDIN_FIRST_PARTY_ADS_TRACKING_UUID']);
});

it('sends OpenAI Ads the amount in the currency\'s own minor unit', function (string $currency, float $value, int $amount) {
    Conversions::only('openai')->send(purchase()->value($value, $currency));

    expect(bodySentTo(OPENAI_URL)['events'][0]['data'])->toMatchArray(['amount' => $amount, 'currency' => strtoupper($currency)]);
})->with([
    'two decimals' => ['aud', 129.95, 12995],
    'no decimals' => ['JPY', 1500.0, 1500],
    'three decimals' => ['KWD', 12.5, 12500],
]);

it('sends OpenAI Ads each event under its own name and data shape', function (Conversion $conversion, array $expected) {
    Conversions::only('openai')->send($conversion->url('https://shop.test/page'));

    $event = bodySentTo(OPENAI_URL)['events'][0];

    expect([$event['type'], $event['data']['type'], $event['custom_event_name'] ?? null])->toBe($expected);
})->with([
    'a subscription' => [fn () => Conversion::subscribe(), ['subscription_created', 'plan_enrollment', null]],
    'a cart addition' => [fn () => Conversion::addToCart(), ['items_added', 'contents', null]],
    'a registration' => [fn () => Conversion::completeRegistration(), ['registration_completed', 'customer_action', null]],
    'a custom event' => [fn () => Conversion::make('Held_Call'), ['custom', 'custom', 'held_call']],
]);

it('tells OpenAI Ads where a conversion happened', function (Source $source, string $actionSource) {
    Conversions::only('openai')->send(purchase()->source($source));

    expect(bodySentTo(OPENAI_URL)['events'][0]['action_source'])->toBe($actionSource);
})->with([
    [Source::App, 'mobile_app'],
    [Source::PhoneCall, 'phone_call'],
    [Source::InStore, 'physical_store'],
]);

it('does not send OpenAI Ads a website conversion with no page address', function () {
    $plan = Conversions::send(Conversion::purchase()->person(new Person(email: 'jane@example.com')));

    expect($plan->reasonSkipped('openai'))->toContain('page URL');

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'openai'));
});

it('does not send OpenAI Ads a custom event whose name it would refuse', function () {
    expect(Conversions::plan(purchase()->id('x'))->sendsTo('openai'))->toBeTrue()
        ->and(Conversions::plan(Conversion::make('Start Selling!')->url('https://shop.test'))->reasonSkipped('openai'))->toContain('letters');
});

it('sends OpenAI Ads every hashed identifier it accepts', function () {
    Conversions::only('openai')->send(purchase()->person(new Person(
        firstName: 'Mary Jane',
        lastName: "O'Connor",
        city: 'Brisbane',
        state: 'QLD',
        postcode: '4000',
        country: 'au',
        externalId: 42,
    )));

    expect(bodySentTo(OPENAI_URL)['events'][0]['user'])->toMatchArray([
        'first_names_sha256' => [hash('sha256', 'maryjane')],
        'last_names_sha256' => [hash('sha256', 'oconnor')],
        'external_ids_sha256' => [hash('sha256', '42')],
        'phone_numbers_sha256' => [hash('sha256', '61412345678')],
        'cities' => ['Brisbane'],
        'regions' => ['QLD'],
        'postal_codes' => ['4000'],
        'countries' => ['AU'],
    ]);
});

it('does not hash a value that identifies nobody', function () {
    $person = new Person(email: 'not-an-email', phone: '000', firstName: '-', lastName: '...');

    expect([$person->email, $person->phone, $person->firstName, $person->lastName])->toBe([null, null, null, null]);

    $plan = Conversions::plan(Conversion::purchase()->person($person));

    expect($plan->reasonSkipped('google'))->toContain('gclid');
});

it('drops a trunk zero and an extension from a phone number', function (string $phone) {
    config(['conversions.phone_country_code' => '61']);

    Conversions::only('meta')->send(purchase()->person(new Person(phone: $phone)));

    expect(bodySentTo(META_URL)['data'][0]['user_data']['ph'])->toBe([hash('sha256', '61412345678')]);
})->with(['+61 (0)412 345 678', '0412 345 678 ext 5', '0412 345 678 x12']);

it('leaves off and logs an amount or currency that could not be a real one', function (float|string $value, string $currency) {
    Log::spy();

    $conversion = Conversion::purchase()->value($value, $currency);

    expect([$conversion->value, $conversion->currency])->toBe([null, null]);
    Log::shouldHaveReceived('warning')->once();
})->with([
    'not a number' => [NAN, 'AUD'],
    'infinite' => [INF, 'AUD'],
    'words' => ['free', 'AUD'],
    'not a currency code' => [10.0, 'dollars'],
]);

it('normalises the currency code', function () {
    expect(Conversion::purchase()->value(10.0, ' aud ')->currency)->toBe('AUD');
});

it('does not send OpenAI Ads a custom event name that ends in a line break', function () {
    $plan = Conversions::plan(Conversion::make("held_call\n")->url('https://shop.test'));

    expect($plan->sendsTo('openai'))->toBeFalse();
});
