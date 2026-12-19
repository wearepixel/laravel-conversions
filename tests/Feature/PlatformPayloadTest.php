<?php

declare(strict_types=1);

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Http;
use Wearepixel\Conversions\Events\ConversionFailed;
use Wearepixel\Conversions\Events\ConversionSent;
use Wearepixel\Conversions\Facades\Conversions;

beforeEach(fn () => fakePlatforms());

const HASHED_EMAIL = '8c87b489ce35cf2e2f39f80e282cb2e804932a56a213983eeeb428407d43b52d';

it('hashes the email the same way for every platform', function () {
    expect(hash('sha256', 'jane@example.com'))->toBe(HASHED_EMAIL);
});

it('sends Meta a hashed person, the click ID and the order value', function () {
    Conversions::only('meta')->send(purchase());

    Http::assertSent(function (Request $request) {
        $event = $request['data'][0];

        return $request->url() === 'https://graph.facebook.com/v21.0/111/events'
            && $request['access_token'] === 'meta-token'
            && $event['event_name'] === 'Purchase'
            && $event['event_id'] === 'order-1001'
            && $event['action_source'] === 'website'
            && $event['user_data']['em'] === [HASHED_EMAIL]
            && $event['user_data']['ph'] === [hash('sha256', '61412345678')]
            && $event['user_data']['fbc'] === 'fb.1.1700000000000.AbC'
            && $event['user_data']['client_ip_address'] === '203.0.113.9'
            && $event['custom_data'] === ['value' => 129.95, 'currency' => 'AUD', 'order_id' => '1001'];
    });
});

it('never sends a plain email address to any platform', function () {
    Conversions::send(purchase());

    Http::assertNotSent(fn (Request $request) => str_contains(strtolower($request->body()), 'jane@example.com'));
});

it('sends TikTok the event in its own shape', function () {
    Conversions::only('tiktok')->send(purchase());

    Http::assertSent(function (Request $request) {
        $event = $request['data'][0];

        return $request->hasHeader('Access-Token', 'tiktok-token')
            && $request['event_source'] === 'web'
            && $request['event_source_id'] === '222'
            && $event['event'] === 'Purchase'
            && $event['user']['email'] === HASHED_EMAIL
            && $event['user']['phone'] === hash('sha256', '+61412345678')
            && $event['user']['ttclid'] === 'ttclid-123'
            && $event['page']['url'] === 'https://shop.test/checkout/complete'
            && $event['properties']['value'] === 129.95;
    });
});

it('treats a TikTok error code in a successful response as a failure', function () {
    Http::swap(new Factory);
    Http::fake([TIKTOK_URL => Http::response(['code' => 40002, 'message' => 'Invalid pixel'])]);
    EventFacade::fake([ConversionFailed::class, ConversionSent::class]);

    Conversions::only('tiktok')->send(purchase());

    EventFacade::assertDispatched(ConversionFailed::class, fn (ConversionFailed $event) => $event->platform === 'tiktok');
    EventFacade::assertNotDispatched(ConversionSent::class);
});

it('sends Google Ads the click ID against the configured conversion action', function () {
    Conversions::only('google')->send(purchase());

    Http::assertSent(function (Request $request) {
        if ($request->url() !== 'https://datamanager.googleapis.com/v1/events:ingest') {
            return false;
        }

        $destination = $request['destinations'][0];
        $event = $request['events'][0];

        return $request->hasHeader('Authorization', 'Bearer google-access-token')
            && $destination['productDestinationId'] === '9001'
            && $destination['operatingAccount']['accountId'] === '1234567890'
            && $destination['loginAccount']['accountId'] === '1234567890'
            && $event['destinationReferences'] === [$destination['reference']]
            && $event['adIdentifiers'] === ['gclid' => 'gclid-123']
            && $event['transactionId'] === '1001'
            && $event['conversionValue'] === 129.95
            && $event['currency'] === 'AUD'
            && $event['eventSource'] === 'WEB';
    });
});

it('reuses the Google access token between conversions', function () {
    Conversions::only('google')->send(purchase());
    Conversions::only('google')->send(purchase()->id('order-1002')->orderId('1002'));

    expect(Http::recorded(fn (Request $request) => $request->url() === GOOGLE_TOKEN_URL))->toHaveCount(1)
        ->and(Http::recorded(fn (Request $request) => str_contains($request->url(), 'events:ingest')))->toHaveCount(2);
});

it('sends LinkedIn the conversion URN with the member identifiers', function () {
    Conversions::only('linkedin')->send(purchase());

    Http::assertSent(function (Request $request) {
        return $request->url() === 'https://api.linkedin.com/rest/conversionEvents'
            && $request->hasHeader('Authorization', 'Bearer linkedin-token')
            && $request->hasHeader('Linkedin-Version', '202606')
            && $request['conversion'] === 'urn:lla:llaPartnerConversion:8001'
            && $request['eventId'] === 'order-1001'
            && $request['conversionValue'] === ['currencyCode' => 'AUD', 'amount' => '129.95']
            && $request['user']['userIds'] === [
                ['idType' => 'SHA256_EMAIL', 'idValue' => HASHED_EMAIL],
                ['idType' => 'LINKEDIN_FIRST_PARTY_ADS_TRACKING_UUID', 'idValue' => 'li-123'],
                ['idType' => 'PLAINTEXT_IP_ADDRESS', 'idValue' => '203.0.113.9'],
            ];
    });
});

it('sends OpenAI Ads the order in cents with its click reference', function () {
    Conversions::only('openai')->send(purchase());

    Http::assertSent(function (Request $request) {
        $event = $request['events'][0];

        return str_starts_with($request->url(), 'https://bzr.openai.com/v1/events?pid=333')
            && $request->hasHeader('Authorization', 'Bearer openai-key')
            && $event['type'] === 'order_created'
            && $event['oppref'] === 'oppref-123'
            && $event['user']['emails_sha256'] === [HASHED_EMAIL]
            && $event['data'] === ['type' => 'contents', 'amount' => 12995, 'currency' => 'AUD'];
    });
});

it('reports a rejected conversion without throwing into the request', function () {
    Http::swap(new Factory);
    Http::fake([META_URL => Http::response(['error' => ['message' => 'Invalid parameter']], 400)]);
    EventFacade::fake([ConversionFailed::class]);

    Conversions::only('meta')->send(purchase());

    EventFacade::assertDispatched(
        ConversionFailed::class,
        fn (ConversionFailed $event) => $event->platform === 'meta' && str_contains($event->exception->getMessage(), 'HTTP 400'),
    );
});
