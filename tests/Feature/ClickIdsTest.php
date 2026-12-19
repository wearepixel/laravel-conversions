<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Http\Middleware\CaptureClickIds;
use Wearepixel\Conversions\Person;

beforeEach(function () {
    Route::middleware(['web', CaptureClickIds::class])->get('/landing', fn () => 'ok');

    Route::middleware(['web', CaptureClickIds::class])->get('/checkout', fn (Request $request) => [
        'click_ids' => ClickIds::fromRequest($request)->toArray(),
    ]);
});

it('reads click IDs from the query string and the platforms\' own cookies', function () {
    $request = Request::create('/landing?gclid=g-1&ttclid=t-1&li_fat_id=li-1&oppref=op-1', cookies: [
        '_fbc' => 'fb.1.1700000000000.AbC',
        '_fbp' => 'fb.1.1700000000000.123',
        '_ttp' => 'ttp-1',
    ]);

    expect(ClickIds::fromRequest($request)->toArray())->toBe([
        'fbc' => 'fb.1.1700000000000.AbC',
        'fbp' => 'fb.1.1700000000000.123',
        'gclid' => 'g-1',
        'ttclid' => 't-1',
        'ttp' => 'ttp-1',
        'li_fat_id' => 'li-1',
        'oppref' => 'op-1',
    ]);
});

it('builds the Meta click ID from fbclid', function () {
    $this->travelTo('2026-01-01 00:00:00');

    $clickIds = ClickIds::fromRequest(Request::create('/landing?fbclid=IwAR123'));

    expect($clickIds->get('fbc'))->toBe('fb.1.'.now()->getTimestampMs().'.IwAR123');
});

it('reads the Google click ID out of the Google tag cookie', function () {
    $request = Request::create('/landing', cookies: ['_gcl_aw' => 'GCL.1700000000.g-from-cookie']);

    expect(ClickIds::fromRequest($request)->get('gclid'))->toBe('g-from-cookie');
});

it('drops values that are not short printable strings', function () {
    $clickIds = ClickIds::fromArray([
        'gclid' => "line\nbreak",
        'ttclid' => ['array'],
        'li_fat_id' => str_repeat('a', 3000),
        'fbp' => 'fb.1.1.2',
        'unknown' => 'value',
    ]);

    expect($clickIds->toArray())->toBe(['fbp' => 'fb.1.1.2']);
});

it('remembers click IDs from the landing page on a later request', function () {
    $landing = $this->get('/landing?gclid=g-remembered')->assertOk();

    $cookie = collect($landing->headers->getCookies())->firstWhere(fn ($cookie) => $cookie->getName() === 'conversions_click_ids');

    expect($cookie)->not->toBeNull()
        ->and($cookie->getValue())->not->toContain('g-remembered');

    $this->withUnencryptedCookie('conversions_click_ids', $cookie->getValue())
        ->get('/checkout')
        ->assertJson(['click_ids' => ['gclid' => 'g-remembered']]);
});

it('reads the platforms\' plain-text cookies through the encrypted cookie middleware', function () {
    $this->withUnencryptedCookie('_fbc', 'fb.1.1700000000000.AbC')
        ->get('/checkout')
        ->assertJson(['click_ids' => ['fbc' => 'fb.1.1700000000000.AbC']]);
});

it('sets no cookie for a visitor with no click IDs', function () {
    $this->get('/landing')->assertOk()->assertCookieMissing('conversions_click_ids');
});

it('fills a conversion from the request without overwriting what was set', function () {
    $request = Request::create('https://shop.test/checkout?gclid=g-1&token=secret', server: [
        'REMOTE_ADDR' => '203.0.113.9',
        'HTTP_USER_AGENT' => 'Mozilla/5.0',
    ]);

    $conversion = Conversion::lead()
        ->person(new Person(email: 'jane@example.com', ipAddress: '198.51.100.1'))
        ->fromRequest($request);

    expect($conversion->person->email)->toBe('jane@example.com')
        ->and($conversion->person->ipAddress)->toBe('198.51.100.1')
        ->and($conversion->person->userAgent)->toBe('Mozilla/5.0')
        ->and($conversion->clickIds->get('gclid'))->toBe('g-1')
        ->and($conversion->url)->toBe('https://shop.test/checkout');
});
