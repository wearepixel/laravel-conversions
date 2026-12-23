<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Facades\Conversions;
use Wearepixel\Conversions\Item;

beforeEach(fn () => fakePlatforms());

function payloadFor(string $url): array
{
    return Http::recorded(fn (Request $request) => str_starts_with($request->url(), rtrim($url, '*')))->sole()[0]->data();
}

function withItems(Conversion $conversion): Conversion
{
    return $conversion->items(collect([
        new Item(id: 7, name: 'School shirt', price: 24.95, quantity: 2, category: 'Shirts', brand: 'Midford'),
        new Item(id: 'HAT-1', price: 80.05),
    ]));
}

it('sends the same items to each platform under its own field names', function () {
    Conversions::send(withItems(purchase()));

    expect(payloadFor(META_URL)['data'][0]['custom_data'])->toBe([
        'content_type' => 'product',
        'content_ids' => ['7', 'HAT-1'],
        'contents' => [
            ['id' => '7', 'quantity' => 2, 'item_price' => 24.95],
            ['id' => 'HAT-1', 'quantity' => 1, 'item_price' => 80.05],
        ],
        'value' => 129.95,
        'currency' => 'AUD',
        'order_id' => '1001',
    ])->and(payloadFor(TIKTOK_URL)['data'][0]['properties'])->toBe([
        'content_type' => 'product',
        'contents' => [
            ['content_id' => '7', 'content_name' => 'School shirt', 'content_category' => 'Shirts', 'brand' => 'Midford', 'price' => 24.95, 'quantity' => 2],
            ['content_id' => 'HAT-1', 'price' => 80.05, 'quantity' => 1],
        ],
        'value' => 129.95,
        'currency' => 'AUD',
        'order_id' => '1001',
    ])->and(payloadFor(GOOGLE_URL)['events'][0]['cartData'])->toBe(['items' => [
        ['itemId' => '7', 'quantity' => '2', 'unitPrice' => 24.95],
        ['itemId' => 'HAT-1', 'quantity' => '1', 'unitPrice' => 80.05],
    ]])->and(payloadFor(OPENAI_URL)['events'][0]['data'])->toBe([
        'type' => 'contents',
        'amount' => 12995,
        'currency' => 'AUD',
        'contents' => [
            ['id' => '7', 'name' => 'School shirt', 'content_type' => 'product', 'quantity' => 2, 'amount' => 2495, 'currency' => 'AUD'],
            ['id' => 'HAT-1', 'content_type' => 'product', 'quantity' => 1, 'amount' => 8005, 'currency' => 'AUD'],
        ],
    ]);
});

it('tells Meta the item count at checkout, the only event it takes it on', function () {
    Conversions::only('meta')->send(withItems(Conversion::initiateCheckout()));

    expect(payloadFor(META_URL)['data'][0]['custom_data']['num_items'])->toBe(3);
});

it('keeps items away from OpenAI Ads events that do not accept them', function () {
    Conversions::only('openai')->send(withItems(Conversion::lead()->url('https://shop.test/contact')));

    expect(payloadFor(OPENAI_URL)['events'][0]['data'])->toBe(['type' => 'customer_action']);
});

it('shares a value, currency and order ID given as properties with every platform', function () {
    $conversion = Conversion::purchase()
        ->person(purchase()->person)
        ->clickIds(purchase()->clickIds)
        ->url('https://shop.test/checkout')
        ->properties(['value' => '42.50', 'currency' => 'aud', 'order_id' => 991, 'coupon' => 'TERM1']);

    Conversions::send($conversion);

    expect(payloadFor(META_URL)['data'][0]['custom_data'])->toEqual(['value' => 42.5, 'currency' => 'AUD', 'order_id' => '991', 'coupon' => 'TERM1'])
        ->and(payloadFor(TIKTOK_URL)['data'][0]['properties'])->toEqual(['value' => 42.5, 'currency' => 'AUD', 'order_id' => '991', 'coupon' => 'TERM1'])
        ->and(payloadFor(GOOGLE_URL)['events'][0])->toMatchArray(['conversionValue' => 42.5, 'currency' => 'AUD', 'transactionId' => '991'])
        ->and(payloadFor(LINKEDIN_URL)['conversionValue'])->toBe(['currencyCode' => 'AUD', 'amount' => '42.50'])
        ->and(payloadFor(OPENAI_URL)['events'][0]['data'])->toMatchArray(['amount' => 4250, 'currency' => 'AUD']);
});

it('takes the last value given, whether by value() or as a property', function () {
    $conversion = Conversion::purchase()->value(10, 'AUD')->properties(['value' => 20])->properties(['value' => 30, 'currency' => 'NZD', 'order_id' => '']);

    expect([$conversion->value, $conversion->currency, $conversion->orderId])->toBe([30.0, 'NZD', null])
        ->and($conversion->value(40)->value)->toBe(40.0);
});

it('takes the strings a decimal cast gives for a value, price and quantity', function () {
    $item = new Item(id: '', price: '24.95', quantity: '2');

    expect(Conversion::purchase()->value('129.95', 'AUD')->value)->toBe(129.95)
        ->and([$item->id, $item->price, $item->quantity])->toBe([null, 24.95, 2])
        ->and(new Item(price: '1e300', quantity: -3))->toEqual(new Item(price: null, quantity: 1));
});

it('sends properties meant for one platform to that platform only, over the shared data', function () {
    Conversions::only('meta', 'tiktok')->send(
        withItems(purchase())
            ->properties(['status' => 'new'])
            ->properties(['content_type' => 'product_group', 'status' => 'returning'], for: 'meta')
    );

    expect(payloadFor(META_URL)['data'][0]['custom_data'])->toMatchArray(['content_type' => 'product_group', 'status' => 'returning', 'value' => 129.95])
        ->and(payloadFor(TIKTOK_URL)['data'][0]['properties'])->toMatchArray(['content_type' => 'product', 'status' => 'new']);
});

it('carries the items through the queue', function () {
    config(['conversions.queue.enabled' => true, 'conversions.queue.connection' => 'sync']);

    Conversions::only('tiktok')->send(withItems(purchase()));

    expect(payloadFor(TIKTOK_URL)['data'][0]['properties']['contents'])->toHaveCount(2);
});
