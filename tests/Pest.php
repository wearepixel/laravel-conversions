<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Person;

uses(TestCase::class)->in('.');

const META_URL = 'https://graph.facebook.com/*';
const TIKTOK_URL = 'https://business-api.tiktok.com/*';
const GOOGLE_URL = 'https://datamanager.googleapis.com/*';
const GOOGLE_TOKEN_URL = 'https://oauth2.googleapis.com/token';
const LINKEDIN_URL = 'https://api.linkedin.com/*';
const OPENAI_URL = 'https://bzr.openai.com/*';

function fakePlatforms(): void
{
    Http::preventStrayRequests();

    Http::fake([
        META_URL => Http::response(['events_received' => 1]),
        TIKTOK_URL => Http::response(['code' => 0, 'message' => 'OK']),
        GOOGLE_TOKEN_URL => Http::response(['access_token' => 'google-access-token', 'expires_in' => 3600]),
        GOOGLE_URL => Http::response(['requestId' => 'abc']),
        LINKEDIN_URL => Http::response(status: 201),
        OPENAI_URL => Http::response(['ok' => true]),
    ]);
}

/**
 * A purchase every platform can take: an email for matching and a click ID from each.
 */
function purchase(): Conversion
{
    return Conversion::purchase()
        ->id('order-1001')
        ->value(129.95, 'AUD')
        ->orderId('1001')
        ->url('https://shop.test/checkout/complete')
        ->person(new Person(email: ' Jane@Example.com ', phone: '+61 412 345 678', ipAddress: '203.0.113.9', userAgent: 'Mozilla/5.0'))
        ->clickIds(ClickIds::fromArray([
            'fbc' => 'fb.1.1700000000000.AbC',
            'gclid' => 'gclid-123',
            'ttclid' => 'ttclid-123',
            'li_fat_id' => 'li-123',
            'oppref' => 'oppref-123',
        ]));
}
