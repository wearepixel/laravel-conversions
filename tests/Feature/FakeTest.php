<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\ExpectationFailedException;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Event;
use Wearepixel\Conversions\Facades\Conversions;

it('records conversions without sending them', function () {
    Http::fake();
    $fake = Conversions::fake();

    Conversions::except('tiktok')->send(purchase());

    $fake->assertSent(Event::Purchase, fn (Conversion $conversion) => $conversion->orderId === '1001');
    $fake->assertSentTo('meta', Event::Purchase);
    $fake->assertNotSentTo('tiktok', Event::Purchase);
    $fake->assertNotSent(Event::Lead);
    $fake->assertSentCount(1);

    Http::assertNothingSent();
});

it('fails the assertion when the conversion was not sent', function () {
    Conversions::fake()->assertSent(Event::Purchase);
})->throws(ExpectationFailedException::class);
